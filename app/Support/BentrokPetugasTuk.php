<?php

namespace App\Support;

use App\Models\JadwalAsesmen;
use App\Models\PetugasTuk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Jadwal bentrok bagi petugas yang memegang beberapa TUK: dua jadwal di TUK berbeda yang sama-sama
 * ia pegang, pada tanggal yang sama dan jamnya beririsan. Satu orang tidak bisa memindai di dua tempat
 * sekaligus, jadi salah satu TUK butuh petugas lain. Jadwal bersamaan di TUK yang sama bukan bentrok.
 *
 * Hanya jadwal hari ini dan yang akan datang (draf maupun definitif) yang diperiksa. Ini peringatan,
 * bukan larangan: TUK yang bersangkutan bisa saja punya petugas lain.
 */
final class BentrokPetugasTuk
{
    /**
     * @param  Collection<int, PetugasTuk>  $petugas
     * @return Collection<int, list<array{0: JadwalAsesmen, 1: JadwalAsesmen}>> id_petugas_tuk => pasangan jadwal yang bentrok
     */
    public static function hitung(Collection $petugas): Collection
    {
        $petugas = (new EloquentCollection($petugas->all()))->loadMissing('tuk:tuk.id_tuk,tuk.nama');

        $semuaTuk = $petugas->flatMap(fn (PetugasTuk $p) => $p->idTuk())->unique()->values();

        // Bentrok hanya mungkin bagi petugas yang memegang lebih dari satu TUK.
        if ($petugas->every(fn (PetugasTuk $p) => count($p->idTuk()) < 2) || $semuaTuk->isEmpty()) {
            return collect();
        }

        $jadwalPerTanggal = JadwalAsesmen::query()
            ->whereIn('id_tuk', $semuaTuk)
            ->whereDate('tanggal', '>=', JadwalAsesmen::hariIni())
            ->with(['skema:id_skema,judul', 'tuk:id_tuk,nama'])
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get()
            ->groupBy(fn (JadwalAsesmen $j) => $j->tanggal->toDateString());

        return $petugas
            ->mapWithKeys(function (PetugasTuk $p) use ($jadwalPerTanggal) {
                $tukSaya = $p->idTuk();
                $pasangan = [];

                foreach ($jadwalPerTanggal as $jadwal) {
                    $milikSaya = $jadwal->filter(fn (JadwalAsesmen $j) => in_array($j->id_tuk, $tukSaya, true))->values();

                    foreach ($milikSaya as $i => $a) {
                        foreach ($milikSaya->slice($i + 1) as $b) {
                            if ($a->id_tuk !== $b->id_tuk && self::beririsan($a, $b)) {
                                $pasangan[] = [$a, $b];
                            }
                        }
                    }
                }

                return [$p->id_petugas_tuk => $pasangan];
            })
            ->filter();
    }

    /**
     * Petugas siap bertugas di TUK jadwal ini yang juga memegang jadwal bersamaan di TUK lain; null bila
     * tidak ada. `tanpa_petugas_bebas` berarti semua petugas TUK ini bentrok, jadi tidak ada yang pasti hadir.
     *
     * @return array{petugas: list<array{nama: string, jadwal: list<array<string, string>>}>, tanpa_petugas_bebas: bool}|null
     */
    public static function untukJadwal(JadwalAsesmen $jadwal): ?array
    {
        if ($jadwal->sudahLewat()) {
            return null;
        }

        $petugas = $jadwal->tuk->petugas()->siapBertugas()->orderBy('nama')->get();
        $bentrok = self::perJadwal(self::hitung($petugas), $petugas)->get($jadwal->id_jadwal, []);

        if ($bentrok === []) {
            return null;
        }

        return [
            'petugas' => $bentrok,
            'tanpa_petugas_bebas' => count($bentrok) >= $petugas->count(),
        ];
    }

