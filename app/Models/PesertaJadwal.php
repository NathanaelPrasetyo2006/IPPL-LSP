<?php

namespace App\Models;

use App\Enums\MetodePresensi;
use App\Enums\StatusKehadiran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil plotting: satu peserta (permohonan APL-01) pada satu jadwal, dinilai oleh asesor penugasan tersebut.
 * Setelah jadwal ditetapkan, baris ini juga menyimpan nomor urut di kelompok dan presensi di TUK.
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function pencatatPresensi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pencatat_presensi', 'id_user');
    }

    /**
     * Catat kehadiran. Mencatat ulang (mis. koreksi dari tidak hadir) menimpa catatan sebelumnya.
     */
    public function catatKehadiran(StatusKehadiran $status, MetodePresensi $metode, User $oleh, ?string $keterangan = null): void
    {
        $this->forceFill([
            'status_kehadiran' => $status,
            'waktu_presensi' => now(),
            'metode_presensi' => $metode,
            'id_pencatat_presensi' => $oleh->id_user,
            'keterangan_presensi' => filled($keterangan) ? trim($keterangan) : null,
        ])->save();
    }

    /**
     * Hapus catatan presensi yang keliru (mis. salah pindai) sehingga peserta kembali "belum dicatat".
     */
    public function batalkanPresensi(): void
    {
        $this->forceFill([
            'status_kehadiran' => null,
            'waktu_presensi' => null,
            'metode_presensi' => null,
            'id_pencatat_presensi' => null,
            'keterangan_presensi' => null,
        ])->save();
    }

    public function sudahHadir(): bool
    {
        return $this->status_kehadiran === StatusKehadiran::Hadir;
    }

    /**
     * Kehadiran untuk ditampilkan: hadir | tidak_hadir | belum. Peserta yang tidak dicatat sampai
     * hari pelaksanaan lewat dianggap tidak hadir, tanpa perlu tugas terjadwal.
     */
    public function kehadiran(): string
    {
        if ($this->status_kehadiran !== null) {
            return $this->status_kehadiran->value;
        }

        return $this->jadwal->sudahLewat() ? StatusKehadiran::TidakHadir->value : 'belum';
    }

    /**
     * Mis. "07.45 WITA".
     */
    public function jamPresensi(): ?string
    {
        return $this->waktu_presensi
            ? $this->waktu_presensi->copy()->setTimezone(JadwalAsesmen::zonaLokal())->format('H.i').' '.JadwalAsesmen::zonaWaktu()
            : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nomor_urut' => 'integer',
            'status_kehadiran' => StatusKehadiran::class,
            'metode_presensi' => MetodePresensi::class,
            'waktu_presensi' => 'datetime',
        ];
    }
}
