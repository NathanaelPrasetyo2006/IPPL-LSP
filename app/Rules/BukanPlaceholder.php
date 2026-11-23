<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Menolak isi template import yang belum diganti, mis. "<kode skema 1>" atau "<pertanyaan 2>".
 * Polanya sengaja spesifik supaya teks wajar seperti "<div>" pada soal web tetap diterima.
 */
class BukanPlaceholder implements ValidationRule
{
    private const POLA = '/^<\s*(?:(?:kode|nama|judul)[\s_]*(?:skema|unit|elemen)|pertanyaan)[\s_]*[\d.]*\s*>$/iu';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match(self::POLA, trim($value)) === 1) {
            $fail('Kolom :attribute masih berisi placeholder template. Ganti dengan data sebenarnya.');
        }
    }
}
