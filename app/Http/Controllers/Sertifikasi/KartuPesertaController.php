<?php

namespace App\Http\Controllers\Sertifikasi;

use App\Http\Controllers\Controller;
use App\Models\KartuPeserta;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman publik tujuan QR pada E-ID Card, untuk memastikan kartu asli dan masih berlaku.
 * Hanya menampilkan data seperlunya; NIK, kontak, dan dokumen peserta tidak pernah ditampilkan.
 */
class KartuPesertaController extends Controller
{
    public function verifikasi(string $kode): Response
    {
        $kartu = KartuPeserta::query()
            ->where('kode_verifikasi', $kode)
            ->with(['permohonan.dataDiri.user', 'permohonan.skema', 'permohonan.periode', 'permohonan.asesmenMandiri', 'permohonan.tuk'])
            ->first();

        return Inertia::render('kartu-peserta/verifikasi', [
            'kartu' => $kartu ? [
                'nomor' => $kartu->nomor,
                'nama' => $kartu->permohonan->dataDiri->nama_lengkap,
                'kode_asesi' => $kartu->permohonan->dataDiri->kode_asesi,
                'skema' => $kartu->permohonan->skema->judul,
                'nomor_skema' => $kartu->permohonan->skema->nomor,
                'periode' => $kartu->permohonan->periode?->nama,
                'tuk' => $kartu->permohonan->asesmenMandiri?->tuk ?? $kartu->permohonan->tuk?->nama,
                'diterbitkan' => $kartu->diterbitkan_pada->locale('id')->translatedFormat('d F Y'),
                'berlaku' => $kartu->berlaku(),
            ] : null,
            'lembaga' => config('app.name'),
        ]);
    }
}
