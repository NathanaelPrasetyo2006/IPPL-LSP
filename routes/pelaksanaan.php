<?php

use App\Http\Controllers\Pelaksanaan\PelaksanaanAsesmenController;
use App\Http\Controllers\Pelaksanaan\PresensiController;
use Illuminate\Support\Facades\Route;

// Hari pelaksanaan di TUK: petugas TUK memindai QR E-ID Card untuk presensi semua kelompok di TUK-nya.
// Admin LSP memantau secara langsung dan mengoreksi catatan setelah harinya lewat; asesor hanya melihat
// kehadiran kelompoknya. Hak akses per jadwal dan per peserta diperiksa di controller (AksesPelaksanaan).
Route::middleware(['auth', 'role:admin,asesor,petugas_tuk'])
    ->prefix('pelaksanaan')
    ->name('pelaksanaan.')
    ->group(function () {
        Route::get('/', [PelaksanaanAsesmenController::class, 'index'])->name('index');
        Route::get('{jadwal}', [PelaksanaanAsesmenController::class, 'show'])->name('show');

        // Dipanggil sekali per pindaian; batasnya cukup longgar untuk antrean peserta di pintu masuk.
        Route::post('{jadwal}/periksa', [PresensiController::class, 'periksa'])
            ->middleware(['role:petugas_tuk', 'throttle:120,1'])
            ->name('periksa');

        Route::middleware('role:admin,petugas_tuk')->group(function () {
            Route::post('{jadwal}/presensi/{permohonan}', [PresensiController::class, 'store'])->name('presensi.store');
            Route::delete('{jadwal}/presensi/{permohonan}', [PresensiController::class, 'destroy'])->name('presensi.destroy');
        });

        Route::put('{jadwal}/kelompok/{penugasan}', [PelaksanaanAsesmenController::class, 'ruangKelompok'])
            ->middleware('role:admin')
            ->name('kelompok.update');
    });
