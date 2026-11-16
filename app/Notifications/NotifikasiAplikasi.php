<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dasar semua notifikasi aplikasi: tampil di lonceng (database) dan selalu dikirim juga ke email.
 *
 * Email dibangun otomatis dari toArray() (judul, pesan, tautan) ditambah rincian(); notifikasi yang
 * butuh email lebih khusus cukup menimpa toMail().
 */
abstract class NotifikasiAplikasi extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Notifikasi untuk data yang sudah dihapus sebelum antrean berjalan dibuang saja, bukan gagal.
     */
    public bool $deleteWhenMissingModels = true;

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

    /**
     * Lonceng langsung terisi saat itu juga; email lewat antrean supaya permintaan pengguna
     * tidak menunggu SMTP (apalagi bila penerimanya banyak) dan bisa dicoba ulang bila gagal.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * @return array{judul: string, pesan: string, url?: string|null, tipe: 'info'|'sukses'|'gagal'|'peringatan'}
     */
    abstract public function toArray(object $notifiable): array;

    /**
     * Rincian tambahan di email dalam bentuk label => nilai; nilai kosong dilewati.
     *
     * @return array<string, string|null>
     */
    protected function rincian(object $notifiable): array
    {
        return [];
    }

    /**
     * Teks tombol menuju halaman yang dirujuk notifikasi.
     */
    protected function teksTombol(): string
    {
        return 'Buka Aplikasi';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        $mail = (new MailMessage)
            ->subject($data['judul'])
            ->greeting(self::sapaan($notifiable))
            ->line($data['pesan']);

        if (($data['tipe'] ?? null) === 'gagal') {
            $mail->error();
        }

        foreach ($this->rincian($notifiable) as $label => $nilai) {
            if (filled($nilai)) {
                $mail->line("**{$label}:** {$nilai}");
            }
        }

        if (filled($data['url'] ?? null)) {
            $mail->action($this->teksTombol(), url($data['url']));
        }

        return $mail->salutation('Salam, Admin LSP');
    }

    /**
     * "Halo, <nama>" untuk akun, atau "Halo!" untuk alamat email tanpa akun.
     */
    protected static function sapaan(object $notifiable): string
    {
        return method_exists($notifiable, 'namaTampilan') ? "Halo, {$notifiable->namaTampilan()}" : 'Halo!';
    }
}
