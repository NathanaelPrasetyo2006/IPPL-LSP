<?php

namespace App\Notifications;

use App\Models\PermohonanSertifikasi;

/**
 * Pemberitahuan untuk admin bahwa asesi sudah memilih lokasi uji baru, setelah lokasi lamanya
 * dihapus dari periode (lihat LokasiPermohonanPerluDipilihUlang). Peserta ini kini bisa dijadwalkan lagi.
 */
class LokasiUjiDipilihUlang extends NotifikasiAplikasi
{
    public function __construct(private readonly PermohonanSertifikasi $permohonan) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->permohonan;

        return [
            'judul' => 'Lokasi uji dipilih ulang',
            'pesan' => "{$p->dataDiri->nama_lengkap} memilih lokasi uji {$p->tuk?->nama} untuk permohonan {$p->nomor} (skema {$p->skema->judul}).",
            'url' => route('pendaftaran.verifikasi.show', $p, absolute: false),
            'tipe' => 'info',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'No. permohonan' => $this->permohonan->nomor,
            'Kode asesi' => $this->permohonan->dataDiri->kode_asesi,
            'Lokasi baru' => $this->permohonan->tuk ? "{$this->permohonan->tuk->nama}, {$this->permohonan->tuk->alamatLengkap()}" : null,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Permohonan';
    }
}
