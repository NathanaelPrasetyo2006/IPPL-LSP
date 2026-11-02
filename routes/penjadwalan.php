<?php

use App\Http\Controllers\Penjadwalan\JadwalAsesmenController;
use App\Http\Controllers\Penjadwalan\PenugasanAsesorController;
use App\Http\Controllers\Penjadwalan\PlottingAsesiController;
use App\Http\Controllers\Penjadwalan\SuratTugasController;
use Illuminate\Support\Facades\Route;

// Admin LSP: susun jadwal uji, tawarkan ke asesor, plot peserta, lalu tetapkan jadwal.
Route::middleware(['auth', 'role:admin'])
    ->prefix('penjadwalan')
    ->name('penjadwalan.')
    ->group(function () {
        Route::post('jadwal/{jadwal}/tetapkan', [JadwalAsesmenController::class, 'tetapkan'])->name('jadwal.tetapkan');
        Route::post('jadwal/{jadwal}/penugasan', [PenugasanAsesorController::class, 'store'])->name('jadwal.penugasan.store');
        Route::put('jadwal/{jadwal}/plotting', [PlottingAsesiController::class, 'update'])->name('jadwal.plotting');
        Route::delete('penugasan/{penugasan}', [PenugasanAsesorController::class, 'destroy'])->name('penugasan.destroy');

        Route::resource('jadwal', JadwalAsesmenController::class);
    });

// Surat tugas dibuka admin atau asesor pemiliknya; hak akses diperiksa di controller.
Route::middleware(['auth', 'role:admin,asesor'])
    ->get('surat-tugas/{penugasan}', [SuratTugasController::class, 'show'])
    ->name('surat-tugas.show');
