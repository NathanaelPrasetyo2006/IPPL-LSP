<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;

/**
 * Pemberitahuan (di aplikasi dan email) untuk asesor bahwa penawaran atau tugasnya ditarik admin.
 */
class PenugasanAsesorDibatalkan extends NotifikasiAplikasi
{
    public function __construct(
        private readonly PenugasanAsesor $penugasan,
        private readonly bool $suratTugasDicabut,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;
        $pesan = "Penugasan menguji skema {$j->skema->judul} pada {$j->tanggalLengkap()} dibatalkan oleh admin LSP.";

        if ($this->suratTugasDicabut) {
            $pesan .= " Surat tugas {$this->penugasan->nomor_surat_tugas} tidak berlaku lagi.";
        }

        return [
            'judul' => 'Penugasan dibatalkan',
            'pesan' => $pesan,
            'url' => route('asesor.penugasan.show', $this->penugasan, absolute: false),
            'tipe' => 'gagal',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;

        return [
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Tanggal' => $j->tanggalLengkap(),
            'Waktu' => $j->waktu(),
            'TUK' => $j->tuk->nama,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Penugasan';
    }
}
