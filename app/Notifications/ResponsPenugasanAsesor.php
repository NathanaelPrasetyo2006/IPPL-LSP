<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;

/**
 * Pemberitahuan (di aplikasi dan email) untuk admin bahwa asesor menerima atau menolak penawaran tugas.
 */
class ResponsPenugasanAsesor extends NotifikasiAplikasi
{
    public function __construct(private readonly PenugasanAsesor $penugasan) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->penugasan;
        $j = $p->jadwal;
        $diterima = $p->isDiterima();

        return [
            'judul' => $diterima ? 'Asesor menerima penugasan' : 'Asesor menolak penugasan',
            'pesan' => $diterima
                ? "{$p->asesor->nama} bersedia menguji skema {$j->skema->judul} pada {$j->tanggalLengkap()}. Surat tugas {$p->nomor_surat_tugas} terbit."
                : "{$p->asesor->nama} menolak menguji skema {$j->skema->judul} pada {$j->tanggalLengkap()}. Alasan: {$p->alasan_penolakan}",
            'url' => route('penjadwalan.jadwal.show', $j, absolute: false),
            'tipe' => $diterima ? 'sukses' : 'peringatan',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;

        return [
            'Asesor' => "{$this->penugasan->asesor->nama} (No. Reg. {$this->penugasan->asesor->no_reg})",
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Waktu' => $j->waktu(),
            'TUK' => $j->tuk->nama,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Jadwal';
    }
}
