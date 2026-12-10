<?php

namespace App\Http\Controllers\Asesor;

use App\Enums\StatusPenugasan;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\PenugasanAsesor;
use App\Models\PesertaJadwal;
use App\Models\User;
use App\Notifications\ResponsPenugasanAsesor;
use App\Support\JadwalPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Penawaran penugasan milik asesor yang sedang login: konfirmasi terima/tolak dan daftar peserta yang dinilai.
 */
class PenugasanController extends Controller
{
    public function index(Request $request): Response
    {
        $asesor = $this->asesor($request);

        $penugasan = $asesor->penugasan()
            ->with(['jadwal.skema', 'jadwal.tuk', 'jadwal.periode'])
            ->withCount('peserta')
            ->get()
            // Yang perlu direspons di atas, lalu jadwal terdekat.
            ->sortBy(fn (PenugasanAsesor $p) => [$p->isMenunggu() ? 0 : 1, $p->jadwal->sudahLewat() ? 1 : 0, $p->jadwal->tanggal->timestamp])
            ->map(fn (PenugasanAsesor $p) => [
                ...JadwalPresenter::penugasan($p),
                'jadwal' => JadwalPresenter::jadwal($p->jadwal),
                'jumlah_peserta' => $p->peserta_count,
            ])
            ->values();

        return Inertia::render('asesor/penugasan/index', [
            'penugasan' => $penugasan,
            'stats' => [
                'menunggu' => $penugasan->where('status', StatusPenugasan::Menunggu->value)->count(),
                'mendatang' => $penugasan->where('status', StatusPenugasan::Diterima->value)->where('jadwal.sudah_lewat', false)->count(),
            ],
        ]);
    }

    public function show(Request $request, PenugasanAsesor $penugasan): Response
    {
        $this->pastikanPemilik($request, $penugasan);

        $penugasan->load(['jadwal', 'peserta.permohonan.dataDiri', 'peserta.permohonan.kartuPeserta', 'peserta.permohonan.asesmenMandiri']);
        $definitif = $penugasan->isDiterima() && $penugasan->jadwal->isDefinitif();

        return Inertia::render('asesor/penugasan/show', [
            'penugasan' => [
                ...JadwalPresenter::penugasan($penugasan),
                'jadwal' => JadwalPresenter::jadwal($penugasan->jadwal),
                'bisa_direspons' => $this->alasanTidakBisaRespons($penugasan) === null,
                'nama_kelompok' => $penugasan->namaKelompok(),
                'ruang' => $penugasan->ruang(),
                // Halaman pelaksanaan (presensi) terbuka setelah jadwal ditetapkan.
                'bisa_pelaksanaan' => $definitif,
            ],
            // Daftar peserta baru final setelah jadwal ditetapkan; sebelumnya masih bisa berubah.
            'peserta' => $penugasan->isDiterima()
                ? $penugasan->peserta
                    ->each(fn (PesertaJadwal $p) => $p->setRelation('jadwal', $penugasan->jadwal))
                    ->sortBy(fn (PesertaJadwal $p) => [$p->nomor_urut ?? PHP_INT_MAX, $p->permohonan->dataDiri->nama_lengkap])
                    ->map(fn (PesertaJadwal $p) => [
                        'nomor' => $p->permohonan->nomor,
                        'ulid' => $p->permohonan->ulid,
                        'nama' => $p->permohonan->dataDiri->nama_lengkap,
                        'kode_asesi' => $p->permohonan->dataDiri->kode_asesi,
                        'kartu' => $p->permohonan->kartuPeserta?->nomor,
                        'nomor_urut' => $p->nomor_urut,
                        // Kehadiran dan APL-02 peserta baru relevan setelah jadwal ditetapkan.
                        'kehadiran' => $definitif ? $p->kehadiran() : null,
                        'apl02_url' => $definitif && $p->permohonan->asesmenMandiri?->sudahDiajukan()
                            ? route('asesor.peserta.apl-02', $p->permohonan)
                            : null,
                    ])
                    ->values()
                : [],
        ]);
    }

