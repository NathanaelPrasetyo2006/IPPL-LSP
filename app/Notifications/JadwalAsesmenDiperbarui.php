<?php

namespace App\Notifications;

use App\Models\PenugasanAsesor;

/**
 * Pemberitahuan untuk asesor yang sudah ditawari atau menerima tugas bahwa admin mengubah
 * keterangan jadwalnya (ruang, catatan). Tanggal, jam, dan lokasi terkunci selama ada penawaran aktif.
 */
class JadwalAsesmenDiperbarui extends NotifikasiAplikasi
{
    /**
     * @param  array<string, array{0: string|null, 1: string|null}>  $perubahan  label => [nilai lama, nilai baru]
     */
    public function __construct(
        private readonly PenugasanAsesor $penugasan,
        private readonly array $perubahan,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;
        $daftar = implode(', ', array_map(
            fn (string $label, array $nilai) => mb_strtolower($label).' menjadi "'.($nilai[1] ?? '-').'"',
            array_keys($this->perubahan),
            $this->perubahan,
        ));

        return [
            'judul' => 'Jadwal uji diperbarui',
            'pesan' => "Admin LSP memperbarui jadwal skema {$j->skema->judul} pada {$j->tanggalLengkap()}: {$daftar}.",
            'url' => route('asesor.penugasan.show', $this->penugasan, absolute: false),
            'tipe' => 'info',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $j = $this->penugasan->jadwal;
        $rincian = [
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Hari/tanggal' => $j->tanggalLengkap(),
            'Waktu' => $j->waktu(),
            'TUK' => $j->tuk->nama,
        ];

        foreach ($this->perubahan as $label => [$lama, $baru]) {
            $rincian["{$label} (sebelumnya)"] = $lama ?? '-';
            $rincian["{$label} (sekarang)"] = $baru ?? '-';
        }

        return $rincian;
    }

    protected function teksTombol(): string
    {
        return 'Lihat Penugasan';
    }
}
