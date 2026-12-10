<?php

namespace App\Http\Controllers\Sertifikasi;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AsesmenMandiri;
use App\Models\Elemen;
use App\Models\HasilElemen;
use App\Models\KartuPeserta;
use App\Models\PermohonanSertifikasi;
use App\Models\UnitKompetensi;
use App\Models\User;
use App\Notifications\AsesmenMandiriMasuk;
use App\Notifications\KartuPesertaTerbit;
use App\Support\AsesmenMandiriPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * FR-APL-02 (Asesmen Mandiri) dan E-ID Card untuk peserta yang lolos verifikasi APL-01.
 *
 * Asesi menilai dirinya K/BK per elemen dan boleh menyimpan draf. Setelah dikirim, isian
 * terkunci dan E-ID Card terbit otomatis.
 */
class AsesmenMandiriController extends Controller
{
    public const MAKS_BUKTI = 1000;

    public function edit(Request $request, PermohonanSertifikasi $permohonan): Response|RedirectResponse
    {
        $this->pastikanPemilik($request, $permohonan);

        if (! $permohonan->bisaIsiApl02()) {
            return to_route('sertifikasi.show', $permohonan)
                ->with('error', 'Asesmen mandiri (APL-02) baru bisa diisi setelah permohonan APL-01 Anda diterima.');
        }

        $formulir = AsesmenMandiriPresenter::formulir($permohonan);

        return Inertia::render('sertifikasi/apl-02', [
            ...$formulir,
            'mode' => 'asesi',
            'bisaUbah' => $formulir['status'] !== 'terkirim' && $formulir['unit_belum_siap'] === [],
            'maksBukti' => self::MAKS_BUKTI,
        ]);
    }

    /**
     * Simpan draf, atau kirim APL-02 (`kirim` = true) lalu terbitkan E-ID Card.
     *
     * @throws ValidationException
     */
    public function update(Request $request, PermohonanSertifikasi $permohonan): RedirectResponse
    {
        $this->pastikanPemilik($request, $permohonan);

        if (! $permohonan->bisaIsiApl02()) {
            return to_route('sertifikasi.show', $permohonan)
                ->with('error', 'Asesmen mandiri (APL-02) baru bisa diisi setelah permohonan APL-01 Anda diterima.');
        }

        if ($permohonan->asesmenMandiri?->sudahDiajukan()) {
            return to_route('sertifikasi.apl-02', $permohonan)->with('error', 'APL-02 ini sudah dikirim dan tidak bisa diubah lagi.');
        }

        $unit = AsesmenMandiriPresenter::unitSkema($permohonan);

        if (AsesmenMandiriPresenter::unitBelumSiap($unit) !== []) {
            return to_route('sertifikasi.apl-02', $permohonan)
                ->with('error', 'Daftar pertanyaan asesmen mandiri untuk skema ini belum lengkap. Silakan tunggu informasi dari admin LSP.');
        }

        $elemen = $unit->flatMap(fn (UnitKompetensi $u) => $u->elemen);
        $kirim = $request->boolean('kirim');

        $data = $request->validate([
            'jawaban' => ['present', 'array'],
            'jawaban.*' => ['array:penilaian,bukti'],
            'jawaban.*.penilaian' => ['nullable', Rule::in([HasilElemen::KOMPETEN, HasilElemen::BELUM_KOMPETEN])],
            'jawaban.*.bukti' => ['nullable', 'string', 'max:'.self::MAKS_BUKTI],
            'pernyataan' => [$kirim ? 'accepted' : 'nullable'],
        ], [
            'jawaban.*.penilaian.in' => 'Pilih K (kompeten) atau BK (belum kompeten).',
            'jawaban.*.bukti.max' => 'Bukti kompetensi maksimal :max karakter.',
            'pernyataan.accepted' => 'Centang pernyataan bahwa penilaian ini Anda isi dengan jujur sebelum mengirim.',
        ]);

        $jawaban = $data['jawaban'];

        if ($kirim) {
            $kosong = $elemen->filter(fn (Elemen $e) => blank($jawaban[$e->id_elemen]['penilaian'] ?? null));

            if ($kosong->isNotEmpty()) {
                throw ValidationException::withMessages($kosong->mapWithKeys(fn (Elemen $e) => [
                    "jawaban.{$e->id_elemen}.penilaian" => 'Pilih K (kompeten) atau BK (belum kompeten).',
                ])->all());
            }
        }

        $kartu = DB::transaction(function () use ($permohonan, $elemen, $jawaban, $kirim) {
            $asesmen = AsesmenMandiri::query()->createOrFirst(
                ['id_permohonan' => $permohonan->id_permohonan],
                ['id_skema' => $permohonan->id_skema, 'id_data_diri' => $permohonan->id_data_diri],
            );

            // Dikunci lalu diperiksa ulang: dua kiriman bersamaan (klik ganda, dua tab) tidak boleh
            // sama-sama lolos pemeriksaan "belum dikirim" di atas.
            $asesmen = AsesmenMandiri::query()->lockForUpdate()->findOrFail($asesmen->getKey());

            if ($asesmen->sudahDiajukan()) {
                return false;
            }

            // Hanya elemen milik skema ini yang disimpan; kunci lain dari kiriman diabaikan.
            foreach ($elemen as $e) {
                $isi = $jawaban[$e->id_elemen] ?? [];
                $bukti = trim((string) ($isi['bukti'] ?? ''));

                $asesmen->hasil()->updateOrCreate(
                    ['id_elemen' => $e->id_elemen],
                    ['penilaian' => $isi['penilaian'] ?? null, 'bukti_kompetensi' => $bukti === '' ? null : $bukti],
                );
            }

            if (! $kirim) {
                $asesmen->touch();

                return null;
            }

            // Nama TUK disalin supaya formulir yang sudah dikirim tidak berubah bila master TUK diubah.
            $asesmen->update(['diajukan_pada' => now(), 'tuk' => $permohonan->tuk?->nama]);

            return KartuPeserta::terbitkan($permohonan);
        });

        if ($kartu === false) {
            return to_route('sertifikasi.apl-02', $permohonan)->with('error', 'APL-02 ini sudah dikirim dan tidak bisa diubah lagi.');
        }

        if (! $kartu) {
            return to_route('sertifikasi.apl-02', $permohonan)
                ->with('success', 'Draf asesmen mandiri tersimpan. Anda bisa melanjutkannya kapan saja sebelum dikirim.');
        }

        $permohonan->load(['dataDiri', 'skema']);
        $kartu->setRelation('permohonan', $permohonan);

        Notification::send(User::query()->where('role', UserRole::Admin)->get(), new AsesmenMandiriMasuk($permohonan));
        $request->user()->notify(new KartuPesertaTerbit($kartu));

        return to_route('sertifikasi.kartu', $permohonan)
            ->with('success', "Asesmen mandiri berhasil dikirim. E-ID Card {$kartu->nomor} Anda sudah terbit.");
    }

