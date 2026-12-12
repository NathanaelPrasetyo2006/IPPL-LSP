<?php

use App\Enums\MetodePresensi;
use App\Enums\StatusJadwal;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPermohonan;
use App\Models\AsesmenMandiri;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\KartuPeserta;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\PesertaJadwal;
use App\Models\PetugasTuk;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Notifications\JadwalAsesmenDefinitif;
use App\Notifications\RuangKelompokDiperbarui;
use App\Support\AksesPelaksanaan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();

    $this->skema = SkemaSertifikasi::factory()->create(['judul' => 'Junior Web Developer']);
    $this->tuk = Tuk::factory()->create(['nama' => 'TUK Sewaktu Makassar']);
    $this->periode = PeriodePendaftaran::factory()->create();
    $this->periode->skema()->sync([$this->skema->id_skema]);
    $this->periode->simpanLokasi([['id_tuk' => $this->tuk->id_tuk, 'skema' => [$this->skema->id_skema]]]);

    // Nama sengaja tidak urut abjad dengan urutan pembuatan, untuk menguji penomoran kelompok.
    $this->asesor = Asesor::factory()->create(['nama' => 'Budi Santoso', 'id_user' => User::factory()->asesor()]);
    $this->asesorLain = Asesor::factory()->create(['nama' => 'Ani Wijaya', 'id_user' => User::factory()->asesor()]);

    // Petugas yang memindai E-ID Card di TUK ini.
    $this->petugas = PetugasTuk::factory()->diTuk($this->tuk)->create(['nama' => 'Rina Petugas']);
});

/**
 * Peserta yang lolos APL-01, sudah mengirim APL-02, dan memegang E-ID Card.
 */
function pesertaPelaksanaan(object $test, string $nama): PermohonanSertifikasi
{
    $permohonan = PermohonanSertifikasi::factory()->create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $test->tuk->id_tuk,
        'status' => StatusPermohonan::Diterima,
    ]);
    $permohonan->dataDiri->update(['nama_lengkap' => $nama]);

    AsesmenMandiri::create([
        'id_permohonan' => $permohonan->id_permohonan,
        'id_skema' => $permohonan->id_skema,
        'id_data_diri' => $permohonan->id_data_diri,
        'diajukan_pada' => now(),
    ]);
    KartuPeserta::terbitkan($permohonan);

    return $permohonan->fresh();
}

/**
 * Jadwal definitif dengan dua kelompok: Budi (Citra, Dedi) dan Ani (Eka), tanpa lewat HTTP.
 *
 * @return array{0: JadwalAsesmen, 1: array<string, PermohonanSertifikasi>}
 */
function jadwalDefinitif(object $test, array $atribut = []): array
{
    $jadwal = JadwalAsesmen::create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $test->tuk->id_tuk,
        'tanggal' => today()->addDays(5),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 10,
        'ruang' => 'Lab Komputer 1',
        'status' => StatusJadwal::Draf,
        ...$atribut,
    ]);

    $budi = PenugasanAsesor::tawarkan($jadwal, $test->asesor);
    $budi->terima();
    $ani = PenugasanAsesor::tawarkan($jadwal, $test->asesorLain);
    $ani->terima();

    $peserta = [
        'citra' => pesertaPelaksanaan($test, 'Citra Lestari'),
        'dedi' => pesertaPelaksanaan($test, 'Dedi Kurniawan'),
        'eka' => pesertaPelaksanaan($test, 'Eka Putri'),
    ];

    foreach (['citra' => $budi, 'dedi' => $budi, 'eka' => $ani] as $kunci => $penugasan) {
        $jadwal->peserta()->create(['id_permohonan' => $peserta[$kunci]->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]);
    }

    $jadwal->update(['status' => StatusJadwal::Definitif, 'ditetapkan_pada' => now()]);
    $jadwal->alokasikanKelompok();

    return [$jadwal->fresh(), $peserta];
}

function urlPresensi(JadwalAsesmen $jadwal, PermohonanSertifikasi $permohonan): string
{
    return "/pelaksanaan/{$jadwal->ulid}/presensi/{$permohonan->ulid}";
}

function isiQr(PermohonanSertifikasi $permohonan): string
{
    return $permohonan->kartuPeserta->urlVerifikasi();
}

