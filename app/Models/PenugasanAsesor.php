<?php

namespace App\Models;

use App\Enums\StatusPenugasan;
use App\Models\Concerns\PunyaKodeUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penawaran tugas ke asesor untuk satu jadwal uji. Bila asesor menerima, surat tugasnya terbit otomatis.
 */
class PenugasanAsesor extends Model
{
    use PunyaKodeUrl;

    protected $table = 'penugasan_asesor';

    protected $primaryKey = 'id_penugasan';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_jadwal',
        'id_asesor',
        'status',
        'alasan_penolakan',
        'dikirim_pada',
        'direspons_pada',
    ];

    /**
     * @return BelongsTo<JadwalAsesmen, $this>
     */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(JadwalAsesmen::class, 'id_jadwal', 'id_jadwal');
    }

    /**
     * @return BelongsTo<Asesor, $this>
     */
    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Asesor::class, 'id_asesor', 'id_asesor');
    }

    /**
     * Peserta yang di-plot ke asesor ini pada jadwalnya.
     *
     * @return HasMany<PesertaJadwal, $this>
     */
    public function peserta(): HasMany
    {
        return $this->hasMany(PesertaJadwal::class, 'id_penugasan', 'id_penugasan');
    }

    /**
     * Kirim (ulang) penawaran. Penawaran yang pernah ditolak atau dibatalkan dipakai lagi barisnya.
     */
    public static function tawarkan(JadwalAsesmen $jadwal, Asesor $asesor): self
    {
        $penugasan = self::query()->firstOrNew(['id_jadwal' => $jadwal->id_jadwal, 'id_asesor' => $asesor->id_asesor]);

        $penugasan->fill([
            'status' => StatusPenugasan::Menunggu,
            'alasan_penolakan' => null,
            'dikirim_pada' => now(),
            'direspons_pada' => null,
        ])->forceFill([
            'nomor_surat_tugas' => null,
            'surat_tugas_terbit_pada' => null,
        ])->save();

        return $penugasan;
    }

    /**
     * Asesor menerima tugas; nomor surat tugas diturunkan dari id supaya pasti unik tanpa mengunci tabel.
     */
    public function terima(): void
    {
        $this->forceFill([
            'status' => StatusPenugasan::Diterima,
            'direspons_pada' => now(),
            'nomor_surat_tugas' => sprintf('ST-%s-%05d', now()->year, $this->id_penugasan),
            'surat_tugas_terbit_pada' => now(),
        ])->save();
    }

    public function tolak(string $alasan): void
    {
        $this->update([
            'status' => StatusPenugasan::Ditolak,
            'alasan_penolakan' => $alasan,
            'direspons_pada' => now(),
        ]);
    }

    public function isMenunggu(): bool
    {
        return $this->status === StatusPenugasan::Menunggu;
    }

    public function isDiterima(): bool
    {
        return $this->status === StatusPenugasan::Diterima;
    }

    /**
     * Mis. "Kelompok 2"; null selama jadwal belum ditetapkan.
     */
    public function namaKelompok(): ?string
    {
        return $this->nomor_kelompok ? "Kelompok {$this->nomor_kelompok}" : null;
    }

    /**
     * Ruang tempat kelompok ini diuji; bila tidak diatur khusus, sama dengan ruang jadwal.
     */
    public function ruang(): ?string
    {
        return $this->ruang_kelompok ?? $this->jadwal?->ruang;
    }

    /**
     * Surat tugas hanya sah selama penugasannya masih diterima.
     */
    public function suratTugasBerlaku(): bool
    {
        return $this->nomor_surat_tugas !== null && $this->isDiterima();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusPenugasan::class,
            'nomor_kelompok' => 'integer',
            'dikirim_pada' => 'datetime',
            'direspons_pada' => 'datetime',
            'surat_tugas_terbit_pada' => 'datetime',
        ];
    }
}
