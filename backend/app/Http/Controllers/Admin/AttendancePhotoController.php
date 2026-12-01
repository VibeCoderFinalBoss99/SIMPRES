<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Selfie absen untuk admin. Hanya bisa dibuka admin yang login (grup route admin), tidak disimpan di cache
 * browser, dan setiap kali dibuka dicatat di storage/logs/audit-*.log.
 */
class AttendancePhotoController extends Controller
{
    public function show(Request $request, Attendance $attendance, string $kind): StreamedResponse
    {
        $column = ['masuk' => 'check_in_photo_path', 'pulang' => 'check_out_photo_path'][$kind] ?? abort(404);
        $path = $attendance->{$column};
        abort_unless($path && Storage::exists($path), 404, 'Foto tidak ada atau sudah dihapus otomatis.');

        Log::channel('audit')->info('Admin melihat foto absen', [
            'admin_id' => $request->user()->id,
            'admin' => $request->user()->name,
            'pegawai_id' => $attendance->user_id,
            'tanggal' => $attendance->date->toDateString(),
            'jenis' => $kind,
            'ip' => $request->ip(),
        ]);

        return Storage::response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
