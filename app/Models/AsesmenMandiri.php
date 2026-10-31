<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Formulir FR-APL-02 (Asesmen Mandiri) milik satu permohonan APL-01 yang diterima.
 * Selama `diajukan_pada` kosong, isinya masih draf dan boleh diubah asesi.
 */
class AsesmenMandiri extends Model
{
    protected $table = 'asesmen_mandiri';

    protected $primaryKey = 'id_asesmen';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_permohonan',
        'id_skema',
        'id_asesor',
        'id_data_diri',
        'tuk',
        'tanggal_mulai',
        'tanggal_selesai',
        'diajukan_pada',
    ];

    /**
     * @return BelongsTo<PermohonanSertifikasi, $this>
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanSertifikasi::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * @return BelongsTo<Asesor, $this>
     */
    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Asesor::class, 'id_asesor', 'id_asesor');
    }

    /**
     * @return HasMany<HasilElemen, $this>
     */
    public function hasil(): HasMany
    {
        return $this->hasMany(HasilElemen::class, 'id_asesmen', 'id_asesmen');
    }

    public function sudahDiajukan(): bool
    {
        return $this->diajukan_pada !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'diajukan_pada' => 'datetime',
            'lanjut_portofolio' => 'boolean',
            'lanjut_uji_kompetensi' => 'boolean',
        ];
    }
}
