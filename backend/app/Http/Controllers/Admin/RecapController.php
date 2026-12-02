<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Support\Paging;
use App\Models\User;
use App\Support\PdfTable;
use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap absensi per bulan (isinya jam kerja), dibagi dua laporan: pegawai Non-shift dan pegawai Shift.
 * Yang diutamakan adalah jam kerja: dihitung dari check-in sampai check-out, dibandingkan dengan jam kerja wajib
 * (jumlah jam shift terjadwal). Tampil di halaman dan bisa diunduh CSV, Excel (XLSX), atau PDF.
 * Detail per pegawai (jam kerja setiap tanggal) hanya bisa dilihat, tidak bisa diubah.
 */
class RecapController extends Controller
{
    /** Laporan yang tersedia: nilai ?jenis= dan judulnya. */
    public const TYPES = ['non_shift' => 'Non-shift', 'shift' => 'Shift'];

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $type = $this->type($request);

        return view('admin.recap', [
            'month' => $month, 'type' => $type, 'rows' => Paging::of($this->rows($month, $type)), 'shifts' => Shift::ordered(),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $type = $this->type($request);
        $report = $this->report($month, $type);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            // Pemisah titik koma: format standar Excel dengan pengaturan wilayah Indonesia.
            fputcsv($out, array_column($report['columns'], 0), ';');
            foreach ($report['rows'] as $row) {
                fputcsv($out, $this->csvLine($report['columns'], $row), ';');
            }
            fclose($out);
        }, $this->fileName($month, $type).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Rekap sebagai file Excel (.xlsx): kop, kepala tabel, jam dalam format jam:menit, baris total, siap cetak. */
    public function xlsx(Request $request): BinaryFileResponse
    {
        $month = $this->month($request);
        $type = $this->type($request);
        $report = $this->report($month, $type);

        $path = XlsxWriter::make($this->header($month, $type) + [
            'sheet' => 'Rekap '.self::TYPES[$type].' '.$month->format('Y-m'),
            'columns' => array_map(fn ($c) => [$c[0], $c[1], $c[2]], $report['columns']),
            'rows' => $report['rows'],
            'total' => null,
            'note' => $report['note'],
        ]);

        return response()->download($path, $this->fileName($month, $type).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Rekap sebagai PDF A4 mendatar dengan kop dan kolom tanda tangan, siap dicetak atau dikirim. */
    public function pdf(Request $request): Response
    {
        $month = $this->month($request);
        $type = $this->type($request);
        $report = $this->report($month, $type);
        $time = fn ($row) => array_map(fn ($v, $c) => $c[2] === 'time' ? self::hm((int) $v, $c[4] ?? false) : $v,
            $row, $report['columns']);

        $pdf = PdfTable::make($this->header($month, $type) + [
            // Nama shift yang panjang disingkat di PDF (Tengah Malam -> T. Malam) supaya muat di kolom.
            'columns' => array_map(fn ($c) => [str_replace('Tengah ', 'T. ', $c[0]), $c[3], $c[2] === 'text' ? 'L' : 'R', $c[4] ?? false], $report['columns']),
            'rows' => array_map($time, $report['rows']),
            'total' => null,
            'note' => $report['note'],
            // Laporan Shift punya banyak kolom jam: teks jam boleh turun ke baris kedua ("185 jam" / "30 menit").
            'row_height' => $type === 'shift' ? 28 : 19,
        ]);

        return $this->pdfResponse($pdf, $this->fileName($month, $type));
    }

    /** Detail satu pegawai: jam kerja setiap tanggal dalam sebulan. Hanya untuk dilihat (tidak ada tombol ubah). */
    public function detail(Request $request, User $user): View
    {
        $month = $this->month($request);

        return view('admin.recap-detail', ['month' => $month, 'user' => $user] + $this->days($user, $month));
    }

    /** Detail satu pegawai sebagai PDF: absensi setiap tanggal dalam sebulan. */
    public function detailPdf(Request $request, User $user): Response
    {
        $month = $this->month($request);
        $data = $this->days($user, $month);
        $columns = [['Tanggal', 64, 'L'], ['Hari', 56, 'L'], ['Jadwal', 124, 'L'], ['Masuk', 50, 'R'], ['Pulang', 50, 'R'],
            ['Jam kerja', 88, 'R'], ['Keterangan', 296, 'L']];
        $rows = collect($data['days'])->map(fn ($d) => [$d['date']->format('d/m/Y'), $d['date']->translatedFormat('l'), $d['schedule'],
            $d['in'] ?? '-', $d['out'] ?? '-', $d['minutes'] !== null ? self::hm($d['minutes']) : '-', $d['note']])->all();
        $diff = $data['total'] - $data['required'];
        $total = ['Total', '', '', '', '', self::hm($data['total']),
            'Jam wajib '.self::hm($data['required']).' · selisih '.self::hm($diff, true)];

        $pdf = PdfTable::make([
            'org' => 'UPTD Puskesmas Simbang',
            'title' => 'Rincian Absensi '.$user->name,
            'subtitle' => 'NIP '.$user->nip.'  ·  '.$user->position.'  ·  '.(User::WORK_TYPES[$user->work_type] ?? '')
                .'  ·  Periode '.$this->period($month),
            'columns' => $columns, 'rows' => $rows, 'total' => $total,
            'note' => 'Jam kerja dihitung dari check-in sampai check-out; '
                .'data berasal dari absensi pegawai dan tidak bisa diubah dari Admin Web.',
        ] + $this->footer());

        return $this->pdfResponse($pdf, 'rincian-absensi-'.$user->nip.'-'.$month->format('Y-m'));
    }

    /** 401 -> "6 j 41 m"; dengan $signed: "+6 j 41 m" atau "-6 j 41 m". */
    public static function hours(int $minutes, bool $signed = false): string
    {
        $sign = $minutes < 0 ? '-' : ($signed && $minutes > 0 ? '+' : '');
        $minutes = abs($minutes);

        return $sign.intdiv($minutes, 60).' j '.($minutes % 60).' m';
    }

    private function pdfResponse(string $pdf, string $name): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename='.$name.'.pdf',
        ]);
    }