    /**
     * Jadwal di TUK lain milik petugas ini yang bersamaan dengan jadwal tersebut; null bila tidak ada.
     *
     * @return list<array<string, string>>|null
     */
    public static function jadwalLainPetugas(PetugasTuk $petugas, JadwalAsesmen $jadwal): ?array
    {
        if ($jadwal->sudahLewat()) {
            return null;
        }

        $petugas = collect([$petugas]);

        return self::perJadwal(self::hitung($petugas), $petugas)->get($jadwal->id_jadwal)[0]['jadwal'] ?? null;
    }

    /**
     * Hasil hitung() dibalik per jadwal: id_jadwal => petugas yang bentrok beserta jadwal lain yang menabraknya.
     *
     * @param  Collection<int, list<array{0: JadwalAsesmen, 1: JadwalAsesmen}>>  $hasil
     * @param  Collection<int, PetugasTuk>  $petugas
     * @return Collection<int, list<array{nama: string, jadwal: list<array<string, string>>}>>
     */
    public static function perJadwal(Collection $hasil, Collection $petugas): Collection
    {
        $nama = $petugas->pluck('nama', 'id_petugas_tuk');
        $perJadwal = [];

        foreach ($hasil as $idPetugas => $daftar) {
            foreach ($daftar as [$a, $b]) {
                $perJadwal[$a->id_jadwal][$idPetugas][] = self::ringkas($b);
                $perJadwal[$b->id_jadwal][$idPetugas][] = self::ringkas($a);
            }
        }

        return collect($perJadwal)->map(fn (array $perPetugas) => collect($perPetugas)
            ->map(fn (array $jadwal, int $idPetugas) => ['nama' => $nama->get($idPetugas), 'jadwal' => $jadwal])
            ->values()
            ->all());
    }

    /**
     * Petugas siap bertugas yang memegang salah satu TUK tersebut, dengan TUK-nya sudah dimuat.
     *
     * @param  Collection<int, int>|list<int>  $idTuk
     * @return Collection<int, PetugasTuk>
     */
    public static function petugasDiTuk(Collection|array $idTuk): Collection
    {
        return PetugasTuk::query()
            ->siapBertugas()
            ->whereHas('tuk', fn (Builder $q) => $q->whereIn('tuk.id_tuk', collect($idTuk)->all()))
            ->with('tuk:tuk.id_tuk,tuk.nama')
            ->get();
    }

    /**
     * Pasangan bentrok dalam bentuk siap tampil.
     *
     * @param  list<array{0: JadwalAsesmen, 1: JadwalAsesmen}>  $pasangan
     * @return list<array{tanggal: string, jadwal: list<array<string, string>>}>
     */
    public static function tampilkan(array $pasangan): array
    {
        return array_map(fn (array $p) => [
            'tanggal' => $p[0]->tanggal->locale('id')->translatedFormat('D, d M Y'),
            'jadwal' => [self::ringkas($p[0]), self::ringkas($p[1])],
        ], $pasangan);
    }

    /**
     * Kalimat singkat untuk pesan flash, mis. "Rina: Sen, 14 Des 2026 di TUK A dan TUK B".
     *
     * @param  list<array{0: JadwalAsesmen, 1: JadwalAsesmen}>  $pasangan
     */
    public static function kalimat(array $pasangan): string
    {
        return collect($pasangan)
            ->map(fn (array $p) => $p[0]->tanggal->locale('id')->translatedFormat('D, d M Y')." ({$p[0]->tuk->nama} {$p[0]->waktu()} dan {$p[1]->tuk->nama} {$p[1]->waktu()})")
            ->join('; ');
    }

    /**
     * @return array{ulid: string, tuk: string, waktu: string, skema: string}
     */
    private static function ringkas(JadwalAsesmen $jadwal): array
    {
        return [
            'ulid' => $jadwal->ulid,
            'tuk' => $jadwal->tuk->nama,
            'waktu' => $jadwal->waktu(),
            'skema' => $jadwal->skema->judul,
        ];
    }

    private static function beririsan(JadwalAsesmen $a, JadwalAsesmen $b): bool
    {
        return $a->jam_mulai < $b->jam_selesai && $b->jam_mulai < $a->jam_selesai;
    }
}
