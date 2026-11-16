<?php

namespace App\Notifications;

use App\Models\PermohonanSertifikasi;

/**
 * Pemberitahuan untuk admin bahwa asesi membatalkan sendiri permohonan yang menunggu verifikasi,
 * sehingga permohonan itu tidak perlu diverifikasi lagi.
 */
class PermohonanDibatalkanAsesi extends NotifikasiAplikasi
{
    public function __construct(private readonly PermohonanSertifikasi $permohonan) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->permohonan;

        return [
            'judul' => 'Permohonan dibatalkan asesi',
            'pesan' => "{$p->dataDiri->nama_lengkap} membatalkan permohonan skema {$p->skema->judul} ({$p->nomor}). Permohonan ini tidak perlu diverifikasi lagi.",
            'url' => route('pendaftaran.verifikasi.show', $p, absolute: false),
            'tipe' => 'peringatan',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'No. permohonan' => $this->permohonan->nomor,
            'Kode asesi' => $this->permohonan->dataDiri->kode_asesi,
            'Periode' => $this->permohonan->periode?->nama,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Permohonan';
    }
}
