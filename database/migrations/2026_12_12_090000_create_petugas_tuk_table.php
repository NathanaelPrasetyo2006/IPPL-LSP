<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Petugas TUK memindai E-ID Card peserta pada hari pelaksanaan. Awalnya satu petugas terikat ke satu
        // TUK; sejak migrasi petugas_tuk_bisa_beberapa_tuk, TUK-nya disimpan di tabel petugas_tuk_lokasi.
        Schema::create('petugas_tuk', function (Blueprint $table) {
            $table->id('id_petugas_tuk');
            $table->ulid('ulid')->unique();
            $table->foreignId('id_user')->unique()->constrained('users', 'id_user')->cascadeOnDelete();
            // TUK memakai soft delete, jadi baris TUK tidak pernah benar-benar hilang selama masih dipakai.
            $table->foreignId('id_tuk')->constrained('tuk', 'id_tuk')->restrictOnDelete();
            $table->string('nama');
            $table->string('no_telp', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('petugas_tuk');
    }
};
