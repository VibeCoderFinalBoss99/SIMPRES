<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendancePhoto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Selfie bukti kehadiran: wajib setiap absen, penyimpanan private, akses admin, hapus otomatis. */
class AttendancePhotoTest extends TestCase
{
    use DatabaseTransactions;

    private User $siti;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(7, 25));
        $this->siti = $this->makePegawai('2026-11-17');
        Sanctum::actingAs($this->siti);
    }

    private function checkIn(array $extra = [])
    {
        return $this->post('/api/attendance/check-in', array_merge([
            'latitude' => self::DEKAT_LAT, 'longitude' => self::PUSKESMAS_LNG, 'accuracy' => 10, 'is_mock' => 0,
        ], $extra), ['Accept' => 'application/json']);
    }

    public function test_absen_tanpa_foto_ditolak(): void
    {
        $this->checkIn()
            ->assertStatus(422)
            ->assertJsonPath('errors.photo.0', \App\Http\Requests\CheckInRequest::PHOTO_REQUIRED);

        $this->assertSame(0, Attendance::count());
    }

    public function test_foto_disimpan_private_dikecilkan_dan_nama_acak_tanpa_perlu_persetujuan(): void
    {
        $this->assertNull($this->siti->photo_consent_at);

        $this->checkIn(['photo' => UploadedFile::fake()->image('siti-nip123.jpg', 2000, 1500)])
            ->assertCreated()
            ->assertJsonPath('data.has_check_in_photo', true)
            ->assertJsonMissingPath('data.check_in_photo_path');

        $path = Attendance::first()->check_in_photo_path;
        $this->assertMatchesRegularExpression('#^absen-foto/2026-11/[0-9a-f-]{36}\.jpg$#', $path);
        Storage::disk('local')->assertExists($path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([720, 540, IMAGETYPE_JPEG], [$w, $h, $type]);
    }

    public function test_bukan_gambar_ditolak(): void
    {
        $this->checkIn(['photo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])
            ->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertSame(0, Attendance::count());
    }

    public function test_hanya_admin_yang_bisa_melihat_foto(): void
    {
        $this->checkIn(['photo' => UploadedFile::fake()->image('wajah.jpg', 300, 400)])->assertCreated();
        $attendance = Attendance::first();
        $url = route('admin.absensi.foto', [$attendance->id, 'masuk']);

        // Belum login: diarahkan ke halaman masuk admin.
        $this->get($url)->assertRedirect();
        // Pegawai biasa tidak boleh membuka Admin Web: dikeluarkan ke halaman masuk, foto tidak dikirim.
        $this->actingAs($this->siti)->get($url)->assertRedirect()->assertSessionHasErrors();

        $response = $this->actingAs($this->makeAdmin())->get($url)->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_check_out_juga_wajib_foto(): void
    {
        $this->checkIn(['photo' => UploadedFile::fake()->image('masuk.jpg', 300, 400)])->assertCreated();
        $this->travelTo(now()->setTime(14, 5));
        $gps = ['latitude' => self::DEKAT_LAT, 'longitude' => self::PUSKESMAS_LNG, 'accuracy' => 10, 'is_mock' => 0];

        $this->post('/api/attendance/check-out', $gps, ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertNull(Attendance::first()->check_out_at);

        $this->post('/api/attendance/check-out', $gps + ['photo' => UploadedFile::fake()->image('pulang.jpg', 480, 640)],
            ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.has_check_in_photo', true)
            ->assertJsonPath('data.has_check_out_photo', true);

        Storage::disk('local')->assertExists(Attendance::first()->check_out_photo_path);
    }

    public function test_foto_lebih_dari_90_hari_dihapus_otomatis(): void
    {
        Storage::disk('local')->put('absen-foto/2026-08/lama.jpg', 'x');
        Storage::disk('local')->put('absen-foto/2026-11/baru.jpg', 'x');
        $old = Attendance::create(['user_id' => $this->siti->id, 'date' => '2026-08-01', 'status' => 'hadir',
            'check_in_photo_path' => 'absen-foto/2026-08/lama.jpg']);
        $new = Attendance::create(['user_id' => $this->siti->id, 'date' => '2026-11-10', 'status' => 'hadir',
            'check_in_photo_path' => 'absen-foto/2026-11/baru.jpg']);

        $this->assertSame(1, AttendancePhoto::prune());

        Storage::disk('local')->assertMissing('absen-foto/2026-08/lama.jpg');
        Storage::disk('local')->assertExists('absen-foto/2026-11/baru.jpg');
        $this->assertNull($old->fresh()->check_in_photo_path);
        $this->assertNotNull($new->fresh()->check_in_photo_path);
        // Data absennya tetap ada.
        $this->assertSame('hadir', $old->fresh()->status);
    }
}
