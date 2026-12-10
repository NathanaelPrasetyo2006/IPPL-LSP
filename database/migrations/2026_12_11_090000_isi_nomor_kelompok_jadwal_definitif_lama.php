<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Jadwal yang ditetapkan sebelum ada alokasi kelompok belum punya nomor kelompok dan nomor urut peserta.
     * Diisi sekali di sini dengan aturan yang sama seperti JadwalAsesmen::alokasikanKelompok(): kelompok urut
     * nama asesor, peserta urut nama. Yang sudah bernomor tidak diubah, jadi aman dijalankan ulang.
     */
    public function up(): void
    {
        $idJadwal = DB::table('peserta_jadwal')
            ->join('jadwal_asesmen', 'jadwal_asesmen.id_jadwal', '=', 'peserta_jadwal.id_jadwal')
            ->where('jadwal_asesmen.status', 'definitif')
            ->whereNull('peserta_jadwal.nomor_urut')
            ->distinct()
            ->pluck('peserta_jadwal.id_jadwal');

        foreach ($idJadwal as $id) {
            DB::transaction(fn () => $this->nomoriJadwal($id));
        }
    }

    public function down(): void
    {
        // Penomoran tidak dikembalikan: kolomnya dihapus oleh migrasi sebelumnya bila ikut di-rollback.
    }

    private function nomoriJadwal(int $idJadwal): void
    {
        $kelompok = DB::table('penugasan_asesor')
            ->join('asesor', 'asesor.id_asesor', '=', 'penugasan_asesor.id_asesor')
            ->where('penugasan_asesor.id_jadwal', $idJadwal)
            ->where('penugasan_asesor.status', 'diterima')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('peserta_jadwal')->whereColumn('peserta_jadwal.id_penugasan', 'penugasan_asesor.id_penugasan'))
            ->get(['penugasan_asesor.id_penugasan', 'penugasan_asesor.nomor_kelompok', 'asesor.nama'])
            ->sortBy(fn ($k) => [$k->nomor_kelompok ?? PHP_INT_MAX, mb_strtolower($k->nama), $k->id_penugasan])
            ->values();

        $nomorKelompok = (int) $kelompok->max('nomor_kelompok');

        foreach ($kelompok as $k) {
            if ($k->nomor_kelompok === null) {
                DB::table('penugasan_asesor')->where('id_penugasan', $k->id_penugasan)->update(['nomor_kelompok' => ++$nomorKelompok]);
            }

            $peserta = DB::table('peserta_jadwal')
                ->join('permohonan_sertifikasi', 'permohonan_sertifikasi.id_permohonan', '=', 'peserta_jadwal.id_permohonan')
                ->join('data_diri', 'data_diri.id_data_diri', '=', 'permohonan_sertifikasi.id_data_diri')
                ->where('peserta_jadwal.id_penugasan', $k->id_penugasan)
                ->get(['peserta_jadwal.id_peserta_jadwal', 'peserta_jadwal.nomor_urut', 'data_diri.nama_lengkap']);

            $nomorUrut = (int) $peserta->max('nomor_urut');

            $belumBernomor = $peserta
                ->whereNull('nomor_urut')
                ->sortBy(fn ($p) => [mb_strtolower($p->nama_lengkap), $p->id_peserta_jadwal]);

            foreach ($belumBernomor as $p) {
                DB::table('peserta_jadwal')->where('id_peserta_jadwal', $p->id_peserta_jadwal)->update(['nomor_urut' => ++$nomorUrut]);
            }
        }
    }
};
