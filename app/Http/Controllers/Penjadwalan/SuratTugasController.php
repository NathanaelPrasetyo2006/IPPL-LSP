<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Support\JadwalPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Surat Tugas Asesor yang terbit otomatis saat asesor menerima penugasan.
 * Bisa dibuka admin LSP dan asesor yang bersangkutan, lalu dicetak atau disimpan sebagai PDF dari browser.
 */
class SuratTugasController extends Controller
{
    public function show(Request $request, PenugasanAsesor $penugasan): Response
    {
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;

        abort_unless($admin || $penugasan->id_asesor === $user->asesor?->id_asesor, 404);
        abort_if($penugasan->nomor_surat_tugas === null, 404);

        $penugasan->load(['asesor', 'jadwal', 'peserta.permohonan.dataDiri']);
        $asesor = $penugasan->asesor;
        $jadwal = $penugasan->jadwal;

        return Inertia::render('surat-tugas/show', [
            'surat' => [
                'nomor' => $penugasan->nomor_surat_tugas,
                'terbit' => $penugasan->surat_tugas_terbit_pada->locale('id')->translatedFormat('d F Y'),
                'berlaku' => $penugasan->suratTugasBerlaku(),
                'asesor' => [
                    'nama' => $asesor->nama,
                    'no_reg' => $asesor->no_reg,
                    'kode_asesor' => $asesor->kode_asesor,
                    'bidang_keahlian' => $asesor->bidang_keahlian,
                    'instansi' => $asesor->instansi,
                ],
                'jadwal' => JadwalPresenter::jadwal($jadwal),
                // Lampiran peserta baru final setelah jadwal ditetapkan.
                'peserta' => $jadwal->isDefinitif()
                    ? $penugasan->peserta
                        ->sortBy(fn (PesertaJadwal $p) => $p->permohonan->dataDiri->nama_lengkap)
                        ->map(fn (PesertaJadwal $p) => [
                            'nama' => $p->permohonan->dataDiri->nama_lengkap,
                            'kode_asesi' => $p->permohonan->dataDiri->kode_asesi,
                            'nomor' => $p->permohonan->nomor,
                        ])
                        ->values()
                    : [],
            ],
            'lembaga' => config('app.name'),
            'kembali' => $admin ? route('penjadwalan.jadwal.show', $jadwal) : route('asesor.penugasan.show', $penugasan),
        ]);
    }
}
