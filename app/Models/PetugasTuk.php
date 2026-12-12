<?php

namespace App\Models;

use App\Models\Concerns\PunyaKodeUrl;
use Database\Factories\PetugasTukFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Petugas yang mencatat presensi peserta (memindai E-ID Card) pada hari pelaksanaan di TUK yang ia pegang.
 * Satu petugas boleh memegang beberapa TUK dan satu TUK boleh punya beberapa petugas.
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
     * TUK yang dipegang petugas ini.
     *
     * @return BelongsToMany<Tuk, $this>
     */
    public function tuk(): BelongsToMany
    {
        return $this->belongsToMany(Tuk::class, 'petugas_tuk_lokasi', 'id_petugas_tuk', 'id_tuk');
    }

    /**
     * Petugas ini memegang TUK tersebut.
     */
    public function bertugasDi(int $idTuk): bool
    {
        return $this->relationLoaded('tuk')
            ? $this->tuk->contains('id_tuk', $idTuk)
            : $this->tuk()->whereKey($idTuk)->exists();
    }

    /**
     * Id TUK yang dipegang petugas ini.
     *
     * @return list<int>
     */
    public function idTuk(): array
    {
        return $this->tuk->pluck('id_tuk')->all();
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