test('end to end: schedule, group allocation, QR attendance by the TUK officer, and live monitoring', function () {
    $tanggal = today()->addDays(7);
    $citra = pesertaPelaksanaan($this, 'Citra Lestari');
    $dedi = pesertaPelaksanaan($this, 'Dedi Kurniawan');
    $eka = pesertaPelaksanaan($this, 'Eka Putri');

    // 1. Admin menyusun jadwal.
    $this->actingAs($this->admin)->post('/penjadwalan/jadwal', [
        'id_periode' => $this->periode->id_periode,
        'id_skema' => $this->skema->id_skema,
        'id_tuk' => $this->tuk->id_tuk,
        'tanggal' => $tanggal->toDateString(),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 10,
        'ruang' => 'Lab Komputer 1',
    ])->assertSessionHasNoErrors();
    $jadwal = JadwalAsesmen::sole();

    // 2. Penawaran ke dua asesor, keduanya menerima.
    $this->actingAs($this->admin)
        ->post("/penjadwalan/jadwal/{$jadwal->ulid}/penugasan", ['asesor' => [$this->asesor->id_asesor, $this->asesorLain->id_asesor]])
        ->assertSessionHasNoErrors();

    $budi = PenugasanAsesor::query()->where('id_asesor', $this->asesor->id_asesor)->sole();
    $ani = PenugasanAsesor::query()->where('id_asesor', $this->asesorLain->id_asesor)->sole();
    $this->actingAs($this->asesor->user)->post("/asesor/penugasan/{$budi->ulid}/terima")->assertSessionHasNoErrors();
    $this->actingAs($this->asesorLain->user)->post("/asesor/penugasan/{$ani->ulid}/terima")->assertSessionHasNoErrors();

    // 3. Plotting lalu penetapan.
    $this->actingAs($this->admin)->put("/penjadwalan/jadwal/{$jadwal->ulid}/plotting", ['plot' => [
        ['id_permohonan' => $dedi->id_permohonan, 'id_penugasan' => $budi->id_penugasan],
        ['id_permohonan' => $citra->id_permohonan, 'id_penugasan' => $budi->id_penugasan],
        ['id_permohonan' => $eka->id_permohonan, 'id_penugasan' => $ani->id_penugasan],
    ]])->assertSessionHasNoErrors();

    // Sebelum ditetapkan, asesor dan petugas TUK belum bisa membuka pelaksanaan.
    $this->actingAs($this->asesor->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertNotFound();
    $this->actingAs($this->petugas->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertNotFound();
    $this->actingAs($this->asesor->user)->get("/asesor/peserta/{$citra->ulid}/apl-02")->assertNotFound();

    $this->actingAs($this->admin)->post("/penjadwalan/jadwal/{$jadwal->ulid}/tetapkan")->assertSessionHas('success');

    // 4. Alokasi kelompok: urut nama asesor (Ani = 1, Budi = 2), peserta urut nama.
    expect($ani->fresh()->nomor_kelompok)->toBe(1)
        ->and($budi->fresh()->nomor_kelompok)->toBe(2)
        ->and($citra->pesertaJadwal->fresh()->nomor_urut)->toBe(1)
        ->and($dedi->pesertaJadwal->fresh()->nomor_urut)->toBe(2)
        ->and($eka->pesertaJadwal->fresh()->nomor_urut)->toBe(1);

    Notification::assertSentTo(
        $citra->dataDiri->user,
        JadwalAsesmenDefinitif::class,
        fn (JadwalAsesmenDefinitif $n) => str_contains($n->toArray($citra->dataDiri->user)['pesan'], 'Kelompok 2, nomor peserta 01'),
    );

    // Asesor sudah bisa meninjau APL-02 pesertanya sebelum hari H.
    $this->actingAs($this->asesor->user)->get("/asesor/peserta/{$citra->ulid}/apl-02")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sertifikasi/apl-02')->where('mode', 'asesor'));

    // 5. Hari pelaksanaan: petugas TUK membuka halaman presensi untuk semua kelompok.
    $this->travelTo(Carbon::parse($tanggal->toDateString().' 07:30', JadwalAsesmen::zonaLokal()));

    $this->actingAs($this->petugas->user)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pelaksanaan/show')
            ->where('akses.peran', 'petugas_tuk')
            ->where('akses.bisa_pindai', true)
            ->where('akses.bisa_catat_manual', true)
            ->where('akses.bisa_ekspor', false)
            ->has('kelompok', 2)
            ->has('peserta', 3)
            ->where('peserta.0.apl02_url', null)
            ->where('rekap.belum', 3));

    // Asesor Budi hanya memantau kelompoknya, tanpa pemindai.
    $this->actingAs($this->asesor->user)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.bisa_pindai', false)
            ->where('akses.bisa_catat_manual', false)
            ->where('akses.pantau_langsung', true)
            ->where('akses.alasan_ditutup', AksesPelaksanaan::PESAN_ASESOR)
            ->where('akses.kelompok_saya', 'Kelompok 2')
            ->has('kelompok', 1)
            ->has('peserta', 2)
            ->where('peserta.0.nama', 'Citra Lestari'));

    // 6. Petugas memindai QR E-ID Card Citra: valid, identitas dan kelompoknya tampil.
    $this->actingAs($this->petugas->user)
        ->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($citra)])
        ->assertOk()
        ->assertJsonPath('hasil', 'valid')
        ->assertJsonPath('peserta.nama', 'Citra Lestari')
        ->assertJsonPath('peserta.kelompok', 'Kelompok 2')
        ->assertJsonPath('peserta.ruang', 'Lab Komputer 1');

    // 7. Identitas cocok: catat hadir.
    $this->actingAs($this->petugas->user)
        ->post(urlPresensi($jadwal, $citra), ['status' => 'hadir', 'metode' => 'scan_qr', 'kode' => isiQr($citra)])
        ->assertSessionHas('success', 'Citra Lestari tercatat hadir pukul '.trim('07.30 '.JadwalAsesmen::zonaWaktu()).'.');

    $catatan = $citra->pesertaJadwal->fresh();
    expect($catatan->status_kehadiran)->toBe(StatusKehadiran::Hadir)
        ->and($catatan->metode_presensi)->toBe(MetodePresensi::ScanQr)
        ->and($catatan->id_pencatat_presensi)->toBe($this->petugas->user->id_user);

    // 8. Pemindaian ulang memberi tahu sudah hadir.
    $this->actingAs($this->petugas->user)
        ->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($citra)])
        ->assertJsonPath('hasil', 'sudah_hadir');

    // 9. Admin memantau rekap seluruh kelompok secara langsung, tanpa pemindai, dan bisa mengekspor.
    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.bisa_pindai', false)
            ->where('akses.bisa_catat_manual', false)
            ->where('akses.pantau_langsung', true)
            ->where('akses.bisa_ekspor', true)
            ->where('akses.tanpa_petugas', false)
            ->has('kelompok', 2)
            ->has('peserta', 3)
            ->where('peserta.0.pencatat', null)
            ->where('rekap', ['total' => 3, 'hadir' => 1, 'tidak_hadir' => 0, 'belum' => 2]));

    // Asesor melihat siapa yang mencatat kehadiran pesertanya.
    $this->actingAs($this->asesor->user)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('peserta.0.kehadiran', 'hadir')->where('peserta.0.pencatat', 'Rina Petugas'));

    // 10. Asesi melihat kelompok dan kehadirannya.
    $this->actingAs($citra->dataDiri->user)->get("/sertifikasi/permohonan/{$citra->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('jadwal.kelompok.nama', 'Kelompok 2')
            ->where('jadwal.kelompok.nomor_urut', 1)
            ->where('jadwal.kehadiran.status', 'hadir')
            ->where('jadwal.kehadiran.jam', trim('07.30 '.JadwalAsesmen::zonaWaktu())));

    // 11. Keesokan harinya, peserta yang tidak dicatat dianggap tidak hadir.
    $this->travelTo($tanggal->copy()->addDay());

    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.pantau_langsung', false)
            ->where('rekap', ['total' => 3, 'hadir' => 1, 'tidak_hadir' => 2, 'belum' => 0]));
});