    /** 401 menit -> "6 jam 41 menit"; dengan $signed: "+6 jam 41 menit" atau "-6 jam 41 menit". Dipakai di PDF dan CSV. */
    public static function hm(int $minutes, bool $signed = false): string
    {
        if ($minutes === 0) {
            return '0 menit';
        }
        $sign = $minutes < 0 ? '-' : ($signed ? '+' : '');
        $h = intdiv(abs($minutes), 60);
        $m = abs($minutes) % 60;

        return $sign.trim(($h ? $h.' jam ' : '').($m ? $m.' menit' : ''));
    }

    /**
     * Isi file unduhan untuk satu laporan. Kolom jam berisi menit (Excel mengubahnya ke format jam:menit).
     * columns: [judul, lebar Excel, jenis 'text'|'time', lebar PDF, minus berwarna merah].
     */
    private function report(Carbon $month, string $type): array
    {
        $rows = $this->rows($month, $type)->values();
        $shifts = $type === 'shift' ? Shift::ordered() : collect();
        $isShift = $type === 'shift';

        $columns = array_merge(
            [['No', 5, 'text', 24], ['NIP', 21, 'text', 100], ['Nama', 24, 'text', $isShift ? 100 : 112], ['Jabatan', 27, 'text', $isShift ? 66 : 132]],
            $shifts->map(fn ($s) => [$s->name, 18, 'time', 58])->all(),
            [['Jam wajib', 18, 'time', $isShift ? 62 : 92], ['Jam kerja', 18, 'time', $isShift ? 62 : 92],
                ['Selisih', 18, 'time', $isShift ? 62 : 92, true], ['Terlambat', 16, 'time', $isShift ? 62 : 92]],
        );
        $minutes = fn ($row) => array_merge($shifts->map(fn ($s) => $row->per_shift[$s->name] ?? 0)->all(),
            [$row->required_minutes, $row->work_minutes, $row->work_minutes - $row->required_minutes, $row->late_minutes]);

        $data = $rows->map(fn ($row, $i) => array_merge([$i + 1, (string) $row->nip, $row->name, (string) $row->position], $minutes($row)))->all();

        $note = 'Jam kerja = lama dari check-in sampai check-out; tugas lapangan yang diterima '
            .'dihitung sesuai jam shift. Jam wajib = jam shift terjadwal yang sudah lewat, tanpa hari libur dan izin yang diterima. '
            .'Selisih minus berarti jam kerja kurang dari jam wajib.'.($isShift ? ' Kolom nama shift = jam kerja pada shift tersebut.'
                : ' Non-shift: jam kerja dan jam wajib dihitung paling banyak 7 jam per hari (Jumat 5 jam), 40 jam per minggu.');

        return ['columns' => $columns, 'rows' => $data, 'note' => $note];
    }

