<?php

namespace Tests\Feature;

use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisi klien: Non-shift paling banyak 7 jam per hari (Jumat 5 jam) = 40 jam per minggu. Shift tidak dibatasi. */
class NonShiftWorkCapTest extends TestCase
{
    use DatabaseTransactions;

    private function worked(User $user, string $date, string $in, string $out): Attendance
    {
        return Attendance::create([
            'user_id' => $user->id, 'date' => $date, 'status' => 'hadir', 'source' => 'online',
            'check_in_at' => "$date $in", 'check_out_at' => "$date $out",
        ]);
    }

    public function test_batas_harian_7_jam_dan_jumat_5_jam(): void
    {
        $this->assertSame(420, User::countedMinutes('non_shift', now()->setDate(2026, 11, 19), 520)); // Kamis
        $this->assertSame(300, User::countedMinutes('non_shift', now()->setDate(2026, 11, 20), 460)); // Jumat
        $this->assertSame(420, User::countedMinutes('non_shift', now()->setDate(2026, 11, 21), 500)); // Sabtu
        $this->assertSame(390, User::countedMinutes('non_shift', now()->setDate(2026, 11, 19), 390)); // di bawah batas
        $this->assertSame(520, User::countedMinutes('shift', now()->setDate(2026, 11, 19), 520));
    }

    public function test_rekap_dan_api_memakai_jam_kerja_yang_dihitung(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(9, 0));
        $budi = $this->makePegawai(null, ['name' => 'Budi Nonshift', 'work_type' => 'non_shift']);
        $rina = $this->makePegawai(null, ['name' => 'Rina Shift', 'work_type' => 'shift']);
        $thursday = $this->worked($budi, '2026-11-19', '07:20:00', '16:00:00'); // 8 jam 40 menit
        $this->worked($budi, '2026-11-20', '07:20:00', '15:00:00');            // Jumat 7 jam 40 menit
        $this->worked($rina, '2026-11-19', '07:20:00', '16:00:00');

        $this->assertSame(420, (new AttendanceResource($thursday))->resolve()['work_minutes']);

        $this->app['auth']->shouldUse('web');
        $this->actingAs($this->makeAdmin());
        $nonShift = $this->get('/admin/rekap?month=2026-11&jenis=non_shift')->assertOk()->viewData('rows')->keyBy('name');
        $this->assertSame(420 + 300, $nonShift['Budi Nonshift']->work_minutes);
        $shift = $this->get('/admin/rekap?month=2026-11&jenis=shift')->assertOk()->viewData('rows')->keyBy('name');
        $this->assertSame(520, $shift['Rina Shift']->work_minutes);

        $this->get("/admin/rekap/pegawai/{$budi->id}?month=2026-11")->assertOk()->assertSee('dihitung maks. 7 jam');
    }

    public function test_pesan_check_out_menyebut_jam_yang_dihitung(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 19)->setTime(7, 20)); // Kamis
        $budi = $this->makePegawai('2026-11-19', ['work_type' => 'non_shift']);
        Sanctum::actingAs($budi);
        $gps = fn () => ['latitude' => self::DEKAT_LAT, 'longitude' => self::PUSKESMAS_LNG, 'accuracy' => 10, 'is_mock' => 0, 'photo' => $this->selfie()];
        $this->post('/api/attendance/check-in', $gps(), ['Accept' => 'application/json'])->assertCreated();

        $this->travelTo(now()->setTime(16, 0));
        $this->post('/api/attendance/check-out', $gps(), ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('work_info', 'Hari ini Anda bekerja 8 jam 40 menit, yang dihitung 7 jam (batas jam kerja Non-shift).')
            ->assertJsonPath('data.work_minutes', 420);
    }
}
