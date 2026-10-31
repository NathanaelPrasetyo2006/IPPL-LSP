<?php

namespace App\Notifications;

use App\Enums\StatusPermohonan;
use App\Models\PermohonanSertifikasi;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Hasil verifikasi APL-01 untuk calon asesi, dikirim otomatis begitu verifikator memutuskan.
 */
class HasilVerifikasiApl01 extends Notification
{
    public function __construct(private readonly PermohonanSertifikasi $permohonan) {}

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
        $p = $this->permohonan;
        $diterima = $p->status === StatusPermohonan::Diterima;

        $mail = (new MailMessage)
            ->subject($diterima
                ? "Permohonan Sertifikasi {$p->nomor} Diterima"
                : "Permohonan Sertifikasi {$p->nomor} Ditolak")
            ->greeting("Halo, {$p->dataDiri->nama_lengkap}")
            ->line($diterima
                ? 'Selamat! Permohonan sertifikasi Anda telah diverifikasi dan **diterima** sebagai peserta sertifikasi.'
                : 'Permohonan sertifikasi Anda telah diverifikasi dan **belum dapat diterima**.')
            ->line("**No. permohonan:** {$p->nomor}")
            ->line("**Skema:** {$p->skema->judul} ({$p->skema->nomor})")
            ->line("**Periode:** {$p->periode->nama}");

        if ($p->catatan_verifikasi) {
            $mail->line("**Catatan verifikator:** {$p->catatan_verifikasi}");
        }

        // Peserta yang lolos langsung diarahkan ke langkah berikutnya: asesmen mandiri (FR-APL-02).
        return $mail
            ->line($diterima
                ? '**Langkah berikutnya:** isi Asesmen Mandiri (FR-APL-02) secara daring. Setelah dikirim, E-ID Card peserta Anda terbit otomatis dan bisa diunduh atau dicetak.'
                : 'Silakan perbaiki berkas sesuai catatan di atas, lalu ajukan permohonan baru selama periode pendaftaran masih dibuka.')
            ->action($diterima ? 'Isi Asesmen Mandiri' : 'Lihat Permohonan', $diterima ? route('sertifikasi.apl-02', $p) : route('sertifikasi.show', $p))
            ->salutation('Salam, Admin LSP');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->permohonan;
        $diterima = $p->status === StatusPermohonan::Diterima;

        return [
            'judul' => $diterima ? 'Permohonan diterima' : 'Permohonan ditolak',
            'pesan' => $diterima
                ? "Permohonan {$p->nomor} untuk skema {$p->skema->judul} diterima. Lanjutkan dengan mengisi asesmen mandiri (APL-02)."
                : "Permohonan {$p->nomor} untuk skema {$p->skema->judul} ditolak. Lihat catatan verifikator.",
            'url' => $diterima ? route('sertifikasi.apl-02', $p, absolute: false) : route('sertifikasi.show', $p, absolute: false),
            'tipe' => $diterima ? 'sukses' : 'gagal',
        ];
    }
}
