<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;

/**
 * Pemberitahuan (di aplikasi dan email) untuk asesor bahwa jadwalnya sudah definitif beserta jumlah peserta yang dinilainya.
 */
class PesertaPenugasanDitetapkan extends NotifikasiAplikasi
{
    public function __construct(
        private readonly PenugasanAsesor $penugasan,
        private readonly int $jumlahPeserta,
    ) {}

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

    protected function rincian(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;

        return [
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Hari/tanggal' => $j->tanggalLengkap(),
            'Waktu' => $j->waktu(),
            'TUK' => "{$j->tuk->nama}, {$j->tuk->alamatLengkap()}",
            'Ruang' => $j->ruang,
            'Jumlah peserta' => "{$this->jumlahPeserta} orang",
            'Surat tugas' => $this->penugasan->nomor_surat_tugas,
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Penugasan';
    }
}
