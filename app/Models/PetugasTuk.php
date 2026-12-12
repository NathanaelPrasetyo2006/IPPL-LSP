<?php

namespace App\Models;

use App\Models\Concerns\PunyaKodeUrl;
use Database\Factories\PetugasTukFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Petugas di satu TUK yang mencatat presensi peserta (memindai E-ID Card) pada hari pelaksanaan.
 */
class PetugasTuk extends Model
{
    /** @use HasFactory<PetugasTukFactory> */
    use HasFactory, PunyaKodeUrl;

    protected $table = 'petugas_tuk';

    protected $primaryKey = 'id_petugas_tuk';

    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_user',
        'id_tuk',
        'nama',
        'no_telp',
    ];

    /**
     * Akun login milik petugas ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * TUK tempat petugas bertugas.
     *
     * @return BelongsTo<Tuk, $this>
     */
    public function tuk(): BelongsTo
    {
        return $this->belongsTo(Tuk::class, 'id_tuk', 'id_tuk')->withTrashed();
    }

    /**
     * Petugas yang bisa bertugas: akunnya sudah diaktifkan lewat email dan tidak dinonaktifkan admin.
     *
     * @param  Builder<PetugasTuk>  $query
     */
    public function scopeSiapBertugas(Builder $query): void
    {
        $query->whereHas('user', fn (Builder $q) => $q->whereNotNull('email_verified_at')->whereNull('nonaktif_pada'));
    }
}
