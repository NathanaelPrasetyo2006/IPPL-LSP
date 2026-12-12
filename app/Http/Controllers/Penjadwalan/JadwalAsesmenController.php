<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Enums\StatusJadwal;
use App\Enums\StatusPenugasan;
use App\Enums\StatusPermohonan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Penjadwalan\JadwalAsesmenRequest;
use App\Models\AsesmenMandiri;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\PesertaJadwal;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Notifications\JadwalAsesmenDefinitif;
use App\Notifications\JadwalAsesmenDiperbarui;
use App\Notifications\PesertaPenugasanDitetapkan;
use App\Support\BentrokPetugasTuk;
use App\Support\JadwalPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jadwal uji kompetensi: draf jadwal, lalu ditetapkan (definitif) setelah asesor menerima tugas
 * dan peserta di-plot. Penawaran asesor dan plotting ada di controller tersendiri.
 */
class JadwalAsesmenController extends Controller
{
    /**
     * Daftar jadwal, bisa difilter status.
     */
    public function index(Request $request): Response
    {
        $status = StatusJadwal::tryFrom((string) $request->query('status'));

        $jadwal = JadwalAsesmen::query()
            ->with(['skema:id_skema,judul,nomor', 'tuk:id_tuk,nama', 'periode:id_periode,nama'])
            ->withCount([
                'peserta',
                'penugasan as asesor_diterima_count' => fn ($query) => $query->where('status', StatusPenugasan::Diterima),
                'penugasan as asesor_menunggu_count' => fn ($query) => $query->where('status', StatusPenugasan::Menunggu),
            ])
            ->when($status, fn ($query) => $query->where('status', $status))
            // Jadwal terdekat lebih dulu; yang sudah lewat turun ke bawah.
            ->orderByRaw('case when tanggal >= ? then 0 else 1 end', [JadwalAsesmen::hariIni()->toDateString()])
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (JadwalAsesmen $j) => [
                'id_jadwal' => $j->id_jadwal,
                'ulid' => $j->ulid,
                'skema' => $j->skema->only(['judul', 'nomor']),
                'tuk' => $j->tuk->nama,
                'periode' => $j->periode?->nama,
                'tanggal' => $j->tanggal->locale('id')->translatedFormat('D, d M Y'),
                'waktu' => $j->waktu(),
                'ruang' => $j->ruang,
                'kuota' => $j->kuota,
                'jumlah_peserta' => $j->peserta_count,
                'asesor_diterima' => $j->asesor_diterima_count,
                'asesor_menunggu' => $j->asesor_menunggu_count,
                'status' => $j->status->value,
                'sudah_lewat' => $j->sudahLewat(),
            ]);

