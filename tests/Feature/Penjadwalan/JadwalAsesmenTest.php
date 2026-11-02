<?php

use App\Enums\StatusJadwal;
use App\Enums\StatusPenugasan;
use App\Enums\StatusPermohonan;
use App\Models\AsesmenMandiri;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\KartuPeserta;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Notifications\JadwalAsesmenDefinitif;
use App\Notifications\PenawaranPenugasanAsesor;
use App\Notifications\PenugasanAsesorDibatalkan;
use App\Notifications\PesertaPenugasanDitetapkan;
use App\Notifications\ResponsPenugasanAsesor;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();

    $this->skema = SkemaSertifikasi::factory()->create(['judul' => 'Junior Web Developer']);
    $this->tuk = Tuk::factory()->create(['nama' => 'TUK Sewaktu Makassar']);
    $this->periode = PeriodePendaftaran::factory()->create();
    $this->periode->skema()->sync([$this->skema->id_skema]);
    $this->periode->simpanLokasi([['id_tuk' => $this->tuk->id_tuk, 'skema' => [$this->skema->id_skema]]]);

    $this->asesor = Asesor::factory()->create(['nama' => 'Budi Santoso', 'id_user' => User::factory()->asesor()]);
});

/**
 * Peserta yang lolos APL-01 dan sudah mengirim APL-02 pada skema & lokasi uji.
 */
function pesertaSiap(object $test, array $atribut = []): PermohonanSertifikasi
{
    $permohonan = PermohonanSertifikasi::factory()->create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $test->tuk->id_tuk,
        'status' => StatusPermohonan::Diterima,
        ...$atribut,
    ]);

    AsesmenMandiri::create([
        'id_permohonan' => $permohonan->id_permohonan,
        'id_skema' => $permohonan->id_skema,
        'id_data_diri' => $permohonan->id_data_diri,
        'diajukan_pada' => now(),
    ]);
    KartuPeserta::terbitkan($permohonan);

    return $permohonan;
}

function buatJadwal(object $test, array $atribut = []): JadwalAsesmen
{
    return JadwalAsesmen::create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $test->tuk->id_tuk,
        'tanggal' => today()->addDays(10),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 10,
        'ruang' => 'Lab Komputer 2',
        'status' => StatusJadwal::Draf,
        ...$atribut,
    ]);
}

function asesorMenerima(JadwalAsesmen $jadwal, Asesor $asesor): PenugasanAsesor
{
    $penugasan = PenugasanAsesor::tawarkan($jadwal, $asesor);
    $penugasan->terima();

    return $penugasan;
}

test('only admins can manage schedules', function () {
    $this->actingAs($this->asesor->user)->get('/penjadwalan/jadwal')->assertForbidden();
    $this->actingAs($this->admin)->get('/penjadwalan/jadwal')->assertOk();
});

test('admin creates a draft schedule for a scheme at one of its test sites', function () {
    $this->actingAs($this->admin)
        ->post('/penjadwalan/jadwal', [
            'id_periode' => $this->periode->id_periode,
            'id_skema' => $this->skema->id_skema,
            'id_tuk' => $this->tuk->id_tuk,
            'tanggal' => today()->addWeek()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '12:00:00',
            'kuota' => 20,
            'ruang' => '  Ruang Teori 1 ',
        ])
        ->assertSessionHasNoErrors();

    $jadwal = JadwalAsesmen::sole();

    expect($jadwal->status)->toBe(StatusJadwal::Draf)
        ->and($jadwal->jam_selesai)->toBe('12:00')
        ->and($jadwal->ruang)->toBe('Ruang Teori 1')
        ->and($jadwal->id_pembuat)->toBe($this->admin->id_user);
});

test('the schedule must use a site of the scheme, a future date, and a valid time range', function () {
    $tukLain = Tuk::factory()->create();

    $this->actingAs($this->admin)
        ->post('/penjadwalan/jadwal', [
            'id_periode' => $this->periode->id_periode,
            'id_skema' => $this->skema->id_skema,
            'id_tuk' => $tukLain->id_tuk,
            'tanggal' => today()->subDay()->toDateString(),
            'jam_mulai' => '13:00',
            'jam_selesai' => '09:00',
            'kuota' => 0,
        ])
        ->assertSessionHasErrors(['id_tuk', 'tanggal', 'jam_selesai', 'kuota']);

    expect(JadwalAsesmen::count())->toBe(0);
});

