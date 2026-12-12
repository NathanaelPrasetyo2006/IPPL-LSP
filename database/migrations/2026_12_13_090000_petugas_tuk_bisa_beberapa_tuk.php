<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu petugas boleh memegang beberapa TUK (mis. petugas LSP yang berkeliling ke TUK yang jadwalnya
 * tidak bersamaan), dan satu TUK tetap boleh punya beberapa petugas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('petugas_tuk_lokasi', function (Blueprint $table) {
            $table->foreignId('id_petugas_tuk')->constrained('petugas_tuk', 'id_petugas_tuk')->cascadeOnDelete();
            // TUK memakai soft delete; TUK yang masih dipegang petugas ditolak dihapus di TukController.
            $table->foreignId('id_tuk')->constrained('tuk', 'id_tuk')->restrictOnDelete();

            $table->primary(['id_petugas_tuk', 'id_tuk']);
            $table->index('id_tuk');
        });

        // TUK tunggal yang sudah tercatat dipindahkan ke tabel penghubung.
        DB::table('petugas_tuk')->orderBy('id_petugas_tuk')->get(['id_petugas_tuk', 'id_tuk'])->each(
            fn ($petugas) => DB::table('petugas_tuk_lokasi')->insert(['id_petugas_tuk' => $petugas->id_petugas_tuk, 'id_tuk' => $petugas->id_tuk]),
        );

        Schema::table('petugas_tuk', fn (Blueprint $table) => $table->dropConstrainedForeignId('id_tuk'));
    }

    public function down(): void
    {
        Schema::table('petugas_tuk', function (Blueprint $table) {
            $table->foreignId('id_tuk')->nullable()->after('id_user')->constrained('tuk', 'id_tuk')->restrictOnDelete();
        });

        // Kembali ke satu TUK per petugas: dipakai TUK pertama yang tertaut.
        DB::table('petugas_tuk_lokasi')
            ->selectRaw('id_petugas_tuk, min(id_tuk) as id_tuk')
            ->groupBy('id_petugas_tuk')
            ->get()
            ->each(fn ($baris) => DB::table('petugas_tuk')->where('id_petugas_tuk', $baris->id_petugas_tuk)->update(['id_tuk' => $baris->id_tuk]));

        Schema::dropIfExists('petugas_tuk_lokasi');
    }
};
