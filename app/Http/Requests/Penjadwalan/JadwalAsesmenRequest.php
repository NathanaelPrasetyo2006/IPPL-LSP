<?php

namespace App\Http\Requests\Penjadwalan;

use App\Models\JadwalAsesmen;
use App\Models\PeriodePendaftaran;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JadwalAsesmenRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $periode = PeriodePendaftaran::query()->find($this->integer('id_periode'));
        $idSkema = $this->integer('id_skema');

        return [
            'id_periode' => ['required', 'integer', Rule::exists('periode_pendaftaran', 'id_periode')],
            // Skema harus dibuka pada periode, dan TUK harus menjadi lokasi skema itu pada periode tersebut.
            'id_skema' => ['required', 'integer', Rule::in($periode?->skema()->pluck('skema_sertifikasi.id_skema')->all() ?? [])],
            'id_tuk' => ['required', 'integer', Rule::in($periode?->lokasiSkema($idSkema)->pluck('id_tuk')->all() ?? [])],
            // Jadwal yang sudah ditawarkan ke asesor tidak bisa diubah tanggalnya, jadi aturan "mulai hari ini" tidak berlaku lagi.
            'tanggal' => ['required', 'date', ...($this->identitasTerkunci() ? [] : ['after_or_equal:'.JadwalAsesmen::hariIni()->toDateString()])],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:500'],
            'ruang' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'id_periode' => 'periode',
            'id_skema' => 'skema',
            'id_tuk' => 'lokasi TUK',
            'tanggal' => 'tanggal uji',
            'jam_mulai' => 'jam mulai',
            'jam_selesai' => 'jam selesai',
            'kuota' => 'kuota peserta',
            'ruang' => 'ruang',
            'keterangan' => 'keterangan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_periode.required' => 'Pilih periode pendaftaran.',
            'id_skema.required' => 'Pilih skema yang diujikan.',
            'id_skema.in' => 'Skema ini tidak dibuka pada periode yang dipilih.',
            'id_tuk.required' => 'Pilih lokasi TUK.',
            'id_tuk.in' => 'TUK ini bukan lokasi uji skema tersebut pada periode yang dipilih.',
            'tanggal.after_or_equal' => 'Tanggal uji tidak boleh sebelum hari ini.',
            'jam_mulai.date_format' => 'Format jam mulai harus JJ:MM.',
            'jam_selesai.date_format' => 'Format jam selesai harus JJ:MM.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'kuota.max' => 'Kuota peserta maksimal 500.',
        ];
    }

    /**
     * Jadwal yang sedang diubah sudah punya penawaran aktif ke asesor.
     */
    public function identitasTerkunci(): bool
    {
        $jadwal = $this->route('jadwal');

        return $jadwal instanceof JadwalAsesmen && $jadwal->identitasTerkunci();
    }

    protected function prepareForValidation(): void
    {
        // Input type="time" di sebagian browser mengirim detik ("08:00:00").
        $jam = fn ($value) => is_string($value) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) ? substr($value, 0, 5) : $value;

        $this->merge([
            'jam_mulai' => $jam($this->jam_mulai),
            'jam_selesai' => $jam($this->jam_selesai),
            'ruang' => is_string($this->ruang) ? (trim($this->ruang) ?: null) : $this->ruang,
        ]);
    }
}
