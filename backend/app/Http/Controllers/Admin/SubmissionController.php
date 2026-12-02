<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewSubmissionRequest;
use App\Models\AttendanceCorrection;
use App\Models\FieldDuty;
use App\Models\LeaveRequest;
use App\Services\SubmissionReviewer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Daftar dan persetujuan izin, koreksi absensi, dan tugas lapangan. */
class SubmissionController extends Controller
{
    /** jenis di URL => [model, judul, kolom file] */
    public const TYPES = [
        'izin' => [LeaveRequest::class, 'Izin dan cuti', 'attachment_path'],
        'koreksi' => [AttendanceCorrection::class, 'Koreksi absensi', 'attachment_path'],
        'tugas' => [FieldDuty::class, 'Tugas lapangan', 'photo_path'],
    ];

    public function index(Request $request): View
    {
        $request->session()->put('pengajuan_dilihat_at', now()->toDateTimeString()); // titik merah lonceng hilang setelah dilihat
        $type = $this->listType($request->query('jenis'));
        $status = in_array($request->query('status'), ['menunggu', 'diterima', 'ditolak', 'semua'], true)
            ? $request->query('status')
            : 'menunggu';

        return view('admin.submissions.index', [
            'type' => $type,
            'status' => $status,
            'items' => $this->items($request, $type, $status),
            'waitingCounts' => $this->waitingCounts(),
        ]);
    }

    public function show(Request $request, string $type, int $id): View
    {
        $request->session()->put('pengajuan_dilihat_at', now()->toDateTimeString());
        $item = $this->find($type, $id);
        $item->load('user', 'reviewer');

        // Daftar di sebelah kiri: jenis yang sama, status sesuai filter (default semua supaya item terpilih ikut tampil).
        $status = in_array($request->query('status'), ['menunggu', 'diterima', 'ditolak', 'semua'], true)
            ? $request->query('status')
            : 'semua';
        // Dibuka dari tab Semua: daftar kiri tetap berisi semua jenis.
        $listType = $request->query('jenis') === 'semua' ? 'semua' : $type;

        return view('admin.submissions.show', [
            'type' => $listType,
            'status' => $status,
            'items' => $this->items($request, $listType, $status),
            'waitingCounts' => $this->waitingCounts(),
            'selected' => $item,
        ]);
    }

    /** Lampiran atau foto dari storage private, hanya untuk admin yang login. */
    public function file(string $type, int $id): StreamedResponse
    {
        $path = $this->find($type, $id)->{self::TYPES[$type][2]};

        abort_unless($path && Storage::exists($path), 404, 'File tidak ditemukan.');

        return Storage::response($path);
    }

    public function review(ReviewSubmissionRequest $request, SubmissionReviewer $reviewer, string $type, int $id): RedirectResponse
    {
        $item = $this->find($type, $id);

        $reviewer->review($item, $request->user(), $request->status, $request->admin_note);

        return redirect()
            ->route('admin.pengajuan.show', [$type, $id])
            ->with('success', self::TYPES[$type][1].' '.($request->status === 'diterima' ? 'diterima.' : 'ditolak.'));
    }

    /** Jenis pengajuan dari model (izin, koreksi, tugas). */
    public static function typeOf(Model $item): string
    {
        return collect(self::TYPES)->search(fn ($config) => $item instanceof $config[0]);
    }

    /** Tab daftar: semua (default) atau salah satu jenis. */
    private function listType(?string $type): string
    {
        return array_key_exists((string) $type, self::TYPES) ? $type : 'semua';
    }

    /** Daftar pengajuan. Tab Semua menggabungkan ketiga jenis, diurutkan dari yang terbaru. */
    private function items(Request $request, string $type, string $status): LengthAwarePaginator
    {
        $query = fn (string $model) => $model::with('user')
            ->when($status !== 'semua', fn ($query) => $query->where('status', $status))
            ->latest();

        if ($type !== 'semua') {
            return $query(self::TYPES[$type][0])->paginate(15)->withQueryString();
        }

        $all = collect(self::TYPES)->flatMap(fn ($config) => $query($config[0])->get())
            ->sortByDesc(fn ($item) => $item->created_at->timestamp)->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator($all->forPage($page, 15)->values(), $all->count(), 15, $page, [
            'path' => $request->url(),
        ]))->withQueryString();
    }

    /** Jumlah yang menunggu per jenis, plus total untuk tab Semua. */
    private function waitingCounts(): array
    {
        $counts = collect(self::TYPES)->map(fn ($config) => $config[0]::where('status', 'menunggu')->count())->all();

        return ['semua' => array_sum($counts)] + $counts;
    }

    private function find(string $type, int $id): Model
    {
        abort_unless(array_key_exists($type, self::TYPES), 404);

        return self::TYPES[$type][0]::findOrFail($id);
    }
}
