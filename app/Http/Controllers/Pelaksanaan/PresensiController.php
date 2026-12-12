<?php

namespace App\Http\Controllers\Pelaksanaan;

use App\Enums\MetodePresensi;
use App\Enums\StatusKehadiran;
use App\Http\Controllers\Controller;
use App\Models\JadwalAsesmen;
use App\Models\KartuPeserta;
use App\Models\PermohonanSertifikasi;
use App\Models\PesertaJadwal;
use App\Support\AksesPelaksanaan;
use App\Support\PelaksanaanPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Presensi peserta di TUK lewat QR E-ID Card.
 *
 * Alurnya dua langkah: periksa() memvalidasi kartu dan menampilkan identitas peserta (pas foto,
 * nama, kelompok, ruang) tanpa mengubah data; setelah petugas TUK mencocokkan wajah peserta, store()
 * mencatat kehadirannya. Bila kamera bermasalah, kehadiran bisa dicatat manual dari daftar peserta.
 * Pemindaian hanya oleh petugas TUK; admin LSP mengoreksi dari daftar setelah hari pelaksanaan lewat.
 */
class PresensiController extends Controller
{
    private const BUKAN_PESERTA = 'E-ID Card tidak dikenali atau pemegangnya bukan peserta jadwal ini. Pastikan yang dipindai adalah QR pada E-ID Card (atau ketik nomor kartunya, mis. EID-2026-00001), atau hubungi admin LSP.';

    /**
     * Validasi hasil pindaian. Selalu 200 dengan `hasil`: valid | sudah_hadir | ditolak,
     * supaya pemindai bisa langsung lanjut ke kartu berikutnya tanpa menangani error HTTP.
     */
    public function periksa(Request $request, JadwalAsesmen $jadwal): JsonResponse
    {
        $akses = AksesPelaksanaan::untuk($request->user(), $jadwal);

        $data = $request->validate(
            ['kode' => ['required', 'string', 'max:500']],
            [
                'kode.required' => 'Pindai QR E-ID Card atau ketik nomor kartunya.',
                'kode.max' => 'Hasil pindaian terlalu panjang; pastikan yang dipindai adalah QR pada E-ID Card.',
            ],
        );

        if ($alasan = $akses->alasanTidakBisaMencatat(lewatPindaian: true)) {
            return $this->hasil('ditolak', $alasan);
        }

        $kartu = KartuPeserta::cariDariPindaian($data['kode']);
        $kartu?->load(['permohonan.dataDiri.user', 'permohonan.pesertaJadwal.jadwal.skema', 'permohonan.pesertaJadwal.jadwal.tuk']);
        $peserta = $kartu?->permohonan?->pesertaJadwal;
        $jadwalLain = $peserta?->id_jadwal !== $jadwal->id_jadwal ? $peserta?->jadwal : null;

        // Peserta yang salah masuk jadwal lain di TUK yang juga dipegang petugas ini boleh diarahkan,
        // karena petugas memang memegang jadwal itu. Selain itu, kartu yang tidak dikenal dan kartu peserta
        // lain dijawab sama persis, supaya nomor kartu yang berurutan tidak bisa dicoba satu per satu untuk
        // mengumpulkan identitas dan jadwal asesi lain.
        $bisaDiarahkan = $jadwalLain?->isDefinitif() && (bool) $akses->petugas?->bertugasDi($jadwalLain->id_tuk);

        if ($peserta === null || ($jadwalLain !== null && ! $bisaDiarahkan)) {
            return $this->hasil('ditolak', self::BUKAN_PESERTA);
        }

        $permohonan = $kartu->permohonan;
        $identitas = ['nama' => $permohonan->dataDiri->nama_lengkap, 'nomor_kartu' => $kartu->nomor, 'kode_asesi' => $permohonan->dataDiri->kode_asesi];

        if ($alasan = $kartu->alasanTidakBerlaku()) {
            return $this->hasil('ditolak', "E-ID Card {$kartu->nomor} tidak berlaku. {$alasan}", $identitas);
        }

        if ($jadwalLain !== null) {
            $lokasi = $jadwalLain->id_tuk === $jadwal->id_tuk ? '' : " di {$jadwalLain->tuk->nama}";

            return $this->hasil('ditolak', "Peserta ini bukan peserta jadwal ini. Ia terjadwal pada {$jadwalLain->tanggalLengkap()}, {$jadwalLain->waktu()}{$lokasi} (skema {$jadwalLain->skema->judul}). Arahkan peserta ke jadwal tersebut.", $identitas);
        }

        $peserta->load(PelaksanaanPresenter::RELASI_PESERTA)->setRelation('jadwal', $jadwal);

        // Petugas memegang semua kelompok jadwal di TUK-nya; ini hanya pengaman.
        abort_unless($akses->bolehMengelola($peserta), 404);

        $detail = PelaksanaanPresenter::peserta($peserta, $akses, PelaksanaanPresenter::namaPencatat(collect([$peserta])));

        if ($peserta->sudahHadir()) {
            return $this->hasil('sudah_hadir', "{$detail['nama']} sudah tercatat hadir pukul {$peserta->jamPresensi()}.", $detail);
        }

        return $this->hasil('valid', 'E-ID Card valid. Cocokkan wajah peserta dengan pas foto sebelum mencatat kehadiran.', $detail);
    }

