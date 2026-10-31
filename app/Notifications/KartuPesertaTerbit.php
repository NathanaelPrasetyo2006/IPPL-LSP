<?php

namespace App\Notifications;

use App\Models\KartuPeserta;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan di aplikasi untuk peserta bahwa E-ID Card-nya sudah terbit dan bisa diunduh.
 */
class KartuPesertaTerbit extends Notification
{
    public function __construct(private readonly KartuPeserta $kartu) {}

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
        $p = $this->kartu->permohonan;

        return [
            'judul' => 'E-ID Card terbit',
            'pesan' => "E-ID Card {$this->kartu->nomor} untuk skema {$p->skema->judul} sudah bisa diunduh dan dicetak.",
            'url' => route('sertifikasi.kartu', $p, absolute: false),
            'tipe' => 'sukses',
        ];
    }
}
