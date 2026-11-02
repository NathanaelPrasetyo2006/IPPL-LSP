<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Penawaran tugas menguji pada satu jadwal, dikirim ke asesor untuk diterima atau ditolak.
 */
class PenawaranPenugasanAsesor extends Notification
{
    public function __construct(private readonly PenugasanAsesor $penugasan) {}

    /**
     * Database didahulukan supaya pemberitahuan di aplikasi tetap tersimpan
     * walaupun pengiriman email gagal.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $j = $this->penugasan->jadwal;

        return (new MailMessage)
            ->subject("Penawaran Penugasan Asesor: {$j->skema->judul}")
            ->greeting("Halo, {$this->penugasan->asesor->nama}")
            ->line('Admin LSP menawarkan tugas kepada Anda sebagai asesor pada uji kompetensi berikut:')
            ->line("**Skema:** {$j->skema->judul} ({$j->skema->nomor})")
            ->line("**Tanggal:** {$j->tanggalLengkap()}")
            ->line("**Waktu:** {$j->waktu()}")
            ->line("**TUK:** {$j->tuk->nama}, {$j->tuk->alamatLengkap()}")
            ->line('Mohon konfirmasi bersedia atau tidak. Bila Anda menerima, Surat Tugas Asesor terbit otomatis dan bisa langsung dicetak.')
            ->action('Konfirmasi Penugasan', route('asesor.penugasan.show', $this->penugasan))
            ->salutation('Salam, Admin LSP');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;

        return [
            'judul' => 'Penawaran penugasan baru',
            'pesan' => "Anda ditawari menguji skema {$j->skema->judul} pada {$j->tanggalLengkap()} pukul {$j->waktu()} di {$j->tuk->nama}. Mohon konfirmasi.",
            'url' => route('asesor.penugasan.show', $this->penugasan, absolute: false),
            'tipe' => 'info',
        ];
    }
}
