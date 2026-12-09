<?php

namespace App\Notifications;

use App\Enums\UserRole;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;

/**
 * Ruang kelompok asesmen diubah admin setelah jadwal ditetapkan. Dikirim ke peserta kelompok itu
 * (tautan ke halaman permohonannya) dan asesornya (tautan ke halaman pelaksanaan).
 */
class RuangKelompokDiperbarui extends NotifikasiAplikasi
{
    public function __construct(
        private readonly PenugasanAsesor $penugasan,
        private readonly ?string $ruangLama,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;
        $ruang = $this->penugasan->ruang() ?? 'belum ditentukan';

        return [
            'judul' => 'Ruang asesmen berubah',
            'pesan' => "Ruang {$this->penugasan->namaKelompok()} untuk uji kompetensi skema {$j->skema->judul} pada {$j->tanggalLengkap()} di {$j->tuk->nama} sekarang: {$ruang}.",
            'url' => $this->url($notifiable),
            'tipe' => 'peringatan',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;

        return [
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Hari/tanggal' => $j->tanggalLengkap(),
            'Waktu' => $j->waktu(),
            'TUK' => $j->tuk->nama,
            'Kelompok' => $this->penugasan->namaKelompok(),
            'Ruang (sebelumnya)' => $this->ruangLama ?? '-',
            'Ruang (sekarang)' => $this->penugasan->ruang() ?? '-',
        ];
    }

    protected function teksTombol(): string
    {
        return 'Lihat Jadwal';
    }

    private function url(object $notifiable): ?string
    {
        if (($notifiable->role ?? null) === UserRole::Asesor) {
            return route('pelaksanaan.show', $this->penugasan->jadwal, absolute: false);
        }

        $peserta = $this->penugasan->peserta->first(
            fn (PesertaJadwal $p) => $p->permohonan->dataDiri->id_user === ($notifiable->id_user ?? null),
        );

        return $peserta ? route('sertifikasi.show', $peserta->permohonan, absolute: false) : null;
    }
}
