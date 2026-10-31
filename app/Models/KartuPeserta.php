<?php

namespace App\Models;

use App\Enums\StatusPermohonan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * E-ID Card peserta asesmen. Terbit sekali per permohonan, otomatis saat FR-APL-02 dikirim.
 */
class KartuPeserta extends Model
{
    protected $table = 'kartu_peserta';

    protected $primaryKey = 'id_kartu';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_permohonan',
        'kode_verifikasi',
        'diterbitkan_pada',
    ];

    protected static function booted(): void
    {
        // Nomor kartu diturunkan dari id supaya pasti unik tanpa perlu mengunci tabel.
        static::created(function (KartuPeserta $kartu) {
            $kartu->forceFill([
                'nomor' => sprintf('EID-%s-%05d', $kartu->diterbitkan_pada->year, $kartu->id_kartu),
            ])->saveQuietly();
        });
    }

    /**
     * Terbitkan kartu untuk permohonan; bila sudah pernah terbit, kartu yang ada dipakai lagi.
     */
    public static function terbitkan(PermohonanSertifikasi $permohonan): self
    {
        return self::query()->firstOrCreate(
            ['id_permohonan' => $permohonan->id_permohonan],
            [
                'kode_verifikasi' => Str::lower(Str::random(32)),
                'diterbitkan_pada' => now(),
            ],
        );
    }

    /**
     * @return BelongsTo<PermohonanSertifikasi, $this>
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanSertifikasi::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * Alamat halaman cek keabsahan yang dikodekan di QR kartu.
     */
    public function urlVerifikasi(): string
    {
        return route('kartu-peserta.verifikasi', $this->kode_verifikasi);
    }

    /**
     * Kartu berlaku selama permohonannya masih diterima dan akun pesertanya tidak dinonaktifkan admin.
     */
    public function berlaku(): bool
    {
        $permohonan = $this->permohonan;

        return $permohonan?->status === StatusPermohonan::Diterima
            && $permohonan->dataDiri?->user?->dinonaktifkan_oleh === null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'diterbitkan_pada' => 'datetime',
        ];
    }
}
