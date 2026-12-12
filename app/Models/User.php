<?php

namespace App\Models;

use App\Enums\TujuanOtp;
use App\Enums\UserRole;
use App\Models\Concerns\PunyaKodeUrl;
use App\Support\AkunUji;
use App\Support\KodeVerifikasi;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

/**
 * Semua menu di dalam aplikasi mewajibkan email terverifikasi (middleware `verified`).
 * Akun asesor dan petugas TUK memverifikasi lewat link aktivasi, akun admin dibuat dalam keadaan terverifikasi.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PunyaKodeUrl;

    protected $primaryKey = 'id_user';

    /**
     * Tabel users hanya punya created_at yang diisi default database.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'email',
        'password',
        'role',
        'must_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Data asesor yang memakai akun ini, jika ada.
     *
     * @return HasOne<Asesor, $this>
     */
    public function asesor(): HasOne
    {
        return $this->hasOne(Asesor::class, 'id_user', 'id_user');
    }

    /**
     * Data petugas TUK yang memakai akun ini, jika ada.
     *
     * @return HasOne<PetugasTuk, $this>
     */
    public function petugasTuk(): HasOne
    {
        return $this->hasOne(PetugasTuk::class, 'id_user', 'id_user');
    }

    /**
     * Profil (data diri) milik akun asesi.
     *
     * @return HasOne<DataDiri, $this>
     */
    public function dataDiri(): HasOne
    {
        return $this->hasOne(DataDiri::class, 'id_user', 'id_user');
    }

    /**
     * Permohonan sertifikasi milik akun asesi ini (lewat data diri).
     *
     * @return HasManyThrough<PermohonanSertifikasi, DataDiri, $this>
     */
    public function permohonan(): HasManyThrough
    {
        return $this->hasManyThrough(PermohonanSertifikasi::class, DataDiri::class, 'id_user', 'id_data_diri', 'id_user', 'id_data_diri');
    }

    /**
     * Pemilik akun sudah membuktikan email-nya (kode verifikasi, link aktivasi asesor, atau reset password).
     */
    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /**
     * Akun asesi yang dinonaktifkan (soft delete), oleh pemiliknya atau admin LSP.
     * Yang dinonaktifkan sendiri bisa diaktifkan kembali lewat OTP; lihat dikunciAdmin().
     */
    public function isNonaktif(): bool
    {
        return $this->nonaktif_pada !== null;
    }

    /**
     * Akun yang dinonaktifkan admin LSP; hanya admin yang bisa mengaktifkannya kembali.
     */
    public function dikunciAdmin(): bool
    {
        return $this->isNonaktif() && $this->dinonaktifkan_oleh !== null;
    }

    /**
     * Akun khusus testing yang boleh berpindah peran; lihat AkunUji.
     */
    public function isAkunUji(): bool
    {
        $email = AkunUji::email();

        return $email !== null && mb_strtolower($this->email) === $email;
    }

    /**
     * Pakai peran lain selama request ini saja. Atribut asli ikut disamakan supaya
     * save() berikutnya tidak menulis peran sementara ini ke database.
     */
    public function pakaiPeran(UserRole $role): void
    {
        $this->setAttribute('role', $role);
        $this->syncOriginalAttribute('role');
    }

    /**
     * Akun yang boleh masuk lewat portal suatu peran: pemilik peran itu dan akun uji.
     *
     * @param  Builder<User>  $query
     */
    public function scopeUntukPortal(Builder $query, UserRole $role): void
    {
        $email = AkunUji::email();

        $query->where(fn (Builder $query) => $query
            ->where('role', $role)
            ->when($email, fn (Builder $query) => $query->orWhere('email', $email)));
    }

    /**
     * Nama yang ditampilkan di menu profil. Tabel users tidak menyimpan nama, jadi diambil
     * dari data asesor/petugas TUK/asesi; akun admin memakai label perannya.
     */
    public function namaTampilan(): string
    {
        $nama = match ($this->role) {
            UserRole::Asesor => $this->asesor()->value('nama'),
            UserRole::PetugasTuk => $this->petugasTuk()->value('nama'),
            UserRole::Asesi => $this->dataDiri()->value('nama_lengkap'),
            default => null,
        };

        return $nama ?: $this->role?->label() ?? $this->email;
    }

    /**
     * Verifikasi email memakai kode OTP, termasuk saat dipicu event Registered bawaan Laravel.
     */
    public function sendEmailVerificationNotification(): void
    {
        try {
            KodeVerifikasi::kirim($this, TujuanOtp::VerifikasiEmail);
        } catch (ValidationException) {
            // Dipanggil dari listener event; kegagalan ditangani VerifikasiEmailController::mulai()
            // dan halaman verifikasi menyediakan tombol kirim ulang.
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'must_change_password' => 'boolean',
            'email_verified_at' => 'datetime',
            'nonaktif_pada' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
