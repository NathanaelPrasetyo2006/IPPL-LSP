<?php

namespace App\Notifications;

use App\Models\PermohonanSertifikasi;

/**
 * Pemberitahuan untuk admin bahwa ada permohonan APL-01 (baru atau diajukan ulang) yang perlu diverifikasi.
 */
class PermohonanApl01Masuk extends NotifikasiAplikasi
{
    public function __construct(
        private readonly PermohonanSertifikasi $permohonan,
        private readonly bool $diajukanUlang = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->permohonan;

        return [
            'judul' => $this->diajukanUlang ? 'Permohonan APL-01 diajukan ulang' : 'Permohonan APL-01 baru',
            'pesan' => $this->diajukanUlang
                ? "{$p->dataDiri->nama_lengkap} mengajukan ulang permohonan skema {$p->skema->judul} ({$p->nomor}) dan menunggu verifikasi."
                : "{$p->dataDiri->nama_lengkap} mengajukan skema {$p->skema->judul} ({$p->nomor}).",
            'url' => route('pendaftaran.verifikasi.show', $p, absolute: false),
            'tipe' => 'info',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'No. permohonan' => $this->permohonan->nomor,
            'Kode asesi' => $this->permohonan->dataDiri->kode_asesi,
            'Periode' => $this->permohonan->periode?->nama,
            'Lokasi uji' => $this->permohonan->tuk?->nama,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Verifikasi Permohonan';
    }
}