test('a typed card number or a bare verification code is accepted as fallback', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $kartu = $peserta['citra']->kartuPeserta;

    foreach ([$kartu->nomor, strtolower($kartu->nomor), $kartu->kode_verifikasi, "https://lsp.lain.test/kartu-peserta/{$kartu->kode_verifikasi}"] as $kode) {
        $this->actingAs($this->petugas->user)
            ->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => $kode])
            ->assertJsonPath('hasil', 'valid');
    }

    expect(KartuPeserta::cariDariPindaian('https://contoh.test/bukan-kartu'))->toBeNull()
        ->and(KartuPeserta::cariDariPindaian(str_repeat('a', 32)))->toBeNull();
});

test('invalid scans are rejected with a clear reason', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);

    // Bukan QR E-ID Card.
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => 'https://example.com'])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJsonPath('peserta', null);

    // Peserta yang salah masuk jadwal lain di TUK yang sama diarahkan ke jadwalnya.
    [$jadwalSiang, $pesertaSiang] = jadwalDefinitif($this, ['tanggal' => today(), 'jam_mulai' => '13:00', 'jam_selesai' => '16:00']);
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($pesertaSiang['citra'])])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJsonPath('peserta.nama', 'Citra Lestari')
        ->assertJson(fn ($json) => $json->where('pesan', fn (string $pesan) => str_contains($pesan, '13.00'))->etc());

    // Akun peserta dinonaktifkan admin: kartu tidak berlaku.
    $peserta['dedi']->dataDiri->user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['dedi'])])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJson(fn ($json) => $json->where('pesan', fn (string $pesan) => str_contains($pesan, 'tidak berlaku'))->etc());

    // Hadir pun tidak bisa dicatat manual untuk kartu yang tidak berlaku.
    $this->actingAs($this->petugas->user)->post(urlPresensi($jadwal, $peserta['dedi']), ['status' => 'hadir', 'metode' => 'manual'])
        ->assertSessionHas('error');
    expect($peserta['dedi']->pesertaJadwal->fresh()->status_kehadiran)->toBeNull();

    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", [])->assertJsonValidationErrors('kode');

    expect($jadwalSiang->id_jadwal)->not->toBe($jadwal->id_jadwal);
});

