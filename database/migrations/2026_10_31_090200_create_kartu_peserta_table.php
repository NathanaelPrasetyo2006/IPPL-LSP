<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // E-ID Card peserta asesmen, terbit otomatis saat asesi mengirim FR-APL-02.
        Schema::create('kartu_peserta', function (Blueprint $table) {
            $table->id('id_kartu');

            $table->foreignId('id_permohonan')
                ->unique()
                ->constrained('permohonan_sertifikasi', 'id_permohonan')
                ->cascadeOnDelete();

            // Nomor yang tercetak di kartu, mis. EID-2026-00001.
            $table->string('nomor', 20)->nullable()->unique();

            // Kode acak pada QR untuk halaman cek keabsahan kartu; tidak bisa ditebak dari nomor kartu.
            $table->string('kode_verifikasi', 40)->unique();

            $table->timestamp('diterbitkan_pada');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kartu_peserta');
    }
};
