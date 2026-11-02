<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan di aplikasi untuk asesor bahwa jadwalnya sudah definitif beserta jumlah peserta yang dinilainya.
 */
class PesertaPenugasanDitetapkan extends Notification
{
    public function __construct(
        private readonly PenugasanAsesor $penugasan,
        private readonly int $jumlahPeserta,
    ) {}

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
        $j = $this->penugasan->jadwal;

        return [
            'judul' => 'Jadwal uji ditetapkan',
            'pesan' => "Jadwal skema {$j->skema->judul} pada {$j->tanggalLengkap()} ({$j->waktu()}) sudah definitif. Anda menilai {$this->jumlahPeserta} peserta.",
            'url' => route('asesor.penugasan.show', $this->penugasan, absolute: false),
            'tipe' => 'info',
        ];
    }
}
