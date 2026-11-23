<?php

namespace App\Http\Requests\Master;

use App\Rules\BukanPlaceholder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isi file import elemen & pertanyaan asesmen mandiri (FR-APL-02). File dibaca di browser,
 * jadi yang diterima di sini sudah berupa daftar baris; isinya tetap divalidasi ulang.
 */
class ImportElemenKompetensiRequest extends FormRequest
{
    public const MAKS_BARIS = 10000;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'baris' => ['required', 'array', 'max:'.self::MAKS_BARIS],
            'baris.*' => ['array:kode_skema,kode_unit,nama_elemen,pertanyaan'],
            'baris.*.kode_skema' => ['required', 'string', 'max:100', new BukanPlaceholder],
            'baris.*.kode_unit' => ['required', 'string', 'max:100', new BukanPlaceholder],
            'baris.*.nama_elemen' => ['required', 'string', 'max:255', new BukanPlaceholder],
            'baris.*.pertanyaan' => ['required', 'string', 'max:2000', new BukanPlaceholder],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'baris.*.kode_skema' => 'kode_skema',
            'baris.*.kode_unit' => 'kode_unit',
            'baris.*.nama_elemen' => 'nama_elemen',
            'baris.*.pertanyaan' => 'pertanyaan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'baris.required' => 'File tidak berisi elemen dan pertanyaan.',
            'baris.max' => 'Maksimal '.self::MAKS_BARIS.' baris dalam sekali import.',
        ];
    }

    /**
     * Kode diseragamkan seperti import skema; nomor yang ikut ditempel pada nama elemen
     * dan pertanyaan dibuang seperti di form elemen.
     */
    protected function prepareForValidation(): void
    {
        $baris = $this->input('baris');

        if (! is_array($baris)) {
            return;
        }

        $kode = fn ($nilai) => is_string($nilai) ? mb_strtoupper(preg_replace('/\s+/u', '', $nilai)) : $nilai;

        $this->merge([
            'baris' => array_map(fn ($item) => is_array($item) ? [
                ...$item,
                'kode_skema' => $kode($item['kode_skema'] ?? null),
                'kode_unit' => $kode($item['kode_unit'] ?? null),
                'nama_elemen' => ElemenKompetensiRequest::rapikan($item['nama_elemen'] ?? null),
                'pertanyaan' => ElemenKompetensiRequest::rapikan($item['pertanyaan'] ?? null),
            ] : $item, $baris),
        ]);
    }
}
