<?php

namespace App\Enums;

/**
 * Tahap jadwal uji kompetensi: masih disusun admin, atau sudah ditetapkan dan diumumkan ke peserta.
 */
enum StatusJadwal: string
{
    case Draf = 'draf';
    case Definitif = 'definitif';

    public function label(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Definitif => 'Definitif',
        };
    }
}
