<?php

namespace App\Support;

use App\Enums\StatusPenugasan;
use App\Enums\UserRole;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Models\PetugasTuk;
use App\Models\User;

/**
 * Hak akses satu pengguna pada pelaksanaan satu jadwal uji.
 *
 * - Petugas TUK mencatat presensi (pindai E-ID Card atau manual) semua kelompok pada jadwal di TUK yang
 *   ia pegang (boleh lebih dari satu TUK), hanya pada hari pelaksanaan.
 * - Admin LSP memantau semua jadwal secara langsung dan tidak memindai; ia hanya bisa mengoreksi catatan
 *   dari daftar setelah hari pelaksanaan lewat (mis. dari daftar hadir kertas).
 * - Asesor hanya melihat kehadiran kelompoknya sendiri, dan hanya bila ia menerima penugasan pada jadwal itu.
 *
 * Jadwal di luar jangkauan petugas/asesor (TUK lain, tidak ditugaskan, masih draf) dianggap tidak ada.
 */
final class AksesPelaksanaan
{
    public const PESAN_ASESOR = 'Presensi peserta dicatat petugas TUK. Asesor dapat memantau kehadiran kelompoknya di halaman ini.';

    public const PESAN_ADMIN_PINDAI = 'Pemindaian E-ID Card dilakukan petugas TUK di lokasi.';

    private function __construct(
        public readonly JadwalAsesmen $jadwal,
        public readonly User $user,
        public readonly UserRole $peran,
        // Hanya untuk asesor: kelompok yang ia nilai.
        public readonly ?PenugasanAsesor $penugasan = null,
        // Hanya untuk petugas TUK.
        public readonly ?PetugasTuk $petugas = null,
    ) {}

    public static function untuk(User $user, JadwalAsesmen $jadwal): self
    {
        return match ($user->role) {
            UserRole::Admin => new self($jadwal, $user, UserRole::Admin),
            UserRole::PetugasTuk => self::petugas($user, $jadwal),
            UserRole::Asesor => self::asesor($user, $jadwal),
            default => abort(403),
        };
    }

    private static function petugas(User $user, JadwalAsesmen $jadwal): self
    {
        $petugas = $user->petugasTuk;

        // Jadwal yang masih draf belum boleh dilaksanakan; bagi petugas sama dengan tidak ada.
        abort_unless($petugas && $jadwal->isDefinitif() && $petugas->bertugasDi($jadwal->id_tuk), 404);

        return new self($jadwal, $user, UserRole::PetugasTuk, petugas: $petugas);
    }

    private static function asesor(User $user, JadwalAsesmen $jadwal): self
    {
        $penugasan = $user->asesor
            ? $jadwal->penugasan()
                ->where('id_asesor', $user->asesor->id_asesor)
                ->where('status', StatusPenugasan::Diterima)
                ->first()
            : null;

        abort_unless($penugasan && $jadwal->isDefinitif(), 404);

        return new self($jadwal, $user, UserRole::Asesor, penugasan: $penugasan->setRelation('jadwal', $jadwal));
    }

    public function isAdmin(): bool
    {
        return $this->peran === UserRole::Admin;
    }

    public function isPetugas(): bool
    {
        return $this->peran === UserRole::PetugasTuk;
    }

    public function isAsesor(): bool
    {
        return $this->peran === UserRole::Asesor;
    }

    /**
     * Admin dan petugas melihat semua kelompok jadwal; asesor hanya kelompoknya.
     */
    public function semuaKelompok(): bool
    {
        return ! $this->isAsesor();
    }

    /**
     * Peserta yang boleh dilihat pengguna ini.
     */
    public function bolehMelihat(PesertaJadwal $peserta): bool
    {
        return $peserta->id_jadwal === $this->jadwal->id_jadwal
            && ($this->semuaKelompok() || $peserta->id_penugasan === $this->penugasan->id_penugasan);
    }

    /**
     * Peserta yang boleh dicatat presensinya oleh pengguna ini (waktunya diperiksa alasanTidakBisaMencatat()).
     */
    public function bolehMengelola(PesertaJadwal $peserta): bool
    {
        return ! $this->isAsesor() && $this->bolehMelihat($peserta);
    }

    /**
     * Petugas mencatat hanya pada hari pelaksanaan. Admin tidak memindai, dan hanya boleh mengoreksi catatan
     * dari daftar setelah harinya lewat; pada hari H presensi sepenuhnya di tangan petugas TUK.
     */
    public function alasanTidakBisaMencatat(bool $lewatPindaian): ?string
    {
        if ($this->isAsesor()) {
            return self::PESAN_ASESOR;
        }

        $alasan = $this->jadwal->alasanPresensiDitutup();

        if ($this->isPetugas()) {
            return $alasan;
        }

        if ($lewatPindaian) {
            return self::PESAN_ADMIN_PINDAI;
        }

        return match (true) {
            $this->jadwal->isDefinitif() && $this->jadwal->sudahLewat() => null,
            $alasan === null => 'Pada hari pelaksanaan presensi dicatat petugas TUK. Admin dapat mengoreksi catatan setelah hari pelaksanaan lewat.',
            default => $alasan,
        };
    }

    /**
     * Daftar diperbarui berkala selama hari pelaksanaan, supaya admin dan asesor memantau secara langsung.
     */
    public function pantauLangsung(): bool
    {
        return $this->jadwal->presensiDibuka();
    }
}
