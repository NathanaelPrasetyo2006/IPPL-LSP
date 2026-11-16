<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Pemberitahuan untuk admin bahwa asesi yang masih punya permohonan berjalan menonaktifkan
 * akunnya sendiri, sehingga verifikasi atau penjadwalannya perlu ditinjau.
 */
class AkunAsesiDinonaktifkanSendiri extends NotifikasiAplikasi
{
    /**
     * @param  list<string>  $nomorPermohonan  Permohonan yang masih diajukan/diterima.
     */
    public function __construct(
        private readonly User $asesi,
        private readonly array $nomorPermohonan,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $nama = $this->asesi->dataDiri?->nama_lengkap ?? $this->asesi->email;

        return [
            'judul' => 'Asesi menonaktifkan akun',
            'pesan' => "{$nama} menonaktifkan akunnya sendiri padahal masih punya permohonan berjalan: ".implode(', ', $this->nomorPermohonan).'. Tinjau verifikasi atau jadwalnya.',
            'url' => route('master.asesi.index', ['search' => $this->asesi->email], absolute: false),
            'tipe' => 'peringatan',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        return [
            'Kode asesi' => $this->asesi->dataDiri?->kode_asesi,
            'Email' => $this->asesi->email,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Akun Asesi';
    }
}
