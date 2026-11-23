<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ElemenKompetensiRequest;
use App\Http\Requests\Master\ImportElemenKompetensiRequest;
use App\Models\Elemen;
use App\Models\Pertanyaan;
use App\Models\SkemaSertifikasi;
use App\Models\UnitKompetensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Import elemen & pertanyaan asesmen mandiri (FR-APL-02) ke unit kompetensi yang sudah terdaftar.
 *
 * Elemen dikenali dari namanya di dalam unit. Pertanyaan yang belum ada ditambahkan di belakang
 * pertanyaan lama; data yang tidak ada di file dibiarkan, jadi jawaban asesi tidak terganggu.
 */
class ImportElemenKompetensiController extends Controller
{
    /**
     * @throws ValidationException
     */
    public function __invoke(ImportElemenKompetensiRequest $request): RedirectResponse
    {
        /** @var list<array{kode_skema: string, kode_unit: string, nama_elemen: string, pertanyaan: string}> $baris */
        $baris = array_values($request->validated('baris'));

        $skema = SkemaSertifikasi::query()
            ->whereIn('nomor', array_values(array_unique(array_column($baris, 'kode_skema'))))
            ->with('unitKompetensi.elemen.pertanyaan')
            ->get()
            ->keyBy('nomor');

        $rencana = [];
        $masalah = [];
        $dilewati = 0;

        // Seluruh file diperiksa dulu tanpa menulis, supaya semua masalah bisa dilaporkan sekaligus.
        foreach ($baris as $index => $item) {
            $induk = $skema->get($item['kode_skema']);

            if (! $induk) {
                $masalah["skema|{$item['kode_skema']}"] ??= ["baris.{$index}.kode_skema", "Skema {$item['kode_skema']} belum terdaftar. Import skema dan unitnya terlebih dahulu."];

                continue;
            }

            $kunciUnit = "{$item['kode_skema']}|{$item['kode_unit']}";

            if (! isset($rencana[$kunciUnit])) {
                $unit = $induk->unitKompetensi->first(fn (UnitKompetensi $u) => mb_strtoupper($u->kode) === $item['kode_unit']);

                if (! $unit) {
                    $masalah["unit|{$kunciUnit}"] ??= ["baris.{$index}.kode_unit", "Unit {$item['kode_unit']} tidak ada di skema {$item['kode_skema']}."];

                    continue;
                }

                $rencana[$kunciUnit] = self::rencanaUnit($unit);
            }

            $kunciElemen = self::kunci($item['nama_elemen']);

            if (! isset($rencana[$kunciUnit]['elemen'][$kunciElemen])) {
                if ($rencana[$kunciUnit]['jumlah'] >= ElemenKompetensiRequest::MAKS_ELEMEN) {
                    $masalah["batas-elemen|{$kunciUnit}"] ??= ["baris.{$index}.nama_elemen", "Unit {$item['kode_unit']} melebihi batas ".ElemenKompetensiRequest::MAKS_ELEMEN.' elemen.'];

                    continue;
                }

                $rencana[$kunciUnit]['jumlah']++;
                $rencana[$kunciUnit]['elemen'][$kunciElemen] = ['model' => null, 'nama' => $item['nama_elemen'], 'urutan' => 0, 'jumlah' => 0, 'teks' => [], 'baru' => []];
            }

            $elemen = &$rencana[$kunciUnit]['elemen'][$kunciElemen];
            $kunciTeks = self::kunci($item['pertanyaan']);

            if (isset($elemen['teks'][$kunciTeks])) {
                $dilewati++;
            } elseif ($elemen['jumlah'] >= ElemenKompetensiRequest::MAKS_PERTANYAAN) {
                $masalah["batas-pertanyaan|{$kunciUnit}|{$kunciElemen}"] ??= ["baris.{$index}.pertanyaan", "Elemen \"{$elemen['nama']}\" melebihi batas ".ElemenKompetensiRequest::MAKS_PERTANYAAN.' pertanyaan.'];
            } else {
                $elemen['teks'][$kunciTeks] = true;
                $elemen['jumlah']++;
                $elemen['baru'][] = $item['pertanyaan'];
            }

            unset($elemen);
        }

        if ($masalah !== []) {
            throw ValidationException::withMessages(array_column($masalah, 1, 0));
        }

        $hasil = DB::transaction(fn () => self::simpan($rencana));

        return back()->with('success', self::ringkasan($hasil['elemen'], $hasil['pertanyaan'], $dilewati));
    }

    /**
     * Keadaan unit saat ini sebagai titik awal penambahan.
     *
     * @return array<string, mixed>
     */
    private static function rencanaUnit(UnitKompetensi $unit): array
    {
        $elemen = [];

        foreach ($unit->elemen as $item) {
            $elemen[self::kunci($item->nama_elemen)] ??= [
                'model' => $item,
                'nama' => $item->nama_elemen,
                'urutan' => (int) $item->pertanyaan->max('urutan'),
                'jumlah' => $item->pertanyaan->count(),
                'teks' => $item->pertanyaan->mapWithKeys(fn (Pertanyaan $p) => [self::kunci($p->teks_pertanyaan) => true])->all(),
                'baru' => [],
            ];
        }

        return [
            'unit' => $unit,
            'elemen' => $elemen,
            'jumlah' => $unit->elemen->count(),
            'urutan' => (int) $unit->elemen->max('urutan'),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $rencana
     * @return array{elemen: int, pertanyaan: int}
     */
    private static function simpan(array $rencana): array
    {
        $hasil = ['elemen' => 0, 'pertanyaan' => 0];

        foreach ($rencana as $unit) {
            $urutanElemen = $unit['urutan'];

            foreach ($unit['elemen'] as $item) {
                if ($item['baru'] === []) {
                    continue;
                }

                /** @var Elemen|null $elemen */
                $elemen = $item['model'];

                if (! $elemen) {
                    $elemen = $unit['unit']->elemen()->create(['nama_elemen' => $item['nama'], 'urutan' => ++$urutanElemen]);
                    $hasil['elemen']++;
                }

                $urutan = $item['urutan'];

                foreach ($item['baru'] as $teks) {
                    $urutan++;

                    $elemen->pertanyaan()->create([
                        'nomor' => "{$elemen->urutan}.{$urutan}",
                        'teks_pertanyaan' => $teks,
                        'urutan' => $urutan,
                    ]);
                    $hasil['pertanyaan']++;
                }
            }
        }

        return $hasil;
    }

    /** Nama elemen dan pertanyaan dianggap sama tanpa membedakan huruf besar/kecil. */
    private static function kunci(string $teks): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $teks)));
    }

    private static function ringkasan(int $elemen, int $pertanyaan, int $dilewati): string
    {
        if ($elemen === 0 && $pertanyaan === 0) {
            return 'Import selesai tanpa perubahan: semua pertanyaan di file sudah ada di sistem.';
        }

        $bagian = array_filter([
            $elemen ? "{$elemen} elemen baru" : null,
            $pertanyaan ? "{$pertanyaan} pertanyaan baru" : null,
            $dilewati ? "{$dilewati} pertanyaan dilewati karena sudah ada" : null,
        ]);

        return 'Import berhasil: '.implode(', ', $bagian).'.';
    }
}
