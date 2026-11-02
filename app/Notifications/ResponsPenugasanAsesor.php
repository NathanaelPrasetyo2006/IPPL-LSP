<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan di aplikasi untuk admin bahwa asesor menerima atau menolak penawaran tugas.
 */
class ResponsPenugasanAsesor extends Notification
{
    public function __construct(private readonly PenugasanAsesor $penugasan) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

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
}
