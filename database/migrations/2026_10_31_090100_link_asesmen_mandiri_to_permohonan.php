<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-APL-02 diisi asesi per permohonan APL-01 yang diterima. Asesor dan jadwal asesmen ditetapkan
 * belakangan, jadi kolomnya boleh kosong saat asesi mengisi; jawaban boleh disimpan sebagai draf.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asesmen_mandiri', function (Blueprint $table) {
            $table->foreignId('id_permohonan')
                ->nullable()
                ->unique()
                ->constrained('permohonan_sertifikasi', 'id_permohonan')
                ->cascadeOnDelete();

            $table->unsignedBigInteger('id_asesor')->nullable()->change();
            $table->string('tuk')->nullable()->change();
            $table->date('tanggal_mulai')->nullable()->change();
            $table->date('tanggal_selesai')->nullable()->change();

            // Kosong selama masih draf; terisi saat asesi mengirim APL-02.
            $table->timestamp('diajukan_pada')->nullable();
            $table->timestamps();
        });

        Schema::table('hasil_elemen', function (Blueprint $table) {
            // K (kompeten) | BK (belum kompeten); kosong selama draf.
            $table->string('penilaian', 2)->nullable()->change();
            $table->text('bukti_kompetensi')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('hasil_elemen', function (Blueprint $table) {
            $table->string('penilaian')->nullable(false)->change();
            $table->string('bukti_kompetensi')->nullable()->change();
        });

        Schema::table('asesmen_mandiri', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_permohonan');
            $table->dropColumn(['diajukan_pada', 'created_at', 'updated_at']);

            $table->unsignedBigInteger('id_asesor')->nullable(false)->change();
            $table->string('tuk')->nullable(false)->change();
            $table->date('tanggal_mulai')->nullable(false)->change();
            $table->date('tanggal_selesai')->nullable(false)->change();
        });
    }
};
