<?php

namespace App\Models;

use App\Enums\StatusJadwal;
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
     *
     * @return bool false bila penawaran sudah tidak menunggu (ditarik admin) atau jadwalnya sudah ditetapkan
     */
    public function terima(): bool
    {
        return $this->responsPenawaran([
            'status' => StatusPenugasan::Diterima->value,
            'direspons_pada' => now(),
            'nomor_surat_tugas' => sprintf('ST-%s-%05d', now()->year, $this->id_penugasan),
            'surat_tugas_terbit_pada' => now(),
        ]);
    }

    /**
     * @return bool false bila penawaran sudah tidak menunggu (ditarik admin) atau jadwalnya sudah ditetapkan
     */
    public function tolak(string $alasan): bool
    {
        return $this->responsPenawaran([
            'status' => StatusPenugasan::Ditolak->value,
            'alasan_penolakan' => $alasan,
            'direspons_pada' => now(),
        ]);
    }

    /**
     * Respons hanya tersimpan selama penawaran masih menunggu dan jadwalnya masih draf, diperiksa dalam satu
     * UPDATE supaya tidak menimpa penarikan penawaran atau penetapan jadwal oleh admin pada saat bersamaan.
     *
     * @param  array<string, mixed>  $nilai
     */
    private function responsPenawaran(array $nilai): bool
    {
        $berubah = self::query()
            ->whereKey($this->getKey())
            ->where('status', StatusPenugasan::Menunggu->value)
            ->whereHas('jadwal', fn ($query) => $query->where('status', StatusJadwal::Draf->value))
            ->update($nilai);

        $this->refresh();

        return $berubah > 0;
    }

    /**
     * Admin menarik penawaran atau membatalkan tugas yang sudah diterima.
     *
     * @return bool false bila asesor baru saja merespons sehingga statusnya sudah berubah
     */
    public function batalkan(StatusPenugasan $statusSemula): bool
    {
        $berubah = self::query()
            ->whereKey($this->getKey())
            ->where('status', $statusSemula->value)
            ->update(['status' => StatusPenugasan::Dibatalkan->value]);

        $this->refresh();

        return $berubah > 0;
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
