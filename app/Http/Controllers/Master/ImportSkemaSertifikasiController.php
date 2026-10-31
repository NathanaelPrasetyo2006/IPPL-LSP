<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ImportSkemaSertifikasiRequest;
use App\Models\SkemaSertifikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Import skema & unit kompetensi dari file Excel/ODS/CSV (satu file gabungan atau file terpisah).
 *
 * Kode yang sudah terdaftar diperbarui namanya, kode baru ditambahkan; data yang tidak ada
 * di file dibiarkan, jadi import tidak pernah menghapus apa pun.
 */
class ImportSkemaSertifikasiController extends Controller
{
    public function __invoke(ImportSkemaSertifikasiRequest $request): RedirectResponse
    {
        /** @var Collection<int, array{nomor: string, judul: string|null}> $skemaImport */
        $skemaImport = collect($request->validated('skema'));

        /** @var Collection<string, Collection<int, array{nomor_skema: string, kode: string, judul: string}>> $unitImport */
        $unitImport = collect($request->validated('unit'))->groupBy('nomor_skema');

        $hasil = DB::transaction(function () use ($skemaImport, $unitImport) {
            $hasil = ['skema_baru' => 0, 'skema_diperbarui' => 0, 'unit_baru' => 0, 'unit_diperbarui' => 0];

            $skema = $skemaImport->pluck('nomor')
                ->merge($unitImport->keys())
                ->unique()
                ->chunk(500)
                ->flatMap(fn ($nomor) => SkemaSertifikasi::query()->whereIn('nomor', $nomor->values())->get())
                ->keyBy('nomor');

            foreach ($skemaImport as $baris) {
                $ada = $skema->get($baris['nomor']);

                if (! $ada) {
                    $skema->put($baris['nomor'], SkemaSertifikasi::create($baris));
                    $hasil['skema_baru']++;
                } elseif (filled($baris['judul']) && $ada->judul !== $baris['judul']) {
                    $ada->update(['judul' => $baris['judul']]);
                    $hasil['skema_diperbarui']++;
                }
            }

            foreach ($unitImport as $nomor => $daftar) {
                /** @var SkemaSertifikasi $induk */
                $induk = $skema->get($nomor);
                $unitAda = $induk->unitKompetensi()->get()->keyBy('kode');

                // Unit baru menyusul di belakang unit yang sudah ada, sesuai urutan baris di file.
                $urutan = (int) $unitAda->max('urutan');

                foreach ($daftar as $baris) {
                    $ada = $unitAda->get($baris['kode']);

                    if (! $ada) {
                        $induk->unitKompetensi()->create([
                            'kode' => $baris['kode'],
                            'judul' => $baris['judul'],
                            'urutan' => ++$urutan,
                        ]);
                        $hasil['unit_baru']++;
                    } elseif ($ada->judul !== $baris['judul']) {
                        $ada->update(['judul' => $baris['judul']]);
                        $hasil['unit_diperbarui']++;
                    }
                }
            }

            return $hasil;
        });

        return back()->with('success', self::ringkasan($hasil));
    }

    /**
     * @param  array{skema_baru: int, skema_diperbarui: int, unit_baru: int, unit_diperbarui: int}  $hasil
     */
    private static function ringkasan(array $hasil): string
    {
        $bagian = array_filter([
            $hasil['skema_baru'] ? "{$hasil['skema_baru']} skema baru" : null,
            $hasil['skema_diperbarui'] ? "{$hasil['skema_diperbarui']} skema diperbarui" : null,
            $hasil['unit_baru'] ? "{$hasil['unit_baru']} unit kompetensi baru" : null,
            $hasil['unit_diperbarui'] ? "{$hasil['unit_diperbarui']} unit kompetensi diperbarui" : null,
        ]);

        return $bagian === []
            ? 'Import selesai tanpa perubahan: semua data di file sudah sama dengan data di sistem.'
            : 'Import berhasil: '.implode(', ', $bagian).'.';
    }
}
