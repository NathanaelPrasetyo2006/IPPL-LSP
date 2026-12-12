<?php

namespace App\Models;

use App\Enums\StatusPermohonan;
use App\Enums\TujuanAsesmen;
use App\Models\Concerns\PunyaKodeUrl;
use Database\Factories\PermohonanSertifikasiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Formulir FR-APL-01 (Permohonan Sertifikasi Kompetensi).
 */
class PermohonanSertifikasi extends Model
{
    /** @use HasFactory<PermohonanSertifikasiFactory> */
    use HasFactory, PunyaKodeUrl;

    protected $table = 'permohonan_sertifikasi';

    protected $primaryKey = 'id_permohonan';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_data_diri',
        'id_periode',
        'id_skema',
        'id_tuk',
        'tujuan_asesmen',
        'tujuan_asesmen_lainnya',
        'status',
        'cek_dokumen',
        'catatan_verifikasi',
        'id_verifikator',
        'diverifikasi_pada',
    ];

    protected static function booted(): void
    {
        // Nomor formulir diturunkan dari id supaya pasti unik tanpa perlu mengunci tabel.
        static::created(function (PermohonanSertifikasi $permohonan) {
            $permohonan->forceFill([
                'nomor' => sprintf('APL-%s-%05d', $permohonan->created_at?->year ?? now()->year, $permohonan->id_permohonan),
            ])->saveQuietly();
        });
    }

    /**
     * @return BelongsTo<DataDiri, $this>
     */
    public function dataDiri(): BelongsTo
    {
        return $this->belongsTo(DataDiri::class, 'id_data_diri', 'id_data_diri');
    }

    /**
     * @return BelongsTo<PeriodePendaftaran, $this>
     */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePendaftaran::class, 'id_periode', 'id_periode');
    }

    /**
     * Skema tetap ditampilkan walau kemudian dihapus (soft delete) dari master data.
     *
     * @return BelongsTo<SkemaSertifikasi, $this>
     */
    public function skema(): BelongsTo
    {
        return $this->belongsTo(SkemaSertifikasi::class, 'id_skema', 'id_skema')->withTrashed();
    }

    /**
     * Lokasi uji pilihan asesi; tetap ditampilkan walau TUK-nya kemudian dihapus dari master data.
     *
     * @return BelongsTo<Tuk, $this>
     */
    public function tuk(): BelongsTo
    {
        return $this->belongsTo(Tuk::class, 'id_tuk', 'id_tuk')->withTrashed();
    }

    /**
     * @return HasMany<RiwayatLokasiPermohonan, $this>
     */
    public function riwayatLokasi(): HasMany
    {
        return $this->hasMany(RiwayatLokasiPermohonan::class, 'id_permohonan', 'id_permohonan')->orderBy('id_riwayat');
    }

    /**
     * @return HasMany<RiwayatStatusPermohonan, $this>
     */
    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(RiwayatStatusPermohonan::class, 'id_permohonan', 'id_permohonan')->orderBy('id_riwayat_status');
    }

    /**
     * Catat perubahan status ke riwayat. Status di tabel permohonan diubah oleh pemanggil.
     */
    public function catatStatus(StatusPermohonan $status, ?string $catatan, ?User $oleh): void
    {
        $this->riwayatStatus()->create([
            'status' => $status,
            'catatan' => $catatan,
            'id_user' => $oleh?->id_user,
        ]);
    }

    /**
     * Ganti lokasi uji sekaligus mencatat riwayatnya. Null mengosongkan lokasi (asesi perlu memilih ulang).
     */
    public function gantiLokasi(?int $idTuk, string $keterangan, ?User $oleh): void
    {
        $this->riwayatLokasi()->create([
            'id_tuk_lama' => $this->id_tuk,
            'id_tuk_baru' => $idTuk,
            'keterangan' => $keterangan,
            'id_user' => $oleh?->id_user,
        ]);

        $this->update(['id_tuk' => $idTuk]);
    }

    /**
     * Permohonan yang masih berjalan tetapi belum punya lokasi uji.
     */
    public function perluPilihLokasi(): bool
    {
        return $this->id_tuk === null && in_array($this->status->value, StatusPermohonan::aktif(), true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_verifikator', 'id_user');
    }

    /**
     * @return HasMany<DokumenPermohonan, $this>
     */
    public function dokumen(): HasMany
    {
        return $this->hasMany(DokumenPermohonan::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * Folder dokumen khusus permohonan ini, di dalam folder asesi.
     */
    public function folderDokumen(): string
    {
        return $this->dataDiri->folderDokumen()."/apl-01/{$this->nomor}";
    }

    /**
     * Formulir FR-APL-02 (asesmen mandiri), diisi setelah permohonan ini diterima.
     *
     * @return HasOne<AsesmenMandiri, $this>
     */
    public function asesmenMandiri(): HasOne
    {
        return $this->hasOne(AsesmenMandiri::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * E-ID Card peserta, terbit saat FR-APL-02 dikirim.
     *
     * @return HasOne<KartuPeserta, $this>
     */
    public function kartuPeserta(): HasOne
    {
        return $this->hasOne(KartuPeserta::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * Tempat peserta pada jadwal uji kompetensi (hasil plotting) beserta asesornya.
     *
     * @return HasOne<PesertaJadwal, $this>
     */
    public function pesertaJadwal(): HasOne
    {
        return $this->hasOne(PesertaJadwal::class, 'id_permohonan', 'id_permohonan');
    }

    /**
     * Asesor ini menilai peserta tersebut: penugasannya diterima dan jadwalnya sudah ditetapkan.
     * Dipakai untuk membuka akses asesor ke data asesmen pesertanya (APL-02, pas foto, dokumen).
     */
    public function dinilaiOleh(?Asesor $asesor): bool
    {
        if ($asesor === null) {
            return false;
        }

        $peserta = $this->pesertaJadwal()->with(['jadwal', 'penugasan'])->first();

        return $peserta !== null
            && $peserta->jadwal->isDefinitif()
            && $peserta->penugasan->isDiterima()
            && $peserta->penugasan->id_asesor === $asesor->id_asesor;
    }

    /**
     * Peserta ini terjadwal (jadwal definitif) di salah satu TUK yang dipegang petugas, mis. supaya petugas
     * bisa mencocokkan pas foto saat presensi.
     */
    public function dipresensiOleh(?PetugasTuk $petugas): bool
    {
        if ($petugas === null) {
            return false;
        }

        $jadwal = $this->pesertaJadwal()->with('jadwal')->first()?->jadwal;

        return $jadwal !== null && $jadwal->isDefinitif() && $petugas->bertugasDi($jadwal->id_tuk);
    }

    /**
     * Peserta yang lolos APL-01 boleh membuka formulir asesmen mandiri.
     */
    public function bisaIsiApl02(): bool
    {
        return $this->status === StatusPermohonan::Diterima;
    }

    public function sudahDiputuskan(): bool
    {
        return $this->status !== StatusPermohonan::Diajukan;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusPermohonan::class,
            'tujuan_asesmen' => TujuanAsesmen::class,
            'cek_dokumen' => 'array',
            'diverifikasi_pada' => 'datetime',
        ];
    }
}
