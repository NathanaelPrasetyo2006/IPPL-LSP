<?php

use App\Http\Controllers\Asesor\BiodataController;
use App\Http\Controllers\Asesor\PenugasanController;
use App\Http\Controllers\Asesor\PesertaAsesmenController;
use Illuminate\Support\Facades\Route;

// Menu milik asesor sendiri: biodata, Kartu Tanda Asesor, penugasan jadwal uji, dan data asesmen pesertanya.
Route::middleware(['auth', 'role:asesor'])
    ->prefix('asesor')
    ->name('asesor.')
    ->group(function () {
        Route::get('biodata', [BiodataController::class, 'edit'])->name('biodata.edit');
        Route::put('biodata', [BiodataController::class, 'update'])->name('biodata.update');
        Route::get('biodata/foto', [BiodataController::class, 'foto'])->name('biodata.foto');

        Route::get('kartu', [BiodataController::class, 'kartu'])->name('kartu');

        Route::get('penugasan', [PenugasanController::class, 'index'])->name('penugasan.index');
        Route::get('penugasan/{penugasan}', [PenugasanController::class, 'show'])->name('penugasan.show');
        Route::post('penugasan/{penugasan}/terima', [PenugasanController::class, 'terima'])->name('penugasan.terima');
        Route::post('penugasan/{penugasan}/tolak', [PenugasanController::class, 'tolak'])->name('penugasan.tolak');

        Route::get('peserta/{permohonan}/apl-02', [PesertaAsesmenController::class, 'apl02'])->name('peserta.apl-02');
    });
