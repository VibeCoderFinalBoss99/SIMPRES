<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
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
 * Rekap jam kerja per bulan, dibagi dua laporan: pegawai Non-shift dan pegawai Shift.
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
            'month' => $month, 'type' => $type, 'rows' => $this->rows($month, $type), 'shifts' => Shift::ordered(),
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
            fputcsv($out, $report['headers'], ';');

            foreach ($report['rows'] as $line) {
                // NIP diberi tanda = "..." supaya Excel tidak mengubahnya menjadi angka 1,98501E+17.
                $line[1] = '="'.$line[1].'"';
                // Jam desimal memakai koma (pengaturan wilayah Indonesia).
                $line = array_map(fn ($v) => is_float($v) ? str_replace('.', ',', (string) $v) : $v, $line);
                fputcsv($out, $line, ';');
            }

            fclose($out);
        }, $this->fileName($month, $type).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Rekap sebagai file Excel (.xlsx) dengan judul, kepala tabel berwarna, dan baris total. */
    public function xlsx(Request $request): BinaryFileResponse
    {
        $month = $this->month($request);
        $type = $this->type($request);
        $report = $this->report($month, $type);

        $path = XlsxWriter::make(
            'Rekap '.self::TYPES[$type].' '.$month->format('Y-m'),
            $this->titles($month, $type),
            $report['headers'],
            $report['rows'],
            [$report['total']],
            $report['xlsx_widths'],
        );

        return response()->download($path, $this->fileName($month, $type).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Rekap sebagai PDF A4 mendatar, siap dicetak atau dikirim. */
    public function pdf(Request $request): Response
    {
        $month = $this->month($request);
        $type = $this->type($request);
        $report = $this->report($month, $type);

        $pdf = PdfTable::make($this->titles($month, $type), $report['pdf_columns'], $report['pdf_rows'], $report['pdf_total'], $report['note']);

        return $this->pdfResponse($pdf, $this->fileName($month, $type));
    }

    /** Detail satu pegawai: jam kerja setiap tanggal dalam sebulan. Hanya untuk dilihat (tidak ada tombol ubah). */
    public function detail(Request $request, User $user): View
    {
        $month = $this->month($request);

        return view('admin.recap-detail', ['month' => $month, 'user' => $user] + $this->days($user, $month));
    }

    /** Detail satu pegawai sebagai PDF. */
    public function detailPdf(Request $request, User $user): Response
    {
        $month = $this->month($request);
        $data = $this->days($user, $month);
        $columns = [['Tanggal', 70, 'L'], ['Hari', 60, 'L'], ['Jadwal', 150, 'L'], ['Masuk', 56, 'R'], ['Pulang', 56, 'R'],
            ['Jam kerja', 90, 'R'], ['Keterangan', 288, 'L']];
        $rows = collect($data['days'])->map(fn ($d) => [$d['date']->format('d/m/Y'), $d['date']->translatedFormat('l'), $d['schedule'],
            $d['in'] ?? '-', $d['out'] ?? '-', $d['minutes'] !== null ? self::hours($d['minutes']) : '-', $d['note']])->all();
        $total = ['', '', 'Total jam kerja', '', '', self::hours($data['total']), 'Jam kerja wajib '.self::hours($data['required'])
            .', selisih '.self::hours($data['total'] - $data['required'], true)];
        $titles = ['Detail Jam Kerja - '.$user->name.' ('.$month->translatedFormat('F Y').')',
            'NIP '.$user->nip.' · '.$user->position.' · '.(User::WORK_TYPES[$user->work_type] ?? ''),
            'Dibuat '.now()->translatedFormat('d F Y H:i').' dari Admin Web SIMPRES'];
        $pdf = PdfTable::make($titles, $columns, $rows, $total,
            'Jam kerja dihitung dari check-in sampai check-out. Data diambil dari absensi pegawai dan tidak bisa diubah dari halaman ini.');

        return $this->pdfResponse($pdf, 'jam-kerja-'.$user->nip.'-'.$month->format('Y-m'));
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

    /**
     * Isi file unduhan untuk satu laporan. Semua kolom dalam jam (bukan hari).
     * CSV/Excel: jam desimal (bisa dihitung). PDF: "192 j 16 m" (mudah dibaca).
     */
    private function report(Carbon $month, string $type): array
    {
        $rows = $this->rows($month, $type)->values();
        $dec = fn (int $minutes) => round($minutes / 60, 2);
        $base = fn ($row, $i) => [$i + 1, (string) $row->nip, $row->name, (string) $row->position];
        $shifts = $type === 'shift' ? Shift::ordered() : collect();

        $headers = array_merge(['No', 'NIP', 'Nama', 'Jabatan'], $shifts->map(fn ($s) => 'Jam '.$s->name)->all(),
            ['Jam kerja wajib', 'Total jam kerja', 'Selisih jam', 'Total terlambat (jam)']);
        $minutes = fn ($row) => array_merge($shifts->map(fn ($s) => $row->per_shift[$s->name] ?? 0)->all(),
            [$row->required_minutes, $row->work_minutes, $row->work_minutes - $row->required_minutes, $row->late_minutes]);
        $totalMinutes = array_merge($shifts->map(fn ($s) => $rows->sum(fn ($r) => $r->per_shift[$s->name] ?? 0))->all(),
            [$rows->sum('required_minutes'), $rows->sum('work_minutes'), $rows->sum('work_minutes') - $rows->sum('required_minutes'), $rows->sum('late_minutes')]);

        $data = $rows->map(fn ($row, $i) => array_merge($base($row, $i), array_map($dec, $minutes($row))))->all();
        $total = array_merge(['', '', 'Total', ''], array_map($dec, $totalMinutes));
        $pdfRows = $rows->map(fn ($row, $i) => array_merge($base($row, $i), $this->readable($minutes($row))))->all();
        $pdfTotal = array_merge(['', '', 'Total', ''], $this->readable($totalMinutes));

        // Nama shift yang panjang disingkat di PDF (Tengah Malam -> T. Malam) supaya muat di kolom.
        $isShift = $type === 'shift';
        $pdfColumns = array_merge([['No', 24, 'R'], ['NIP', 104, 'L'], ['Nama', $isShift ? 112 : 150, 'L'], ['Jabatan', $isShift ? 70 : 130, 'L']],
            $shifts->map(fn ($s) => [str_replace('Tengah ', 'T. ', $s->name), 58, 'R'])->all(),
            [['Jam wajib', 62, 'R'], ['Jam kerja', 66, 'R'], ['Selisih', 62, 'R'], ['Terlambat', 58, 'R']]);
        $widths = array_merge([5, 22, 26, 20], array_fill(0, $shifts->count(), 14), [16, 16, 14, 20]);
        $note = 'Semua angka dalam jam. Jam kerja = lama dari check-in sampai check-out (tugas lapangan yang diterima dihitung sesuai jam shift). '
            .'Jam wajib = jumlah jam shift terjadwal yang sudah lewat, tanpa hari libur dan izin yang diterima. Selisih = jam kerja - jam wajib (minus berarti kurang).'
            .($isShift ? ' Kolom Pagi, Siang, dan seterusnya = jam kerja pada shift itu.' : '');

        return ['headers' => $headers, 'rows' => $data, 'total' => $total, 'pdf_columns' => $pdfColumns,
            'pdf_rows' => $pdfRows, 'pdf_total' => $pdfTotal, 'xlsx_widths' => $widths, 'note' => $note];
    }

    /** Menit menjadi teks jam untuk PDF; kolom Selisih (kedua dari belakang) diberi tanda + atau -. */
    private function readable(array $minutes): array
    {
        $last = count($minutes) - 1;

        return array_map(fn ($m, $i) => self::hours((int) $m, $i === $last - 1), $minutes, array_keys($minutes));
    }

    private function fileName(Carbon $month, string $type): string
    {
        return 'rekap-jam-kerja-'.str_replace('_', '-', $type).'-'.$month->format('Y-m');
    }

    private function titles(Carbon $month, string $type): array
    {
        return [
            'Rekap Jam Kerja Pegawai '.self::TYPES[$type].' - '.$month->translatedFormat('F Y'),
            'UPTD Puskesmas Simbang',
            'Dibuat '.now()->translatedFormat('d F Y H:i').' dari Admin Web SIMPRES',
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
                COALESCE(SUM(CASE WHEN a.check_in_at IS NOT NULL AND a.check_out_at IS NOT NULL
                    THEN TIMESTAMPDIFF(MINUTE, a.check_in_at, a.check_out_at) ELSE 0 END), 0) AS work_minutes,
                COALESCE(SUM(a.check_in_at IS NOT NULL AND a.check_out_at IS NULL AND a.date < ?), 0) AS no_checkout", [now()->toDateString()])
            ->get();

        $totals = $this->scheduleTotals($rows->pluck('id'), $start, min($end, now()->subDay()->toDateString()));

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

        return $rows->map(function ($row) use ($totals, $perShift) {
            foreach (['hadir', 'terlambat', 'izin', 'alpa', 'late_minutes', 'work_minutes', 'no_checkout'] as $column) {
                $row->$column = (int) $row->$column;
            }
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
                $minutes = $schedule->shift?->minutes() ?? 0;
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
                if ($a->check_out_at) {
                    $minutes = (int) floor($a->check_in_at->diffInMinutes($a->check_out_at));
                }
                $note = $a->status === 'terlambat' ? 'Terlambat '.$a->late_minutes.' menit' : 'Tepat waktu';
                if ($a->status === 'terlambat') {
                    $counts['terlambat']++;
                }
                if (! $a->check_out_at) {
                    $note .= $date < $today ? ', belum check-out' : ', sedang bekerja';
                }
            } elseif (isset($duties[$date])) {
                $minutes = $shift?->minutes();
                $note = 'Tugas lapangan: '.$duties[$date]->location_name;
                $counts['lapangan']++;
            } elseif ($shift && $past) {
                $note = 'Tidak masuk kerja';
                $counts['tidak_masuk']++;
            } elseif ($s && $s->is_day_off) {
                $note = 'Libur';
            }

            if ($shift && $past && ! ($a && $a->status === 'izin')) {
                $sum['required'] += $shift->minutes();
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