test('officers cannot enumerate card numbers to learn about candidates outside their schedules', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $lain = pesertaPelaksanaan($this, 'Fajar Nugroho');
    $lain->dataDiri->user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();

    // Peserta jadwal definitif di TUK lain.
    $tukLain = Tuk::factory()->create();
    [, $pesertaTukLain] = jadwalDefinitif($this, ['id_tuk' => $tukLain->id_tuk, 'tanggal' => today()]);

    $jawaban = collect([
        $lain->kartuPeserta->nomor,                 // kartu asesi di luar jadwal (juga tidak berlaku)
        isiQr(pesertaPelaksanaan($this, 'Gita')),   // kartu asesi lain yang berlaku, belum dijadwalkan
        isiQr($pesertaTukLain['eka']),              // kartu peserta jadwal di TUK lain
        'EID-2026-99999',                           // nomor kartu yang tidak ada
    ])->map(fn (string $kode) => $this->actingAs($this->petugas->user)
        ->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => $kode])
        ->assertOk()
        ->json());

    // Semuanya dijawab sama persis: tidak ada identitas, alasan, maupun jadwal lain yang bocor.
    expect($jawaban->unique()->count())->toBe(1)
        ->and($jawaban->first()['hasil'])->toBe('ditolak')
        ->and($jawaban->first()['peserta'])->toBeNull()
        ->and($jawaban->first()['pesan'])->not->toContain('Fajar');

    // Kartu tidak berlaku milik peserta jadwal ini tetap dijelaskan, supaya petugas tahu harus menolak siapa.
    $peserta['dedi']->dataDiri->user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['dedi'])])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJsonPath('peserta.nama', 'Dedi Kurniawan');
});

test('attendance follows the calendar day at the test site even when the server runs on UTC', function () {
    $zonaAsal = date_default_timezone_get();
    date_default_timezone_set('UTC');
    config(['app.timezone' => 'UTC', 'app.zona_lokal' => 'Asia/Makassar']);

    try {
        [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => '2027-03-10']);

        // 07.30 WITA pada hari H = 23.30 UTC sehari sebelumnya.
        $this->travelTo(Carbon::parse('2027-03-09 23:30:00', 'UTC'));

        expect($jadwal->presensiDibuka())->toBeTrue();

        $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])
            ->assertJsonPath('hasil', 'valid');

        $this->actingAs($this->petugas->user)
            ->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'hadir', 'metode' => 'scan_qr', 'kode' => isiQr($peserta['citra'])])
            ->assertSessionHas('success', 'Citra Lestari tercatat hadir pukul 07.30 WITA.');

        expect($jadwal->waktu())->toBe('08.00–12.00 WITA');

        // 00.30 WITA keesokan harinya: hari pelaksanaan sudah lewat.
        $this->travelTo(Carbon::parse('2027-03-10 16:30:00', 'UTC'));
        expect($jadwal->sudahLewat())->toBeTrue()
            ->and($peserta['dedi']->pesertaJadwal->fresh()->kehadiran())->toBe('tidak_hadir');
    } finally {
        date_default_timezone_set($zonaAsal);
    }
});

