<?php

namespace App\Notifications;

use App\Models\PermohonanSertifikasi;

/**
 * Pemberitahuan (di aplikasi dan email) untuk admin bahwa peserta sudah mengirim FR-APL-02.
 */
class AsesmenMandiriMasuk extends NotifikasiAplikasi
{
    public function __construct(private readonly PermohonanSertifikasi $permohonan) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'judul' => 'Asesmen mandiri (APL-02) masuk',
            'pesan' => "{$this->permohonan->dataDiri->nama_lengkap} mengirim APL-02 skema {$this->permohonan->skema->judul} ({$this->permohonan->nomor}).",
            'url' => route('pendaftaran.verifikasi.apl-02', $this->permohonan, absolute: false),
            'tipe' => 'info',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'No. permohonan' => $this->permohonan->nomor,
            'Kode asesi' => $this->permohonan->dataDiri->kode_asesi,
            'Lokasi uji' => $this->permohonan->tuk?->nama,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat APL-02';
    }
}
