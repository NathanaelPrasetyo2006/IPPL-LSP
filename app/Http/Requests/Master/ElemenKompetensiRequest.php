<?php

namespace App\Http\Requests\Master;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Seluruh elemen satu unit kompetensi beserta pertanyaan asesmen mandiri (FR-APL-02), dikirim sekaligus.
 */
class ElemenKompetensiRequest extends FormRequest
{
    public const MAKS_ELEMEN = 30;

    public const MAKS_PERTANYAAN = 30;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'elemen' => ['present', 'array', 'max:'.self::MAKS_ELEMEN],
            'elemen.*' => ['array:id_elemen,nama,pertanyaan'],
            // Elemen lama dikenali dari id-nya supaya jawaban asesi pada elemen itu tidak ikut hilang.
            'elemen.*.id_elemen' => ['nullable', 'integer', 'distinct'],
            'elemen.*.nama' => ['required', 'string', 'max:255'],
            'elemen.*.pertanyaan' => ['required', 'array', 'min:1', 'max:'.self::MAKS_PERTANYAAN],
            'elemen.*.pertanyaan.*' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'elemen.*.nama' => 'nama elemen',
            'elemen.*.pertanyaan' => 'daftar pertanyaan',
            'elemen.*.pertanyaan.*' => 'pertanyaan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'elemen.max' => 'Maksimal '.self::MAKS_ELEMEN.' elemen per unit kompetensi.',
            'elemen.*.pertanyaan.required' => 'Isi minimal satu pertanyaan untuk elemen ini.',
            'elemen.*.pertanyaan.min' => 'Isi minimal satu pertanyaan untuk elemen ini.',
            'elemen.*.pertanyaan.max' => 'Maksimal '.self::MAKS_PERTANYAAN.' pertanyaan per elemen.',
        ];
    }

    /**
     * Nomor yang ikut ditempel dari dokumen (mis. "1. Melaksanakan ..." atau "1.2 Apakah ...") dibuang,
     * karena nomor elemen dan pertanyaan dibuat otomatis sesuai urutan. Pertanyaan kosong diabaikan.
     */
    protected function prepareForValidation(): void
    {
        $elemen = $this->input('elemen');

        if (! is_array($elemen)) {
            return;
        }

        $this->merge([
            'elemen' => array_map(function ($item) {
                if (! is_array($item)) {
                    return $item;
                }

                $pertanyaan = $item['pertanyaan'] ?? [];

                return [
                    ...$item,
                    'nama' => self::rapikan($item['nama'] ?? null),
                    'pertanyaan' => is_array($pertanyaan)
                        ? array_values(array_filter(array_map(fn ($teks) => self::rapikan($teks), $pertanyaan), fn ($teks) => $teks !== null))
                        : $pertanyaan,
                ];
            }, $elemen),
        ]);
    }

    private static function rapikan(mixed $teks): mixed
    {
        if (! is_string($teks)) {
            return $teks;
        }

        $teks = trim(preg_replace('/\s+/u', ' ', $teks));
        $teks = preg_replace('/^\d+(\.\d+)*\.?\s+/u', '', $teks);

        return $teks === '' ? null : $teks;
    }
}
