<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email ke asesi saat admin LSP menonaktifkan atau mengaktifkan kembali akunnya.
 * Hanya lewat email, karena akun yang nonaktif tidak bisa membuka notifikasi di aplikasi.
 */
class StatusAkunAsesi extends Notification
{
    public function __construct(
        private readonly bool $aktif,
        private readonly ?string $alasan = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nama = $notifiable->dataDiri?->nama_lengkap ?? $notifiable->email;

        if ($this->aktif) {
            return (new MailMessage)
                ->subject('Akun Asesi Anda Aktif Kembali')
                ->greeting("Halo, {$nama}")
                ->line('Akun asesi Anda telah **diaktifkan kembali** oleh admin LSP. Data dan riwayat permohonan Anda tetap tersimpan.')
                ->action('Masuk', route('login.role', 'asesi'))
                ->salutation('Salam, Admin LSP');
        }

        $mail = (new MailMessage)
            ->subject('Akun Asesi Anda Dinonaktifkan')
            ->greeting("Halo, {$nama}")
            ->line('Akun asesi Anda telah **dinonaktifkan** oleh admin LSP, sehingga untuk sementara tidak bisa dipakai masuk.');

        if ($this->alasan) {
            $mail->line("**Alasan:** {$this->alasan}");
        }

        return $mail
            ->line('Data dan riwayat permohonan Anda tetap tersimpan. Hubungi admin LSP bila ingin akun Anda diaktifkan kembali.')
            ->salutation('Salam, Admin LSP');
    }
}
