<?php

namespace App\Models;

use App\Enums\StatusJadwal;
use App\Enums\StatusPenugasan;
use App\Enums\StatusPermohonan;
use App\Models\Concerns\PunyaKodeUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Jadwal uji kompetensi satu skema di satu TUK pada tanggal dan jam tertentu.
 *
 * Alurnya: admin menyusun draf → menawarkan penugasan ke asesor → asesor menerima (surat tugas terbit)
 * → admin mem-plot peserta ke asesor yang menerima → jadwal ditetapkan dan peserta diberi tahu.
 */
class JadwalAsesmen extends Model
{
    use PunyaKodeUrl;

    protected $table = 'jadwal_asesmen';

    protected $primaryKey = 'id_jadwal';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_periode',
        'id_skema',
        'id_tuk',
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'kuota',
        'ruang',
        'keterangan',
        'status',
        'ditetapkan_pada',
        'id_pembuat',
    ];

    /**
     * Kolom yang tidak boleh berubah lagi begitu ada asesor yang ditawari atau menerima tugas,
     * supaya isi surat tugas dan kesediaan asesor tetap sesuai.
     *
     * @var list<string>
     */
    public const KOLOM_TERKUNCI = ['id_periode', 'id_skema', 'id_tuk', 'tanggal', 'jam_mulai', 'jam_selesai'];

    /**
     * @var list<string>
     */
    private const ZONA_INDONESIA = ['Asia/Jakarta', 'Asia/Pontianak', 'Asia/Makassar', 'Asia/Jayapura'];

    /**
     * @return BelongsTo<PeriodePendaftaran, $this>
     */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePendaftaran::class, 'id_periode', 'id_periode');
    }

    /**
     * @return BelongsTo<SkemaSertifikasi, $this>
     */
    public function skema(): BelongsTo
    {
        return $this->belongsTo(SkemaSertifikasi::class, 'id_skema', 'id_skema')->withTrashed();
    }

    /**
     * @return BelongsTo<Tuk, $this>
     */
    public function tuk(): BelongsTo
    {
        return $this->belongsTo(Tuk::class, 'id_tuk', 'id_tuk')->withTrashed();
    }

    /**
     * @return HasMany<PenugasanAsesor, $this>
     */
    public function penugasan(): HasMany
    {
        return $this->hasMany(PenugasanAsesor::class, 'id_jadwal', 'id_jadwal');
    }

    /**
     * @return HasMany<PesertaJadwal, $this>
     */
    public function peserta(): HasMany
    {
        return $this->hasMany(PesertaJadwal::class, 'id_jadwal', 'id_jadwal');
    }

    public function isDraf(): bool
    {
        return $this->status === StatusJadwal::Draf;
    }

    public function isDefinitif(): bool
    {
        return $this->status === StatusJadwal::Definitif;
    }

    /**
     * Sudah ada penawaran yang menunggu atau diterima, sehingga KOLOM_TERKUNCI tidak boleh diubah.
     */
    public function identitasTerkunci(): bool
    {
        return $this->penugasan()->whereIn('status', StatusPenugasan::aktif())->exists();
    }

    /**
     * Permohonan yang boleh di-plot ke jadwal ini: skema, periode, dan lokasi uji sama, APL-01 diterima,
     * APL-02 sudah dikirim, akun peserta aktif, dan belum dijadwalkan di jadwal lain.
     *
     * @return Builder<PermohonanSertifikasi>
     */
    public function kandidatPeserta(): Builder
    {
        return PermohonanSertifikasi::query()
            ->where('id_periode', $this->id_periode)
            ->where('id_skema', $this->id_skema)
            ->where('id_tuk', $this->id_tuk)
            ->where('status', StatusPermohonan::Diterima)
            ->whereHas('asesmenMandiri', fn ($query) => $query->whereNotNull('diajukan_pada'))
            ->whereHas('dataDiri.user', fn ($query) => $query->whereNull('nonaktif_pada'))
            ->whereDoesntHave('pesertaJadwal', fn ($query) => $query->where('id_jadwal', '!=', $this->id_jadwal));
    }

    /**
     * Jadwal lain pada tanggal yang sama dan jamnya beririsan, beserta penawaran yang masih aktif.
     *
     * @return Collection<int, self>
     */
    public function jadwalBersamaan(): Collection
    {
        return self::query()
            ->whereKeyNot($this->id_jadwal)
            ->whereDate('tanggal', $this->tanggal)
            ->with(['skema', 'penugasan' => fn ($query) => $query->whereIn('status', StatusPenugasan::aktif())])
            ->get()
            ->filter(fn (self $lain) => $lain->jam_mulai < $this->jam_selesai && $this->jam_mulai < $lain->jam_selesai)
            ->values();
    }

    /**
     * Jadwal lain yang bertabrakan dan sudah ditawarkan/diterima asesor tersebut.
     *
     * @param  list<string>  $status  status penugasan yang dihitung (bagian dari StatusPenugasan::aktif())
     * @param  Collection<int, self>|null  $bersamaan  hasil jadwalBersamaan(), supaya tidak di-query ulang per asesor
     */
    public function bentrokUntuk(Asesor $asesor, array $status, ?Collection $bersamaan = null): ?self
    {
        return ($bersamaan ?? $this->jadwalBersamaan())->first(
            fn (self $lain) => $lain->penugasan->contains(
                fn (PenugasanAsesor $p) => $p->id_asesor === $asesor->id_asesor && in_array($p->status->value, $status, true),
            ),
        );
    }

    /**
     * Alasan asesor tidak bisa ditawari jadwal ini, atau null bila tersedia.
     *
     * @param  Collection<int, self>|null  $bersamaan  hasil jadwalBersamaan()
     */
    public function alasanAsesorTidakTersedia(Asesor $asesor, ?Collection $bersamaan = null): ?string
    {
        if (! $asesor->user?->isVerified()) {
            return 'Akun asesor belum diaktifkan.';
        }

        if ($asesor->masa_berlaku_sertifikat !== null && $asesor->masa_berlaku_sertifikat->lt($this->tanggal)) {
            return 'Sertifikat asesor habis masa berlakunya sebelum tanggal uji.';
        }

        $bentrok = $this->bentrokUntuk($asesor, StatusPenugasan::aktif(), $bersamaan);

        return $bentrok ? "Bentrok dengan jadwal {$bentrok->skema->judul} pukul {$bentrok->waktu()}." : null;
    }

    /**
     * Alokasi kelompok saat jadwal ditetapkan: peserta setiap asesor menjadi satu kelompok, dinomori
     * menurut nama asesor, dan peserta di dalamnya diberi nomor urut menurut nama. Hanya mengisi yang
     * belum bernomor, jadi aman dipanggil ulang (mis. untuk jadwal yang ditetapkan sebelum fitur ini ada).
     */
    public function alokasikanKelompok(): void
    {
        $penugasan = $this->penugasan()
            ->where('status', StatusPenugasan::Diterima)
            ->whereHas('peserta')
            ->with(['asesor', 'peserta.permohonan.dataDiri'])
            ->get()
            ->sortBy(fn (PenugasanAsesor $p) => [$p->nomor_kelompok ?? PHP_INT_MAX, mb_strtolower($p->asesor->nama), $p->id_penugasan])
            ->values();

        $nomorKelompok = (int) $penugasan->max('nomor_kelompok');

        foreach ($penugasan as $p) {
            if ($p->nomor_kelompok === null) {
                $p->forceFill(['nomor_kelompok' => ++$nomorKelompok])->save();
            }

            $nomorUrut = (int) $p->peserta->max('nomor_urut');

            $belumBernomor = $p->peserta
                ->whereNull('nomor_urut')
                ->sortBy(fn (PesertaJadwal $peserta) => [mb_strtolower($peserta->permohonan->dataDiri->nama_lengkap), $peserta->id_peserta_jadwal]);

            foreach ($belumBernomor as $peserta) {
                $peserta->forceFill(['nomor_urut' => ++$nomorUrut])->save();
            }
        }
    }

    /**
     * Presensi hanya bisa dicatat pada hari pelaksanaan jadwal yang sudah ditetapkan; null bila dibuka.
     */
    public function alasanPresensiDitutup(): ?string
    {
        return match (true) {
            ! $this->isDefinitif() => 'Jadwal belum ditetapkan.',
            $this->tanggal->gt(self::hariIni()) => "Presensi baru dibuka pada hari pelaksanaan, {$this->tanggalLengkap()}.",
            $this->sudahLewat() => 'Hari pelaksanaan sudah lewat; presensi sudah ditutup.',
            default => null,
        };
    }

    public function presensiDibuka(): bool
    {
        return $this->alasanPresensiDitutup() === null;
    }

    /**
     * Hari pelaksanaan sudah lewat menurut kalender di lokasi TUK.
     */
    public function sudahLewat(): bool
    {
        return $this->tanggal->lt(self::hariIni());
    }

    public function hariPelaksanaan(): bool
    {
        return $this->tanggal->isSameDay(self::hariIni());
    }

    /**
     * Tanggal hari ini di lokasi TUK (zonaLokal), sebagai tanggal tengah malam di zona aplikasi supaya
     * bisa dibandingkan langsung dengan kolom `tanggal`. Server yang berjalan di UTC tetap membuka
     * presensi tepat pada pergantian hari setempat, bukan pukul 08.00 WITA.
     */
    public static function hariIni(): Carbon
    {
        return Carbon::parse(Carbon::now(self::zonaLokal())->toDateString());
    }

    /**
     * Zona waktu lokasi uji: APP_ZONA_LOKAL, atau APP_TIMEZONE bila sudah zona Indonesia, selain itu WITA.
     */
    public static function zonaLokal(): string
    {
        $zona = config('app.zona_lokal') ?: config('app.timezone');

        return in_array($zona, self::ZONA_INDONESIA, true) ? $zona : 'Asia/Makassar';
    }

    /**
     * Mis. "Senin, 16 November 2026". Selalu berbahasa Indonesia, terlepas dari APP_LOCALE.
     */
    public function tanggalLengkap(): string
    {
        return $this->tanggal->locale('id')->translatedFormat('l, d F Y');
    }

    /**
     * Mis. "08.00–12.00 WITA".
     */
    public function waktu(): string
    {
        return trim(str_replace(':', '.', "{$this->jam_mulai}–{$this->jam_selesai}").' '.self::zonaWaktu());
    }

    /**
     * Singkatan zona waktu lokasi uji (zonaLokal), mis. "WITA".
     */
    public static function zonaWaktu(): string
    {
        return match (self::zonaLokal()) {
            'Asia/Jakarta', 'Asia/Pontianak' => 'WIB',
            'Asia/Makassar' => 'WITA',
            default => 'WIT',
        };
    }

    /**
     * PostgreSQL mengembalikan kolom time sebagai "08:00:00"; disamakan menjadi "08:00".
     *
     * @return Attribute<string|null, never>
     */
    protected function jamMulai(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function jamSelesai(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'kuota' => 'integer',
            'status' => StatusJadwal::class,
            'ditetapkan_pada' => 'datetime',
        ];
    }
}