        return Inertia::render('penjadwalan/jadwal/index', [
            'jadwal' => $jadwal,
            'filters' => ['status' => $status?->value],
            'stats' => [
                'draf' => JadwalAsesmen::query()->where('status', StatusJadwal::Draf)->count(),
                'definitif_mendatang' => JadwalAsesmen::query()->where('status', StatusJadwal::Definitif)->whereDate('tanggal', '>=', JadwalAsesmen::hariIni())->count(),
                'menunggu_respons' => PenugasanAsesor::query()->where('status', StatusPenugasan::Menunggu)->count(),
                'peserta_belum_dijadwalkan' => self::pesertaSiap()->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('penjadwalan/jadwal/create', [
            'periodeOptions' => $this->periodeOptions(),
        ]);
    }

    public function store(JadwalAsesmenRequest $request): RedirectResponse
    {
        $jadwal = JadwalAsesmen::create([
            ...$request->validated(),
            'status' => StatusJadwal::Draf,
            'id_pembuat' => $request->user()->id_user,
        ]);

        return to_route('penjadwalan.jadwal.show', $jadwal)
            ->with('success', 'Draf jadwal tersimpan. Lanjutkan dengan mengirim penawaran penugasan ke asesor.');
    }

    /**
     * Halaman kerja satu jadwal: penawaran asesor, plotting peserta, dan penetapan.
     */
    public function show(JadwalAsesmen $jadwal): Response
    {
        $jadwal->load(['penugasan' => fn ($query) => $query->with('asesor')->withCount('peserta')->orderBy('dikirim_pada')]);
        $draf = $jadwal->isDraf();

        $peserta = $draf
            ? $jadwal->kandidatPeserta()->with(['dataDiri:id_data_diri,kode_asesi,nama_lengkap', 'kartuPeserta:id_kartu,id_permohonan,nomor', 'pesertaJadwal'])->get()
            : $jadwal->peserta()->with(['permohonan.dataDiri:id_data_diri,kode_asesi,nama_lengkap', 'permohonan.kartuPeserta:id_kartu,id_permohonan,nomor'])->get()
                ->map(fn (PesertaJadwal $p) => $p->permohonan->setRelation('pesertaJadwal', $p));

        return Inertia::render('penjadwalan/jadwal/show', [
            'jadwal' => [
                ...JadwalPresenter::jadwal($jadwal),
                'jumlah_peserta' => $jadwal->peserta()->count(),
                'bisa_diubah' => $draf,
            ],
            'penugasan' => $jadwal->penugasan->map(fn (PenugasanAsesor $p) => [
                ...JadwalPresenter::penugasan($p),
                'jumlah_peserta' => $p->peserta_count,
            ])->values(),
            'peserta' => $peserta
                ->sortBy(fn (PermohonanSertifikasi $p) => $p->dataDiri->nama_lengkap)
                ->map(fn (PermohonanSertifikasi $p) => [
                    'id_permohonan' => $p->id_permohonan,
                    'ulid' => $p->ulid,
                    'nomor' => $p->nomor,
                    'nama' => $p->dataDiri->nama_lengkap,
                    'kode_asesi' => $p->dataDiri->kode_asesi,
                    'kartu' => $p->kartuPeserta?->nomor,
                    'id_penugasan' => $p->pesertaJadwal?->id_penugasan,
                ])
                ->values(),
            'asesorOptions' => $draf ? $this->asesorOptions($jadwal) : [],
            'kendalaTetapkan' => $draf ? $this->kendalaTetapkan($jadwal) : [],
            // Petugas TUK ini yang juga memegang jadwal bersamaan di TUK lain.
            'bentrokPetugas' => BentrokPetugasTuk::untukJadwal($jadwal),
        ]);
    }

    public function edit(JadwalAsesmen $jadwal): Response|RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return to_route('penjadwalan.jadwal.show', $jadwal)->with('error', 'Jadwal yang sudah ditetapkan tidak dapat diubah.');
        }

        return Inertia::render('penjadwalan/jadwal/edit', [
            'jadwal' => [
                'ulid' => $jadwal->ulid,
                'id_periode' => $jadwal->id_periode,
                'id_skema' => $jadwal->id_skema,
                'id_tuk' => $jadwal->id_tuk,
                'tanggal' => $jadwal->tanggal->toDateString(),
                'jam_mulai' => $jadwal->jam_mulai,
                'jam_selesai' => $jadwal->jam_selesai,
                'kuota' => $jadwal->kuota,
                'ruang' => $jadwal->ruang,
                'keterangan' => $jadwal->keterangan,
            ],
            'identitasTerkunci' => $jadwal->identitasTerkunci(),
            'jumlahPeserta' => $jadwal->peserta()->count(),
            'periodeOptions' => $this->periodeOptions(),
        ]);
    }

