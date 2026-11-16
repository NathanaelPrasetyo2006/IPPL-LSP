<?php

namespace App\Notifications;

use App\Models\JadwalAsesmen;

/**
 * Pemberitahuan untuk peserta dan asesor yang terjadwal di sebuah TUK bahwa admin mengubah
 * nama atau alamat TUK tersebut, supaya mereka tidak datang ke alamat lama.
 */
class LokasiTukDiperbarui extends NotifikasiAplikasi
{
    /**
     * @param  array<string, array{0: string|null, 1: string|null}>  $perubahan  label => [nilai lama, nilai baru]
     * @param  string  $url  Halaman jadwal milik penerima (permohonan peserta atau penugasan asesor).
     */
    public function __construct(
        private readonly JadwalAsesmen $jadwal,
        private readonly array $perubahan,
        private readonly string $url,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->jadwal;

        return [
            'judul' => 'Lokasi uji diperbarui',
            'pesan' => "Data lokasi uji skema {$j->skema->judul} pada {$j->tanggalLengkap()} diperbarui admin LSP. Lokasi sekarang: {$j->tuk->nama}, {$j->tuk->alamatLengkap()}.",
            'url' => $this->url,
            'tipe' => 'peringatan',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $j = $this->jadwal;
        $rincian = [
            'Skema' => "{$j->skema->judul} ({$j->skema->nomor})",
            'Hari/tanggal' => $j->tanggalLengkap(),
            'Waktu' => $j->waktu(),
            'Ruang' => $j->ruang,
        ];

        foreach ($this->perubahan as $label => [$lama, $baru]) {
            $rincian["{$label} TUK (sebelumnya)"] = $lama;
            $rincian["{$label} TUK (sekarang)"] = $baru;
        }

        return $rincian;
    }

    protected function teksTombol(): string
    {
        return 'Lihat Jadwal';
    }
}
