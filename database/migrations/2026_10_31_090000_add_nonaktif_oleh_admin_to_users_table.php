<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Diisi bila akun asesi dinonaktifkan admin LSP. Akun seperti ini tidak bisa diaktifkan
            // kembali sendiri lewat OTP; hanya admin yang bisa mengaktifkannya.
            $table->foreignId('dinonaktifkan_oleh')
                ->nullable()
                ->constrained('users', 'id_user')
                ->nullOnDelete();

            $table->text('alasan_nonaktif')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dinonaktifkan_oleh');
            $table->dropColumn('alasan_nonaktif');
        });
    }
};
