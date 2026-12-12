<?php

namespace App\Http\Controllers\Master;

use App\Enums\StatusPenugasan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\TukRequest;
use App\Models\JadwalAsesmen;
use App\Models\Tuk;
use App\Notifications\LokasiTukDiperbarui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TukController extends Controller
{
    /**
     * Daftar lokasi TUK.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $tuk = Tuk::query()
            ->when($search !== '', function ($query) use ($search) {
                // lower() dipakai supaya pencarian tetap case-insensitive di PostgreSQL.
                $keyword = '%'.mb_strtolower($search).'%';

                $query->where(function ($query) use ($keyword) {
                    $query->whereRaw('lower(nama) like ?', [$keyword]);

                    foreach (Tuk::KOLOM_ALAMAT as $kolom) {
                        $query->orWhereRaw("lower({$kolom}) like ?", [$keyword]);
                    }
                });
            })
            ->orderBy('nama')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Tuk $tuk) => $tuk->ringkas());

        return Inertia::render('master/tuk/index', [
            'tuk' => $tuk,
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Form tambah lokasi TUK.
     */
    public function create(): Response
    {
        return Inertia::render('master/tuk/create');
    }

    /**
     * Simpan lokasi TUK baru.
     */
    public function store(TukRequest $request): RedirectResponse
    {
        Tuk::create($request->validated());

        return to_route('master.tuk.index')
            ->with('success', 'Lokasi TUK berhasil ditambahkan.');
    }

    /**
     * Form ubah lokasi TUK.
     */
    public function edit(Tuk $tuk): Response
    {
        return Inertia::render('master/tuk/edit', [
            'tuk' => $tuk->only(['id_tuk', 'ulid', 'nama', ...Tuk::KOLOM_ALAMAT]),
        ]);
    }

    /**
     * Perbarui lokasi TUK.
     */
    public function update(TukRequest $request, Tuk $tuk): RedirectResponse
    {
        $sebelum = ['Nama' => $tuk->nama, 'Alamat' => $tuk->alamatLengkap()];

        $tuk->update($request->validated());

        $dikabari = $this->kabariPerubahanLokasi($tuk, $sebelum);

        return to_route('master.tuk.index')
            ->with('success', $dikabari > 0
                ? "Lokasi TUK berhasil diperbarui. Perubahan diberitahukan ke {$dikabari} peserta/asesor yang terjadwal di lokasi ini."
                : 'Lokasi TUK berhasil diperbarui.');
    }

    /**
     * Peserta jadwal definitif dan asesor yang ditawari/menerima tugas di TUK ini (jadwal mendatang)
     * sudah menerima nama dan alamatnya, jadi perubahan keduanya perlu dikabarkan.
     *
     * @param  array{Nama: string, Alamat: string}  $sebelum
     * @return int Jumlah pengguna yang diberi tahu.
     */
    private function kabariPerubahanLokasi(Tuk $tuk, array $sebelum): int
    {
        $sesudah = ['Nama' => $tuk->nama, 'Alamat' => $tuk->alamatLengkap()];
        $perubahan = [];

        foreach ($sebelum as $label => $lama) {
            if ($lama !== $sesudah[$label]) {
                $perubahan[$label] = [$lama, $sesudah[$label]];
            }
        }

        if ($perubahan === []) {
            return 0;
        }

        $jadwal = JadwalAsesmen::query()
            ->where('id_tuk', $tuk->id_tuk)
            ->whereDate('tanggal', '>=', JadwalAsesmen::hariIni())
            ->with([
                'skema',
                'penugasan' => fn ($query) => $query->whereIn('status', StatusPenugasan::aktif())->with('asesor.user'),
                'peserta.permohonan.dataDiri.user',
            ])
            ->get();

        $dikabari = 0;

        foreach ($jadwal as $j) {
            $j->setRelation('tuk', $tuk);

            foreach ($j->penugasan as $p) {
                if ($user = $p->asesor->user) {
                    $user->notify(new LokasiTukDiperbarui($j, $perubahan, route('asesor.penugasan.show', $p, absolute: false)));
                    $dikabari++;
                }
            }

            // Peserta jadwal draf belum diberi tahu jadwalnya; alamat terbaru ikut terkirim saat jadwal ditetapkan.
            if (! $j->isDefinitif()) {
                continue;
            }

            foreach ($j->peserta as $peserta) {
                if ($user = $peserta->permohonan->dataDiri->user) {
                    $user->notify(new LokasiTukDiperbarui($j, $perubahan, route('sertifikasi.show', $peserta->permohonan, absolute: false)));
                    $dikabari++;
                }
            }
        }

        return $dikabari;
    }

    /**
     * Hapus lokasi TUK (soft delete, data masih bisa dipulihkan).
     */
    public function destroy(Tuk $tuk): RedirectResponse
    {
        // Peserta dan asesor jadwal mendatang sudah diberi tahu lokasi ini; menghapusnya membuat jadwal
        // menunjuk lokasi yang tidak lagi bisa dipilih saat jadwal diubah.
        $jadwalMendatang = JadwalAsesmen::query()
            ->where('id_tuk', $tuk->id_tuk)
            ->whereDate('tanggal', '>=', JadwalAsesmen::hariIni())
            ->count();

        if ($jadwalMendatang > 0) {
            return back()->with('error', "Lokasi TUK ini masih dipakai {$jadwalMendatang} jadwal asesmen mendatang. Pindahkan atau hapus jadwal tersebut sebelum menghapus TUK.");
        }

        // Petugas yang hanya memegang TUK ini akan kehilangan semua jadwalnya; petugas yang juga
        // memegang TUK lain cukup dilepas dari TUK ini.
        $petugasTunggal = $tuk->petugas()->has('tuk', '=', 1)->count();

        if ($petugasTunggal > 0) {
            return back()->with('error', "Lokasi TUK ini satu-satunya TUK bagi {$petugasTunggal} akun petugas TUK. Tambahkan TUK lain ke petugas tersebut atau hapus akunnya sebelum menghapus TUK.");
        }

        DB::transaction(function () use ($tuk) {
            $tuk->petugas()->detach();
            $tuk->delete();
        });

        return to_route('master.tuk.index')
            ->with('success', 'Lokasi TUK berhasil dihapus.');
    }
}