    /** Baris CSV: jam ditulis jam:menit, NIP diberi ="..." supaya Excel tidak mengubahnya menjadi 1,98501E+17. */
    private function csvLine(array $columns, array $row): array
    {
        return array_map(fn ($v, $c) => match (true) {
            $c[0] === 'NIP' && $v !== '' => '="'.$v.'"',
            $c[2] === 'time' => self::hm((int) $v, $c[4] ?? false),
            default => $v,
        }, $row, $columns);
    }

    private function fileName(Carbon $month, string $type): string
    {
        return 'rekap-absensi-'.str_replace('_', '-', $type).'-'.$month->format('Y-m');
    }

    /** Kop export: instansi, judul, periode, dan keterangan cetak di kaki halaman. */
    private function header(Carbon $month, string $type): array
    {
        return [
            'org' => 'UPTD Puskesmas Simbang',
            'title' => 'Rekap Absensi Pegawai '.self::TYPES[$type],
            'subtitle' => 'Periode '.$this->period($month).'  ·  Jam kerja dari check-in sampai check-out',
        ] + $this->footer();
    }

    /** "1–30 November 2026"; bulan berjalan sampai hari ini. */
    private function period(Carbon $month): string
    {
        $end = $month->isSameMonth(now()) ? now() : $month->copy()->endOfMonth();

        return '1–'.$end->day.' '.$month->translatedFormat('F Y');
    }

    private function footer(): array
    {
        $now = now();

        return [
            'printed' => 'Dicetak '.$now->translatedFormat('j F Y').' pukul '.$now->format('H.i').' WITA dari SIMPRES',
            'place' => 'Simbang, '.$now->translatedFormat('j F Y'),
        ];
    }