test('the TUK officer records every group, while assessors only watch and the admin cannot scan', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $qrEka = ['status' => 'hadir', 'metode' => 'scan_qr', 'kode' => isiQr($peserta['eka'])];

    // Eka anggota kelompok Ani; petugas TUK tetap bisa mencatatnya.
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['eka'])])
        ->assertJsonPath('hasil', 'valid')
        ->assertJsonPath('peserta.asesor', 'Ani Wijaya');

    // Asesor tidak bisa memindai maupun mencatat, termasuk untuk kelompoknya sendiri.
    $this->actingAs($this->asesor->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])->assertForbidden();
    $this->actingAs($this->asesor->user)
        ->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'hadir', 'metode' => 'manual'])
        ->assertForbidden();
    $this->actingAs($this->asesor->user)->delete(urlPresensi($jadwal, $peserta['citra']))->assertForbidden();

    // Admin tidak memindai; pada hari H pencatatan manual pun diserahkan ke petugas.
    $this->actingAs($this->admin)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['eka'])])->assertForbidden();
    $this->actingAs($this->admin)->post(urlPresensi($jadwal, $peserta['eka']), $qrEka)
        ->assertSessionHas('error', AksesPelaksanaan::PESAN_ADMIN_PINDAI);
    $this->actingAs($this->admin)->post(urlPresensi($jadwal, $peserta['eka']), ['status' => 'hadir', 'metode' => 'manual'])
        ->assertSessionHas('error');
    expect($peserta['eka']->pesertaJadwal->fresh()->status_kehadiran)->toBeNull();

    $this->actingAs($this->petugas->user)->post(urlPresensi($jadwal, $peserta['eka']), $qrEka)->assertSessionHas('success');

    expect($peserta['eka']->pesertaJadwal->fresh()->sudahHadir())->toBeTrue();
});

test('the scanned code must belong to the participant being recorded', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);

    $this->actingAs($this->petugas->user)
        ->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'hadir', 'metode' => 'scan_qr', 'kode' => isiQr($peserta['dedi'])])
        ->assertSessionHas('error');

    $this->actingAs($this->petugas->user)
        ->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'hadir', 'metode' => 'scan_qr'])
        ->assertSessionHasErrors('kode');

    $this->actingAs($this->petugas->user)
        ->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'tidak_hadir', 'metode' => 'scan_qr', 'kode' => isiQr($peserta['citra'])])
        ->assertSessionHasErrors('metode');

    expect($peserta['citra']->pesertaJadwal->fresh()->status_kehadiran)->toBeNull();
});

test('absence can be recorded manually and a mistaken record can be undone', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $url = urlPresensi($jadwal, $peserta['dedi']);

    $this->actingAs($this->petugas->user)->post($url, ['status' => 'tidak_hadir', 'metode' => 'manual', 'keterangan' => ' Sakit '])
        ->assertSessionHas('success');

    $catatan = $peserta['dedi']->pesertaJadwal->fresh();
    expect($catatan->status_kehadiran)->toBe(StatusKehadiran::TidakHadir)
        ->and($catatan->metode_presensi)->toBe(MetodePresensi::Manual)
        ->and($catatan->keterangan_presensi)->toBe('Sakit');

    // Ternyata datang terlambat: koreksi menjadi hadir.
    $this->actingAs($this->petugas->user)->post($url, ['status' => 'hadir', 'metode' => 'manual'])->assertSessionHas('success');
    expect($catatan->fresh()->status_kehadiran)->toBe(StatusKehadiran::Hadir);

    $this->actingAs($this->petugas->user)->delete($url)->assertSessionHas('success');
    expect($catatan->fresh()->status_kehadiran)->toBeNull()
        ->and($catatan->fresh()->id_pencatat_presensi)->toBeNull();

    $this->actingAs($this->petugas->user)->delete($url)->assertSessionHas('error');
});

test('attendance is only open on the day of the assessment, and the admin corrects it afterwards', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this);
    $url = urlPresensi($jadwal, $peserta['citra']);

    // Sebelum hari H.
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])
        ->assertJsonPath('hasil', 'ditolak');
    $this->actingAs($this->petugas->user)->post($url, ['status' => 'hadir', 'metode' => 'manual'])->assertSessionHas('error');
    $this->actingAs($this->admin)->post($url, ['status' => 'hadir', 'metode' => 'manual'])->assertSessionHas('error');

    // Setelah hari H: petugas ditutup, admin masih bisa mengoreksi dari daftar (mis. daftar hadir kertas).
    $this->travelTo($jadwal->tanggal->copy()->addDay());

    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])
        ->assertJsonPath('hasil', 'ditolak');
    $this->actingAs($this->petugas->user)->post($url, ['status' => 'hadir', 'metode' => 'manual'])->assertSessionHas('error');

    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('akses.bisa_catat_manual', true)->where('akses.bisa_pindai', false));
    $this->actingAs($this->admin)->post($url, ['status' => 'hadir', 'metode' => 'manual', 'keterangan' => 'Daftar hadir kertas'])
        ->assertSessionHas('success');

    expect($peserta['citra']->pesertaJadwal->fresh())
        ->sudahHadir()->toBeTrue()
        ->id_pencatat_presensi->toBe($this->admin->id_user);
});

