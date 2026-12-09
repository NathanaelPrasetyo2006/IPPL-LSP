<?php

namespace App\Enums;

/**
 * Cara kehadiran peserta dicatat di TUK.
 */
enum MetodePresensi: string
{
    // QR pada E-ID Card dipindai kamera atau pemindai, lalu identitas dicocokkan dengan pas foto.
    case ScanQr = 'scan_qr';
    // Dicatat dari daftar peserta, mis. kamera bermasalah; petugas memeriksa kartu identitas asli.
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::ScanQr => 'Scan QR E-ID Card',
            self::Manual => 'Dicatat manual',
        };
    }
}
