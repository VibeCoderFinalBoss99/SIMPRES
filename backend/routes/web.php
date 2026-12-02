<?php

use App\Http\Controllers\Admin\AttendancePhotoController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ChangeRequestController;
use App\Http\Controllers\Admin\ConfigController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\RecapController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\SubmissionController;
use App\Http\Controllers\PasswordResetController;
use Illuminate\Support\Facades\Route;

// Alamat utama langsung ke Admin Web (tamu otomatis diarahkan ke halaman login).
Route::redirect('/', '/admin');

// Halaman dari tautan email lupa sandi (dipakai pegawai dan admin).
Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');

// Admin Web: login session, hanya role admin.
Route::prefix('admin')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login']);
    });

    // no_store: setelah logout, tombol Back browser tidak menampilkan halaman admin dari cache.
    Route::middleware(['auth', 'admin', 'cache.headers:no_store;no_cache;must_revalidate;private'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('admin.logout');

        Route::get('/', DashboardController::class)->name('admin.dashboard');
        Route::post('/permintaan/{notification}/selesai', [ChangeRequestController::class, 'done'])->name('admin.permintaan.done');

        Route::resource('pegawai', EmployeeController::class)
            ->except(['show', 'destroy'])
            ->parameters(['pegawai' => 'user'])
            ->names('admin.pegawai');
        Route::patch('/pegawai/{user}/status', [EmployeeController::class, 'toggleActive'])->name('admin.pegawai.toggle');

        Route::get('/lokasi', [LocationController::class, 'edit'])->name('admin.lokasi.edit');
        Route::put('/lokasi', [LocationController::class, 'update'])->name('admin.lokasi.update');
        Route::post('/lokasi', [LocationController::class, 'store'])->name('admin.lokasi.store');

        Route::resource('shift', ShiftController::class)->except(['show'])->names('admin.shift');

        Route::get('/jadwal', [ScheduleController::class, 'index'])->name('admin.jadwal.index');
        Route::post('/jadwal', [ScheduleController::class, 'store'])->name('admin.jadwal.store');
        Route::put('/jadwal/bulan', [ScheduleController::class, 'updateMonth'])->name('admin.jadwal.month');
        Route::post('/jadwal/isi', [ScheduleController::class, 'fill'])->name('admin.jadwal.fill');

        Route::get('/pengajuan', [SubmissionController::class, 'index'])->name('admin.pengajuan.index');
        // {type}: izin, koreksi, atau tugas (dicek di SubmissionController).
        Route::get('/pengajuan/{type}/{id}', [SubmissionController::class, 'show'])->whereNumber('id')->name('admin.pengajuan.show');
        Route::get('/absensi/{attendance}/foto/{kind}', [AttendancePhotoController::class, 'show'])
            ->whereIn('kind', ['masuk', 'pulang'])->name('admin.absensi.foto');
        Route::get('/pengajuan/{type}/{id}/file',[SubmissionController::class, 'file'])->whereNumber('id')->name('admin.pengajuan.file');
        Route::post('/pengajuan/{type}/{id}/keputusan', [SubmissionController::class, 'review'])->whereNumber('id')->name('admin.pengajuan.review');

        Route::get('/rekap', [RecapController::class, 'index'])->name('admin.rekap.index');
        Route::get('/rekap/csv', [RecapController::class, 'csv'])->name('admin.rekap.csv');
        Route::get('/rekap/xlsx', [RecapController::class, 'xlsx'])->name('admin.rekap.xlsx');
        Route::get('/rekap/pdf', [RecapController::class, 'pdf'])->name('admin.rekap.pdf');
        // Detail jam kerja per pegawai: hanya untuk dilihat dan diunduh, tidak bisa diubah.
        Route::get('/rekap/pegawai/{user}', [RecapController::class, 'detail'])->name('admin.rekap.detail');
        Route::get('/rekap/pegawai/{user}/pdf', [RecapController::class, 'detailPdf'])->name('admin.rekap.detail.pdf');
        Route::get('/audit', [AuditController::class, 'index'])->name('admin.audit.index');
        Route::get('/audit/csv', [AuditController::class, 'csv'])->name('admin.audit.csv');
        Route::get('/konfigurasi', [ConfigController::class, 'edit'])->name('admin.konfigurasi.edit');
        Route::put('/konfigurasi', [ConfigController::class, 'update'])->name('admin.konfigurasi.update');
        Route::post('/konfigurasi/libur-nasional', [ConfigController::class, 'importHolidays'])->name('admin.konfigurasi.libur');
    });
});
