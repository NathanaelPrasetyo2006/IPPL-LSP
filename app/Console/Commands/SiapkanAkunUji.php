<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Asesor;
use App\Models\DataDiri;
use App\Models\PetugasTuk;
use App\Models\Tuk;
use App\Models\User;
use App\Support\AkunUji;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SiapkanAkunUji extends Command
{
    protected $signature = 'akun-uji:siapkan';

    protected $description = 'Siapkan akun AKUN_UJI_EMAIL beserta data asesor, petugas TUK, dan asesinya';

    public function handle(): int
    {
        $email = AkunUji::email();

        if ($email === null) {
            $this->error('Isi AKUN_UJI_EMAIL di .env. Akun uji tidak berlaku saat APP_ENV=production.');

            return self::FAILURE;
        }

        $password = null;

        DB::transaction(function () use ($email, &$password) {
            $user = User::query()->firstWhere('email', $email);

            if (! $user) {
                $password = Str::password(12, symbols: false);
                $user = User::create(['email' => $email, 'password' => $password, 'role' => UserRole::Admin, 'must_change_password' => true]);
            }

            // Peran admin membuat akun ini ikut menerima notifikasi admin; akun yang terkunci dibuka lagi.
            $user->forceFill([
                'role' => UserRole::Admin,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'nonaktif_pada' => null,
                'dinonaktifkan_oleh' => null,
                'alasan_nonaktif' => null,
            ])->save();

            Asesor::query()->firstOrCreate(['id_user' => $user->id_user], ['nama' => 'Asesor Uji', 'no_reg' => "UJI-ASESOR-{$user->id_user}"]);
            DataDiri::query()->firstOrCreate(['id_user' => $user->id_user], ['nama_lengkap' => 'Asesi Uji', 'no_telp' => '081234567890']);

            // Petugas uji memegang semua TUK supaya presensi di lokasi mana pun bisa dicoba; TUK yang
            // sudah diatur dari menu Akun Petugas TUK tidak diubah lagi.
            $petugas = PetugasTuk::query()->firstOrCreate(['id_user' => $user->id_user], ['nama' => 'Petugas TUK Uji']);

            if (! $petugas->tuk()->exists()) {
                $petugas->tuk()->sync(Tuk::query()->pluck('id_tuk'));
            }
        });

        if (! PetugasTuk::query()->whereHas('user', fn ($q) => $q->where('email', $email))->whereHas('tuk')->exists()) {
            $this->warn('Belum ada TUK, jadi peran Petugas TUK akun uji belum memegang TUK. Tambahkan TUK lalu jalankan perintah ini lagi.');
        }

        $this->info("Akun uji siap: {$email}");

        if ($password !== null) {
            $this->line("Password sementara: {$password}");
            $this->line('Password ini hanya ditampilkan sekali dan wajib diganti saat login pertama.');
        } else {
            $this->line('Akun sudah ada, password tidak diubah.');
        }

        return self::SUCCESS;
    }
}
