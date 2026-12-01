<?php

namespace App\Services;

use App\Models\Attendance;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Foto wajah (selfie) saat absen, sebagai bukti kehadiran. Tidak ada pengenalan wajah otomatis.
 *
 * Keamanan (lihat docs/KEAMANAN_FOTO_ABSEN.md):
 * - Disimpan di storage private (disk local, serve=false), tidak pernah punya URL publik.
 * - Nama file acak, tanpa nama atau NIP pegawai.
 * - Gambar dibuat ulang (re-encode) supaya metadata EXIF, termasuk lokasi GPS di foto, ikut terhapus,
 *   dan ukurannya dikecilkan maksimal 720 piksel.
 * - Dihapus otomatis setelah KEEP_DAYS hari. Jam dan lokasi absen tetap tersimpan.
 */
class AttendancePhoto
{
    public const KEEP_DAYS = 90;

    private const MAX_SIDE = 720;

    private const DIR = 'absen-foto';

    /** Simpan foto dan kembalikan path-nya, atau null jika gambar tidak bisa dibaca. */
    public static function store(UploadedFile $file): ?string
    {
        try {
            $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if (! $image) {
                return null;
            }
            $w = imagesx($image);
            $h = imagesy($image);
            $scale = min(1, self::MAX_SIDE / max($w, $h));
            if ($scale < 1) {
                $resized = imagescale($image, (int) round($w * $scale), (int) round($h * $scale));
                imagedestroy($image);
                $image = $resized;
            }
            ob_start();
            imagejpeg($image, null, 80);
            $jpeg = ob_get_clean();
            imagedestroy($image);

            $path = self::DIR.'/'.now()->format('Y-m').'/'.Str::uuid().'.jpg';
            Storage::put($path, $jpeg);

            return $path;
        } catch (Throwable $e) {
            Log::warning('Foto absen gagal disimpan: '.$e->getMessage());

            return null;
        }
    }

    /** Hapus foto yang lebih lama dari KEEP_DAYS hari. Mengembalikan jumlah file yang dihapus. */
    public static function prune(): int
    {
        $count = 0;
        Attendance::where('date', '<', now()->subDays(self::KEEP_DAYS)->toDateString())
            ->where(fn ($q) => $q->whereNotNull('check_in_photo_path')->orWhereNotNull('check_out_photo_path'))
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $a) {
                    foreach (['check_in_photo_path', 'check_out_photo_path'] as $col) {
                        if ($a->{$col}) {
                            Storage::delete($a->{$col});
                            $count++;
                        }
                    }
                    $a->forceFill(['check_in_photo_path' => null, 'check_out_photo_path' => null])->saveQuietly();
                }
            });

        return $count;
    }

    /**
     * Shared hosting tidak selalu punya cron, jadi pembersihan dijalankan paling banyak sekali sehari
     * saat ada pegawai yang absen.
     */
    public static function pruneDaily(): void
    {
        if (Cache::add('absen-foto-prune', true, now()->addDay())) {
            $deleted = self::prune();
            if ($deleted > 0) {
                Log::channel('audit')->info("Hapus otomatis {$deleted} foto absen lebih dari ".self::KEEP_DAYS.' hari.');
            }
        }
    }
}
