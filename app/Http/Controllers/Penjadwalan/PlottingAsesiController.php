<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Enums\StatusPenugasan;
use App\Http\Controllers\Controller;
use App\Models\JadwalAsesmen;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Plotting peserta ke asesor yang sudah menerima penugasan pada satu jadwal.
 * Seluruh plotting jadwal dikirim sekaligus dan menggantikan plotting sebelumnya.
 */
class PlottingAsesiController extends Controller
{
    /**
     * @throws ValidationException
     */
    public function update(Request $request, JadwalAsesmen $jadwal): RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return back()->with('error', 'Plotting jadwal yang sudah ditetapkan tidak dapat diubah.');
        }

        $data = $request->validate([
            'plot' => ['present', 'array', 'max:'.$jadwal->kuota],
            'plot.*.id_permohonan' => ['required', 'integer', 'distinct', Rule::in($jadwal->kandidatPeserta()->pluck('id_permohonan')->all())],
            'plot.*.id_penugasan' => ['required', 'integer', Rule::in(
                $jadwal->penugasan()->where('status', StatusPenugasan::Diterima)->pluck('id_penugasan')->all(),
            )],
        ], [
            'plot.max' => "Jumlah peserta melebihi kuota jadwal ({$jadwal->kuota} orang).",
            'plot.*.id_permohonan.in' => 'Peserta ini tidak memenuhi syarat atau sudah dijadwalkan di jadwal lain.',
            'plot.*.id_penugasan.in' => 'Asesor yang dipilih belum menerima penugasan pada jadwal ini.',
        ]);

        try {
            $tersimpan = DB::transaction(function () use ($jadwal, $data) {
                // Dikunci supaya plotting tidak mengubah peserta jadwal yang sedang ditetapkan admin lain.
                if (! JadwalAsesmen::query()->lockForUpdate()->find($jadwal->id_jadwal)?->isDraf()) {
                    return false;
                }

                $jadwal->peserta()->delete();

                foreach ($data['plot'] as $baris) {
                    $jadwal->peserta()->create([
                        'id_permohonan' => $baris['id_permohonan'],
                        'id_penugasan' => $baris['id_penugasan'],
                    ]);
                }

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            // Peserta yang sama baru saja di-plot ke jadwal lain oleh admin lain.
            throw ValidationException::withMessages(['plot' => 'Sebagian peserta baru saja dijadwalkan di jadwal lain. Muat ulang halaman lalu coba lagi.']);
        }

        if (! $tersimpan) {
            return back()->with('error', 'Jadwal ini baru saja ditetapkan, jadi plotting tidak dapat diubah lagi.');
        }

        $jumlah = count($data['plot']);

        return back()->with('success', $jumlah > 0
            ? "Plotting tersimpan: {$jumlah} peserta pada jadwal ini."
            : 'Plotting dikosongkan; belum ada peserta pada jadwal ini.');
    }
}
