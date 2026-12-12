<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Email tunggal saat admin membuat akun petugas TUK: email login, password sementara, dan link
 * verifikasi. Sama seperti akun asesor, akun baru bisa dipakai login setelah link diklik.
 */
class PetugasTukVerifikasiAkun extends Notification
{
    /**
     * @param  list<string>  $tuk  nama TUK yang dipegang petugas
     */
    public function __construct(
        private readonly string $nama,
        private readonly array $tuk,
        #[\SensitiveParameter] private readonly string $password,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Akun Petugas TUK LSP - Verifikasi & Password Sementara')
            ->greeting("Halo, {$this->nama}")
            ->line('Admin LSP telah membuatkan akun petugas TUK untuk Anda di **'.implode(', ', $this->tuk).'**. Akun ini dipakai untuk memindai E-ID Card peserta sebagai presensi pada hari pelaksanaan uji kompetensi.')
            ->line("**Email:** {$notifiable->email}")
            ->line("**Password sementara:** `{$this->password}`")
            ->line('Sebelum bisa login, klik tombol di bawah untuk memverifikasi email dan mengaktifkan akun.')
            ->action('Verifikasi & Aktifkan Akun', self::url($notifiable))
            ->line('Demi keamanan, sistem akan meminta Anda mengganti password sementara ini segera setelah login.')
            ->line('Link ini berlaku '.AsesorVerifikasiAkun::BERLAKU_JAM.' jam. Abaikan email ini bila Anda tidak merasa didaftarkan sebagai petugas TUK.')
            ->salutation('Salam, Admin LSP');
    }

    /**
     * Link bertanda tangan; hash email membuat link lama gugur bila email akun diubah.
     */
    public static function url(User $user): string
    {
        return URL::temporarySignedRoute('petugas-tuk.verifikasi', now()->addHours(AsesorVerifikasiAkun::BERLAKU_JAM), [
            'user' => $user,
            'hash' => sha1($user->email),
        ]);
    }
}
