<?php

namespace App\Support;

use App\Enums\StatusPenugasan;
use App\Enums\UserRole;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Models\User;

/**
 * Hak akses satu pengguna pada pelaksanaan satu jadwal uji.
 *
 * Admin LSP mengelola seluruh kelompok. Asesor hanya kelompoknya sendiri (peserta yang di-plot
 * kepadanya), dan hanya bila ia menerima penugasan pada jadwal itu; selain itu jadwal dianggap tidak ada.
 */
final class AksesPelaksanaan
{
    private function __construct(
        public readonly JadwalAsesmen $jadwal,
        public readonly User $user,
        // Null untuk admin.
        public readonly ?PenugasanAsesor $penugasan,
    ) {}

    public static function untuk(User $user, JadwalAsesmen $jadwal): self
    {
        if ($user->role === UserRole::Admin) {
            return new self($jadwal, $user, null);
        }

        $penugasan = $user->asesor
            ? $jadwal->penugasan()
                ->where('id_asesor', $user->asesor->id_asesor)
                ->where('status', StatusPenugasan::Diterima)
                ->first()
            : null;

        // Jadwal yang masih draf belum boleh dilaksanakan; bagi asesor sama dengan tidak ada.
        abort_unless($penugasan && $jadwal->isDefinitif(), 404);

        return new self($jadwal, $user, $penugasan->setRelation('jadwal', $jadwal));
    }

    public function isAdmin(): bool
    {
        return $this->penugasan === null;
    }

    /**
     * Peserta yang boleh dilihat dan dicatat presensinya oleh pengguna ini.
     */
    public function bolehMengelola(PesertaJadwal $peserta): bool
    {
        return $peserta->id_jadwal === $this->jadwal->id_jadwal
            && ($this->isAdmin() || $peserta->id_penugasan === $this->penugasan->id_penugasan);
    }

    /**
     * Pindai QR hanya pada hari pelaksanaan. Admin boleh mengoreksi catatan dari daftar setelah
     * harinya lewat (mis. presensi kertas yang baru diinput), tetapi tidak sebelum hari pelaksanaan.
     */
    public function alasanTidakBisaMencatat(bool $lewatPindaian): ?string
    {
        $alasan = $this->jadwal->alasanPresensiDitutup();

        if ($alasan !== null && ! $lewatPindaian && $this->isAdmin() && $this->jadwal->isDefinitif() && $this->jadwal->tanggal->lt(today())) {
            return null;
        }

        return $alasan;
    }
}