    /**
     * Catat hadir (setelah identitas dicocokkan) atau tidak hadir.
     *
     * @throws ValidationException
     */
    public function store(Request $request, JadwalAsesmen $jadwal, PermohonanSertifikasi $permohonan): RedirectResponse
    {
        $akses = AksesPelaksanaan::untuk($request->user(), $jadwal);
        $peserta = $this->peserta($akses, $permohonan);

        $data = $request->validate([
            'status' => ['required', Rule::enum(StatusKehadiran::class)],
            'metode' => ['required', Rule::enum(MetodePresensi::class)],
            'kode' => ['nullable', 'required_if:metode,'.MetodePresensi::ScanQr->value, 'string', 'max:500'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'status.required' => 'Pilih status kehadiran.',
            'metode.required' => 'Metode presensi wajib diisi.',
            'kode.required_if' => 'Pindai ulang QR E-ID Card peserta.',
            'keterangan.max' => 'Keterangan maksimal :max karakter.',
        ]);

        $status = StatusKehadiran::from($data['status']);
        $metode = MetodePresensi::from($data['metode']);

        if ($status === StatusKehadiran::TidakHadir && $metode === MetodePresensi::ScanQr) {
            throw ValidationException::withMessages(['metode' => 'Ketidakhadiran dicatat dari daftar peserta, bukan lewat pindaian.']);
        }

        if ($alasan = $akses->alasanTidakBisaMencatat(lewatPindaian: $metode === MetodePresensi::ScanQr)) {
            return back()->with('error', $alasan);
        }

        $nama = $permohonan->dataDiri->nama_lengkap;

        if ($metode === MetodePresensi::ScanQr && KartuPeserta::cariDariPindaian($data['kode'])?->id_permohonan !== $permohonan->id_permohonan) {
            return back()->with('error', "Hasil pindaian tidak cocok dengan E-ID Card {$nama}. Pindai ulang kartunya.");
        }

        if ($status === StatusKehadiran::Hadir) {
            $kartu = $permohonan->kartuPeserta?->setRelation('permohonan', $permohonan);
            $alasan = $kartu ? $kartu->alasanTidakBerlaku() : 'Peserta belum memiliki E-ID Card.';

            if ($alasan) {
                return back()->with('error', "Kehadiran {$nama} tidak dapat dicatat. {$alasan}");
            }
        }

        if ($peserta->status_kehadiran === $status) {
            return back()->with('status', "{$nama} sudah tercatat {$this->labelStatus($status)} pukul {$peserta->jamPresensi()}.");
        }

        $peserta->catatKehadiran($status, $metode, $request->user(), $data['keterangan'] ?? null);

        return back()->with('success', $status === StatusKehadiran::Hadir
            ? "{$nama} tercatat hadir pukul {$peserta->jamPresensi()}."
            : "{$nama} dicatat tidak hadir.");
    }

    /**
     * Hapus catatan presensi yang keliru, mis. salah memilih peserta.
     */
    public function destroy(Request $request, JadwalAsesmen $jadwal, PermohonanSertifikasi $permohonan): RedirectResponse
    {
        $akses = AksesPelaksanaan::untuk($request->user(), $jadwal);
        $peserta = $this->peserta($akses, $permohonan);

        if ($alasan = $akses->alasanTidakBisaMencatat(lewatPindaian: false)) {
            return back()->with('error', $alasan);
        }

        if ($peserta->status_kehadiran === null) {
            return back()->with('error', 'Presensi peserta ini memang belum dicatat.');
        }

        $peserta->batalkanPresensi();

        return back()->with('success', "Catatan presensi {$permohonan->dataDiri->nama_lengkap} dibatalkan.");
    }

    private function peserta(AksesPelaksanaan $akses, PermohonanSertifikasi $permohonan): PesertaJadwal
    {
        $peserta = $permohonan->pesertaJadwal;

        abort_unless($peserta && $akses->bolehMengelola($peserta), 404);

        $permohonan->loadMissing(['dataDiri.user', 'kartuPeserta']);

        return $peserta->setRelation('jadwal', $akses->jadwal)->setRelation('permohonan', $permohonan);
    }

    private function labelStatus(StatusKehadiran $status): string
    {
        return mb_strtolower($status->label());
    }

    /**
     * @param  array<string, mixed>|null  $peserta
     */
    private function hasil(string $hasil, string $pesan, ?array $peserta = null): JsonResponse
    {
        return response()->json(['hasil' => $hasil, 'pesan' => $pesan, 'peserta' => $peserta]);
    }
}
