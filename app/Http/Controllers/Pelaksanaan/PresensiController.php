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
 * nama, kelompok) tanpa mengubah data; setelah petugas mencocokkan wajah peserta, store() mencatat
 * kehadirannya. Bila kamera bermasalah, kehadiran bisa dicatat manual dari daftar peserta.
 */
class PresensiController extends Controller
{
    private const BUKAN_PESERTA = 'E-ID Card tidak dikenali atau pemegangnya bukan peserta jadwal ini. Pastikan yang dipindai adalah QR pada E-ID Card, atau hubungi admin LSP.';

    /**
     * Validasi hasil pindaian. Selalu 200 dengan `hasil`: valid | sudah_hadir | kelompok_lain | ditolak,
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

        // Asesor hanya boleh tahu tentang pemegang kartu yang memang peserta jadwal ini. Kartu yang tidak
        // dikenal dan kartu peserta lain dijawab sama persis, supaya nomor kartu yang berurutan tidak bisa
        // dicoba satu per satu untuk mengumpulkan identitas dan jadwal asesi lain.
        if ($peserta?->id_jadwal !== $jadwal->id_jadwal && ! $akses->isAdmin()) {
            return $this->hasil('ditolak', self::BUKAN_PESERTA);
        }

        if ($kartu === null) {
            return $this->hasil('ditolak', 'QR tidak dikenali sebagai E-ID Card peserta. Pastikan yang dipindai adalah QR pada E-ID Card, atau ketik nomor kartunya (mis. EID-2026-00001).');
        }

        $permohonan = $kartu->permohonan;
        $identitas = ['nama' => $permohonan->dataDiri->nama_lengkap, 'nomor_kartu' => $kartu->nomor, 'kode_asesi' => $permohonan->dataDiri->kode_asesi];

        if ($alasan = $kartu->alasanTidakBerlaku()) {
            return $this->hasil('ditolak', "E-ID Card {$kartu->nomor} tidak berlaku. {$alasan}", $identitas);
        }

        // Sampai di sini hanya admin: rincian jadwal lain membantu mengarahkan peserta yang salah datang.
        if ($peserta?->id_jadwal !== $jadwal->id_jadwal) {
            $lain = $peserta?->jadwal;

            return $this->hasil('ditolak', $lain?->isDefinitif()
                ? "Peserta ini bukan peserta jadwal ini. Ia terjadwal pada {$lain->tanggalLengkap()}, {$lain->waktu()} di {$lain->tuk->nama} (skema {$lain->skema->judul})."
                : 'Peserta ini tidak terdaftar pada jadwal ini.', $identitas);
        }

        $peserta->load(PelaksanaanPresenter::RELASI_PESERTA)->setRelation('jadwal', $jadwal);
        $penugasan = $peserta->penugasan->setRelation('jadwal', $jadwal);

        if (! $akses->bolehMengelola($peserta)) {
            $ruang = $penugasan->ruang() ? " di ruang {$penugasan->ruang()}" : '';

            return $this->hasil('kelompok_lain', "Peserta ini anggota {$penugasan->namaKelompok()} (asesor {$penugasan->asesor->nama}){$ruang}. Arahkan peserta ke kelompoknya; presensinya dicatat asesor kelompok tersebut atau admin LSP.", [
                ...$identitas,
                'kelompok' => $penugasan->namaKelompok(),
                'ruang' => $penugasan->ruang(),
                'asesor' => $penugasan->asesor->nama,
            ]);
        }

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
