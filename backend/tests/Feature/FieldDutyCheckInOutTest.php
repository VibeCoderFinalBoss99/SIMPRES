<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Tugas lapangan yang diterima admin = check-in; check-out dari lokasi tugas cukup dengan foto. */
class FieldDutyCheckInOutTest extends TestCase
{
    use DatabaseTransactions;

    private User $siti;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(7, 40));
        $this->siti = $this->makePegawai('2026-11-17');
    }

    /** Siti mengirim tugas lapangan pukul 07.40, admin menerimanya. */
    private function approvedDuty(): void
    {
        Sanctum::actingAs($this->siti);
        $id = $this->post('/api/field-duties', [
            'date' => '2026-11-17', 'location_name' => 'Posyandu Melati', 'description' => 'Imunisasi balita',
            'latitude' => -6.91, 'longitude' => 109.61, 'foto' => UploadedFile::fake()->image('kegiatan.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->travelTo(now()->setTime(9, 0));
        Sanctum::actingAs($this->makeAdmin());
        $this->patchJson("/api/admin/field-duties/{$id}", ['status' => 'diterima'])->assertOk();
        Sanctum::actingAs($this->siti);
    }

    private function checkOut(array $extra = [])
    {
        return $this->post('/api/attendance/check-out', array_merge([
            'latitude' => self::JAUH_LAT, 'longitude' => self::PUSKESMAS_LNG, 'accuracy' => 12, 'is_mock' => 0,
        ], $extra), ['Accept' => 'application/json']);
    }

    public function test_tugas_lapangan_diterima_menjadi_check_in(): void
    {
        $this->approvedDuty();

        $attendance = Attendance::where('user_id', $this->siti->id)->firstOrFail();
        // Jam masuk = waktu laporan dikirim (07.40), jadwal Pagi 07.30 + toleransi 10 menit = tidak terlambat.
        $this->assertSame('2026-11-17 07:40', $attendance->check_in_at->format('Y-m-d H:i'));
        $this->assertSame('hadir', $attendance->status);

        $this->getJson('/api/attendance/today')->assertOk()
            ->assertJsonPath('data.has_checked_in', true)
            ->assertJsonPath('data.has_checked_out', false)
            ->assertJsonPath('data.field_duty', true);
    }

    public function test_check_out_tugas_lapangan_dari_luar_radius_wajib_foto(): void
    {
        $this->approvedDuty();
        $this->travelTo(now()->setTime(14, 5));

        $this->checkOut()->assertStatus(422)
            ->assertJsonPath('message', 'Check-out tugas lapangan wajib dengan foto. Ambil foto saat pulang lalu kirim lagi.');

        // Dengan foto: diterima tanpa konfirmasi admin walaupun jauh dari Puskesmas, dan tanpa persetujuan selfie.
        $this->checkOut(['photo' => UploadedFile::fake()->image('pulang.jpg', 600, 800)])
            ->assertOk()->assertJsonPath('data.has_check_out_photo', true);

        $attendance = Attendance::where('user_id', $this->siti->id)->firstOrFail();
        $this->assertSame('14:05', $attendance->check_out_at->format('H:i'));
        Storage::disk('local')->assertExists($attendance->check_out_photo_path);
    }

    public function test_tanpa_tugas_lapangan_check_out_di_luar_radius_tetap_ditolak(): void
    {
        Sanctum::actingAs($this->siti);
        $this->post('/api/attendance/check-in', ['latitude' => self::DEKAT_LAT, 'longitude' => self::PUSKESMAS_LNG,
            'accuracy' => 10, 'is_mock' => 0], ['Accept' => 'application/json'])->assertCreated();
        $this->travelTo(now()->setTime(14, 5));

        $this->checkOut(['photo' => UploadedFile::fake()->image('pulang.jpg')])
            ->assertStatus(422)->assertJsonFragment(['distance_m' => $this->checkOut()->json('distance_m')]);
        $this->assertNull(Attendance::where('user_id', $this->siti->id)->first()->check_out_at);
    }

    public function test_lokasi_palsu_tetap_ditolak_saat_tugas_lapangan(): void
    {
        $this->approvedDuty();
        $this->travelTo(now()->setTime(14, 5));

        $this->checkOut(['is_mock' => 1, 'photo' => UploadedFile::fake()->image('pulang.jpg')])->assertStatus(422);
    }
}
