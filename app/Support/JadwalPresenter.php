<?php

namespace App\Support;

use App\Enums\StatusJadwal;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PermohonanSertifikasi;

/**
 * Bentuk data jadwal uji kompetensi dan penugasan asesor untuk halaman admin, asesor, dan asesi.
 * Tanggal selalu berbahasa Indonesia, terlepas dari APP_LOCALE.
 */
class JadwalPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function jadwal(JadwalAsesmen $j): array
    {
        $j->loadMissing(['periode', 'skema', 'tuk']);

        return [
            'id_jadwal' => $j->id_jadwal,
            'ulid' => $j->ulid,
            'periode' => $j->periode?->only(['ulid', 'nama']),
            'skema' => $j->skema->only(['judul', 'nomor']),
            'tuk' => ['nama' => $j->tuk->nama, 'alamat' => $j->tuk->alamatLengkap()],
            'tanggal' => $j->tanggalLengkap(),
            'tanggal_singkat' => $j->tanggal->locale('id')->translatedFormat('D, d M Y'),
            'waktu' => $j->waktu(),
            'ruang' => $j->ruang,
            'keterangan' => $j->keterangan,
            'kuota' => $j->kuota,
            'status' => $j->status->value,
            'ditetapkan_pada' => $j->ditetapkan_pada?->locale('id')->translatedFormat('d M Y H:i'),
            'sudah_lewat' => $j->tanggal->lt(today()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function penugasan(PenugasanAsesor $p): array
    {
        $p->loadMissing('asesor');

        return [
            'id_penugasan' => $p->id_penugasan,
            'ulid' => $p->ulid,
            'status' => $p->status->value,
            'alasan_penolakan' => $p->alasan_penolakan,
            'dikirim_pada' => $p->dikirim_pada->locale('id')->translatedFormat('d M Y H:i'),
            'direspons_pada' => $p->direspons_pada?->locale('id')->translatedFormat('d M Y H:i'),
            'nomor_surat_tugas' => $p->nomor_surat_tugas,
            'surat_tugas_berlaku' => $p->suratTugasBerlaku(),
            'nomor_kelompok' => $p->nomor_kelompok,
            'ruang_kelompok' => $p->ruang_kelompok,
            'asesor' => [
                'id_asesor' => $p->asesor->id_asesor,
                'nama' => $p->asesor->nama,
                'no_reg' => $p->asesor->no_reg,
                'kode_asesor' => $p->asesor->kode_asesor,
            ],
        ];
    }

    /**
     * Jadwal definitif milik satu permohonan untuk halaman asesi; null bila belum ditetapkan.
     *
     * @return array<string, mixed>|null
     */
    public static function untukPeserta(PermohonanSertifikasi $permohonan): ?array
    {
        $permohonan->loadMissing(['pesertaJadwal.jadwal', 'pesertaJadwal.penugasan.asesor']);
        $peserta = $permohonan->pesertaJadwal;

        if ($peserta?->jadwal->status !== StatusJadwal::Definitif) {
            return null;
        }

        $penugasan = $peserta->penugasan->setRelation('jadwal', $peserta->jadwal);
        $asesor = $penugasan->asesor;

        return [
            ...self::jadwal($peserta->jadwal),
            'asesor' => ['nama' => $asesor->nama, 'no_reg' => $asesor->no_reg],
            'kelompok' => $penugasan->nomor_kelompok ? [
                'nama' => $penugasan->namaKelompok(),
                'nomor_urut' => $peserta->nomor_urut,
                'ruang' => $penugasan->ruang(),
            ] : null,
            'kehadiran' => [
                'status' => $peserta->kehadiran(),
                'jam' => $peserta->jamPresensi(),
                'metode' => $peserta->metode_presensi?->label(),
            ],
        ];
    }
}
