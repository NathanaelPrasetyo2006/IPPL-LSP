<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Notifications\PenawaranPenugasanAsesor;
use App\Notifications\PenugasanAsesorDibatalkan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin mengirim penawaran penugasan jadwal ke asesor, atau menariknya kembali selama jadwal masih draf.
 */
class PenugasanAsesorController extends Controller
{
    /**
     * Kirim penawaran ke satu atau beberapa asesor sekaligus.
     *
     * @throws ValidationException
     */
    public function store(Request $request, JadwalAsesmen $jadwal): RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return back()->with('error', 'Jadwal yang sudah ditetapkan tidak dapat ditawarkan ke asesor lain.');
        }

        $data = $request->validate([
            'asesor' => ['required', 'array', 'min:1'],
            'asesor.*' => ['integer', 'distinct', 'exists:asesor,id_asesor'],
        ], [
            'asesor.required' => 'Pilih minimal satu asesor.',
            'asesor.min' => 'Pilih minimal satu asesor.',
        ]);

        $asesor = Asesor::query()->with(['user', 'penugasan' => fn ($query) => $query->where('id_jadwal', $jadwal->id_jadwal)])
            ->whereKey($data['asesor'])
            ->orderBy('nama')
            ->get();

        $bersamaan = $jadwal->jadwalBersamaan();

        $kendala = $asesor->mapWithKeys(function (Asesor $a) use ($jadwal, $bersamaan) {
            $aktif = $a->penugasan->first(fn (PenugasanAsesor $p) => $p->isMenunggu() || $p->isDiterima());
            $alasan = $aktif ? 'Sudah ditawari jadwal ini.' : $jadwal->alasanAsesorTidakTersedia($a, $bersamaan);

            return $alasan ? [$a->nama => $alasan] : [];
        });

        if ($kendala->isNotEmpty()) {
            throw ValidationException::withMessages([
                'asesor' => $kendala->map(fn (string $alasan, string $nama) => "{$nama}: {$alasan}")->values()->join(' '),
            ]);
        }

        $penugasan = DB::transaction(fn () => $asesor->map(fn (Asesor $a) => PenugasanAsesor::tawarkan($jadwal, $a)));

        foreach ($penugasan as $p) {
            $p->setRelation('jadwal', $jadwal);
            $p->asesor->user?->notify(new PenawaranPenugasanAsesor($p));
        }

        return back()->with('success', "Penawaran penugasan dikirim ke {$penugasan->count()} asesor. Mereka akan menerima email dan notifikasi untuk konfirmasi.");
    }

    /**
     * Tarik penawaran yang belum direspons, atau batalkan tugas yang sudah diterima bila asesor belum punya peserta.
     */
    public function destroy(PenugasanAsesor $penugasan): RedirectResponse
    {
        $jadwal = $penugasan->jadwal;

        if (! $jadwal->isDraf()) {
            return back()->with('error', 'Penugasan pada jadwal yang sudah ditetapkan tidak dapat dibatalkan.');
        }

        if (! $penugasan->isMenunggu() && ! $penugasan->isDiterima()) {
            return back()->with('error', 'Penawaran ini sudah tidak aktif.');
        }

        if ($penugasan->peserta()->exists()) {
            return back()->with('error', "Pindahkan dulu peserta yang di-plot ke {$penugasan->asesor->nama} sebelum membatalkan penugasannya.");
        }

        $suratTugasDicabut = $penugasan->isDiterima();

        if (! $penugasan->batalkan($penugasan->status)) {
            return back()->with('error', "{$penugasan->asesor->nama} baru saja merespons penawaran ini. Muat ulang halaman lalu periksa statusnya.");
        }

        $penugasan->asesor->user?->notify(new PenugasanAsesorDibatalkan($penugasan, $suratTugasDicabut));

        return back()->with('success', $suratTugasDicabut
            ? "Penugasan {$penugasan->asesor->nama} dibatalkan; surat tugas {$penugasan->nomor_surat_tugas} tidak berlaku lagi."
            : "Penawaran ke {$penugasan->asesor->nama} ditarik.");
    }
}
