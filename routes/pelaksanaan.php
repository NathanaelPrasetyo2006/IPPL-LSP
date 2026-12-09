<?php

use App\Http\Controllers\Pelaksanaan\PelaksanaanAsesmenController;
use App\Http\Controllers\Pelaksanaan\PresensiController;
use Illuminate\Support\Facades\Route;

// Hari pelaksanaan di TUK: admin (semua kelompok) dan asesor (kelompoknya sendiri) memindai QR E-ID Card
// untuk presensi. Hak akses per jadwal dan per peserta diperiksa di controller (AksesPelaksanaan).
Route::middleware(['auth', 'role:admin,asesor'])
    ->prefix('pelaksanaan')
    ->name('pelaksanaan.')
    ->group(function () {
        Route::get('/', [PelaksanaanAsesmenController::class, 'index'])->name('index');
        Route::get('{jadwal}', [PelaksanaanAsesmenController::class, 'show'])->name('show');

        // Dipanggil sekali per pindaian; batasnya cukup longgar untuk antrean peserta di pintu masuk.
        Route::post('{jadwal}/periksa', [PresensiController::class, 'periksa'])->middleware('throttle:120,1')->name('periksa');
        Route::post('{jadwal}/presensi/{permohonan}', [PresensiController::class, 'store'])->name('presensi.store');
        Route::delete('{jadwal}/presensi/{permohonan}', [PresensiController::class, 'destroy'])->name('presensi.destroy');

        Route::put('{jadwal}/kelompok/{penugasan}', [PelaksanaanAsesmenController::class, 'ruangKelompok'])
            ->middleware('role:admin')
            ->name('kelompok.update');
    });
