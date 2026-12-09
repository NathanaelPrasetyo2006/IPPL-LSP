<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alokasi kelompok: peserta satu asesor pada satu jadwal membentuk satu kelompok asesmen.
        // Nomor kelompok dibagikan saat jadwal ditetapkan; ruang kelompok boleh berbeda dari ruang jadwal.
        Schema::table('penugasan_asesor', function (Blueprint $table) {
            $table->unsignedSmallInteger('nomor_kelompok')->nullable()->after('surat_tugas_terbit_pada');
            $table->string('ruang_kelompok')->nullable()->after('nomor_kelompok');
        });

        // Nomor urut peserta di kelompoknya dan presensi di TUK pada hari pelaksanaan.
        Schema::table('peserta_jadwal', function (Blueprint $table) {
            $table->unsignedSmallInteger('nomor_urut')->nullable()->after('id_penugasan');

            // hadir | tidak_hadir; kosong = belum dicatat.
            $table->string('status_kehadiran', 20)->nullable()->after('nomor_urut');
            $table->timestamp('waktu_presensi')->nullable()->after('status_kehadiran');

            // scan_qr (E-ID Card dipindai) | manual (dicatat dari daftar setelah memeriksa kartu identitas).
            $table->string('metode_presensi', 20)->nullable()->after('waktu_presensi');
            $table->foreignId('id_pencatat_presensi')->nullable()->after('metode_presensi')->constrained('users', 'id_user')->nullOnDelete();
            $table->string('keterangan_presensi', 255)->nullable()->after('id_pencatat_presensi');
        });
    }

    public function down(): void
    {
        Schema::table('peserta_jadwal', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_pencatat_presensi');
            $table->dropColumn(['nomor_urut', 'status_kehadiran', 'waktu_presensi', 'metode_presensi', 'keterangan_presensi']);
        });

        Schema::table('penugasan_asesor', function (Blueprint $table) {
            $table->dropColumn(['nomor_kelompok', 'ruang_kelompok']);
        });
    }
};
