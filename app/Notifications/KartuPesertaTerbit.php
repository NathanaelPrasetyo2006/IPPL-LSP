<?php

namespace App\Notifications;

use App\Models\KartuPeserta;

/**
 * Pemberitahuan (di aplikasi dan email) untuk peserta bahwa E-ID Card-nya sudah terbit dan bisa diunduh.
 */
class KartuPesertaTerbit extends NotifikasiAplikasi
{
    public function __construct(private readonly KartuPeserta $kartu) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->kartu->permohonan;

        return [
            'judul' => 'E-ID Card terbit',
            'pesan' => "E-ID Card {$this->kartu->nomor} untuk skema {$p->skema->judul} sudah bisa diunduh dan dicetak.",
            'url' => route('sertifikasi.kartu', $p, absolute: false),
            'tipe' => 'sukses',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'No. E-ID Card' => $this->kartu->nomor,
            'No. permohonan' => $this->kartu->permohonan->nomor,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Unduh E-ID Card';
    }
}
