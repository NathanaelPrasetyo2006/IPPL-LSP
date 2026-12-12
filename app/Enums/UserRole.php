<?php

namespace App\Enums;

/**
 * Peran pemilik akun. Menentukan portal login yang dipakai dan menu yang boleh diakses.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Asesor = 'asesor';
    case PetugasTuk = 'petugas_tuk';
    case Asesi = 'asesi';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin LSP',
            self::Asesor => 'Asesor',
            self::PetugasTuk => 'Petugas TUK',
            self::Asesi => 'Asesi',
        };
    }

    /**
     * Akun yang dibuat admin LSP lalu diaktifkan pemiliknya lewat link verifikasi di email.
     */
    public function diundangAdmin(): bool
    {
        return in_array($this, [self::Asesor, self::PetugasTuk], true);
    }
}
