<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Elemen kompetensi dalam satu unit. Asesi menilai dirinya (K/BK) per elemen pada FR-APL-02.
 */
class Elemen extends Model
{
    protected $table = 'elemen';

    protected $primaryKey = 'id_elemen';

    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_unit_kompetensi',
        'nama_elemen',
        'urutan',
    ];

    /**
     * @return BelongsTo<UnitKompetensi, $this>
     */
    public function unitKompetensi(): BelongsTo
    {
        return $this->belongsTo(UnitKompetensi::class, 'id_unit_kompetensi', 'id_unit_kompetensi');
    }

    /**
     * Daftar pertanyaan asesmen mandiri untuk elemen ini, urut 1.1, 1.2, dst.
     *
     * @return HasMany<Pertanyaan, $this>
     */
    public function pertanyaan(): HasMany
    {
        return $this->hasMany(Pertanyaan::class, 'id_elemen', 'id_elemen')->orderBy('urutan');
    }

    /**
     * @return HasMany<HasilElemen, $this>
     */
    public function hasil(): HasMany
    {
        return $this->hasMany(HasilElemen::class, 'id_elemen', 'id_elemen');
    }
}
