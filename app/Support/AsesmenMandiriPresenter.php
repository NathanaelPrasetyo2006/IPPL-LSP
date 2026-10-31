<?php

namespace App\Support;

use App\Enums\JenisDokumen;
use App\Models\Elemen;
use App\Models\HasilElemen;
use App\Models\KartuPeserta;
use App\Models\PermohonanSertifikasi;
use App\Models\UnitKompetensi;
use Illuminate\Support\Collection;

/**
 * Bentuk data FR-APL-02 (Asesmen Mandiri) dan E-ID Card untuk halaman asesi maupun admin.
 */
class AsesmenMandiriPresenter
{
    /**
     * Unit kompetensi skema beserta elemen dan pertanyaannya, sesuai urutan di master data.
     *
     * @return Collection<int, UnitKompetensi>
     */
    public static function unitSkema(PermohonanSertifikasi $p): Collection
    {
        return $p->skema->unitKompetensi()
            ->with('elemen.pertanyaan')
            ->orderBy('urutan')
            ->orderBy('kode')
            ->get();
    }

    /**
     * Kode unit yang belum punya elemen, atau punya elemen tanpa pertanyaan.
     * APL-02 baru bisa diisi setelah semuanya disiapkan admin.
     *
     * @param  Collection<int, UnitKompetensi>  $unit
     * @return list<string>
     */
    public static function unitBelumSiap(Collection $unit): array
    {
        return $unit
            ->filter(fn (UnitKompetensi $u) => $u->elemen->isEmpty() || $u->elemen->contains(fn (Elemen $e) => $e->pertanyaan->isEmpty()))
            ->pluck('kode')
            ->values()
            ->all();
    }

    /**
     * Ringkasan keadaan APL-02 untuk halaman detail permohonan.
     *
     * @return array<string, mixed>|null
     */
    public static function ringkas(PermohonanSertifikasi $p): ?array
    {
        if (! $p->bisaIsiApl02()) {
            return null;
        }

        $p->loadMissing(['asesmenMandiri', 'kartuPeserta']);
        $asesmen = $p->asesmenMandiri;

        return [
            'status' => match (true) {
                $asesmen === null => 'baru',
                $asesmen->sudahDiajukan() => 'terkirim',
                default => 'draf',
            },
            'diajukan_pada' => $asesmen?->diajukan_pada?->locale('id')->translatedFormat('d M Y H:i'),
            'kartu' => $p->kartuPeserta?->nomor,
        ];
    }

    /**
     * Seluruh isi formulir FR-APL-02: kepala formulir, unit/elemen/pertanyaan, dan jawaban.
     *
     * @return array<string, mixed>
     */
    public static function formulir(PermohonanSertifikasi $p): array
    {
        $p->loadMissing(['dataDiri', 'skema', 'tuk', 'asesmenMandiri.hasil', 'asesmenMandiri.asesor', 'kartuPeserta']);

        $asesmen = $p->asesmenMandiri;
        $unit = self::unitSkema($p);
        $hasil = $asesmen?->hasil->keyBy('id_elemen') ?? collect();

        return [
            'permohonan' => $p->only(['ulid', 'nomor']),
            'kepala' => [
                'skema' => $p->skema->only(['judul', 'nomor']),
                // Setelah dikirim, nama TUK diambil dari salinan saat pengiriman.
                'tuk' => $asesmen?->tuk ?? $p->tuk?->nama,
                'asesor' => $asesmen?->asesor?->nama,
                'no_reg_asesor' => $asesmen?->asesor?->no_reg,
                'peserta' => $p->dataDiri->nama_lengkap,
                'kode_asesi' => $p->dataDiri->kode_asesi,
                'tanggal' => $asesmen?->tanggal_mulai
                    ? collect([$asesmen->tanggal_mulai, $asesmen->tanggal_selesai])->filter()->map->locale('id')->map->translatedFormat('d F Y')->unique()->implode(' – ')
                    : null,
            ],
            'unit' => $unit->map(fn (UnitKompetensi $u) => [
                'id_unit_kompetensi' => $u->id_unit_kompetensi,
                'kode' => $u->kode,
                'judul' => $u->judul,
                'elemen' => $u->elemen->map(fn (Elemen $e) => [
                    'id_elemen' => $e->id_elemen,
                    'nomor' => $e->urutan,
                    'nama' => $e->nama_elemen,
                    'pertanyaan' => $e->pertanyaan->map->only(['nomor', 'teks_pertanyaan'])->values(),
                ])->values(),
            ])->values(),
            // Objek (bukan array) supaya kunci id_elemen tetap utuh di JSON.
            'jawaban' => (object) $hasil->map(fn (HasilElemen $h) => [
                'penilaian' => $h->penilaian,
                'bukti' => $h->bukti_kompetensi,
                'v' => $h->v,
                'a' => $h->a,
                't' => $h->t,
                'm' => $h->m,
            ])->all(),
            'status' => self::ringkas($p)['status'] ?? 'baru',
            'diajukan_pada' => $asesmen?->diajukan_pada?->locale('id')->translatedFormat('d F Y H:i'),
            'rekomendasi' => $asesmen ? [
                'catatan' => $asesmen->rekomendasi_lanjut,
                'portofolio' => $asesmen->lanjut_portofolio,
                'uji_kompetensi' => $asesmen->lanjut_uji_kompetensi,
            ] : null,
            'kartu' => $p->kartuPeserta?->nomor,
            'unit_belum_siap' => self::unitBelumSiap($unit),
        ];
    }

    /**
     * Data yang dicetak pada E-ID Card.
     *
     * @return array<string, mixed>
     */
    public static function kartu(KartuPeserta $kartu): array
    {
        $p = $kartu->permohonan;
        $p->loadMissing(['dataDiri.user', 'skema', 'periode', 'tuk', 'asesmenMandiri']);
        $d = $p->dataDiri;

        return [
            'nomor' => $kartu->nomor,
            'nama' => $d->nama_lengkap,
            'kode_asesi' => $d->kode_asesi,
            'skema' => $p->skema->judul,
            'nomor_skema' => $p->skema->nomor,
            'tuk' => $p->asesmenMandiri?->tuk ?? $p->tuk?->nama,
            'periode' => $p->periode?->nama,
            'nomor_permohonan' => $p->nomor,
            'foto_url' => $d->file_pas_foto ? route('dokumen.permohonan', [$p, JenisDokumen::PasFoto->value]) : null,
            // Tanggal pada kartu selalu berbahasa Indonesia, terlepas dari APP_LOCALE.
            'diterbitkan' => $kartu->diterbitkan_pada->locale('id')->translatedFormat('d F Y'),
            'url_verifikasi' => $kartu->urlVerifikasi(),
            'berlaku' => $kartu->berlaku(),
        ];
    }
}
