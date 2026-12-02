<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\HolidayFeed;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tombol "Ambil libur nasional otomatis" di Konfigurasi. */
class HolidayImportTest extends TestCase
{
    use DatabaseTransactions;

    private const ICS = "BEGIN:VCALENDAR\r\n"
        ."BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261225\r\nDESCRIPTION:Hari libur nasional\r\nSUMMARY:Hari Raya Natal\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261224\r\nDESCRIPTION:Hari libur nasional\r\nSUMMARY:Cuti Bersama Natal\r\n  (Malam Natal)\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261231\r\nDESCRIPTION:Perayaan\\nUntuk menyembunyikan\r\nSUMMARY:Malam Tahun Baru\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270101\r\nDESCRIPTION:Hari libur nasional\r\nSUMMARY:Hari Tahun Baru\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20220101\r\nDESCRIPTION:Hari libur nasional\r\nSUMMARY:Tahun lama\r\nEND:VEVENT\r\n"
        ."END:VCALENDAR\r\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 2));
    }

    public function test_hanya_tanggal_merah_dan_cuti_bersama_tahun_ini_dan_depan(): void
    {
        $this->assertSame([
            '2026-12-24' => 'Cuti Bersama Natal (Malam Natal)',
            '2026-12-25' => 'Hari Raya Natal',
            '2027-01-01' => 'Hari Tahun Baru',
        ], HolidayFeed::parse(self::ICS, [2026, 2027]));
    }

    public function test_tombol_menggabungkan_dengan_daftar_yang_sudah_ada(): void
    {
        Http::fake([HolidayFeed::URL => Http::response(self::ICS)]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/konfigurasi/libur-nasional')
            ->assertRedirect()->assertSessionHas('success');

        // Daftar awal (25 Des, 1 Jan) tidak diubah, tanggal baru ditambahkan urut tanggal.
        $this->assertSame("2026-12-24 Cuti Bersama Natal (Malam Natal)\n2026-12-25 Hari Raya Natal\n2027-01-01 Tahun Baru Masehi",
            json_decode(Storage::get('settings.json'), true)['values']['holidays']);
    }

    public function test_gagal_mengambil_kalender_tidak_mengubah_daftar(): void
    {
        Http::fake([HolidayFeed::URL => Http::response('', 500)]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from('/admin/konfigurasi')->post('/admin/konfigurasi/libur-nasional')
            ->assertRedirect('/admin/konfigurasi')->assertSessionHas('error');
        Storage::assertMissing('settings.json');
    }
}
