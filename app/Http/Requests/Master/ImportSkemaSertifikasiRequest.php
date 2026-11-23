<?php

namespace App\Http\Requests\Master;

use App\Models\SkemaSertifikasi;
use App\Rules\BukanPlaceholder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Isi file import skema & unit kompetensi. File Excel/ODS/CSV dibaca di browser,
 * jadi yang diterima di sini sudah berupa daftar baris; isinya tetap divalidasi ulang.
 */
class ImportSkemaSertifikasiRequest extends FormRequest
{
    public const MAKS_SKEMA = 1000;

    public const MAKS_UNIT = 10000;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'skema' => ['present', 'array', 'max:'.self::MAKS_SKEMA],
            'skema.*' => ['array:nomor,judul'],
            'skema.*.nomor' => ['required', 'string', 'max:100', 'not_regex:/\s/u', 'distinct', new BukanPlaceholder],
            // Boleh kosong bila skema sudah terdaftar; skema baru wajib bernama (dicek di after()).
            'skema.*.judul' => ['nullable', 'string', 'max:255', new BukanPlaceholder],

            'unit' => ['present', 'array', 'max:'.self::MAKS_UNIT],
            'unit.*' => ['array:nomor_skema,kode,judul'],
            'unit.*.nomor_skema' => ['required', 'string', 'max:100', new BukanPlaceholder],
            'unit.*.kode' => ['required', 'string', 'max:100', 'not_regex:/\s/u', new BukanPlaceholder],
            'unit.*.judul' => ['required', 'string', 'max:255', new BukanPlaceholder],
        ];
    }

    /**
     * Pemeriksaan yang butuh data di database: skema rujukan unit harus ada,
     * dan skema baru harus punya nama.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $skema = collect($this->input('skema'));
                $unit = collect($this->input('unit'));

                if ($skema->isEmpty() && $unit->isEmpty()) {
                    $validator->errors()->add('import', 'File tidak berisi data skema maupun unit kompetensi.');

                    return;
                }

                $nomorDiFile = $skema->pluck('nomor')->all();
                $nomorTerdaftar = $skema->pluck('nomor')
                    ->merge($unit->pluck('nomor_skema'))
                    ->unique()
                    ->chunk(500)
                    ->flatMap(fn ($nomor) => SkemaSertifikasi::query()->whereIn('nomor', $nomor->values())->pluck('nomor'))
                    ->all();

                foreach ($skema as $index => $baris) {
                    if (blank($baris['judul'] ?? null) && ! in_array($baris['nomor'], $nomorTerdaftar, true)) {
                        $validator->errors()->add("skema.{$index}.judul", "Nama skema {$baris['nomor']} wajib diisi karena skema ini belum terdaftar.");
                    }
                }

                $sudahAda = [];

                foreach ($unit as $index => $baris) {
                    if (! in_array($baris['nomor_skema'], [...$nomorDiFile, ...$nomorTerdaftar], true)) {
                        $validator->errors()->add("unit.{$index}.nomor_skema", "Skema {$baris['nomor_skema']} untuk unit {$baris['kode']} tidak ada di file maupun di sistem.");
                    }

                    $kunci = "{$baris['nomor_skema']}|{$baris['kode']}";

                    if (isset($sudahAda[$kunci])) {
                        $validator->errors()->add("unit.{$index}.kode", "Unit {$baris['kode']} muncul lebih dari sekali di skema {$baris['nomor_skema']}.");
                    }

                    $sudahAda[$kunci] = true;
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'skema.*.nomor' => 'kode skema',
            'skema.*.judul' => 'nama skema',
            'unit.*.nomor_skema' => 'kode skema',
            'unit.*.kode' => 'kode unit',
            'unit.*.judul' => 'judul unit',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'skema.max' => 'Maksimal '.self::MAKS_SKEMA.' skema dalam sekali import.',
            'unit.max' => 'Maksimal '.self::MAKS_UNIT.' unit kompetensi dalam sekali import.',
            'skema.*.nomor.not_regex' => 'Kode skema tidak boleh mengandung spasi.',
            'skema.*.nomor.distinct' => 'Kode skema :input muncul lebih dari sekali.',
            'unit.*.kode.not_regex' => 'Kode unit tidak boleh mengandung spasi.',
        ];
    }

    /**
     * Kode diseragamkan seperti di form tambah: tanpa spasi dan huruf besar. Nama dirapikan spasinya.
     */
    protected function prepareForValidation(): void
    {
        $kode = fn ($nilai) => is_string($nilai) ? mb_strtoupper(preg_replace('/\s+/u', '', $nilai)) : $nilai;
        $teks = fn ($nilai) => is_string($nilai) ? (trim(preg_replace('/\s+/u', ' ', $nilai)) ?: null) : $nilai;

        $rapikan = fn ($daftar, callable $baris) => is_array($daftar)
            ? array_map(fn ($item) => is_array($item) ? $baris($item) : $item, $daftar)
            : $daftar;

        $this->merge([
            'skema' => $rapikan($this->input('skema'), fn (array $item) => [
                ...$item,
                'nomor' => $kode($item['nomor'] ?? null),
                'judul' => $teks($item['judul'] ?? null),
            ]),
            'unit' => $rapikan($this->input('unit'), fn (array $item) => [
                ...$item,
                'nomor_skema' => $kode($item['nomor_skema'] ?? null),
                'kode' => $kode($item['kode'] ?? null),
                'judul' => $teks($item['judul'] ?? null),
            ]),
        ]);
    }
}
