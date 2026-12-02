<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordOtp;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lupa kata sandi dengan kode 6 angka (OTP) lewat WhatsApp atau email.
 * Alurnya: options (tujuan yang tersedia) -> send (kirim kode) -> reset (kode + sandi baru, semua di aplikasi).
 * Kode disimpan dalam bentuk hash di cache selama 10 menit, maksimal 5 kali salah.
 */
class PasswordOtpController extends Controller
{
    private const MINUTES = 10;

    private const RESEND_SECONDS = 60;

    private const MAX_TRIES = 5;

    /** Tujuan pengiriman yang bisa dipilih, dengan email dan nomor yang disamarkan. */
    public function options(Request $request): JsonResponse
    {
        $user = $this->findUser($request);
        $phone = WhatsApp::normalize($user->phone);

        return response()->json([
            'email' => $this->maskEmail($user->email),
            'whatsapp' => $phone && WhatsApp::enabled() ? WhatsApp::mask($phone) : null,
            'whatsapp_note' => match (true) {
                ! WhatsApp::enabled() => 'Pengiriman lewat WhatsApp belum tersedia.',
                ! $phone => 'Nomor WhatsApp belum terdaftar. Setelah masuk, isi di Profil > Pengaturan & tampilan > Nomor WhatsApp.',
                default => null,
            },
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $request->validate(['channel' => 'required|in:email,whatsapp'], [
            'channel.required' => 'Pilih cara pengiriman kode.',
            'channel.in' => 'Cara pengiriman kode tidak dikenal.',
        ]);
        $user = $this->findUser($request);

        // Kode baru saja dikirim: kode itu masih berlaku. Aplikasi memakai sent_to dan resend_in untuk langsung
        // membuka layar isi kode jika caranya sama (misalnya pegawai menekan kembali lalu memilih lagi).
        $waitKey = 'pwd-otp-wait:'.$user->id;
        $wait = Cache::get($waitKey);
        if ($wait && $wait['until'] > now()->timestamp) {
            $seconds = $wait['until'] - now()->timestamp;

            return response()->json([
                'message' => 'Kode baru saja dikirim ke '.$wait['sent_to'].'. Tunggu '.$seconds.' detik sebelum meminta lagi.',
                'channel' => $wait['channel'],
                'sent_to' => $wait['sent_to'],
                'resend_in' => $seconds,
            ], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if ($request->channel === 'whatsapp') {
            $phone = WhatsApp::normalize($user->phone);
            if (! $phone || ! WhatsApp::enabled()) {
                throw ValidationException::withMessages(['channel' => 'Kode tidak bisa dikirim lewat WhatsApp. Pilih email.']);
            }
            $message = "*SIMPRES* - Kode lupa kata sandi Anda:\n\n*{$code}*\n\n"
                .'Berlaku '.self::MINUTES.' menit. Jangan berikan kode ini kepada siapa pun, termasuk petugas Puskesmas.';
            if (! WhatsApp::send($phone, $message)) {
                throw ValidationException::withMessages(['channel' => 'Kode gagal dikirim lewat WhatsApp. Coba lagi atau pilih email.']);
            }
            $sentTo = WhatsApp::mask($phone);
        } else {
            try {
                $user->notify(new PasswordOtp($code, self::MINUTES));
            } catch (Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['channel' => 'Kode gagal dikirim ke email. Coba lagi nanti.']);
            }
            $sentTo = $this->maskEmail($user->email);
        }

        // Kode lama otomatis tidak berlaku karena ditimpa kode baru.
        Cache::put('pwd-otp:'.$user->id, [
            'hash' => Hash::make($code),
            'tries' => 0,
            'expires' => now()->addMinutes(self::MINUTES)->timestamp,
        ], now()->addMinutes(self::MINUTES));
        Cache::put($waitKey, [
            'until' => now()->addSeconds(self::RESEND_SECONDS)->timestamp,
            'channel' => $request->channel,
            'sent_to' => $sentTo,
        ], now()->addSeconds(self::RESEND_SECONDS));

        return response()->json([
            'message' => 'Kode sudah dikirim ke '.$sentTo.'.',
            'sent_to' => $sentTo,
            'expires_in' => self::MINUTES * 60,
            'resend_in' => self::RESEND_SECONDS,
        ]);
    }

    /** Kode benar: kata sandi diganti dan semua login lama di HP dikeluarkan. */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|digits:6',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'code.required' => 'Kode wajib diisi.',
            'code.digits' => 'Kode terdiri dari 6 angka.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Ulangi kata sandi tidak sama.',
        ]);
        $user = $this->findUser($request);

        $key = 'pwd-otp:'.$user->id;
        $otp = Cache::get($key);
        if (! $otp || $otp['expires'] < now()->timestamp) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => 'Kode sudah tidak berlaku. Minta kode baru.']);
        }

        if (! Hash::check($request->code, $otp['hash'])) {
            $otp['tries']++;
            if ($otp['tries'] >= self::MAX_TRIES) {
                Cache::forget($key);
                throw ValidationException::withMessages(['code' => 'Kode salah '.self::MAX_TRIES.' kali. Minta kode baru.']);
            }
            Cache::put($key, $otp, now()->setTimestamp($otp['expires']));
            $left = self::MAX_TRIES - $otp['tries'];
            throw ValidationException::withMessages(['code' => "Kode salah. Sisa {$left} kali percobaan."]);
        }

        $user->update(['password' => $request->password]);
        $user->tokens()->delete();
        Cache::forget($key);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        return response()->json(['message' => 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.']);
    }

    /** Akun dicari lewat NIP atau email, sama seperti lupa sandi lewat tautan. */
    private function findUser(Request $request): User
    {
        $request->validate(['login' => 'required|string|max:255'], [
            'login.required' => 'NIP atau email wajib diisi.',
        ]);
        $login = trim($request->login);
        $user = User::where('email', $login)->orWhere('nip', $login)->first();

        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages(['login' => 'NIP atau email tidak terdaftar atau akun nonaktif.']);
        }

        return $user;
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 2).str_repeat('*', max(mb_strlen($name) - 2, 1)).'@'.$domain;
    }
}