test('only the admin, officers of the TUK, and assessors assigned to the schedule can open it', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $asesorLuar = Asesor::factory()->create(['id_user' => User::factory()->asesor()]);
    $petugasLuar = PetugasTuk::factory()->diTuk()->create();

    $this->actingAs($asesorLuar->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertNotFound();
    $this->actingAs($peserta['citra']->dataDiri->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertForbidden();

    // Petugas TUK lain tidak bisa membuka maupun mencatat presensi jadwal ini.
    $this->actingAs($petugasLuar->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertNotFound();
    $this->actingAs($petugasLuar->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])->assertNotFound();
    $this->actingAs($petugasLuar->user)->post(urlPresensi($jadwal, $peserta['citra']), ['status' => 'hadir', 'metode' => 'manual'])->assertNotFound();

    // Daftar pelaksanaan: asesor hanya jadwalnya, petugas hanya jadwal di TUK-nya.
    $this->actingAs($asesorLuar->user)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page->has('jadwal.data', 0));
    $this->actingAs($petugasLuar->user)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page->has('jadwal.data', 0));
    $this->actingAs($this->asesor->user)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page
        ->has('jadwal.data', 1)
        ->where('jadwal.data.0.hari_ini', true)
        ->where('jadwal.data.0.rekap.total', 2));
    $this->actingAs($this->petugas->user)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page
        ->where('tuk_saya', ['TUK Sewaktu Makassar'])
        ->has('jadwal.data', 1)
        ->where('jadwal.data.0.rekap.total', 3));
    $this->actingAs($this->admin)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page
        ->where('jadwal.data.0.rekap.total', 3)
        ->where('jadwal.data.0.tanpa_petugas', false));

    // Jadwal draf belum bisa dilaksanakan.
    $draf = JadwalAsesmen::create([...$jadwal->only(['id_periode', 'id_skema', 'id_tuk', 'jam_mulai', 'jam_selesai', 'kuota']), 'tanggal' => today()->addDays(20), 'status' => StatusJadwal::Draf]);
    PenugasanAsesor::tawarkan($draf, $this->asesor)->terima();
    $this->actingAs($this->asesor->user)->get("/pelaksanaan/{$draf->ulid}")->assertNotFound();
    $this->actingAs($this->petugas->user)->get("/pelaksanaan/{$draf->ulid}")->assertNotFound();
    $this->actingAs($this->admin)->get("/pelaksanaan/{$draf->ulid}")->assertRedirect("/penjadwalan/jadwal/{$draf->ulid}");
});

test('the admin is warned when the TUK of a schedule has no active officer', function () {
    [$jadwal] = jadwalDefinitif($this, ['tanggal' => today()->addDay()]);

    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")->assertInertia(fn (Assert $page) => $page->where('akses.tanpa_petugas', false));

    // Petugas satu-satunya dinonaktifkan: TUK dianggap tanpa petugas.
    $this->petugas->user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();

    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")->assertInertia(fn (Assert $page) => $page->where('akses.tanpa_petugas', true));
    $this->actingAs($this->admin)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page->where('jadwal.data.0.tanpa_petugas', true));
    $this->actingAs($this->admin)->get('/master/petugas-tuk')->assertInertia(fn (Assert $page) => $page
        ->has('tuk_kekurangan', 1)
        ->where('tuk_kekurangan.0.nama', 'TUK Sewaktu Makassar'));

    // Petugas yang belum mengaktifkan akunnya juga belum dihitung.
    PetugasTuk::factory()->diTuk($this->tuk)->create(['id_user' => User::factory()->petugasTuk()->unverified()]);
    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")->assertInertia(fn (Assert $page) => $page->where('akses.tanpa_petugas', true));

    // Petugas TUK lain ikut memegang TUK ini untuk menutup kekurangan, tanpa melepas TUK asalnya.
    $cadangan = PetugasTuk::factory()->diTuk()->create();
    $cadangan->tuk()->attach($this->tuk->id_tuk);
    $this->actingAs($this->admin)->get("/pelaksanaan/{$jadwal->ulid}")->assertInertia(fn (Assert $page) => $page->where('akses.tanpa_petugas', false));
});

