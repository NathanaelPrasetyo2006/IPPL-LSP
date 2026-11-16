<?php

namespace App\Notifications;

/**
 * Pemberitahuan untuk asesor bahwa admin mengubah data akunnya (nama, no. registrasi, atau email login).
 * Bila email login diganti, email lama juga dikabari supaya pemilik akun tahu bila itu bukan permintaannya.
 */
class DataAkunAsesorDiperbarui extends NotifikasiAplikasi
{
    /**
     * @param  array<string, array{0: string|null, 1: string|null}>  $perubahan  label => [nilai lama, nilai baru]
     */
    public function __construct(private readonly array $perubahan) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'judul' => 'Data akun asesor diperbarui',
            'pesan' => 'Admin LSP memperbarui data akun asesor Anda: '.implode(', ', array_map('mb_strtolower', array_keys($this->perubahan))).'. Hubungi admin LSP bila perubahan ini tidak sesuai.',
            'url' => route('asesor.biodata.edit', absolute: false),
            'tipe' => 'info',
        ];
    }

    protected function rincian(object $notifiable): array
    {
        $rincian = [];

        foreach ($this->perubahan as $label => [$lama, $baru]) {
            $rincian["{$label} (sebelumnya)"] = $lama;
            $rincian["{$label} (sekarang)"] = $baru;
        }

        return $rincian;
    }

    protected function teksTombol(): string
    {
        return 'Lihat Biodata';
    }
}
