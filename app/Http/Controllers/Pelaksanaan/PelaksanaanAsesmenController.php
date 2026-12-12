<?php

namespace App\Http\Controllers\Pelaksanaan;

use App\Enums\StatusJadwal;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPenugasan;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Models\PetugasTuk;
use App\Notifications\RuangKelompokDiperbarui;
use App\Support\AksesPelaksanaan;
use App\Support\BentrokPetugasTuk;
use App\Support\JadwalPresenter;
use App\Support\PelaksanaanPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pelaksanaan uji kompetensi di TUK: daftar jadwal definitif, kelompok asesmen, dan presensi peserta.
 * Admin melihat semua jadwal, petugas TUK semua jadwal di TUK yang ia pegang, asesor hanya kelompok yang ia nilai.
 */
class PelaksanaanAsesmenController extends Controller
{
    private const WAKTU = ['hari-ini', 'mendatang', 'selesai'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;
        $asesor = $user->role === UserRole::Asesor;
        $idAsesor = $user->asesor?->id_asesor;
        // Petugas hanya melihat jadwal di TUK yang ia pegang; tanpa TUK (mis. akun uji yang belum disiapkan)
        // daftarnya kosong.
        $tukSaya = $user->role === UserRole::PetugasTuk ? ($user->petugasTuk?->tuk()->orderBy('tuk.nama')->get(['tuk.id_tuk', 'tuk.nama']) ?? collect()) : null;
        $waktu = in_array($request->query('waktu'), self::WAKTU, true) ? $request->query('waktu') : null;

        // Asesor: hanya jadwal yang penugasannya ia terima, dan hitungan hanya untuk kelompoknya.
        $milikAsesor = fn (Builder $query) => $query->whereHas(
            'penugasan',
            fn (Builder $q) => $q->where('id_asesor', $idAsesor)->where('status', StatusPenugasan::Diterima),
        );

        // Hari ini menurut kalender di lokasi TUK, bukan zona server.
        $hariIni = JadwalAsesmen::hariIni()->toDateString();
        $besok = JadwalAsesmen::hariIni()->addDay()->toDateString();

        $jadwal = JadwalAsesmen::query()
            ->where('status', StatusJadwal::Definitif)
            ->when($asesor, $milikAsesor)
            ->when($tukSaya !== null, fn (Builder $query) => $query->whereIn('id_tuk', $tukSaya->pluck('id_tuk')))
            ->when($waktu === 'hari-ini', fn (Builder $query) => $query->whereDate('tanggal', $hariIni))
            ->when($waktu === 'mendatang', fn (Builder $query) => $query->whereDate('tanggal', '>', $hariIni))
            ->when($waktu === 'selesai', fn (Builder $query) => $query->whereDate('tanggal', '<', $hariIni))
            ->with(['skema:id_skema,judul,nomor', 'tuk:id_tuk,nama'])
            ->withCount([
                'peserta' => fn (Builder $query) => $query->when($asesor, $milikAsesor),
                'peserta as hadir_count' => fn (Builder $query) => $query->when($asesor, $milikAsesor)->where('status_kehadiran', StatusKehadiran::Hadir),
                'peserta as tidak_hadir_count' => fn (Builder $query) => $query->when($asesor, $milikAsesor)->where('status_kehadiran', StatusKehadiran::TidakHadir),
                'penugasan as kelompok_count' => fn (Builder $query) => $query->where('status', StatusPenugasan::Diterima)->whereHas('peserta'),
            ])
            // Admin perlu tahu TUK mana yang belum punya petugas untuk memindai pada hari H.
            ->when($admin, fn (Builder $query) => $query->withExists(['tuk as tuk_punya_petugas' => fn (Builder $q) => $q->whereHas('petugas', fn (Builder $p) => $p->siapBertugas())]))
            // Hari ini dulu, lalu yang akan datang (terdekat), lalu yang sudah lewat (terbaru).
            // Dibandingkan sebagai rentang supaya sama di PostgreSQL dan SQLite (yang menyimpan jam 00:00:00).
            ->orderByRaw('case when tanggal >= ? and tanggal < ? then 0 when tanggal >= ? then 1 else 2 end', [$hariIni, $besok, $besok])
            ->orderByRaw('case when tanggal >= ? then tanggal end asc', [$hariIni])
            ->orderByDesc('tanggal')
            ->orderBy('jam_mulai')
            ->paginate(10)
            ->withQueryString();

        $bentrok = $this->bentrokDiHalaman($jadwal->getCollection(), $admin, $user->petugasTuk);

        $jadwal = $jadwal
            ->through(function (JadwalAsesmen $j) use ($bentrok) {
                $lewat = $j->sudahLewat();

                return [
                    'ulid' => $j->ulid,
                    'skema' => $j->skema->only(['judul', 'nomor']),
                    'tuk' => $j->tuk->nama,
                    'tanggal' => $j->tanggal->locale('id')->translatedFormat('D, d M Y'),
                    'waktu' => $j->waktu(),
                    'ruang' => $j->ruang,
                    'jumlah_kelompok' => $j->kelompok_count,
                    'hari_ini' => $j->hariPelaksanaan(),
                    'sudah_lewat' => $lewat,
                    'tanpa_petugas' => ! $lewat && $j->tuk_punya_petugas === false,
                    // Admin: semua petugas TUK ini juga dijadwalkan di TUK lain pada jam yang sama.
                    // Petugas: dirinya memegang jadwal lain yang bersamaan di TUK berbeda.
                    'bentrok_petugas' => $bentrok[$j->id_jadwal] ?? null,
                    'rekap' => [
                        'total' => $j->peserta_count,
                        'hadir' => $j->hadir_count,
                        // Yang tidak dicatat sampai harinya lewat dianggap tidak hadir.
                        'tidak_hadir' => $lewat ? $j->peserta_count - $j->hadir_count : $j->tidak_hadir_count,
                        'belum' => $lewat ? 0 : $j->peserta_count - $j->hadir_count - $j->tidak_hadir_count,
                    ],
                ];
            });

        return Inertia::render('pelaksanaan/index', [
            'jadwal' => $jadwal,
            'filters' => ['waktu' => $waktu],
            'tuk_saya' => $tukSaya?->pluck('nama')->all(),
        ]);
    }