test('admin sends assignment offers and the assessor is notified', function () {
    $jadwal = buatJadwal($this);

    $this->actingAs($this->admin)
        ->post("/penjadwalan/jadwal/{$jadwal->ulid}/penugasan", ['asesor' => [$this->asesor->id_asesor]])
        ->assertSessionHasNoErrors();

    $penugasan = PenugasanAsesor::sole();

    expect($penugasan->status)->toBe(StatusPenugasan::Menunggu);
    Notification::assertSentTo(
        $this->asesor->user,
        PenawaranPenugasanAsesor::class,
        fn (PenawaranPenugasanAsesor $n) => str_contains(implode("\n", $n->toMail($this->asesor->user)->introLines), 'TUK Sewaktu Makassar'),
    );
});

test('unavailable assessors cannot be offered the schedule', function () {
    $jadwal = buatJadwal($this);

    // Sertifikat habis sebelum tanggal uji.
    $kedaluwarsa = Asesor::factory()->create(['masa_berlaku_sertifikat' => today()->addDays(2), 'id_user' => User::factory()->asesor()]);

    // Sudah ditawari jadwal lain yang jamnya beririsan pada hari yang sama.
    PenugasanAsesor::tawarkan(buatJadwal($this, ['jam_mulai' => '10:00', 'jam_selesai' => '14:00']), $this->asesor);

    $this->actingAs($this->admin)
        ->post("/penjadwalan/jadwal/{$jadwal->ulid}/penugasan", ['asesor' => [$kedaluwarsa->id_asesor, $this->asesor->id_asesor]])
        ->assertSessionHasErrors('asesor');

    expect($jadwal->penugasan()->count())->toBe(0);

    // Jam yang tidak beririsan tetap boleh.
    $sore = buatJadwal($this, ['jam_mulai' => '14:00', 'jam_selesai' => '16:00']);

    $this->actingAs($this->admin)
        ->post("/penjadwalan/jadwal/{$sore->ulid}/penugasan", ['asesor' => [$this->asesor->id_asesor]])
        ->assertSessionHasNoErrors();
});

test('accepting an offer issues the assignment letter automatically', function () {
    $penugasan = PenugasanAsesor::tawarkan(buatJadwal($this), $this->asesor);

    $this->actingAs($this->asesor->user)
        ->post("/asesor/penugasan/{$penugasan->ulid}/terima")
        ->assertRedirect(route('surat-tugas.show', $penugasan));

    $penugasan->refresh();

    expect($penugasan->status)->toBe(StatusPenugasan::Diterima)
        ->and($penugasan->nomor_surat_tugas)->toBe(sprintf('ST-%s-%05d', now()->year, $penugasan->id_penugasan))
        ->and($penugasan->surat_tugas_terbit_pada)->not->toBeNull();

    Notification::assertSentTo($this->admin, ResponsPenugasanAsesor::class);

    $this->actingAs($this->asesor->user)
        ->get("/surat-tugas/{$penugasan->ulid}")
        ->assertInertia(fn ($page) => $page
            ->component('surat-tugas/show')
            ->where('surat.nomor', $penugasan->nomor_surat_tugas)
            ->where('surat.berlaku', true)
            ->where('surat.asesor.nama', 'Budi Santoso')
            ->where('surat.jadwal.tuk.nama', 'TUK Sewaktu Makassar'));

    $this->actingAs($this->admin)->get("/surat-tugas/{$penugasan->ulid}")->assertOk();

    $asesorLain = Asesor::factory()->create(['id_user' => User::factory()->asesor()]);
    $this->actingAs($asesorLain->user)->get("/surat-tugas/{$penugasan->ulid}")->assertNotFound();
    $this->actingAs($asesorLain->user)->post("/asesor/penugasan/{$penugasan->ulid}/terima")->assertNotFound();
});

test('rejecting an offer requires a reason that is forwarded to the admin', function () {
    $penugasan = PenugasanAsesor::tawarkan(buatJadwal($this), $this->asesor);

    $this->actingAs($this->asesor->user)
        ->post("/asesor/penugasan/{$penugasan->ulid}/tolak", ['alasan' => ''])
        ->assertSessionHasErrors('alasan');

    $this->actingAs($this->asesor->user)
        ->post("/asesor/penugasan/{$penugasan->ulid}/tolak", ['alasan' => 'Sedang bertugas di luar kota pada tanggal tersebut.'])
        ->assertRedirect(route('asesor.penugasan.index'));

    $penugasan->refresh();

    expect($penugasan->status)->toBe(StatusPenugasan::Ditolak)
        ->and($penugasan->alasan_penolakan)->toBe('Sedang bertugas di luar kota pada tanggal tersebut.')
        ->and($penugasan->nomor_surat_tugas)->toBeNull();

    Notification::assertSentTo($this->admin, ResponsPenugasanAsesor::class, fn ($n) => str_contains($n->toArray($this->admin)['pesan'], 'luar kota'));

    // Sudah direspons, tidak bisa diterima lagi.
    $this->actingAs($this->asesor->user)->post("/asesor/penugasan/{$penugasan->ulid}/terima");
    expect($penugasan->fresh()->status)->toBe(StatusPenugasan::Ditolak);
});

