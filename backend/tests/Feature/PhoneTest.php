<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pegawai mengisi sendiri nomor WhatsApp untuk kode lupa kata sandi, hanya setelah login. */
class PhoneTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pegawai_mengisi_nomor_whatsapp_sendiri(): void
    {
        $budi = $this->makePegawai(null, ['phone' => null]);
        Sanctum::actingAs($budi);

        $this->postJson('/api/phone', ['phone' => '+62 812-3456-7890'])
            ->assertOk()->assertJsonPath('user.phone', '081234567890');
        $this->assertSame('081234567890', $budi->fresh()->phone);
    }

    public function test_nomor_tidak_valid_ditolak(): void
    {
        $budi = $this->makePegawai(null, ['phone' => '081111111111']);
        Sanctum::actingAs($budi);

        $this->postJson('/api/phone', ['phone' => '12345'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->assertSame('081111111111', $budi->fresh()->phone);
    }

    public function test_tanpa_login_tidak_bisa_mengganti_nomor(): void
    {
        $this->postJson('/api/phone', ['phone' => '081234567890'])->assertUnauthorized();
    }
}
