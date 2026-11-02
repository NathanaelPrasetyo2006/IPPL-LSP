<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jadwal uji kompetensi satu skema di satu TUK. Disusun sebagai draf, lalu ditetapkan (definitif)
        // setelah asesor menerima penugasan dan peserta di-plot.
        Schema::create('jadwal_asesmen', function (Blueprint $table) {
            $table->id('id_jadwal');
            $table->ulid('ulid')->unique();

            $table->foreignId('id_periode')->constrained('periode_pendaftaran', 'id_periode');
            $table->foreignId('id_skema')->constrained('skema_sertifikasi', 'id_skema');
            $table->foreignId('id_tuk')->constrained('tuk', 'id_tuk');

            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->time('jam_selesai');

            // Jumlah peserta maksimal pada jadwal ini.
            $table->unsignedInteger('kuota');

            // Ruang di dalam TUK, mis. "Lab Komputer 2"; boleh menyusul sebelum jadwal ditetapkan.
            $table->string('ruang')->nullable();
            $table->text('keterangan')->nullable();

            // draf | definitif
            $table->string('status', 20)->default('draf');
            $table->timestamp('ditetapkan_pada')->nullable();
            $table->foreignId('id_pembuat')->nullable()->constrained('users', 'id_user')->nullOnDelete();

            $table->timestamps();

            $table->index(['tanggal', 'status']);
        });

        // Penawaran tugas ke asesor untuk satu jadwal beserta responsnya.
        Schema::create('penugasan_asesor', function (Blueprint $table) {
            $table->id('id_penugasan');
            $table->ulid('ulid')->unique();

            $table->foreignId('id_jadwal')->constrained('jadwal_asesmen', 'id_jadwal')->cascadeOnDelete();
            $table->foreignId('id_asesor')->constrained('asesor', 'id_asesor');

            // menunggu | diterima | ditolak | dibatalkan
            $table->string('status', 20)->default('menunggu');
            $table->text('alasan_penolakan')->nullable();

            $table->timestamp('dikirim_pada');
            $table->timestamp('direspons_pada')->nullable();

            // Surat tugas terbit otomatis saat asesor menerima, mis. ST-2026-00001.
            $table->string('nomor_surat_tugas', 30)->nullable()->unique();
            $table->timestamp('surat_tugas_terbit_pada')->nullable();

            $table->timestamps();

            // Satu asesor sekali per jadwal; penawaran ulang memakai baris yang sama.
            $table->unique(['id_jadwal', 'id_asesor']);
        });

        // Plotting: peserta (permohonan APL-01 yang diterima) pada jadwal dan asesor yang menilainya.
        Schema::create('peserta_jadwal', function (Blueprint $table) {
            $table->id('id_peserta_jadwal');

            $table->foreignId('id_jadwal')->constrained('jadwal_asesmen', 'id_jadwal')->cascadeOnDelete();

            // Satu permohonan hanya bisa dijadwalkan sekali.
            $table->foreignId('id_permohonan')->unique()->constrained('permohonan_sertifikasi', 'id_permohonan')->cascadeOnDelete();

            $table->foreignId('id_penugasan')->constrained('penugasan_asesor', 'id_penugasan');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peserta_jadwal');
        Schema::dropIfExists('penugasan_asesor');
        Schema::dropIfExists('jadwal_asesmen');
    }
};