    public function update(JadwalAsesmenRequest $request, JadwalAsesmen $jadwal): RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return to_route('penjadwalan.jadwal.show', $jadwal)->with('error', 'Jadwal yang sudah ditetapkan tidak dapat diubah.');
        }

        $data = $request->validated();

        // Asesor sudah ditawari jadwal dengan tanggal, jam, dan lokasi ini.
        if ($request->identitasTerkunci()) {
            $berubah = array_filter(JadwalAsesmen::KOLOM_TERKUNCI, fn (string $kolom) => $this->nilaiKolom($jadwal, $kolom) !== $this->nilaiIsian($data, $kolom));

            if ($berubah !== []) {
                throw ValidationException::withMessages(array_fill_keys(
                    array_values($berubah),
                    'Tidak dapat diubah karena jadwal sudah ditawarkan ke asesor. Batalkan penawarannya lebih dulu.',
                ));
            }
        }

        $jumlahPeserta = $jadwal->peserta()->count();

        if ($data['kuota'] < $jumlahPeserta) {
            throw ValidationException::withMessages(['kuota' => "Kuota tidak boleh kurang dari jumlah peserta yang sudah di-plot ({$jumlahPeserta})."]);
        }

        $sebelum = ['Ruang' => $jadwal->ruang, 'Catatan' => $jadwal->keterangan];

        $jadwal->update($data);

        $dikabari = $this->kabariPerubahanJadwal($jadwal, $sebelum);

        return to_route('penjadwalan.jadwal.show', $jadwal)->with('success', $dikabari > 0
            ? "Jadwal berhasil diperbarui. Perubahan diberitahukan ke {$dikabari} asesor yang sudah ditawari jadwal ini."
            : 'Jadwal berhasil diperbarui.');
    }

    /**
     * Asesor yang penawarannya masih aktif sudah menerima rincian jadwal ini, jadi perubahan ruang
     * atau catatan perlu dikabarkan. Tanggal, jam, dan lokasi sudah terkunci selama ada penawaran aktif.
     *
     * @param  array{Ruang: string|null, Catatan: string|null}  $sebelum
     * @return int Jumlah asesor yang diberi tahu.
     */
    private function kabariPerubahanJadwal(JadwalAsesmen $jadwal, array $sebelum): int
    {
        $sesudah = ['Ruang' => $jadwal->ruang, 'Catatan' => $jadwal->keterangan];
        $perubahan = [];

        foreach ($sebelum as $label => $lama) {
            if ((string) $lama !== (string) $sesudah[$label]) {
                $perubahan[$label] = [$lama, $sesudah[$label]];
            }
        }

        if ($perubahan === []) {
            return 0;
        }

        $penugasan = $jadwal->penugasan()->whereIn('status', StatusPenugasan::aktif())->with('asesor.user')->get();

        foreach ($penugasan as $p) {
            $p->setRelation('jadwal', $jadwal);
            $p->asesor->user?->notify(new JadwalAsesmenDiperbarui($p, $perubahan));
        }

        return $penugasan->count();
    }

    public function destroy(JadwalAsesmen $jadwal): RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return back()->with('error', 'Jadwal yang sudah ditetapkan tidak dapat dihapus.');
        }

        if ($jadwal->identitasTerkunci()) {
            return back()->with('error', 'Jadwal ini masih memiliki penawaran asesor yang menunggu atau diterima. Batalkan penawarannya lebih dulu.');
        }

        $jadwal->delete();

        return to_route('penjadwalan.jadwal.index')->with('success', 'Draf jadwal berhasil dihapus.');
    }

    /**
     * Tetapkan jadwal menjadi definitif lalu beri tahu peserta (tanggal, waktu, TUK/ruang, asesor) dan asesornya.
     */
    public function tetapkan(JadwalAsesmen $jadwal): RedirectResponse
    {
        if (! $jadwal->isDraf()) {
            return back()->with('error', 'Jadwal ini sudah ditetapkan sebelumnya.');
        }

        $kendala = $this->kendalaTetapkan($jadwal);

        if ($kendala !== []) {
            return back()->with('error', 'Jadwal belum bisa ditetapkan: '.implode(' ', $kendala));
        }

        $peserta = DB::transaction(function () use ($jadwal) {
            // Ubah status hanya bila masih draf, supaya klik ganda atau dua admin sekaligus tidak
            // menetapkan jadwal yang sama dua kali (dan mengirim pemberitahuan ganda ke peserta).
            $diubah = JadwalAsesmen::query()
                ->whereKey($jadwal->id_jadwal)
                ->where('status', StatusJadwal::Draf)
                ->update(['status' => StatusJadwal::Definitif, 'ditetapkan_pada' => now(), 'updated_at' => now()]);

            if ($diubah === 0) {
                return null;
            }

            $jadwal->refresh();

            // Peserta setiap asesor menjadi satu kelompok bernomor, dengan nomor urut peserta.
            $jadwal->alokasikanKelompok();

            $peserta = $jadwal->peserta()->with(['penugasan.asesor', 'permohonan.dataDiri.user', 'permohonan.skema'])->get();

            // Kepala formulir APL-02 peserta ikut terisi asesor dan tanggal asesmennya.
            foreach ($peserta as $p) {
                AsesmenMandiri::query()->where('id_permohonan', $p->id_permohonan)->update([
                    'id_asesor' => $p->penugasan->id_asesor,
                    'tanggal_mulai' => $jadwal->tanggal,
                    'tanggal_selesai' => $jadwal->tanggal,
                ]);
            }

            return $peserta;
        });

        if ($peserta === null) {
            return back()->with('error', 'Jadwal ini sudah ditetapkan sebelumnya.');
        }

        // Dikirim setelah commit supaya tidak ada pemberitahuan untuk penetapan yang batal.
        foreach ($peserta as $p) {
            $p->setRelation('jadwal', $jadwal);
            $p->permohonan->dataDiri->user?->notify(new JadwalAsesmenDefinitif($p));
        }

        foreach ($peserta->groupBy('id_penugasan') as $milikAsesor) {
            $penugasan = $milikAsesor->first()->penugasan->setRelation('jadwal', $jadwal);
            $penugasan->asesor->user?->notify(new PesertaPenugasanDitetapkan($penugasan, $milikAsesor->count()));
        }

        return to_route('penjadwalan.jadwal.show', $jadwal)
            ->with('success', "Jadwal ditetapkan. Pemberitahuan jadwal dikirim ke {$peserta->count()} peserta dan asesornya.");
    }

    /**
     * Permohonan yang siap dijadwalkan (APL-01 diterima, APL-02 terkirim) tetapi belum masuk jadwal mana pun.
     *
     * @return Builder<PermohonanSertifikasi>
     */
    public static function pesertaSiap(): Builder
    {
        return PermohonanSertifikasi::query()
            ->where('status', StatusPermohonan::Diterima)
            ->whereNotNull('id_tuk')
            ->whereHas('asesmenMandiri', fn ($query) => $query->whereNotNull('diajukan_pada'))
            ->whereHas('dataDiri.user', fn ($query) => $query->whereNull('nonaktif_pada'))
            ->whereDoesntHave('pesertaJadwal');
    }

    /**
     * Syarat penetapan yang belum terpenuhi, dalam kalimat untuk admin.
     *
     * @return list<string>
     */
    private function kendalaTetapkan(JadwalAsesmen $jadwal): array
    {
        $jadwal->loadMissing(['penugasan' => fn ($query) => $query->with('asesor')->withCount('peserta')]);
        $kendala = [];

        if ($jadwal->sudahLewat()) {
            $kendala[] = 'Tanggal uji sudah lewat; ubah tanggalnya lebih dulu.';
        }

        if ($jadwal->penugasan->contains(fn (PenugasanAsesor $p) => $p->isMenunggu())) {
            $kendala[] = 'Masih ada penawaran asesor yang belum direspons; tunggu responsnya atau batalkan penawaran tersebut.';
        }

        $diterima = $jadwal->penugasan->filter(fn (PenugasanAsesor $p) => $p->isDiterima());

        if ($diterima->isEmpty()) {
            $kendala[] = 'Belum ada asesor yang menerima penugasan.';
        }

        if ($jadwal->peserta()->doesntExist()) {
            $kendala[] = 'Belum ada peserta yang di-plot ke asesor.';
        }

        $tanpaPeserta = $diterima->filter(fn (PenugasanAsesor $p) => $p->peserta_count === 0);

        if ($diterima->count() > 0 && $tanpaPeserta->isNotEmpty() && $jadwal->peserta()->exists()) {
            $kendala[] = 'Asesor '.$tanpaPeserta->map(fn (PenugasanAsesor $p) => $p->asesor->nama)->join(', ', ' dan ').' belum mendapat peserta; plot peserta atau batalkan penugasannya.';
        }

        return $kendala;
    }

    /**
     * Semua asesor beserta ketersediaannya untuk jadwal ini, kecuali yang penawarannya masih aktif.
     *
     * @return list<array<string, mixed>>
     */
    private function asesorOptions(JadwalAsesmen $jadwal): array
    {
        $sudahDitawari = $jadwal->penugasan
            ->filter(fn (PenugasanAsesor $p) => in_array($p->status->value, StatusPenugasan::aktif(), true))
            ->pluck('id_asesor')
            ->all();

        $bersamaan = $jadwal->jadwalBersamaan();

        return Asesor::query()
            ->with('user')
            ->whereNotIn('id_asesor', $sudahDitawari)
            ->orderBy('nama')
            ->get()
            ->map(fn (Asesor $asesor) => [
                'id_asesor' => $asesor->id_asesor,
                'nama' => $asesor->nama,
                'no_reg' => $asesor->no_reg,
                'kode_asesor' => $asesor->kode_asesor,
                'bidang_keahlian' => $asesor->bidang_keahlian,
                'alasan_tidak_tersedia' => $jadwal->alasanAsesorTidakTersedia($asesor, $bersamaan),
            ])
            ->all();
    }

    /**
     * Periode beserta skema dan lokasinya untuk isian form, lengkap dengan jumlah peserta yang siap dijadwalkan.
     *
     * @return list<array<string, mixed>>
     */
    private function periodeOptions(): array
    {
        // Jumlah peserta siap per "id_periode-id_skema-id_tuk".
        $siap = self::pesertaSiap()
            ->selectRaw('id_periode, id_skema, id_tuk, count(*) as jumlah')
            ->groupBy('id_periode', 'id_skema', 'id_tuk')
            ->get()
            ->mapWithKeys(fn ($baris) => ["{$baris->id_periode}-{$baris->id_skema}-{$baris->id_tuk}" => (int) $baris->jumlah]);

        return PeriodePendaftaran::query()
            ->with(['skema' => fn ($query) => $query->orderBy('nomor'), 'tuk'])
            ->orderByDesc('tanggal_buka')
            ->get()
            ->map(fn (PeriodePendaftaran $periode) => [
                'id_periode' => $periode->id_periode,
                'nama' => $periode->nama,
                'status' => $periode->status(),
                'skema' => $periode->skema->map(fn (SkemaSertifikasi $skema) => [
                    'id_skema' => $skema->id_skema,
                    'judul' => $skema->judul,
                    'nomor' => $skema->nomor,
                    'lokasi' => $periode->tuk
                        ->filter(fn (Tuk $tuk) => (int) $tuk->pivot->id_skema === $skema->id_skema)
                        ->sortBy('nama')
                        ->map(fn (Tuk $tuk) => [
                            ...$tuk->ringkas(),
                            'siap' => $siap["{$periode->id_periode}-{$skema->id_skema}-{$tuk->id_tuk}"] ?? 0,
                        ])
                        ->values(),
                ])->values(),
            ])
            ->all();
    }

    /**
     * Nilai kolom terkunci dalam bentuk yang sama dengan nilaiIsian().
     */
    private function nilaiKolom(JadwalAsesmen $jadwal, string $kolom): string
    {
        return $kolom === 'tanggal' ? $jadwal->tanggal->toDateString() : (string) $jadwal->{$kolom};
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nilaiIsian(array $data, string $kolom): string
    {
        return $kolom === 'tanggal' ? Carbon::parse($data['tanggal'])->toDateString() : (string) $data[$kolom];
    }
}
