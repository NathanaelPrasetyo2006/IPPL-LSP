<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ElemenKompetensiRequest;
use App\Models\Elemen;
use App\Models\HasilElemen;
use App\Models\UnitKompetensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Elemen kompetensi dan daftar pertanyaan asesmen mandiri (FR-APL-02) per unit kompetensi.
 */
class ElemenKompetensiController extends Controller
{
    public function edit(UnitKompetensi $unit): Response
    {
        $unit->load(['skema', 'elemen.pertanyaan']);

        $terpakai = $this->elemenTerpakai($unit->elemen->pluck('id_elemen')->all());

        return Inertia::render('master/skema-sertifikasi/elemen', [
            'unit' => [
                ...$unit->only(['id_unit_kompetensi', 'ulid', 'kode', 'judul']),
                'skema' => $unit->skema?->only(['ulid', 'judul', 'nomor']),
            ],
            'elemen' => $unit->elemen->map(fn (Elemen $elemen) => [
                'id_elemen' => $elemen->id_elemen,
                'nama' => $elemen->nama_elemen,
                'pertanyaan' => $elemen->pertanyaan->pluck('teks_pertanyaan')->values(),
                // Sudah dijawab pada APL-02 yang terkirim, jadi tidak bisa dihapus.
                'terpakai' => in_array($elemen->id_elemen, $terpakai, true),
            ])->values(),
            'batas' => [
                'elemen' => ElemenKompetensiRequest::MAKS_ELEMEN,
                'pertanyaan' => ElemenKompetensiRequest::MAKS_PERTANYAAN,
            ],
        ]);
    }

    /**
     * Simpan seluruh elemen unit: elemen lama diperbarui, yang baru ditambahkan, yang tidak dikirim dihapus.
     * Pertanyaan setiap elemen ditulis ulang dan dinomori 1.1, 1.2, dst. sesuai urutan.
     *
     * @throws ValidationException
     */
    public function update(ElemenKompetensiRequest $request, UnitKompetensi $unit): RedirectResponse
    {
        $kiriman = $request->validated('elemen');
        $ada = $unit->elemen()->get()->keyBy('id_elemen');

        $idDikirim = collect($kiriman)->pluck('id_elemen')->filter()->map(fn ($id) => (int) $id);

        if ($idDikirim->diff($ada->keys())->isNotEmpty()) {
            return back()->with('error', 'Daftar elemen sudah berubah. Muat ulang halaman lalu ulangi perubahan Anda.');
        }

        $dihapus = $ada->keys()->diff($idDikirim)->values()->all();
        $terpakai = $this->elemenTerpakai($dihapus);

        if ($terpakai !== []) {
            $nama = $ada->only($terpakai)->pluck('nama_elemen')->implode('", "');

            throw ValidationException::withMessages([
                'elemen' => "Elemen \"{$nama}\" sudah dijawab peserta pada APL-02 yang terkirim, sehingga tidak bisa dihapus. Ubah namanya bila perlu.",
            ]);
        }

        DB::transaction(function () use ($unit, $kiriman, $ada, $dihapus) {
            // Jawaban draf pada elemen yang dihapus ikut terhapus (cascade).
            Elemen::query()->whereKey($dihapus)->delete();

            foreach (array_values($kiriman) as $index => $item) {
                $data = ['nama_elemen' => $item['nama'], 'urutan' => $index + 1];

                $elemen = isset($item['id_elemen'])
                    ? tap($ada->get((int) $item['id_elemen']))->update($data)
                    : $unit->elemen()->create($data);

                $elemen->pertanyaan()->delete();

                foreach ($item['pertanyaan'] as $nomor => $teks) {
                    $elemen->pertanyaan()->create([
                        'nomor' => ($index + 1).'.'.($nomor + 1),
                        'teks_pertanyaan' => $teks,
                        'urutan' => $nomor + 1,
                    ]);
                }
            }
        });

        return to_route('master.unit-kompetensi.elemen.edit', $unit)
            ->with('success', "Elemen dan pertanyaan unit {$unit->kode} berhasil disimpan.");
    }

    /**
     * Id elemen yang sudah dijawab pada APL-02 yang terkirim.
     *
     * @param  list<int>  $idElemen
     * @return list<int>
     */
    private function elemenTerpakai(array $idElemen): array
    {
        if ($idElemen === []) {
            return [];
        }

        return HasilElemen::query()
            ->whereIn('id_elemen', $idElemen)
            ->whereHas('asesmen', fn ($query) => $query->whereNotNull('diajukan_pada'))
            ->distinct()
            ->pluck('id_elemen')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
