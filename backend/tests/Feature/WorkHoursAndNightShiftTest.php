<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Jam kerja (notifikasi check-in/check-out dan rekap), laporan Shift/Non-shift, serta shift malam dan tengah malam. */
class WorkHoursAndNightShiftTest extends TestCase
{
    use DatabaseTransactions;

    private const GPS = ['latitude' => self::PUSKESMAS_LAT, 'longitude' => self::PUSKESMAS_LNG, 'accuracy' => 10, 'is_mock' => false];

    protected function setUp(): void
    {
        parent::setUp();
        WorkLocation::query()->delete();
    }

    public function test_check_in_dan_check_out_mengirim_jam_kerja(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(7, 25));
        $pagi = $this->makeShift(['name' => 'Pagi']);
        $budi = $this->makePegawai(null, ['default_shift_id' => $pagi->id, 'created_at' => '2026-10-01 08:00:00']);
        Sanctum::actingAs($budi);

        $this->postJson('/api/attendance/check-in', [...self::GPS, 'photo' => $this->selfie()])->assertCreated()
            ->assertJsonPath('work_info', 'Jam kerja Anda hari ini 07:30–14:00 (6 jam 30 menit).');

        $this->travelTo(now()->setTime(14, 5));
        $this->postJson('/api/attendance/check-out', [...self::GPS, 'photo' => $this->selfie()])->assertOk()
            ->assertJsonPath('work_info', 'Hari ini Anda bekerja 6 jam 40 menit.')
            ->assertJsonPath('data.work_minutes', 400);
    }

    public function test_rekap_dibagi_non_shift_dan_shift_dengan_jam_kerja(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(10, 0));
        $this->actingAs($this->makeAdmin());
        $pagi = $this->makeShift(['name' => 'Pagi']);
        $malam = $this->makeShift(['name' => 'Malam', 'start_time' => '21:00:00', 'end_time' => '07:00:00']);
        $budi = $this->makePegawai(null, ['name' => 'Budi NonShift', 'default_shift_id' => $pagi->id, 'created_at' => '2026-11-17 08:00:00']);
        $siti = $this->makePegawai(null, ['name' => 'Siti Shift', 'work_type' => 'shift', 'created_at' => '2026-11-17 08:00:00']);

        Attendance::create(['user_id' => $budi->id, 'date' => '2026-11-17', 'status' => 'hadir',
            'check_in_at' => '2026-11-17 07:30:00', 'check_out_at' => '2026-11-17 14:00:00']);
        $night = Schedule::create(['user_id' => $siti->id, 'shift_id' => $malam->id, 'date' => '2026-11-18']);
        Attendance::create(['user_id' => $siti->id, 'schedule_id' => $night->id, 'date' => '2026-11-18', 'status' => 'hadir',
            'check_in_at' => '2026-11-18 21:00:00', 'check_out_at' => '2026-11-19 07:00:00']);

        $rows = $this->get('/admin/rekap?month=2026-11')->assertOk()->assertSee('Laporan Non-shift')->viewData('rows');
        $this->assertSame(['Budi NonShift'], $rows->pluck('name')->all());
        $this->assertSame(390, $rows->first()->work_minutes);

        $response = $this->get('/admin/rekap?month=2026-11&jenis=shift')->assertOk()->assertSee('10 jam', false);
        $rows = $response->viewData('rows');
        $this->assertSame(['Siti Shift'], $rows->pluck('name')->all());
        $this->assertSame(600, $rows->first()->work_minutes);
        $this->assertSame(600, $rows->first()->per_shift['Malam']);

        $csv = $this->get('/admin/rekap/csv?month=2026-11&jenis=shift')
            ->assertHeader('Content-Disposition', 'attachment; filename=rekap-absensi-shift-2026-11.csv')->streamedContent();
        $this->assertStringContainsString(';Malam;', $csv);
        $this->assertStringContainsString('"Jam kerja"', $csv);
        // Jam Malam 10 jam, jam wajib 10 jam, jam kerja 10 jam, selisih 0, terlambat 0.
        $this->assertStringContainsString(';"0 menit";"10 jam";"0 menit";"10 jam";"10 jam";"0 menit";"0 menit"', $csv);

        // Detail per hari: hanya dilihat (tanpa formulir ubah), berisi jam kerja tanggal itu.
        $detail = $this->get("/admin/rekap/pegawai/{$siti->id}?month=2026-11")->assertOk()
            ->assertSee('Jam kerja per hari')->assertSee('Hanya bisa dilihat')->assertSee('10 jam')
            ->assertDontSee('Simpan');
        $this->assertSame(600, $detail->viewData('total'));
        $this->get("/admin/rekap/pegawai/{$siti->id}/pdf?month=2026-11")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_shift_malam_bisa_check_out_keesokan_paginya(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(20, 50));
        $malam = $this->makeShift(['name' => 'Malam', 'start_time' => '21:00:00', 'end_time' => '07:00:00']);
        $siti = $this->makePegawai(null, ['work_type' => 'shift', 'created_at' => '2026-10-01 08:00:00']);
        Schedule::create(['user_id' => $siti->id, 'shift_id' => $malam->id, 'date' => '2026-11-17']);
        Sanctum::actingAs($siti);

        $this->postJson('/api/attendance/check-in', [...self::GPS, 'photo' => $this->selfie()])->assertCreated()->assertJsonPath('data.date', '2026-11-17');

        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(7, 2));
        $this->getJson('/api/attendance/today')->assertJsonPath('data.date', '2026-11-17')->assertJsonPath('data.has_checked_in', true);
        $this->postJson('/api/attendance/check-out', [...self::GPS, 'photo' => $this->selfie()])->assertOk()
            ->assertJsonPath('data.date', '2026-11-17')
            ->assertJsonPath('work_info', 'Hari ini Anda bekerja 10 jam 12 menit.');
    }

    public function test_shift_tengah_malam_check_in_sebelum_pukul_00_memakai_tanggal_besok(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(23, 40));
        $tengah = $this->makeShift(['name' => 'Tengah Malam', 'start_time' => '00:00:00', 'end_time' => '07:30:00']);
        $siti = $this->makePegawai(null, ['work_type' => 'shift', 'created_at' => '2026-10-01 08:00:00']);
        Schedule::create(['user_id' => $siti->id, 'shift_id' => null, 'is_day_off' => true, 'date' => '2026-11-17']);
        Schedule::create(['user_id' => $siti->id, 'shift_id' => $tengah->id, 'date' => '2026-11-18']);
        Sanctum::actingAs($siti);

        $this->getJson('/api/attendance/today')->assertJsonPath('data.date', '2026-11-18')
            ->assertJsonPath('data.schedule.shift', 'Tengah Malam');
        $this->postJson('/api/attendance/check-in', [...self::GPS, 'photo' => $this->selfie()])->assertCreated()
            ->assertJsonPath('data.date', '2026-11-18')
            ->assertJsonPath('data.status', 'hadir')
            ->assertJsonPath('work_info', 'Jam kerja Anda hari ini 00:00–07:30 (7 jam 30 menit).');

        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(7, 31));
        $this->postJson('/api/attendance/check-out', [...self::GPS, 'photo' => $this->selfie()])->assertOk()->assertJsonPath('data.date', '2026-11-18');
    }

    public function test_tengah_malam_terlambat_dihitung_dari_pukul_00(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(0, 25));
        $tengah = $this->makeShift(['name' => 'Tengah Malam', 'start_time' => '00:00:00', 'end_time' => '07:30:00']);
        $siti = $this->makePegawai(null, ['work_type' => 'shift', 'created_at' => '2026-10-01 08:00:00']);
        Schedule::create(['user_id' => $siti->id, 'shift_id' => $tengah->id, 'date' => '2026-11-18']);
        Sanctum::actingAs($siti);

        $this->postJson('/api/attendance/check-in', [...self::GPS, 'photo' => $this->selfie()])->assertCreated()
            ->assertJsonPath('data.status', 'terlambat')->assertJsonPath('data.late_minutes', 25);
    }

    public function test_halaman_roster_berisi_formulir_isi_jadwal_bertahap(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->makeShift(['name' => 'Pagi']);
        $this->makePegawai(null, ['name' => 'Siti Shift', 'work_type' => 'shift']);
        $this->makePegawai(null, ['name' => 'Budi NonShift']);

        $html = $this->get('/admin/jadwal')->assertOk()
            ->assertSee('Pilih pegawai')->assertSee('Tentukan periode')->assertSee('Pilih shift dan hari kerja')
            ->assertSee('Ringkasan')->getContent();
        // Daftar pilihan di langkah 1 hanya pegawai Shift.
        $picker = substr($html, strpos($html, 'id="pick-list"'), 3000);
        $this->assertStringContainsString('Siti Shift', $picker);
        $this->assertStringNotContainsString('Budi NonShift', $picker);
    }
}
