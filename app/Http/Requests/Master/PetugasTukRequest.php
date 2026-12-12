<?php

namespace App\Http\Requests\Master;

use App\Models\PetugasTuk;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PetugasTukRequest extends FormRequest
{
    /**
     * Seperti akun asesor, password sementara dibuat sistem dan dikirim lewat email aktivasi.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var PetugasTuk|null $petugas */
        $petugas = $this->route('petugas_tuk');

        return [
            'nama' => ['required', 'string', 'max:255'],
            // Hanya TUK yang masih aktif; TUK yang sudah dihapus tidak lagi punya jadwal baru.
            'id_tuk' => ['required', 'integer', Rule::exists('tuk', 'id_tuk')->whereNull('deleted_at')],
            'no_telp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9]{8,15}$/'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($petugas?->id_user, 'id_user'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama petugas',
            'id_tuk' => 'TUK',
            'no_telp' => 'no. telepon',
            'email' => 'email',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_tuk.required' => 'Pilih TUK tempat petugas bertugas.',
            'id_tuk.exists' => 'TUK yang dipilih tidak ditemukan atau sudah dihapus.',
            'no_telp.regex' => 'No. telepon hanya berisi angka (8–15 digit), boleh diawali +.',
            'email.unique' => 'Email :input sudah terdaftar sebagai akun lain.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nama' => is_string($this->nama) ? trim($this->nama) : $this->nama,
            // Spasi dan tanda hubung yang biasa dipakai saat mengetik nomor dibuang.
            'no_telp' => is_string($this->no_telp) ? (preg_replace('/[\s\-().]/', '', $this->no_telp) ?: null) : $this->no_telp,
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
        ]);
    }
}
