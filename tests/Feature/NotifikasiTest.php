<?php

use App\Enums\StatusJadwal;
use App\Enums\StatusPermohonan;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Notifications\AkunAsesiDinonaktifkanSendiri;
use App\Notifications\DataAkunAsesorDiperbarui;
use App\Notifications\JadwalAsesmenDiperbarui;
use App\Notifications\LokasiTukDiperbarui;
use App\Notifications\LokasiUjiDipilihUlang;
use App\Notifications\NotifikasiAplikasi;
use App\Notifications\PermohonanApl01Masuk;
use App\Notifications\PermohonanDibatalkanAsesi;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();

    $this->skema = SkemaSertifikasi::factory()->create(['judul' => 'Junior Web Developer']);
    $this->tuk = Tuk::factory()->create(['nama' => 'TUK Sewaktu Makassar']);
    $this->periode = PeriodePendaftaran::factory()->create();
    $this->periode->skema()->sync([$this->skema->id_skema]);
    $this->periode->simpanLokasi([['id_tuk' => $this->tuk->id_tuk, 'skema' => [$this->skema->id_skema]]]);

    $this->asesor = Asesor::factory()->create(['nama' => 'Budi Santoso', 'id_user' => User::factory()->asesor()]);
});

function notifPermohonan(object $test, array $atribut = []): PermohonanSertifikasi
{
    return PermohonanSertifikasi::factory()->create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $test->tuk->id_tuk,
        ...$atribut,
    ]);
}

function notifJadwal(object $test, array $atribut = []): JadwalAsesmen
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

test('every in-app notification is also sent by email', function () {
    $kelas = collect(glob(app_path('Notifications/*.php')))
        ->map(fn (string $file) => 'App\\Notifications\\'.basename($file, '.php'))
        ->filter(fn (string $class) => is_subclass_of($class, NotifikasiAplikasi::class));

    expect($kelas)->not->toBeEmpty();

    foreach ($kelas as $class) {
        $notifikasi = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        expect($notifikasi->via($this->admin))->toBe(['database', 'mail'], $class);
    }
});

test('a notification is stored for the bell and emailed through the queue', function () {
    $permohonan = notifPermohonan($this, ['status' => StatusPermohonan::Diajukan])->load(['dataDiri', 'skema', 'periode', 'tuk']);

    // Tanpa fake: memastikan notifikasi bisa diserialisasi ke antrean lalu terkirim lewat email.
    $this->admin->notify(new PermohonanApl01Masuk($permohonan));

    expect($this->admin->notifications()->sole()->data['judul'])->toBe('Permohonan APL-01 baru');

    $email = collect(app('mailer')->getSymfonyTransport()->messages())->sole();
    expect($email->getEnvelope()->getRecipients()[0]->getAddress())->toBe($this->admin->email)
        ->and($email->getOriginalMessage()->getSubject())->toBe('Permohonan APL-01 baru');
});

test('admins are told when an asesi cancels a pending application', function () {
    Notification::fake();
    $permohonan = notifPermohonan($this, ['status' => StatusPermohonan::Diajukan]);

    $this->actingAs($permohonan->dataDiri->user)->post("/sertifikasi/permohonan/{$permohonan->ulid}/batal");

    Notification::assertSentTo($this->admin, PermohonanDibatalkanAsesi::class);
});

test('admins are told when an asesi picks a new test site', function () {
    Notification::fake();
    $permohonan = notifPermohonan($this, ['status' => StatusPermohonan::Diterima, 'id_tuk' => null]);

    $this->actingAs($permohonan->dataDiri->user)
        ->put("/sertifikasi/permohonan/{$permohonan->ulid}/lokasi", ['id_tuk' => $this->tuk->id_tuk])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($this->admin, LokasiUjiDipilihUlang::class);
});