test('an assessor cannot accept two overlapping schedules', function () {
    asesorMenerima(buatJadwal($this), $this->asesor);
    $bentrok = PenugasanAsesor::tawarkan(buatJadwal($this, ['jam_mulai' => '11:00', 'jam_selesai' => '15:00']), $this->asesor);

    $this->actingAs($this->asesor->user)->post("/asesor/penugasan/{$bentrok->ulid}/terima")->assertSessionHas('error');

    expect($bentrok->fresh()->status)->toBe(StatusPenugasan::Menunggu);
});

test('plotting only accepts eligible participants, accepted assessors, and the quota', function () {
    $jadwal = buatJadwal($this, ['kuota' => 2]);
    $penugasan = asesorMenerima($jadwal, $this->asesor);
    $menunggu = PenugasanAsesor::tawarkan($jadwal, Asesor::factory()->create(['id_user' => User::factory()->asesor()]));

    [$a, $b, $c] = [pesertaSiap($this), pesertaSiap($this), pesertaSiap($this)];

    // Belum mengirim APL-02.
    $belumApl02 = PermohonanSertifikasi::factory()->create([
        'id_periode' => $this->periode->id_periode, 'id_skema' => $this->skema->id_skema, 'id_tuk' => $this->tuk->id_tuk, 'status' => StatusPermohonan::Diterima,
    ]);

    $url = "/penjadwalan/jadwal/{$jadwal->ulid}/plotting";

    $this->actingAs($this->admin)
        ->put($url, ['plot' => [['id_permohonan' => $belumApl02->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]]])
        ->assertSessionHasErrors('plot.0.id_permohonan');

    $this->actingAs($this->admin)
        ->put($url, ['plot' => [['id_permohonan' => $a->id_permohonan, 'id_penugasan' => $menunggu->id_penugasan]]])
        ->assertSessionHasErrors('plot.0.id_penugasan');

    $this->actingAs($this->admin)
        ->put($url, ['plot' => collect([$a, $b, $c])->map(fn ($p) => ['id_permohonan' => $p->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan])->all()])
        ->assertSessionHasErrors('plot');

    $this->actingAs($this->admin)
        ->put($url, ['plot' => collect([$a, $b])->map(fn ($p) => ['id_permohonan' => $p->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan])->all()])
        ->assertSessionHasNoErrors();

    expect($jadwal->peserta()->count())->toBe(2);

    // Peserta yang sudah di-plot tidak muncul sebagai kandidat jadwal lain.
    $jadwalLain = buatJadwal($this, ['tanggal' => today()->addDays(20)]);
    expect($jadwalLain->kandidatPeserta()->pluck('id_permohonan')->all())->toBe([$c->id_permohonan]);

    $this->actingAs($this->admin)
        ->get("/penjadwalan/jadwal/{$jadwal->ulid}")
        ->assertInertia(fn ($page) => $page
            ->component('penjadwalan/jadwal/show')
            ->has('peserta', 3)
            ->has('penugasan', 2)
            ->where('kendalaTetapkan', fn ($kendala) => collect($kendala)->contains(fn ($k) => str_contains($k, 'belum direspons'))));
});

test('an assignment with plotted participants cannot be cancelled', function () {
    $jadwal = buatJadwal($this);
    $penugasan = asesorMenerima($jadwal, $this->asesor);
    $jadwal->peserta()->create(['id_permohonan' => pesertaSiap($this)->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]);

    $this->actingAs($this->admin)->delete("/penjadwalan/penugasan/{$penugasan->ulid}")->assertSessionHas('error');
    expect($penugasan->fresh()->status)->toBe(StatusPenugasan::Diterima);

    $jadwal->peserta()->delete();

    $this->actingAs($this->admin)->delete("/penjadwalan/penugasan/{$penugasan->ulid}")->assertSessionHas('success');
    expect($penugasan->fresh()->suratTugasBerlaku())->toBeFalse();
    Notification::assertSentTo($this->asesor->user, PenugasanAsesorDibatalkan::class);
});

