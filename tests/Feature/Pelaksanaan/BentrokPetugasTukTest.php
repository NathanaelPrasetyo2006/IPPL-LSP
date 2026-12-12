<?php

use App\Enums\StatusJadwal;
use App\Models\JadwalAsesmen;
use App\Models\PeriodePendaftaran;
use App\Models\PetugasTuk;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Support\BentrokPetugasTuk;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();
    $this->skema = SkemaSertifikasi::factory()->create(['judul' => 'Junior Web Developer']);
    $this->periode = PeriodePendaftaran::factory()->create();
    $this->makassar = Tuk::factory()->create(['nama' => 'TUK Makassar']);
    $this->gowa = Tuk::factory()->create(['nama' => 'TUK Gowa']);

    // Rina memegang kedua TUK.
    $this->rina = PetugasTuk::factory()->diTuk($this->makassar, $this->gowa)->create(['nama' => 'Rina Petugas']);
});

function jadwalBentrok(object $test, Tuk $tuk, array $atribut = []): JadwalAsesmen
{
    return JadwalAsesmen::create([
        'id_periode' => $test->periode->id_periode,
        'id_skema' => $test->skema->id_skema,
        'id_tuk' => $tuk->id_tuk,
        'tanggal' => today()->addDays(5),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 10,
        'ruang' => 'Lab 1',
        'status' => StatusJadwal::Definitif,
        'ditetapkan_pada' => now(),
        ...$atribut,
    ]);
}

test('overlapping schedules at two TUKs of the same officer are a conflict, others are not', function () {
    $makassar = jadwalBentrok($this, $this->makassar);
    $gowa = jadwalBentrok($this, $this->gowa, ['jam_mulai' => '11:00', 'jam_selesai' => '15:00']);

    // Bukan bentrok: jam bersambung tanpa irisan, tanggal lain, TUK yang sama, dan jadwal yang sudah lewat.
    jadwalBentrok($this, $this->gowa, ['jam_mulai' => '12:00', 'jam_selesai' => '14:00', 'tanggal' => today()->addDays(6)]);
    jadwalBentrok($this, $this->makassar, ['jam_mulai' => '10:00', 'jam_selesai' => '12:00', 'tanggal' => today()->addDays(6)]);
    jadwalBentrok($this, $this->makassar, ['tanggal' => today()->addDays(7)]);
    jadwalBentrok($this, $this->gowa, ['tanggal' => today()->addDays(8)]);
    jadwalBentrok($this, $this->makassar, ['tanggal' => today()->subDays(3)]);
    jadwalBentrok($this, $this->gowa, ['tanggal' => today()->subDays(3)]);

    $hasil = BentrokPetugasTuk::hitung(collect([$this->rina]));

    expect($hasil->keys()->all())->toBe([$this->rina->id_petugas_tuk])
        ->and($hasil->get($this->rina->id_petugas_tuk))->toHaveCount(1)
        ->and(collect($hasil->get($this->rina->id_petugas_tuk)[0])->pluck('id_jadwal')->sort()->values()->all())
        ->toBe(collect([$makassar->id_jadwal, $gowa->id_jadwal])->sort()->values()->all());

    // Petugas yang hanya memegang satu TUK tidak pernah bentrok.
    $dedi = PetugasTuk::factory()->diTuk($this->makassar)->create();
    expect(BentrokPetugasTuk::hitung(collect([$dedi])))->toBeEmpty();
});

test('the officer list warns about officers with conflicting schedules', function () {
    jadwalBentrok($this, $this->makassar);
    jadwalBentrok($this, $this->gowa, ['jam_mulai' => '10:00', 'jam_selesai' => '14:00']);
    PetugasTuk::factory()->diTuk($this->makassar)->create(['nama' => 'Ani Petugas']);

    $this->actingAs($this->admin)
        ->get('/master/petugas-tuk')
        ->assertInertia(fn (Assert $page) => $page
            ->component('master/petugas-tuk/index')
            ->has('petugas_bentrok', 1)
            ->where('petugas_bentrok.0.nama', 'Rina Petugas')
            ->where('petugas_bentrok.0.bentrok.0.jadwal.0.tuk', 'TUK Makassar')
            ->where('petugas_bentrok.0.bentrok.0.jadwal.1.tuk', 'TUK Gowa')
            ->where('petugas_bentrok.0.bentrok.0.jadwal.1.waktu', '10.00–14.00 WITA')
            ->where('petugas.data.0.nama', 'Ani Petugas')
            ->where('petugas.data.0.bentrok', [])
            ->where('petugas.data.1.nama', 'Rina Petugas')
            ->has('petugas.data.1.bentrok', 1));
});

