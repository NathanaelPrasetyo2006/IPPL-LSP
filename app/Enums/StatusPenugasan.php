<?php

namespace App\Enums;

/**
 * Status penawaran penugasan ke asesor untuk satu jadwal uji kompetensi.
 */
enum StatusPenugasan: string
{
    case Menunggu = 'menunggu';
    case Diterima = 'diterima';
    case Ditolak = 'ditolak';
    // Ditarik admin sebelum jadwal ditetapkan.
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu respons',
            self::Diterima => 'Diterima',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /**
     * Penawaran yang masih "memegang" waktu asesor sehingga dihitung saat mengecek bentrok jadwal.
     *
     * @return list<string>
     */
    public static function aktif(): array
    {
        return [self::Menunggu->value, self::Diterima->value];
    }
}
