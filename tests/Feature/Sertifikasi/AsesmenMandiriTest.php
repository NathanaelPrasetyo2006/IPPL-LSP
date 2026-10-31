<?php

use App\Enums\StatusPermohonan;
use App\Models\Elemen;
use App\Models\KartuPeserta;
use App\Models\PermohonanSertifikasi;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\UnitKompetensi;
use App\Models\User;
use App\Notifications\AsesmenMandiriMasuk;
use App\Notifications\HasilVerifikasiApl01;
use App\Notifications\KartuPesertaTerbit;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();

    $this->skema = SkemaSertifikasi::factory()->create(['judul' => 'Ahli Madya Teknik Sumber Daya Air']);
    $unit = UnitKompetensi::factory()->create(['id_skema' => $this->skema->id_skema, 'urutan' => 1]);

    $this->elemen = collect(['Melaksanakan peraturan SMK3', 'Melaksanakan RUTR'])->map(function ($nama, $i) use ($unit) {
        $elemen = $unit->elemen()->create(['nama_elemen' => $nama, 'urutan' => $i + 1]);
        $elemen->pertanyaan()->create(['nomor' => ($i + 1).'.1', 'teks_pertanyaan' => 'Apakah anda dapat ...?', 'urutan' => 1]);

        return $elemen;
    });

    $this->permohonan = PermohonanSertifikasi::factory()->create([
        'id_skema' => $this->skema->id_skema,
        'id_tuk' => Tuk::factory()->create(['nama' => 'TUK Sewaktu Surabaya'])->id_tuk,
        'status' => StatusPermohonan::Diterima,
    ]);
    $this->asesi = $this->permohonan->dataDiri->user;
});

function urlApl02(PermohonanSertifikasi $p): string
{
    return "/sertifikasi/permohonan/{$p->ulid}/apl-02";
}

/**
 * @return array<int, array{penilaian: string, bukti: string}>
 */
function jawabanLengkap(iterable $elemen, string $penilaian = 'K'): array
{
    return collect($elemen)->mapWithKeys(fn (Elemen $e) => [$e->id_elemen => ['penilaian' => $penilaian, 'bukti' => 'Laporan proyek 2024']])->all();
}

test('the acceptance notification points the participant to the APL-02 form', function () {
    $data = (new HasilVerifikasiApl01($this->permohonan))->toArray($this->asesi);

    expect($data['url'])->toBe(route('sertifikasi.apl-02', $this->permohonan, absolute: false))
        ->and($data['pesan'])->toContain('asesmen mandiri');
});

test('only the owner of an accepted application can open the APL-02 form', function () {
    $this->actingAs($this->asesi)
        ->get(urlApl02($this->permohonan))
        ->assertInertia(fn ($page) => $page
            ->component('sertifikasi/apl-02')
            ->where('status', 'baru')
            ->where('bisaUbah', true)
            ->where('kepala.tuk', 'TUK Sewaktu Surabaya')
            ->has('unit.0.elemen', 2)
            ->where('unit.0.elemen.0.pertanyaan.0.nomor', '1.1'));

    $this->actingAs(PermohonanSertifikasi::factory()->create()->dataDiri->user)->get(urlApl02($this->permohonan))->assertNotFound();

    $menunggu = PermohonanSertifikasi::factory()->create(['id_skema' => $this->skema->id_skema]);

    $this->actingAs($menunggu->dataDiri->user)
        ->get(urlApl02($menunggu))
        ->assertRedirect(route('sertifikasi.show', $menunggu));
});

test('the form cannot be filled while a unit has no questions yet', function () {
    UnitKompetensi::factory()->create(['id_skema' => $this->skema->id_skema, 'kode' => 'F.42SDA00.002.02', 'urutan' => 2]);

    $this->actingAs($this->asesi)
        ->get(urlApl02($this->permohonan))
        ->assertInertia(fn ($page) => $page
            ->where('bisaUbah', false)
            ->where('unit_belum_siap', ['F.42SDA00.002.02']));

    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), ['jawaban' => jawabanLengkap($this->elemen), 'kirim' => true, 'pernyataan' => true])
        ->assertSessionHas('error');

    expect(KartuPeserta::count())->toBe(0);
});

test('a partial answer can be saved as a draft without issuing a card', function () {
    $pertama = $this->elemen->first();

    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), ['jawaban' => [$pertama->id_elemen => ['penilaian' => 'BK', 'bukti' => '']]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(urlApl02($this->permohonan));

    $asesmen = $this->permohonan->asesmenMandiri()->first();

    expect($asesmen->sudahDiajukan())->toBeFalse()
        ->and($asesmen->hasil()->where('id_elemen', $pertama->id_elemen)->value('penilaian'))->toBe('BK')
        ->and(KartuPeserta::count())->toBe(0);

    $this->actingAs($this->asesi)
        ->get(urlApl02($this->permohonan))
        ->assertInertia(fn ($page) => $page
            ->where('status', 'draf')
            ->where("jawaban.{$pertama->id_elemen}.penilaian", 'BK'));
});

