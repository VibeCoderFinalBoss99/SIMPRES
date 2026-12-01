<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kirim pesan WhatsApp lewat Fonnte (https://docs.fonnte.com/api-send-message/).
 * Token device diisi di .env: FONNTE_TOKEN=... Tanpa token, pengiriman WhatsApp dianggap tidak tersedia.
 */
class WhatsApp
{
    public static function enabled(): bool
    {
        return filled(config('services.fonnte.token'));
    }

    /** 0812-3456-7890 / +62 812 3456 7890 / 6281234567890 menjadi 6281234567890. Null jika bukan nomor HP. */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^628\d{7,12}$/', $digits) ? $digits : null;
    }

    /** 6281234567890 menjadi 0812****7890 supaya nomor lengkap tidak terlihat orang lain. */
    public static function mask(string $phone): string
    {
        $local = '0'.substr($phone, 2);

        return substr($local, 0, 4).str_repeat('*', max(strlen($local) - 8, 2)).substr($local, -4);
    }

    /** True jika Fonnte menerima pesan (masuk antrean kirim). */
    public static function send(string $phone, string $message): bool
    {
        if (! self::enabled()) {
            return false;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders(['Authorization' => config('services.fonnte.token')])
                ->asForm()
                ->post('https://api.fonnte.com/send', [
                    'target' => $phone,
                    'message' => $message,
                    'countryCode' => '62',
                ]);
            $ok = $response->successful() && ($response->json('status') ?? $response->json('Status')) === true;
            if (! $ok) {
                Log::warning('Fonnte gagal kirim', ['reason' => $response->json('reason'), 'http' => $response->status()]);
            }

            return $ok;
        } catch (Throwable $e) {
            Log::warning('Fonnte tidak bisa dihubungi: '.$e->getMessage());

            return false;
        }
    }
}
