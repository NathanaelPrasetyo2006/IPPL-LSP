<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jawaban asesi untuk satu elemen pada FR-APL-02: K/BK dan bukti kompetensi.
 * Kolom V, A, T, M diisi asesor saat meninjau bukti.
 */
class HasilElemen extends Model
{
    public const KOMPETEN = 'K';

    public const BELUM_KOMPETEN = 'BK';

    protected $table = 'hasil_elemen';

    protected $primaryKey = 'id_hasil';

    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_asesmen',
        'id_elemen',
        'penilaian',
        'bukti_kompetensi',
    ];

    /**
     * @return BelongsTo<AsesmenMandiri, $this>
     */
    public function asesmen(): BelongsTo
    {
        return $this->belongsTo(AsesmenMandiri::class, 'id_asesmen', 'id_asesmen');
    }

    /**
     * @return BelongsTo<Elemen, $this>
     */
    public function elemen(): BelongsTo
    {
        return $this->belongsTo(Elemen::class, 'id_elemen', 'id_elemen');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'v' => 'boolean',
            'a' => 'boolean',
            't' => 'boolean',
            'm' => 'boolean',
        ];
    }
}