test('an officer holding several TUKs works the schedules of all of them, and only those', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);

    $tukGowa = Tuk::factory()->create(['nama' => 'TUK Gowa']);
    $tukMaros = Tuk::factory()->create(['nama' => 'TUK Maros']);
    [$jadwalGowa, $pesertaGowa] = jadwalDefinitif($this, ['id_tuk' => $tukGowa->id_tuk, 'tanggal' => today()->addDay()]);
    [$jadwalMaros] = jadwalDefinitif($this, ['id_tuk' => $tukMaros->id_tuk, 'tanggal' => today()]);

    $keliling = PetugasTuk::factory()->diTuk($this->tuk, $tukGowa)->create();

    $this->actingAs($keliling->user)->get('/pelaksanaan')->assertInertia(fn (Assert $page) => $page
        ->where('tuk_saya', ['TUK Gowa', 'TUK Sewaktu Makassar'])
        ->has('jadwal.data', 2));

    $this->actingAs($keliling->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertOk();
    $this->actingAs($keliling->user)->get("/pelaksanaan/{$jadwalGowa->ulid}")->assertOk();
    $this->actingAs($keliling->user)->get("/pelaksanaan/{$jadwalMaros->ulid}")->assertNotFound();

    $this->actingAs($keliling->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($peserta['citra'])])
        ->assertJsonPath('hasil', 'valid');

    // Peserta jadwal di TUK lain yang juga ia pegang diarahkan ke TUK tersebut.
    $this->actingAs($keliling->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($pesertaGowa['citra'])])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJsonPath('peserta.nama', 'Citra Lestari')
        ->assertJson(fn ($json) => $json->where('pesan', fn (string $pesan) => str_contains($pesan, 'di TUK Gowa'))->etc());

    // Petugas yang hanya memegang TUK Makassar tidak mendapat keterangan apa pun tentang peserta Gowa.
    $this->actingAs($this->petugas->user)->postJson("/pelaksanaan/{$jadwal->ulid}/periksa", ['kode' => isiQr($pesertaGowa['citra'])])
        ->assertJsonPath('hasil', 'ditolak')
        ->assertJsonPath('peserta', null);

    // TUK yang dihapus dilepas dari petugas yang masih memegang TUK lain.
    $this->actingAs($this->admin)->delete("/master/tuk/{$tukMaros->ulid}")->assertSessionHas('error');
    $jadwalMaros->delete();
    $tukGowaSaja = PetugasTuk::factory()->diTuk($tukMaros)->create();
    $tukGowaSaja->tuk()->attach($tukGowa->id_tuk);
    $this->actingAs($this->admin)->delete("/master/tuk/{$tukMaros->ulid}")->assertSessionHas('success');
    expect($tukGowaSaja->tuk()->pluck('nama')->all())->toBe(['TUK Gowa']);
});