test('assessors already offered a schedule are told when its room changes', function () {
    Notification::fake();
    $jadwal = notifJadwal($this);
    PenugasanAsesor::tawarkan($jadwal, $this->asesor);
    $data = [
        'id_periode' => $jadwal->id_periode,
        'id_skema' => $jadwal->id_skema,
        'id_tuk' => $jadwal->id_tuk,
        'tanggal' => $jadwal->tanggal->toDateString(),
        'jam_mulai' => $jadwal->jam_mulai,
        'jam_selesai' => $jadwal->jam_selesai,
        'kuota' => 10,
    ];

    // Tanpa perubahan ruang/catatan tidak ada pemberitahuan.
    $this->actingAs($this->admin)->put("/penjadwalan/jadwal/{$jadwal->ulid}", [...$data, 'ruang' => 'Lab Komputer 2', 'kuota' => 12]);
    Notification::assertNothingSent();

    $this->actingAs($this->admin)->put("/penjadwalan/jadwal/{$jadwal->ulid}", [...$data, 'ruang' => 'Aula Utama'])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->asesor->user, JadwalAsesmenDiperbarui::class, function ($notifikasi) {
        return str_contains($notifikasi->toArray($this->asesor->user)['pesan'], 'ruang menjadi "Aula Utama"');
    });
});

test('scheduled participants and assessors are told when the test site address changes', function () {
    Notification::fake();
    $jadwal = notifJadwal($this, ['status' => StatusJadwal::Definitif, 'ditetapkan_pada' => now()]);
    $penugasan = PenugasanAsesor::tawarkan($jadwal, $this->asesor);
    $penugasan->terima();
    $permohonan = notifPermohonan($this, ['status' => StatusPermohonan::Diterima]);
    $jadwal->peserta()->create(['id_permohonan' => $permohonan->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan]);

    // Jadwal yang sudah lewat tidak dikabari.
    $lewat = notifJadwal($this, ['tanggal' => today()->subDay(), 'jam_mulai' => '13:00', 'jam_selesai' => '15:00']);
    $asesorLain = Asesor::factory()->create(['id_user' => User::factory()->asesor()]);
    PenugasanAsesor::tawarkan($lewat, $asesorLain);

    $this->actingAs($this->admin)->put("/master/tuk/{$this->tuk->ulid}", [
        'nama' => $this->tuk->nama,
        'alamat' => 'Jl. Pengayoman No. 9',
        'provinsi' => $this->tuk->provinsi,
        'kota' => $this->tuk->kota,
        'kecamatan' => $this->tuk->kecamatan,
        'kelurahan' => $this->tuk->kelurahan,
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->asesor->user, LokasiTukDiperbarui::class);
    Notification::assertSentTo($permohonan->dataDiri->user, LokasiTukDiperbarui::class);
    Notification::assertNotSentTo($asesorLain->user, LokasiTukDiperbarui::class);
});

test('an active assessor and the old email are told when admin changes the login email', function () {
    Notification::fake();
    $emailLama = $this->asesor->user->email;

    $this->actingAs($this->admin)->put("/master/asesor/{$this->asesor->ulid}", [
        'nama' => $this->asesor->nama,
        'no_reg' => $this->asesor->no_reg,
        'email' => 'budi.baru@example.com',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->asesor->user->fresh(), DataAkunAsesorDiperbarui::class);
    Notification::assertSentOnDemand(
        DataAkunAsesorDiperbarui::class,
        fn ($notifikasi, $channels, AnonymousNotifiable $penerima) => $penerima->routes['mail'] === $emailLama,
    );
});

test('admins are told when an asesi with a running application deactivates the account', function () {
    Notification::fake();
    $permohonan = notifPermohonan($this, ['status' => StatusPermohonan::Diajukan]);

    $this->actingAs($permohonan->dataDiri->user)->delete('/settings/profile', ['password' => 'password']);

    Notification::assertSentTo($this->admin, AkunAsesiDinonaktifkanSendiri::class, function ($notifikasi) use ($permohonan) {
        return str_contains($notifikasi->toArray($this->admin)['pesan'], $permohonan->nomor);
    });
});

test('flash messages carry a unique id so the toast is shown once', function () {
    $this->actingAs($this->admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('flash.id', null));

    $this->actingAs($this->admin)
        ->withSession(['success' => 'Tersimpan.'])
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('flash.success', 'Tersimpan.')->whereType('flash.id', 'string'));
});