test('date, time, and site are locked once an assessor has been offered the schedule', function () {
    $jadwal = buatJadwal($this);
    PenugasanAsesor::tawarkan($jadwal, $this->asesor);

    $data = [
        'id_periode' => $jadwal->id_periode,
        'id_skema' => $jadwal->id_skema,
        'id_tuk' => $jadwal->id_tuk,
        'tanggal' => $jadwal->tanggal->toDateString(),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 15,
        'ruang' => 'Aula',
    ];

    $this->actingAs($this->admin)
        ->put("/penjadwalan/jadwal/{$jadwal->ulid}", [...$data, 'tanggal' => today()->addDays(11)->toDateString()])
        ->assertSessionHasErrors('tanggal');

    $this->actingAs($this->admin)->put("/penjadwalan/jadwal/{$jadwal->ulid}", $data)->assertSessionHasNoErrors();

    expect($jadwal->fresh())->kuota->toBe(15)->ruang->toBe('Aula');
});

test('finalising the schedule notifies participants with date, time, site and assessor', function () {
    $jadwal = buatJadwal($this);
    $penugasan = asesorMenerima($jadwal, $this->asesor);
    $peserta = pesertaSiap($this);

    // Belum ada peserta di-plot.
    $this->actingAs($this->admin)->post("/penjadwalan/jadwal/{$jadwal->ulid}/tetapkan")->assertSessionHas('error');
    expect($jadwal->fresh()->status)->toBe(StatusJadwal::Draf);

    $jadwal->peserta()->create(['id_permohonan' => $peserta->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]);

    $this->actingAs($this->admin)->post("/penjadwalan/jadwal/{$jadwal->ulid}/tetapkan")->assertSessionHas('success');

    $jadwal->refresh();
    $asesi = $peserta->dataDiri->user;

    expect($jadwal->status)->toBe(StatusJadwal::Definitif)
        ->and($jadwal->ditetapkan_pada)->not->toBeNull()
        ->and($peserta->asesmenMandiri->fresh())->id_asesor->toBe($this->asesor->id_asesor);

    Notification::assertSentTo($asesi, JadwalAsesmenDefinitif::class, function (JadwalAsesmenDefinitif $n) use ($asesi) {
        $pesan = $n->toArray($asesi)['pesan'];
        $mail = implode("\n", $n->toMail($asesi)->introLines);

        return str_contains($pesan, 'TUK Sewaktu Makassar')
            && str_contains($pesan, 'Lab Komputer 2')
            && str_contains($pesan, 'Budi Santoso')
            && str_contains($mail, '08.00–12.00');
    });
    Notification::assertSentTo($this->asesor->user, PesertaPenugasanDitetapkan::class);

    // Peserta melihat jadwalnya di halaman permohonan.
    $this->actingAs($asesi)
        ->get("/sertifikasi/permohonan/{$peserta->ulid}")
        ->assertInertia(fn ($page) => $page
            ->where('jadwal.tuk.nama', 'TUK Sewaktu Makassar')
            ->where('jadwal.ruang', 'Lab Komputer 2')
            ->where('jadwal.asesor.nama', 'Budi Santoso'));

    $this->actingAs($this->admin)
        ->get("/penjadwalan/jadwal/{$jadwal->ulid}")
        ->assertInertia(fn ($page) => $page
            ->where('jadwal.status', 'definitif')
            ->has('peserta', 1)
            ->where('peserta.0.id_penugasan', $penugasan->id_penugasan)
            ->where('asesorOptions', []));

    // Jadwal definitif terkunci.
    $this->actingAs($this->admin)->put("/penjadwalan/jadwal/{$jadwal->ulid}/plotting", ['plot' => []])->assertSessionHas('error');
    expect($jadwal->peserta()->count())->toBe(1);
});

test('participants do not see a schedule that is still a draft', function () {
    $jadwal = buatJadwal($this);
    $penugasan = asesorMenerima($jadwal, $this->asesor);
    $peserta = pesertaSiap($this);
    $jadwal->peserta()->create(['id_permohonan' => $peserta->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]);

    $this->actingAs($peserta->dataDiri->user)
        ->get("/sertifikasi/permohonan/{$peserta->ulid}")
        ->assertInertia(fn ($page) => $page->where('jadwal', null));
});
