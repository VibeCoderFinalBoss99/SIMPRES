<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordOtp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordOtpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'budi.santoso@gmail.com', 'nip' => '199001012020011001', 'phone' => '0812-3456-7890',
            'password' => 'lama12345',
        ], $attrs));
    }

    public function test_pilihan_menampilkan_email_dan_whatsapp_tersamar(): void
    {
        config(['services.fonnte.token' => 'tes']);
        $this->user();

        $this->postJson('/api/forgot-password/options', ['login' => '199001012020011001'])
            ->assertOk()
            ->assertJsonPath('email', 'bu**********@gmail.com')
            ->assertJsonPath('whatsapp', '0812****7890');
    }

    public function test_whatsapp_tidak_tersedia_tanpa_token_fonnte(): void
    {
        config(['services.fonnte.token' => null]);
        $this->user();

        $this->postJson('/api/forgot-password/options', ['login' => 'budi.santoso@gmail.com'])
            ->assertOk()
            ->assertJsonPath('whatsapp', null)
            ->assertJsonPath('whatsapp_note', 'Pengiriman lewat WhatsApp belum tersedia.');

        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'whatsapp'])
            ->assertStatus(422)->assertJsonValidationErrors('channel');
    }

    public function test_kode_whatsapp_dikirim_lewat_fonnte_ke_nomor_62(): void
    {
        config(['services.fonnte.token' => 'tes']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'detail' => 'success! message in queue'])]);
        $this->user();

        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'whatsapp'])
            ->assertOk()->assertJsonPath('sent_to', '0812****7890');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.fonnte.com/send'
            && $r->header('Authorization')[0] === 'tes'
            && $r['target'] === '6281234567890'
            && preg_match('/\*\d{6}\*/', $r['message']));
    }

    public function test_fonnte_gagal_memberi_pesan_jelas(): void
    {
        config(['services.fonnte.token' => 'tes']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'insufficient quota'])]);
        $this->user();

        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'whatsapp'])
            ->assertStatus(422)
            ->assertJsonPath('errors.channel.0', 'Kode gagal dikirim lewat WhatsApp. Coba lagi atau pilih email.');
    }

    public function test_kode_email_lalu_sandi_baru_diganti_di_aplikasi(): void
    {
        Notification::fake();
        $user = $this->user();
        $user->createToken('android');

        $this->postJson('/api/forgot-password/send', ['login' => '199001012020011001', 'channel' => 'email'])
            ->assertOk()->assertJsonPath('sent_to', 'bu**********@gmail.com');

        $code = null;
        Notification::assertSentTo($user, PasswordOtp::class, function (PasswordOtp $n) use ($user, &$code) {
            $code = $n->code;

            return str_contains((string) $n->toMail($user)->render(), $n->code);
        });

        $this->postJson('/api/forgot-password/reset', [
            'login' => '199001012020011001', 'code' => $code,
            'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertOk();

        $this->assertTrue(Hash::check('baru12345', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        // Kode hanya bisa dipakai sekali.
        $this->postJson('/api/forgot-password/reset', [
            'login' => '199001012020011001', 'code' => $code,
            'password' => 'lagi12345', 'password_confirmation' => 'lagi12345',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_kode_salah_lima_kali_harus_minta_kode_baru(): void
    {
        Notification::fake();
        $user = $this->user();
        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'email'])->assertOk();
        $code = null;
        Notification::assertSentTo($user, PasswordOtp::class, function (PasswordOtp $n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $wrong = $code === '000000' ? '111111' : '000000';
        $body = ['login' => 'budi.santoso@gmail.com', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'];

        $this->postJson('/api/forgot-password/reset', $body + ['code' => $wrong])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'Kode salah. Sisa 4 kali percobaan.');
        foreach (range(1, 4) as $i) {
            $this->postJson('/api/forgot-password/reset', $body + ['code' => $wrong]);
        }
        // Setelah 5 kali salah, kode yang benar pun ditolak.
        $this->postJson('/api/forgot-password/reset', $body + ['code' => $code])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'Kode sudah tidak berlaku. Minta kode baru.');
        $this->assertTrue(Hash::check('lama12345', $user->fresh()->password));
    }

    public function test_minta_kode_lagi_harus_tunggu_satu_menit(): void
    {
        Notification::fake();
        $this->user();
        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'email'])->assertOk();

        // Kode pertama masih berlaku: aplikasi diberi tujuan dan sisa detik supaya bisa langsung ke layar isi kode.
        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'email'])
            ->assertStatus(429)
            ->assertJsonPath('channel', 'email')
            ->assertJsonPath('sent_to', 'bu**********@gmail.com');

        $this->travel(61)->seconds();
        $this->postJson('/api/forgot-password/send', ['login' => 'budi.santoso@gmail.com', 'channel' => 'email'])->assertOk();
    }
}
