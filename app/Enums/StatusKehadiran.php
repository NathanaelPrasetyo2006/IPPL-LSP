<?php

namespace App\Enums;

/**
 * Kehadiran peserta pada hari pelaksanaan uji kompetensi. Peserta yang belum dicatat
 * sampai harinya lewat dianggap tidak hadir (lihat PesertaJadwal::kehadiran()).
 */
enum StatusKehadiran: string
{
    case Hadir = 'hadir';
    case TidakHadir = 'tidak_hadir';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::TidakHadir => 'Tidak hadir',
        };
    }
}
