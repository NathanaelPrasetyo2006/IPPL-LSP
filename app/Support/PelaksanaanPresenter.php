<?php

namespace App\Support;

use App\Enums\JenisDokumen;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Bentuk data kelompok dan peserta untuk halaman pelaksanaan asesmen & presensi (admin, petugas TUK, dan asesor).
 */
class PelaksanaanPresenter
{
    /**
     * Relasi yang dibutuhkan peserta() supaya tidak ada query per baris.
     *
     * @var list<string>
     */
    public const RELASI_PESERTA = [
        'permohonan.dataDiri.user',
        'permohonan.kartuPeserta',
        'penugasan.asesor',
    ];

    /**
     * @param  Collection<int, string>  $namaPencatat  id_user => nama tampilan, dari namaPencatat()
     * @return array<string, mixed>
     */
    public static function peserta(PesertaJadwal $p, AksesPelaksanaan $akses, Collection $namaPencatat): array
    {
        $permohonan = $p->permohonan;
        $dataDiri = $permohonan->dataDiri;
        $kartu = $permohonan->kartuPeserta?->setRelation('permohonan', $permohonan);
        $penugasan = $p->penugasan->setRelation('jadwal', $akses->jadwal);
        $p->setRelation('jadwal', $akses->jadwal);

        return [
            'ulid' => $permohonan->ulid,
            'nomor_permohonan' => $permohonan->nomor,
            'nama' => $dataDiri->nama_lengkap,
            'kode_asesi' => $dataDiri->kode_asesi,
            'nomor_kartu' => $kartu?->nomor,
            'alasan_kartu_tidak_berlaku' => $kartu ? $kartu->alasanTidakBerlaku() : 'Peserta belum memiliki E-ID Card.',
            'foto_url' => $dataDiri->file_pas_foto ? route('dokumen.permohonan', [$permohonan, JenisDokumen::PasFoto->value]) : null,
            'id_penugasan' => $p->id_penugasan,
            'kelompok' => $penugasan->namaKelompok(),
            'nomor_urut' => $p->nomor_urut,
            'ruang' => $penugasan->ruang(),
            'asesor' => $penugasan->asesor->nama,
            'kehadiran' => $p->kehadiran(),
            'jam_presensi' => $p->jamPresensi(),
            'metode_presensi' => $p->metode_presensi?->value,
            'pencatat' => $p->id_pencatat_presensi ? $namaPencatat->get($p->id_pencatat_presensi) : null,
            'keterangan_presensi' => $p->keterangan_presensi,
            // Petugas TUK hanya memeriksa identitas; APL-02 untuk admin dan asesor penilainya.
            'apl02_url' => match (true) {
                $akses->isAdmin() => route('pendaftaran.verifikasi.apl-02', $permohonan),
                $akses->isAsesor() => route('asesor.peserta.apl-02', $permohonan),
                default => null,
            },
        ];
    }

    /**
     * Ringkasan satu kelompok (asesor) pada jadwal.
     *
     * @param  Collection<int, PesertaJadwal>  $peserta  peserta kelompok ini
     * @return array<string, mixed>
     */
    public static function kelompok(PenugasanAsesor $penugasan, Collection $peserta): array
    {
        return [
            'id_penugasan' => $penugasan->id_penugasan,
            'ulid' => $penugasan->ulid,
            'nomor' => $penugasan->nomor_kelompok,
            'nama' => $penugasan->namaKelompok(),
            'ruang' => $penugasan->ruang(),
            'ruang_kelompok' => $penugasan->ruang_kelompok,
            'asesor' => ['nama' => $penugasan->asesor->nama, 'no_reg' => $penugasan->asesor->no_reg],
            'rekap' => self::rekap($peserta),
        ];
    }

    /**
     * @param  Collection<int, PesertaJadwal>  $peserta
     * @return array{total: int, hadir: int, tidak_hadir: int, belum: int}
     */
    public static function rekap(Collection $peserta): array
    {
        $kehadiran = $peserta->map(fn (PesertaJadwal $p) => $p->kehadiran())->countBy();

        return [
            'total' => $peserta->count(),
            'hadir' => $kehadiran->get('hadir', 0),
            'tidak_hadir' => $kehadiran->get('tidak_hadir', 0),
            'belum' => $kehadiran->get('belum', 0),
        ];
    }

    /**
     * Nama pencatat presensi; pencatatnya hanya segelintir petugas TUK/admin, jadi dimuat sekali saja.
     *
     * @param  Collection<int, PesertaJadwal>  $peserta
     * @return Collection<int, string>
     */
    public static function namaPencatat(Collection $peserta): Collection
    {
        $id = $peserta->pluck('id_pencatat_presensi')->filter()->unique()->values();

        return $id->isEmpty()
            ? collect()
            : User::query()->whereIn('id_user', $id)->get()->mapWithKeys(fn (User $u) => [$u->id_user => $u->namaTampilan()]);
    }
}