    /**
     * Penanda bentrok petugas untuk jadwal di satu halaman daftar, id_jadwal => keterangan singkat.
     * Admin hanya diberi tahu bila tidak ada petugas TUK itu yang bebas; petugas bila dirinya sendiri bentrok.
     *
     * @param  Collection<int, JadwalAsesmen>  $jadwal
     * @return array<int, string>
     */
    private function bentrokDiHalaman(Collection $jadwal, bool $admin, ?PetugasTuk $petugasSaya): array
    {
        $jadwal = $jadwal->reject(fn (JadwalAsesmen $j) => $j->sudahLewat());

        if ($jadwal->isEmpty() || (! $admin && $petugasSaya === null)) {
            return [];
        }

        $petugas = $admin ? BentrokPetugasTuk::petugasDiTuk($jadwal->pluck('id_tuk')->unique()) : collect([$petugasSaya]);
        $perJadwal = BentrokPetugasTuk::perJadwal(BentrokPetugasTuk::hitung($petugas), $petugas);
        $hasil = [];

        foreach ($jadwal as $j) {
            $bentrok = $perJadwal->get($j->id_jadwal, []);

            if ($bentrok === []) {
                continue;
            }

            $lain = collect($bentrok)->flatMap(fn (array $b) => array_column($b['jadwal'], 'tuk'))->unique()->join(', ');

            if (! $admin) {
                $hasil[$j->id_jadwal] = "Anda juga memegang jadwal bersamaan di {$lain}.";

                continue;
            }

            $jumlahPetugas = $petugas->filter(fn (PetugasTuk $p) => $p->bertugasDi($j->id_tuk))->count();

            if (count($bentrok) >= $jumlahPetugas) {
                $hasil[$j->id_jadwal] = "Semua petugas TUK ini juga dijadwalkan di {$lain} pada jam yang sama.";
            }
        }

        return $hasil;
    }