test('the TUK officer can open only the photo of participants at their TUK', function () {
    Storage::fake('local');
    [, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    $citra = $peserta['citra'];

    Storage::disk('local')->put("asesi/{$citra->dataDiri->kode_asesi}/pas_foto.jpg", 'foto');
    Storage::disk('local')->put("asesi/{$citra->dataDiri->kode_asesi}/ktp.jpg", 'ktp');
    $citra->dataDiri->update(['file_pas_foto' => "asesi/{$citra->dataDiri->kode_asesi}/pas_foto.jpg", 'file_ktp' => "asesi/{$citra->dataDiri->kode_asesi}/ktp.jpg"]);

    $this->actingAs($this->petugas->user)->get("/dokumen/permohonan/{$citra->ulid}/pas_foto")->assertOk();
    $this->actingAs($this->petugas->user)->get("/dokumen/permohonan/{$citra->ulid}/ktp")->assertForbidden();
    $this->actingAs(PetugasTuk::factory()->diTuk()->create()->user)->get("/dokumen/permohonan/{$citra->ulid}/pas_foto")->assertForbidden();

    // Peserta yang belum dijadwalkan.
    $this->actingAs($this->petugas->user)->get('/dokumen/permohonan/'.pesertaPelaksanaan($this, 'Gita')->ulid.'/pas_foto')->assertForbidden();

    // APL-02 hanya untuk admin dan asesor penilainya.
    $this->actingAs($this->petugas->user)->get("/asesor/peserta/{$citra->ulid}/apl-02")->assertForbidden();
});

test('assessors can access the APL-02 and photo of their own participants only', function () {
    Storage::fake('local');
    [, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);

    foreach ($peserta as $p) {
        Storage::disk('local')->put("asesi/{$p->dataDiri->kode_asesi}/pas_foto.jpg", 'foto');
        $p->dataDiri->update(['file_pas_foto' => "asesi/{$p->dataDiri->kode_asesi}/pas_foto.jpg"]);
    }

    $this->actingAs($this->asesor->user)->get("/dokumen/permohonan/{$peserta['citra']->ulid}/pas_foto")->assertOk();
    $this->actingAs($this->asesor->user)->get("/dokumen/permohonan/{$peserta['eka']->ulid}/pas_foto")->assertForbidden();

    $this->actingAs($this->asesor->user)->get("/asesor/peserta/{$peserta['citra']->ulid}/apl-02")->assertOk();
    $this->actingAs($this->asesor->user)->get("/asesor/peserta/{$peserta['eka']->ulid}/apl-02")->assertNotFound();
    $this->actingAs($this->asesorLain->user)->get("/asesor/peserta/{$peserta['eka']->ulid}/apl-02")->assertOk();

    // Penugasan asesor menampilkan kelompok, nomor urut, kehadiran, dan tautan APL-02.
    $penugasan = PenugasanAsesor::query()->where('id_asesor', $this->asesor->id_asesor)->sole();
    $this->actingAs($this->asesor->user)->get("/asesor/penugasan/{$penugasan->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('penugasan.nama_kelompok', 'Kelompok 2')
            ->where('penugasan.bisa_pelaksanaan', true)
            ->where('peserta.0.nomor_urut', 1)
            ->where('peserta.0.kehadiran', 'belum')
            ->where('peserta.0.apl02_url', route('asesor.peserta.apl-02', $peserta['citra'])));
});

test('admin sets a room per group and its participants and assessor are notified', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this);
    $ani = PenugasanAsesor::query()->where('id_asesor', $this->asesorLain->id_asesor)->sole();
    $url = "/pelaksanaan/{$jadwal->ulid}/kelompok/{$ani->ulid}";

    $this->actingAs($this->asesorLain->user)->put($url, ['ruang_kelompok' => 'Lab 3'])->assertForbidden();

    $this->actingAs($this->admin)->put($url, ['ruang_kelompok' => '  Lab Komputer 3 '])->assertSessionHas('success');
    expect($ani->fresh()->ruang_kelompok)->toBe('Lab Komputer 3');

    Notification::assertSentTo($peserta['eka']->dataDiri->user, RuangKelompokDiperbarui::class, fn (RuangKelompokDiperbarui $n) => str_contains($n->toArray($peserta['eka']->dataDiri->user)['url'], $peserta['eka']->ulid));
    Notification::assertSentTo($this->asesorLain->user, RuangKelompokDiperbarui::class);
    Notification::assertNotSentTo($peserta['citra']->dataDiri->user, RuangKelompokDiperbarui::class);

    // Asesi melihat ruang kelompoknya, bukan ruang jadwal.
    $this->actingAs($peserta['eka']->dataDiri->user)->get("/sertifikasi/permohonan/{$peserta['eka']->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('jadwal.kelompok.ruang', 'Lab Komputer 3'));

    // Menyimpan ruang yang sama tidak mengirim pemberitahuan lagi.
    Notification::fake();
    $this->actingAs($this->admin)->put($url, ['ruang_kelompok' => 'Lab Komputer 3'])->assertSessionHas('success');
    Notification::assertNothingSent();
});

test('schedules fixed before the feature existed are numbered once by a migration, not by page views', function () {
    [$jadwal, $peserta] = jadwalDefinitif($this, ['tanggal' => today()]);
    PenugasanAsesor::query()->update(['nomor_kelompok' => null]);
    PesertaJadwal::query()->update(['nomor_urut' => null]);

    // Membuka halaman (termasuk oleh asesor) tidak lagi menulis ke database.
    $this->actingAs($this->asesor->user)->get("/pelaksanaan/{$jadwal->ulid}")->assertOk();
    expect(PesertaJadwal::query()->whereNotNull('nomor_urut')->exists())->toBeFalse();

    (require database_path('migrations/2026_12_11_090000_isi_nomor_kelompok_jadwal_definitif_lama.php'))->up();

    // Sama seperti saat penetapan: Ani (kelompok 1), Budi (kelompok 2) berisi Citra (01) dan Dedi (02).
    expect(PenugasanAsesor::query()->where('id_asesor', $this->asesorLain->id_asesor)->value('nomor_kelompok'))->toBe(1)
        ->and(PenugasanAsesor::query()->where('id_asesor', $this->asesor->id_asesor)->value('nomor_kelompok'))->toBe(2)
        ->and($peserta['citra']->pesertaJadwal->fresh()->nomor_urut)->toBe(1)
        ->and($peserta['dedi']->pesertaJadwal->fresh()->nomor_urut)->toBe(2)
        ->and($peserta['eka']->pesertaJadwal->fresh()->nomor_urut)->toBe(1);

    // Halaman penugasan asesor ikut menampilkan kelompok dan nomornya.
    $penugasan = PenugasanAsesor::query()->where('id_asesor', $this->asesor->id_asesor)->sole();
    $this->actingAs($this->asesor->user)->get("/asesor/penugasan/{$penugasan->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('penugasan.nama_kelompok', 'Kelompok 2')->where('peserta.1.nomor_urut', 2));
});
