<?php

namespace App\Notifications;

use App\Models\PesertaJadwal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Jadwal definitif uji kompetensi untuk peserta: tanggal, waktu, TUK/ruang, dan asesornya.
 */
class JadwalAsesmenDefinitif extends Notification
{
    public function __construct(private readonly PesertaJadwal $peserta) {}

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
        $j = $this->peserta->jadwal;
        $p = $this->peserta->permohonan;
        $asesor = $this->peserta->penugasan->asesor;

        $mail = (new MailMessage)
            ->subject("Jadwal Uji Kompetensi {$p->skema->judul}")
            ->greeting("Halo, {$p->dataDiri->nama_lengkap}")
            ->line('Jadwal uji kompetensi Anda sudah ditetapkan. Mohon hadir sesuai jadwal berikut:')
            ->line("**Skema:** {$p->skema->judul} ({$p->skema->nomor})")
            ->line("**Hari/tanggal:** {$j->tanggalLengkap()}")
            ->line("**Waktu:** {$j->waktu()}")
            ->line("**TUK:** {$j->tuk->nama}, {$j->tuk->alamatLengkap()}");

        if ($j->ruang) {
            $mail->line("**Ruang:** {$j->ruang}");
        }

        $mail->line("**Asesor:** {$asesor->nama} (No. Reg. {$asesor->no_reg})");

        if ($j->keterangan) {
            $mail->line("**Catatan:** {$j->keterangan}");
        }

        return $mail
            ->line('Bawa E-ID Card peserta (cetak atau di ponsel) dan kartu identitas asli. Datang paling lambat 30 menit sebelum asesmen dimulai.')
            ->action('Lihat Jadwal', route('sertifikasi.show', $p))
            ->salutation('Salam, Admin LSP');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->peserta->jadwal;
        $p = $this->peserta->permohonan;
        $ruang = $j->ruang ? ", ruang {$j->ruang}" : '';

        return [
            'judul' => 'Jadwal uji kompetensi ditetapkan',
            'pesan' => "Uji kompetensi skema {$p->skema->judul}: {$j->tanggalLengkap()}, {$j->waktu()} di {$j->tuk->nama}{$ruang}. Asesor: {$this->peserta->penugasan->asesor->nama}.",
            'url' => route('sertifikasi.show', $p, absolute: false),
            'tipe' => 'sukses',
        ];
    }
}