test('sending requires every element to be rated and the declaration to be ticked', function () {
    $pertama = $this->elemen->first();
    $kedua = $this->elemen->last();

    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), [
            'jawaban' => [$pertama->id_elemen => ['penilaian' => 'K', 'bukti' => null]],
            'kirim' => true,
        ])
        ->assertSessionHasErrors(['pernyataan']);

    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), [
            'jawaban' => [$pertama->id_elemen => ['penilaian' => 'K', 'bukti' => null]],
            'kirim' => true,
            'pernyataan' => true,
        ])
        ->assertSessionHasErrors(["jawaban.{$kedua->id_elemen}.penilaian"]);

    expect(KartuPeserta::count())->toBe(0);
});

test('sending APL-02 locks it and issues an E-ID card with a QR verification link', function () {
    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), ['jawaban' => jawabanLengkap($this->elemen), 'kirim' => true, 'pernyataan' => true])
        ->assertRedirect(route('sertifikasi.kartu', $this->permohonan));

    $kartu = KartuPeserta::sole();
    $asesmen = $this->permohonan->asesmenMandiri()->first();

    expect($kartu->nomor)->toMatch('/^EID-\d{4}-\d{5}$/')
        ->and($kartu->kode_verifikasi)->toMatch('/^[a-z0-9]{32}$/')
        ->and($asesmen->sudahDiajukan())->toBeTrue()
        ->and($asesmen->tuk)->toBe('TUK Sewaktu Surabaya')
        ->and($asesmen->hasil()->whereNotNull('penilaian')->count())->toBe(2);

    Notification::assertSentTo($this->admin, AsesmenMandiriMasuk::class);
    Notification::assertSentTo($this->asesi, KartuPesertaTerbit::class);

    $this->actingAs($this->asesi)
        ->get("/sertifikasi/permohonan/{$this->permohonan->ulid}/kartu")
        ->assertInertia(fn ($page) => $page
            ->component('sertifikasi/kartu')
            ->where('kartu.nomor', $kartu->nomor)
            ->where('kartu.skema', 'Ahli Madya Teknik Sumber Daya Air')
            ->where('kartu.url_verifikasi', route('kartu-peserta.verifikasi', $kartu->kode_verifikasi))
            ->where('kartu.berlaku', true));

    // Setelah dikirim, isian tidak bisa diubah dan kartu tidak terbit dua kali.
    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), ['jawaban' => jawabanLengkap($this->elemen, 'BK'), 'kirim' => true, 'pernyataan' => true])
        ->assertSessionHas('error');

    expect($asesmen->hasil()->where('penilaian', 'BK')->count())->toBe(0)
        ->and(KartuPeserta::count())->toBe(1);
});

test('the card page redirects to the form until APL-02 is sent', function () {
    $this->actingAs($this->asesi)
        ->get("/sertifikasi/permohonan/{$this->permohonan->ulid}/kartu")
        ->assertRedirect(urlApl02($this->permohonan));
});

test('the QR verification page is public and only shows limited data', function () {
    $kartu = KartuPeserta::terbitkan($this->permohonan);

    $this->get("/kartu-peserta/{$kartu->kode_verifikasi}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('kartu-peserta/verifikasi')
            ->where('kartu.nomor', $kartu->nomor)
            ->where('kartu.berlaku', true)
            ->missing('kartu.nik')
            ->missing('kartu.email'));

    $this->get('/kartu-peserta/'.str_repeat('a', 32))
        ->assertInertia(fn ($page) => $page->where('kartu', null));

    // Kartu milik akun yang dinonaktifkan admin ditandai tidak berlaku.
    $this->asesi->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();

    $this->get("/kartu-peserta/{$kartu->kode_verifikasi}")
        ->assertInertia(fn ($page) => $page->where('kartu.berlaku', false));
});

test('admin can review a sent APL-02 but not a draft', function () {
    $this->actingAs($this->admin)
        ->get("/pendaftaran/verifikasi/{$this->permohonan->ulid}/apl-02")
        ->assertRedirect(route('pendaftaran.verifikasi.show', $this->permohonan));

    $this->actingAs($this->asesi)
        ->post(urlApl02($this->permohonan), ['jawaban' => jawabanLengkap($this->elemen), 'kirim' => true, 'pernyataan' => true]);

    $this->actingAs($this->admin)
        ->get("/pendaftaran/verifikasi/{$this->permohonan->ulid}/apl-02")
        ->assertInertia(fn ($page) => $page
            ->component('sertifikasi/apl-02')
            ->where('mode', 'admin')
            ->where('bisaUbah', false)
            ->where('status', 'terkirim'));

    $this->actingAs($this->admin)
        ->get("/pendaftaran/verifikasi/{$this->permohonan->ulid}")
        ->assertInertia(fn ($page) => $page->where('apl02.status', 'terkirim'));
});
