<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil plotting: satu peserta (permohonan APL-01) pada satu jadwal, dinilai oleh asesor penugasan tersebut.
 */
class PesertaJadwal extends Model
{
    protected $table = 'peserta_jadwal';

    protected $primaryKey = 'id_peserta_jadwal';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_jadwal',
        'id_permohonan',
        'id_penugasan',
    ];

    /**
     * @return BelongsTo<JadwalAsesmen, $this>
     */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(JadwalAsesmen::class, 'id_jadwal', 'id_jadwal');
    }

    /**
     * @return BelongsTo<PermohonanSertifikasi, $this>
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanSertifikasi::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * @return BelongsTo<PenugasanAsesor, $this>
     */
    public function penugasan(): BelongsTo
    {
        return $this->belongsTo(PenugasanAsesor::class, 'id_penugasan', 'id_penugasan');
    }
}
