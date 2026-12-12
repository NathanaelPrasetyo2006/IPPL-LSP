<?php

use App\Http\Controllers\Master\AsesiController;
use App\Http\Controllers\Master\AsesorController;
use App\Http\Controllers\Master\ElemenKompetensiController;
use App\Http\Controllers\Master\ImportElemenKompetensiController;
use App\Http\Controllers\Master\ImportSkemaSertifikasiController;
use App\Http\Controllers\Master\PetugasTukController;
use App\Http\Controllers\Master\SkemaSertifikasiController;
use App\Http\Controllers\Master\TukController;
use App\Http\Controllers\Master\UnitKompetensiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')
    ->prefix('master')
    ->name('master.')
    ->group(function () {
        // Asesor boleh melihat skema & TUK (baca saja) sebagai acuan saat bertugas.
        Route::middleware('role:admin,asesor')->group(function () {
            Route::get('skema-sertifikasi', [SkemaSertifikasiController::class, 'index'])->name('skema-sertifikasi.index');
            Route::get('tuk', [TukController::class, 'index'])->name('tuk.index');
        });

        // Perubahan data master hanya oleh admin LSP.
        Route::middleware('role:admin')->group(function () {
            Route::post('skema-sertifikasi/import', ImportSkemaSertifikasiController::class)->name('skema-sertifikasi.import');

            Route::resource('skema-sertifikasi', SkemaSertifikasiController::class)
                ->parameters(['skema-sertifikasi' => 'skema'])
                ->except(['index', 'show']);

            // Hapus unit dilakukan lewat susun() bersama perubahan urutan, saat admin menekan Simpan.
            Route::put('skema-sertifikasi/{skema}/unit-kompetensi/susun', [UnitKompetensiController::class, 'susun'])
                ->name('skema-sertifikasi.unit-kompetensi.susun');

            Route::post('unit-kompetensi/elemen/import', ImportElemenKompetensiController::class)->name('unit-kompetensi.elemen.import');

            // Elemen & pertanyaan asesmen mandiri (FR-APL-02) satu unit, disimpan sekaligus.
            Route::get('unit-kompetensi/{unit}/elemen', [ElemenKompetensiController::class, 'edit'])->name('unit-kompetensi.elemen.edit');
            Route::put('unit-kompetensi/{unit}/elemen', [ElemenKompetensiController::class, 'update'])->name('unit-kompetensi.elemen.update');

            Route::resource('skema-sertifikasi.unit-kompetensi', UnitKompetensiController::class)
                ->parameters(['skema-sertifikasi' => 'skema', 'unit-kompetensi' => 'unit'])
                ->only(['store', 'update'])
                ->shallow();

            Route::resource('tuk', TukController::class)->except(['index', 'show']);

            Route::post('asesor/{asesor}/kirim-ulang-verifikasi', [AsesorController::class, 'resendVerification'])
                ->middleware('throttle:6,1')
                ->name('asesor.resend-verification');

            Route::resource('asesor', AsesorController::class)->except('show');

            // Petugas TUK: akun dibuat admin, satu petugas terikat ke satu TUK.
            Route::post('petugas-tuk/{petugas_tuk}/kirim-ulang-verifikasi', [PetugasTukController::class, 'resendVerification'])
                ->middleware('throttle:6,1')
                ->name('petugas-tuk.resend-verification');
            Route::post('petugas-tuk/{petugas_tuk}/nonaktifkan', [PetugasTukController::class, 'nonaktifkan'])->name('petugas-tuk.nonaktifkan');
            Route::post('petugas-tuk/{petugas_tuk}/aktifkan', [PetugasTukController::class, 'aktifkan'])->name('petugas-tuk.aktifkan');

            Route::resource('petugas-tuk', PetugasTukController::class)->except('show');

            // Akun asesi mendaftar sendiri; admin hanya bisa menonaktifkan dan mengaktifkannya kembali.
            Route::get('asesi', [AsesiController::class, 'index'])->name('asesi.index');
            Route::post('asesi/{asesi}/nonaktifkan', [AsesiController::class, 'nonaktifkan'])->name('asesi.nonaktifkan');
            Route::post('asesi/{asesi}/aktifkan', [AsesiController::class, 'aktifkan'])->name('asesi.aktifkan');
        });
    });