    /**
     * Pratinjau, unduh, dan cetak E-ID Card.
     */
    public function kartu(Request $request, PermohonanSertifikasi $permohonan): Response|RedirectResponse
    {
        $this->pastikanPemilik($request, $permohonan);

        $kartu = $permohonan->kartuPeserta;

        if (! $kartu) {
            return to_route($permohonan->bisaIsiApl02() ? 'sertifikasi.apl-02' : 'sertifikasi.show', $permohonan)
                ->with('error', 'E-ID Card terbit otomatis setelah Anda mengirim asesmen mandiri (APL-02).');
        }

        return Inertia::render('sertifikasi/kartu', [
            'kartu' => AsesmenMandiriPresenter::kartu($kartu),
            'permohonan' => $permohonan->only(['ulid', 'nomor']),
            'lembaga' => config('app.name'),
        ]);
    }

    /**
     * APL-02 yang sudah dikirim, dilihat admin LSP (baca saja).
     */
    public function lihat(PermohonanSertifikasi $permohonan): Response|RedirectResponse
    {
        if (! $permohonan->asesmenMandiri?->sudahDiajukan()) {
            return to_route('pendaftaran.verifikasi.show', $permohonan)->with('error', 'Peserta belum mengirim asesmen mandiri (APL-02).');
        }

        return Inertia::render('sertifikasi/apl-02', [
            ...AsesmenMandiriPresenter::formulir($permohonan),
            'mode' => 'admin',
            'bisaUbah' => false,
            'maksBukti' => self::MAKS_BUKTI,
        ]);
    }

    private function pastikanPemilik(Request $request, PermohonanSertifikasi $permohonan): void
    {
        abort_unless($permohonan->dataDiri?->id_user === $request->user()->id_user, 404);
    }
}
