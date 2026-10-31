<?php

namespace App\Notifications;

use App\Models\PermohonanSertifikasi;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan di aplikasi untuk admin bahwa peserta sudah mengirim FR-APL-02.
 */
class AsesmenMandiriMasuk extends Notification
{
    public function __construct(private readonly PermohonanSertifikasi $permohonan) {}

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
        return [
            'judul' => 'Asesmen mandiri (APL-02) masuk',
            'pesan' => "{$this->permohonan->dataDiri->nama_lengkap} mengirim APL-02 skema {$this->permohonan->skema->judul} ({$this->permohonan->nomor}).",
            'url' => route('pendaftaran.verifikasi.apl-02', $this->permohonan, absolute: false),
            'tipe' => 'info',
        ];
    }
}
