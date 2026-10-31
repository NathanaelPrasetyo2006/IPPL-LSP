<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pertanyaan asesmen mandiri, mis. "1.1 Apakah anda dapat mengidentifikasi ...".
 */
class Pertanyaan extends Model
{
    protected $table = 'pertanyaan';

    protected $primaryKey = 'id_pertanyaan';

    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_elemen',
        'nomor',
        'teks_pertanyaan',
        'urutan',
    ];

    /**
     * @return BelongsTo<Elemen, $this>
     */
    public function elemen(): BelongsTo
    {
        return $this->belongsTo(Elemen::class, 'id_elemen', 'id_elemen');
    }
}
