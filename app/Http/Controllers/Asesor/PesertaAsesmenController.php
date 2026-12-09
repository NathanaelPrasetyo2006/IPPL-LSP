<?php

namespace App\Http\Controllers\Asesor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sertifikasi\AsesmenMandiriController;
use App\Models\PermohonanSertifikasi;
use App\Support\AsesmenMandiriPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data asesmen peserta yang dinilai asesor yang sedang login. Akses hanya terbuka setelah jadwal
 * ditetapkan dan hanya untuk peserta di kelompoknya; peserta lain dianggap tidak ada.
 */
class PesertaAsesmenController extends Controller
{
    /**
     * Asesmen mandiri (FR-APL-02) peserta, untuk ditinjau asesor sebelum dan saat asesmen.
     */
    public function apl02(Request $request, PermohonanSertifikasi $permohonan): Response|RedirectResponse
    {
        abort_unless($permohonan->dinilaiOleh($request->user()->asesor), 404);

        $penugasan = $permohonan->pesertaJadwal->penugasan;

        if (! $permohonan->asesmenMandiri?->sudahDiajukan()) {
            return to_route('asesor.penugasan.show', $penugasan)->with('error', 'Peserta belum mengirim asesmen mandiri (APL-02).');
        }

        return Inertia::render('sertifikasi/apl-02', [
            ...AsesmenMandiriPresenter::formulir($permohonan),
            'mode' => 'asesor',
            'bisaUbah' => false,
            'maksBukti' => AsesmenMandiriController::MAKS_BUKTI,
            'kembaliKe' => route('asesor.penugasan.show', $penugasan),
        ]);
    }
}