    /**
     * Halaman hari pelaksanaan: pemindai QR E-ID Card (petugas TUK), daftar presensi per kelompok yang
     * diperbarui berkala di browser (pantauan admin dan asesor), serta akses ke APL-02 dan pas foto peserta.
     */
    public function show(Request $request, JadwalAsesmen $jadwal): Response|RedirectResponse
    {
        $akses = AksesPelaksanaan::untuk($request->user(), $jadwal);

        if (! $jadwal->isDefinitif()) {
            return to_route('penjadwalan.jadwal.show', $jadwal)->with('error', 'Pelaksanaan & presensi baru tersedia setelah jadwal ditetapkan.');
        }

        $peserta = $jadwal->peserta()
            ->with(PelaksanaanPresenter::RELASI_PESERTA)
            ->when(! $akses->semuaKelompok(), fn (Builder $query) => $query->where('id_penugasan', $akses->penugasan->id_penugasan))
            ->get()
            ->each(fn (PesertaJadwal $p) => $p->setRelation('jadwal', $jadwal))
            ->sortBy(fn (PesertaJadwal $p) => [$p->penugasan->nomor_kelompok ?? PHP_INT_MAX, $p->nomor_urut ?? PHP_INT_MAX])
            ->values();

        $namaPencatat = PelaksanaanPresenter::namaPencatat($peserta);

        $kelompok = $peserta->groupBy('id_penugasan')
            ->map(fn ($milikKelompok) => PelaksanaanPresenter::kelompok($milikKelompok->first()->penugasan, $milikKelompok))
            ->values();

        return Inertia::render('pelaksanaan/show', [
            'jadwal' => JadwalPresenter::jadwal($jadwal),
            'akses' => [
                'peran' => $akses->peran->value,
                'admin' => $akses->isAdmin(),
                'kelompok_saya' => $akses->penugasan?->namaKelompok(),
                'bisa_pindai' => $akses->alasanTidakBisaMencatat(lewatPindaian: true) === null,
                'bisa_catat_manual' => $akses->alasanTidakBisaMencatat(lewatPindaian: false) === null,
                'alasan_ditutup' => $akses->alasanTidakBisaMencatat(lewatPindaian: false),
                'pantau_langsung' => $akses->pantauLangsung(),
                'bisa_atur_ruang' => $akses->isAdmin() && ! $jadwal->sudahLewat(),
                'bisa_ekspor' => $akses->isAdmin(),
                // Tanpa petugas yang siap, tidak ada yang bisa memindai di TUK ini pada hari H.
                'tanpa_petugas' => $akses->isAdmin() && ! $jadwal->sudahLewat()
                    && ! $jadwal->tuk->petugas()->siapBertugas()->exists(),
                'bentrok_petugas' => $akses->isAdmin() ? BentrokPetugasTuk::untukJadwal($jadwal) : null,
                'bentrok_saya' => $akses->isPetugas() ? BentrokPetugasTuk::jadwalLainPetugas($akses->petugas, $jadwal) : null,
            ],
            'kelompok' => $kelompok,
            'peserta' => $peserta->map(fn (PesertaJadwal $p) => PelaksanaanPresenter::peserta($p, $akses, $namaPencatat))->values(),
            'rekap' => PelaksanaanPresenter::rekap($peserta),
            'diperbarui' => now(JadwalAsesmen::zonaLokal())->format('H.i.s'),
        ]);
    }

    /**
     * Admin mengatur ruang tiap kelompok (mis. kelompok 2 pindah ke Lab 3). Peserta dan asesor
     * kelompok itu diberi tahu bila ruangnya berubah.
     */
    public function ruangKelompok(Request $request, JadwalAsesmen $jadwal, PenugasanAsesor $penugasan): RedirectResponse
    {
        abort_unless($penugasan->id_jadwal === $jadwal->id_jadwal && $penugasan->isDiterima(), 404);

        if (! $jadwal->isDefinitif() || $jadwal->sudahLewat()) {
            return back()->with('error', 'Ruang kelompok hanya bisa diatur untuk jadwal definitif yang belum lewat.');
        }

        $data = $request->validate(
            ['ruang_kelompok' => ['nullable', 'string', 'max:100']],
            ['ruang_kelompok.max' => 'Nama ruang maksimal :max karakter.'],
        );

        $penugasan->setRelation('jadwal', $jadwal);
        $ruangLama = $penugasan->ruang();

        $penugasan->forceFill(['ruang_kelompok' => filled($data['ruang_kelompok'] ?? null) ? trim($data['ruang_kelompok']) : null])->save();

        $nama = $penugasan->namaKelompok() ?? 'Kelompok';

        if ((string) $ruangLama === (string) $penugasan->ruang()) {
            return back()->with('success', "Ruang {$nama} tersimpan.");
        }

        $penugasan->load(['asesor.user', 'peserta.permohonan.dataDiri.user', 'peserta.permohonan.skema']);
        $penerima = $penugasan->peserta->map(fn (PesertaJadwal $p) => $p->permohonan->dataDiri->user)->filter();

        if ($penugasan->asesor->user) {
            $penerima->push($penugasan->asesor->user);
        }

        $penerima->each(fn ($user) => $user->notify(new RuangKelompokDiperbarui($penugasan, $ruangLama)));

        return back()->with('success', "Ruang {$nama} diperbarui. Pemberitahuan dikirim ke {$penerima->count()} peserta dan asesor kelompok ini.");
    }
}