    private function month(Request $request): Carbon
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return Carbon::createFromFormat('Y-m-d', ($request->month ?? now()->format('Y-m')).'-01')->startOfDay();
    }

    private function type(Request $request): string
    {
        $request->validate(['jenis' => ['nullable', 'in:non_shift,shift']]);

        return $request->input('jenis', 'non_shift');
    }

    /**
     * Satu baris per pegawai. Jumlah hari (hadir, terlambat, izin, tidak masuk kerja) tetap dihitung untuk keterangan,
     * tetapi angka utama laporan adalah menit kerja:
     * - work_minutes     : check-in sampai check-out, ditambah jam shift untuk tugas lapangan yang diterima
     * - required_minutes : jam shift terjadwal yang sudah lewat (bukan libur, bukan izin, sejak akun dibuat)
     * - per_shift        : menit kerja per nama shift (dari jadwal roster yang tercatat di absensi)
     */
    private function rows(Carbon $month, string $type = 'non_shift'): Collection
    {
        $start = $month->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $rows = DB::table('users as u')
            ->leftJoin('attendances as a', fn ($join) => $join->on('a.user_id', '=', 'u.id')->whereBetween('a.date', [$start, $end]))
            ->where('u.role', 'pegawai')
            ->where('u.work_type', $type)
            ->groupBy('u.id', 'u.nip', 'u.name', 'u.position')
            ->orderBy('u.name')
            ->selectRaw("u.id, u.nip, u.name, u.position,
                COALESCE(SUM(a.status = 'hadir'), 0) AS hadir,
                COALESCE(SUM(a.status = 'terlambat'), 0) AS terlambat,
                COALESCE(SUM(a.status = 'izin'), 0) AS izin,
                COALESCE(SUM(a.status = 'alpa'), 0) AS alpa,
                COALESCE(SUM(a.late_minutes), 0) AS late_minutes,
                COALESCE(SUM(a.check_in_at IS NOT NULL AND a.check_out_at IS NULL AND a.date < ?), 0) AS no_checkout", [now()->toDateString()])
            ->get();

        $totals = $this->scheduleTotals($rows->pluck('id'), $start, min($end, now()->subDay()->toDateString()));

        // Jam kerja dihitung per hari supaya batas harian Non-shift (7 jam, Jumat 5 jam) bisa diterapkan.
        $worked = DB::table('attendances')->whereIn('user_id', $rows->pluck('id'))->whereBetween('date', [$start, $end])
            ->whereNotNull('check_in_at')->whereNotNull('check_out_at')
            ->selectRaw('user_id, date, TIMESTAMPDIFF(MINUTE, check_in_at, check_out_at) AS minutes')
            ->get()->groupBy('user_id')
            ->map(fn ($items) => $items->sum(fn ($a) => User::countedMinutes($type, Carbon::parse($a->date), (int) $a->minutes)));

        $perShift = DB::table('attendances as a')
            ->join('schedules as s', 's.id', '=', 'a.schedule_id')
            ->join('shifts as sh', 'sh.id', '=', 's.shift_id')
            ->whereIn('a.user_id', $rows->pluck('id'))
            ->whereBetween('a.date', [$start, $end])
            ->whereNotNull('a.check_in_at')
            ->whereNotNull('a.check_out_at')
            ->groupBy('a.user_id', 'sh.name')
            ->selectRaw('a.user_id, sh.name, SUM(TIMESTAMPDIFF(MINUTE, a.check_in_at, a.check_out_at)) AS minutes')
            ->get()
            ->groupBy('user_id');

        return $rows->map(function ($row) use ($totals, $perShift, $worked) {
            foreach (['hadir', 'terlambat', 'izin', 'alpa', 'late_minutes', 'no_checkout'] as $column) {
                $row->$column = (int) $row->$column;
            }
            $row->work_minutes = (int) ($worked[$row->id] ?? 0);
            $t = $totals[$row->id] ?? ['missing' => 0, 'required' => 0, 'field_days' => 0, 'field_minutes' => 0];
            $row->lapangan = $t['field_days'];
            $row->hadir += $t['field_days'];
            $row->work_minutes += $t['field_minutes'];
            $row->alpa += $t['missing'];
            $row->masuk = $row->hadir + $row->terlambat;
            $row->required_minutes = $t['required'];
            $row->per_shift = collect($perShift[$row->id] ?? [])->mapWithKeys(fn ($item) => [$item->name => (int) $item->minutes])->all();

            return $row;
        });
    }

    /**
     * Dari jadwal (roster atau jadwal tetap) sampai kemarin, per pegawai:
     * - missing       : hari kerja tanpa absensi dan tanpa tugas lapangan diterima (tidak masuk kerja)
     * - required      : menit jam kerja wajib (jumlah jam shift), tanpa hari libur dan izin yang diterima
     * - field_days    : hari tugas lapangan diterima yang tidak punya data absensi
     * - field_minutes : jam shift hari-hari tugas lapangan tersebut (dihitung sebagai jam kerja)
     * Hari sebelum akun pegawai dibuat tidak dihitung.
     *
     * @return array<int, array{missing: int, required: int, field_days: int, field_minutes: int}>
     */
    private function scheduleTotals(Collection $userIds, string $start, string $lastPastDay): array
    {
        if ($start > $lastPastDay) {
            return [];
        }

        $attendances = DB::table('attendances')->whereIn('user_id', $userIds)->whereBetween('date', [$start, $lastPastDay])
            ->get(['user_id', 'date', 'status'])->groupBy('user_id')
            ->map(fn ($items) => $items->mapWithKeys(fn ($item) => [substr($item->date, 0, 10) => $item->status]));
        $duties = DB::table('field_duties')->where('status', 'diterima')->whereIn('user_id', $userIds)
            ->whereBetween('date', [$start, $lastPastDay])->get(['user_id', 'date'])->groupBy('user_id')
            ->map(fn ($items) => $items->mapWithKeys(fn ($item) => [substr($item->date, 0, 10) => true]));

        $totals = [];
        foreach (User::with('defaultShift')->whereIn('id', $userIds)->get() as $user) {
            $joined = $user->created_at?->toDateString();
            $t = ['missing' => 0, 'required' => 0, 'field_days' => 0, 'field_minutes' => 0];
            foreach ($user->schedulesBetween(Carbon::parse($start), Carbon::parse($lastPastDay)) as $date => $schedule) {
                $status = $attendances[$user->id][$date] ?? null;
                if ($schedule->is_day_off || $status === 'izin') {
                    continue;
                }
                $minutes = User::countedMinutes($user->work_type, Carbon::parse($date), $schedule->shift?->minutes() ?? 0);
                // Tugas lapangan yang diterima selalu dihitung bekerja, walaupun sebelum tanggal akun dibuat.
                if ($status === null && isset($duties[$user->id][$date])) {
                    $t['field_days']++;
                    $t['field_minutes'] += $minutes;
                }
                if ($joined && $date < $joined) {
                    continue;
                }
                $t['required'] += $minutes;
                if ($status === null && ! isset($duties[$user->id][$date])) {
                    $t['missing']++;
                }
            }
            $totals[$user->id] = $t;
        }

        return $totals;
    }

    /**
     * Detail harian satu pegawai untuk halaman Detail jam kerja.
     *
     * @return array{days: array<int, array>, total: int, required: int, late: int, counts: array<string, int>}
     */
    private function days(User $user, Carbon $month): array
    {
        $start = $month->copy();
        $end = $month->copy()->endOfMonth();
        $today = now()->toDateString();
        $joined = $user->created_at?->toDateString();

        $attendances = $user->attendances()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()
            ->keyBy(fn ($a) => $a->date->toDateString());
        $duties = $user->fieldDuties()->where('status', 'diterima')->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($f) => Carbon::parse($f->date)->toDateString());
        $schedules = $user->schedulesBetween($start, $end);

        $days = [];
        $sum = ['total' => 0, 'required' => 0, 'late' => 0];
        $counts = ['masuk' => 0, 'terlambat' => 0, 'izin' => 0, 'lapangan' => 0, 'tidak_masuk' => 0];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            $a = $attendances[$date] ?? null;
            $s = $schedules[$date] ?? null;
            $shift = $s && ! $s->is_day_off ? $s->shift : null;
            $past = $date < $today && (! $joined || $date >= $joined);
            $minutes = null;
            $note = '';

            if ($a && $a->status === 'izin') {
                $note = 'Izin (diterima admin)';
                $counts['izin']++;
            } elseif ($a && $a->check_in_at) {
                $counts['masuk']++;
                $actual = $a->check_out_at ? (int) floor($a->check_in_at->diffInMinutes($a->check_out_at)) : null;
                $minutes = $actual === null ? null : User::countedMinutes($user->work_type, $d, $actual);
                $note = $a->status === 'terlambat' ? 'Terlambat '.$a->late_minutes.' menit' : 'Tepat waktu';
                if ($actual !== null && $minutes < $actual) {
                    $note .= ', dihitung maks. '.self::hm($minutes);
                }
                if ($a->status === 'terlambat') {
                    $counts['terlambat']++;
                }
                if (! $a->check_out_at) {
                    $note .= $date < $today ? ', belum check-out' : ', sedang bekerja';
                }
            } elseif (isset($duties[$date])) {
                $minutes = $shift ? User::countedMinutes($user->work_type, $d, $shift->minutes()) : null;
                $note = 'Tugas lapangan: '.$duties[$date]->location_name;
                $counts['lapangan']++;
            } elseif ($shift && $past) {
                $note = 'Tidak masuk kerja';
                $counts['tidak_masuk']++;
            } elseif ($s && $s->is_day_off) {
                $note = 'Libur';
            }

            if ($shift && $past && ! ($a && $a->status === 'izin')) {
                $sum['required'] += User::countedMinutes($user->work_type, $d, $shift->minutes());
            }
            $sum['total'] += $minutes ?? 0;
            $sum['late'] += $a?->late_minutes ?? 0;

            $days[] = [
                'date' => $d->copy(),
                'schedule' => $shift ? $shift->name.' '.substr($shift->start_time, 0, 5).'-'.substr($shift->end_time, 0, 5) : ($s ? 'Libur' : '-'),
                'in' => $a?->check_in_at?->format('H:i'),
                'out' => $a?->check_out_at?->format('H:i'),
                // Selfie bukti kehadiran: hanya penanda, foto dimuat saat admin menekan tombolnya.
                'attendance_id' => $a?->id,
                'photo_in' => (bool) $a?->check_in_photo_path,
                'photo_out' => (bool) $a?->check_out_photo_path,
                'minutes' => $minutes,
                'note' => $note,
                'tone' => match (true) {
                    str_starts_with($note, 'Tidak masuk') => 'red',
                    str_starts_with($note, 'Terlambat') || str_contains($note, 'belum check-out') => 'amber',
                    str_starts_with($note, 'Izin') || str_starts_with($note, 'Tugas') => 'blue',
                    $note === 'Tepat waktu' => 'green',
                    default => '',
                },
            ];
        }

        return ['days' => $days, 'counts' => $counts] + $sum;
    }
}