    /**
     * Asesor bersedia; surat tugas terbit otomatis.
     */
    public function terima(Request $request, PenugasanAsesor $penugasan): RedirectResponse
    {
        $asesor = $this->pastikanPemilik($request, $penugasan);

        if ($alasan = $this->alasanTidakBisaRespons($penugasan)) {
            return back()->with('error', $alasan);
        }

        // Penawaran lain di jam yang sama boleh menumpuk, tetapi hanya satu yang bisa diterima.
        $bentrok = $penugasan->jadwal->bentrokUntuk($asesor, [StatusPenugasan::Diterima->value]);

        if ($bentrok) {
            return back()->with('error', "Anda sudah menerima tugas lain pada waktu yang sama (skema {$bentrok->skema->judul}, {$bentrok->waktu()}). Tolak penawaran ini atau hubungi admin LSP.");
        }

        if (! $penugasan->terima()) {
            return back()->with('error', 'Penawaran ini baru saja ditarik admin atau jadwalnya sudah ditetapkan. Muat ulang halaman untuk melihat status terbaru.');
        }

        $this->beriTahuAdmin($penugasan);

        return to_route('surat-tugas.show', $penugasan)
            ->with('success', "Terima kasih, penugasan Anda terkonfirmasi. Surat tugas {$penugasan->nomor_surat_tugas} sudah terbit.");
    }

    /**
     * Asesor tidak bersedia; alasan wajib diisi supaya admin bisa mencari pengganti.
     */
    public function tolak(Request $request, PenugasanAsesor $penugasan): RedirectResponse
    {
        $this->pastikanPemilik($request, $penugasan);

        if ($alasan = $this->alasanTidakBisaRespons($penugasan)) {
            return back()->with('error', $alasan);
        }

        $data = $request->validate(
            ['alasan' => ['required', 'string', 'min:10', 'max:500']],
            [
                'alasan.required' => 'Tuliskan alasan penolakan.',
                'alasan.min' => 'Alasan penolakan minimal :min karakter.',
                'alasan.max' => 'Alasan penolakan maksimal :max karakter.',
            ],
        );

        if (! $penugasan->tolak(trim($data['alasan']))) {
            return back()->with('error', 'Penawaran ini baru saja ditarik admin atau jadwalnya sudah ditetapkan. Muat ulang halaman untuk melihat status terbaru.');
        }

        $this->beriTahuAdmin($penugasan);

        return to_route('asesor.penugasan.index')->with('success', 'Penolakan Anda sudah dikirim ke admin LSP.');
    }

    private function alasanTidakBisaRespons(PenugasanAsesor $penugasan): ?string
    {
        return match (true) {
            ! $penugasan->isMenunggu() => 'Penawaran ini sudah direspons atau dibatalkan.',
            ! $penugasan->jadwal->isDraf() => 'Jadwal ini sudah ditetapkan.',
            $penugasan->jadwal->sudahLewat() => 'Tanggal uji pada penawaran ini sudah lewat.',
            default => null,
        };
    }

    private function beriTahuAdmin(PenugasanAsesor $penugasan): void
    {
        $penugasan->loadMissing(['asesor', 'jadwal.skema']);

        Notification::send(User::query()->where('role', UserRole::Admin)->get(), new ResponsPenugasanAsesor($penugasan));
    }

    private function pastikanPemilik(Request $request, PenugasanAsesor $penugasan): Asesor
    {
        $asesor = $this->asesor($request);

        abort_unless($penugasan->id_asesor === $asesor->id_asesor, 404);

        return $asesor;
    }

    private function asesor(Request $request): Asesor
    {
        $asesor = $request->user()->asesor;

        // Akun ber-role asesor selalu dibuat bersama baris asesor; ini hanya pengaman.
        abort_if($asesor === null, 404, 'Data asesor untuk akun ini tidak ditemukan.');

        return $asesor;
    }
}
