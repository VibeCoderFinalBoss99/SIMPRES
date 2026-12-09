<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInRequest;
use App\Http\Requests\CheckOutRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendancePhoto;
use App\Services\AttendanceValidator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceValidator $validator) {}

    public function today(Request $request): JsonResponse
    {
        $user = $request->user();
        // Tanggal kerja: shift malam yang belum check-out tetap memakai tanggal masuknya.
        $today = $this->validator->workDate($user);
        $attendance = $user->attendances()->whereDate('date', $today)->first();
        $schedule = $this->validator->scheduleFor($user, $today);

        return response()->json([
            'data' => [
                'date' => $today,
                'schedule' => $schedule ? [
                    'is_day_off' => $schedule->is_day_off,
                    'shift' => $schedule->shift?->name,
                    'start_time' => $schedule->shift?->start_time,
                    'end_time' => $schedule->shift?->end_time,
                ] : null,
                'has_checked_in' => (bool) $attendance?->check_in_at,
                'has_checked_out' => (bool) $attendance?->check_out_at,
                // Tugas lapangan diterima admin: check-out boleh dari lokasi tugas, wajib dengan foto.
                'field_duty' => $this->validator->hasFieldDuty($user, $today),
                'attendance' => $attendance ? new AttendanceResource($attendance) : null,
            ],
        ]);
    }

    public function checkIn(CheckInRequest $request): JsonResponse
    {
        $user = $request->user();

        // Kiriman ulang dari HP (misalnya sinyal putus): kembalikan data yang sudah tersimpan.
        if ($request->client_uuid) {
            $existing = Attendance::where('client_uuid', $request->client_uuid)->first();

            if ($existing && $existing->user_id === $user->id) {
                return response()->json([
                    'message' => 'Check-in ini sudah tercatat sebelumnya.',
                    'data' => new AttendanceResource($existing),
                ]);
            }

            if ($existing) {
                return response()->json(['message' => 'client_uuid sudah dipakai. Buat UUID baru.'], 422);
            }
        }

        $result = $this->validator->checkIn(
            $user, $request->float('latitude'), $request->float('longitude'),
            $request->float('accuracy'), $request->boolean('is_mock'), null, $request->boolean('is_emulator'),
        );

        if (! $result['allowed']) {
            return $this->rejected($result);
        }

        $photo = $this->photo($request);
        if (! $photo) {
            return $this->unreadablePhoto($result['distance_m']);
        }
        try {
            $attendance = Attendance::create([
                'user_id' => $user->id,
                'schedule_id' => $result['schedule_id'],
                'date' => $result['date'],
                'check_in_at' => now(),
                'check_in_lat' => $request->latitude,
                'check_in_lng' => $request->longitude,
                'check_in_accuracy_m' => $request->accuracy,
                'check_in_distance_m' => $result['distance_m'],
                'status' => $result['status'],
                'late_minutes' => $result['late_minutes'],
                'source' => $request->input('source', 'online'),
                'client_uuid' => $request->client_uuid,
                'device_info' => $request->device_info,
                'check_in_photo_path' => $photo,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Foto dari check-in kedua tidak punya data absen, jadi langsung dihapus.
            if ($photo) {
                Storage::delete($photo);
            }
            // Dua request check-in datang bersamaan: yang kedua ditolak oleh unique (user_id, date).
            return response()->json(['message' => 'Anda sudah check-in hari ini.'], 422);
        }

        $message = $attendance->status === 'terlambat'
            ? "Check-in berhasil. Anda terlambat {$attendance->late_minutes} menit."
            : 'Check-in berhasil.';

        // Jam kerja hari ini sesuai jadwal, ditampilkan sebagai notifikasi di HP.
        $schedule = $this->validator->scheduleFor($user, $attendance->date->toDateString());
        $shift = $schedule && ! $schedule->is_day_off ? $schedule->shift : null;
        $workToday = $shift ? 'Jam kerja Anda hari ini '.substr($shift->start_time, 0, 5).'–'.substr($shift->end_time, 0, 5)
            .' ('.self::duration($this->shiftMinutes($shift->start_time, $shift->end_time)).').' : null;

        return response()->json([
            'message' => $message,
            'work_info' => $workToday,
            'data' => new AttendanceResource($attendance),
        ], 201);
    }

    public function checkOut(CheckOutRequest $request): JsonResponse
    {
        $result = $this->validator->checkOut(
            $request->user(), $request->float('latitude'), $request->float('longitude'),
            $request->float('accuracy'), $request->boolean('is_mock'), null, $request->boolean('is_emulator'),
        );

        if (! $result['allowed']) {
            return $this->rejected($result);
        }

        $attendance = $result['attendance'];
        // Foto wajib, termasuk check-out tugas lapangan (bukti pulang dari lokasi tugas).
        $photo = $this->photo($request);
        if (! $photo) {
            return $this->unreadablePhoto($result['distance_m']);
        }
        if ($attendance->check_out_photo_path) {
            // Check-out diulang di hari yang sama: foto lama diganti foto terbaru.
            Storage::delete($attendance->check_out_photo_path);
        }
        $attendance->update([
            'check_out_at' => now(),
            'check_out_lat' => $request->latitude,
            'check_out_lng' => $request->longitude,
            'check_out_accuracy_m' => $request->accuracy,
            'check_out_distance_m' => $result['distance_m'],
            'check_out_photo_path' => $photo,
        ]);

        $early = $this->validator->earlyLeaveMinutes(
            $this->validator->scheduleFor($request->user(), $attendance->date->toDateString()),
            $attendance->date, $attendance->check_out_at,
        );

        $worked = (int) floor($attendance->check_in_at->diffInMinutes($attendance->check_out_at));
        $counted = User::countedMinutes($request->user()->work_type, $attendance->date, $worked);

        return response()->json([
            'message' => $early > 0 ? "Check-out berhasil. Anda pulang {$early} menit lebih cepat dari jadwal." : 'Check-out berhasil.',
            'work_info' => 'Hari ini Anda bekerja '.self::duration($worked)
                .($counted < $worked ? ', yang dihitung '.self::duration($counted).' (batas jam kerja Non-shift).' : '.'),
            'data' => new AttendanceResource($attendance),
        ]);
    }

    /** 390 -> "6 jam 30 menit", 45 -> "45 menit". */
    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? $h.' jam ' : '').($m || ! $h ? $m.' menit' : ''));
    }

    /** Lama shift dalam menit; shift yang melewati tengah malam (21.00-07.00) dihitung sampai esok hari. */
    private function shiftMinutes(string $start, string $end): int
    {
        $from = Carbon::parse($start);
        $to = Carbon::parse($end);
        if ($to->lte($from)) {
            $to->addDay();
        }

        return (int) $from->diffInMinutes($to);
    }

    public function index(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = Carbon::createFromFormat('Y-m-d', ($request->month ?? now()->format('Y-m')).'-01');

        $attendances = $request->user()->attendances()
            ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->orderByDesc('date')
            ->get();

        return AttendanceResource::collection($attendances)->additional([
            'month' => $month->format('Y-m'),
        ]);
    }

    public function show(Request $request, int $id): AttendanceResource
    {
        // Hanya absensi milik sendiri. Milik pegawai lain dijawab 404.
        return new AttendanceResource($request->user()->attendances()->findOrFail($id));
    }

    private function rejected(array $result): JsonResponse
    {
        return response()->json([
            'message' => $result['reason'],
            'distance_m' => $result['distance_m'],
        ], 422);
    }

    /**
     * Foto wajah (selfie) bukti kehadiran, wajib setiap absen. Foto tidak dicocokkan otomatis;
     * sah atau tidaknya absen tetap dari lokasi dan jadwal. Null jika file bukan gambar yang bisa dibaca.
     */
    private function photo(Request $request): ?string
    {
        AttendancePhoto::pruneDaily();

        return $request->hasFile('photo') ? AttendancePhoto::store($request->file('photo')) : null;
    }

    private function unreadablePhoto(?float $distance): JsonResponse
    {
        return response()->json([
            'message' => 'Foto wajah tidak bisa dibaca. Ambil ulang foto lalu kirim lagi.',
            'distance_m' => $distance,
        ], 422);
    }
}