test('saving an officer whose TUKs have overlapping schedules flashes a warning but still saves', function () {
    jadwalBentrok($this, $this->makassar);
    jadwalBentrok($this, $this->gowa);
    $dedi = PetugasTuk::factory()->diTuk($this->makassar)->create(['nama' => 'Dedi Petugas']);

    $data = ['nama' => 'Dedi Petugas', 'email' => $dedi->user->email];

    // Satu TUK saja: tidak ada peringatan.
    $this->actingAs($this->admin)
        ->put("/master/petugas-tuk/{$dedi->ulid}", [...$data, 'tuk' => [$this->makassar->id_tuk]])
        ->assertSessionHas('success')
        ->assertSessionMissing('warning');

    $this->actingAs($this->admin)
        ->put("/master/petugas-tuk/{$dedi->ulid}", [...$data, 'tuk' => [$this->makassar->id_tuk, $this->gowa->id_tuk]])
        ->assertRedirect(route('master.petugas-tuk.index'))
        ->assertSessionHas('success')
        ->assertSessionHas('warning', fn (string $pesan) => str_contains($pesan, 'Dedi Petugas memegang jadwal yang bersamaan')
            && str_contains($pesan, 'TUK Makassar 08.00–12.00 WITA')
            && str_contains($pesan, 'TUK Gowa 08.00–12.00 WITA'));

    expect($dedi->fresh()->idTuk())->toHaveCount(2);

    $this->actingAs($this->admin)
        ->post('/master/petugas-tuk', ['nama' => 'Eka Petugas', 'tuk' => [$this->makassar->id_tuk, $this->gowa->id_tuk], 'email' => 'eka@example.com'])
        ->assertSessionHas('warning', fn (string $pesan) => str_contains($pesan, 'Eka Petugas memegang jadwal yang bersamaan'));
});

test('the admin is warned on the schedule pages, strongly when no officer of the TUK is free', function () {
    $makassar = jadwalBentrok($this, $this->makassar);
    jadwalBentrok($this, $this->gowa);

    $this->actingAs($this->admin)
        ->get("/pelaksanaan/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.bentrok_petugas.tanpa_petugas_bebas', true)
            ->where('akses.bentrok_petugas.petugas.0.nama', 'Rina Petugas')
            ->where('akses.bentrok_petugas.petugas.0.jadwal.0.tuk', 'TUK Gowa')
            ->where('akses.bentrok_saya', null));

    $this->actingAs($this->admin)
        ->get("/penjadwalan/jadwal/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('bentrokPetugas.tanpa_petugas_bebas', true));

    $this->actingAs($this->admin)
        ->get('/pelaksanaan')
        ->assertInertia(fn (Assert $page) => $page
            ->where('jadwal.data.0.bentrok_petugas', 'Semua petugas TUK ini juga dijadwalkan di TUK Gowa pada jam yang sama.')
            ->where('jadwal.data.1.bentrok_petugas', 'Semua petugas TUK ini juga dijadwalkan di TUK Makassar pada jam yang sama.'));

    // Ada petugas lain yang bebas di Makassar: tetap diberi tahu, tetapi tidak dianggap tanpa petugas,
    // dan daftar jadwal tidak lagi menandai jadwal Makassar.
    PetugasTuk::factory()->diTuk($this->makassar)->create(['nama' => 'Ani Petugas']);

    $this->actingAs($this->admin)
        ->get("/pelaksanaan/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.bentrok_petugas.tanpa_petugas_bebas', false)
            ->has('akses.bentrok_petugas.petugas', 1));

    $this->actingAs($this->admin)
        ->get('/pelaksanaan')
        ->assertInertia(fn (Assert $page) => $page
            ->where('jadwal.data.0.tuk', 'TUK Makassar')
            ->where('jadwal.data.0.bentrok_petugas', null)
            ->where('jadwal.data.1.bentrok_petugas', 'Semua petugas TUK ini juga dijadwalkan di TUK Makassar pada jam yang sama.'));
});

test('an officer without a ready account does not count as a free officer', function () {
    $makassar = jadwalBentrok($this, $this->makassar);
    jadwalBentrok($this, $this->gowa);

    // Petugas lain di Makassar yang dinonaktifkan tidak bisa bertugas.
    $ani = PetugasTuk::factory()->diTuk($this->makassar)->create();
    $ani->user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();

    $this->actingAs($this->admin)
        ->get("/pelaksanaan/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('akses.bentrok_petugas.tanpa_petugas_bebas', true));
});

test('the officer sees their own conflicting schedule at the other TUK', function () {
    $makassar = jadwalBentrok($this, $this->makassar);
    $gowa = jadwalBentrok($this, $this->gowa, ['jam_mulai' => '09:00', 'jam_selesai' => '10:00']);

    $this->actingAs($this->rina->user)
        ->get("/pelaksanaan/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('akses.bentrok_petugas', null)
            ->has('akses.bentrok_saya', 1)
            ->where('akses.bentrok_saya.0.ulid', $gowa->ulid)
            ->where('akses.bentrok_saya.0.tuk', 'TUK Gowa')
            ->where('akses.bentrok_saya.0.waktu', '09.00–10.00 WITA'));

    $this->actingAs($this->rina->user)
        ->get('/pelaksanaan')
        ->assertInertia(fn (Assert $page) => $page
            ->where('jadwal.data.0.bentrok_petugas', fn (string $pesan) => str_contains($pesan, 'Anda juga memegang jadwal bersamaan di')));
});

test('no warning once the schedules no longer overlap', function () {
    $makassar = jadwalBentrok($this, $this->makassar);
    $gowa = jadwalBentrok($this, $this->gowa);

    $gowa->update(['jam_mulai' => '13:00', 'jam_selesai' => '16:00']);

    $this->actingAs($this->admin)
        ->get("/pelaksanaan/{$makassar->ulid}")
        ->assertInertia(fn (Assert $page) => $page->where('akses.bentrok_petugas', null));

    $this->actingAs($this->admin)
        ->get('/master/petugas-tuk')
        ->assertInertia(fn (Assert $page) => $page->has('petugas_bentrok', 0));
});
