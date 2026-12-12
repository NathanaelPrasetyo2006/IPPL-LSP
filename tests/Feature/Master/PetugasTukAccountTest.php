<?php

use App\Enums\StatusJadwal;
use App\Enums\StatusKehadiran;
use App\Enums\UserRole;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\PetugasTuk;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Notifications\AsesorVerifikasiAkun;
use App\Notifications\DataAkunPetugasTukDiperbarui;
use App\Notifications\PetugasTukVerifikasiAkun;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();
    $this->tuk = Tuk::factory()->create(['nama' => 'TUK Sewaktu Makassar']);
    $this->tukLain = Tuk::factory()->create(['nama' => 'TUK Gowa']);
});

function passwordPetugasDariEmail(User $user): ?string
{
    $password = null;

    Notification::assertSentTo($user, PetugasTukVerifikasiAkun::class, function ($notification) use ($user, &$password) {
        preg_match('/`(.+)`/', implode("\n", $notification->toMail($user)->introLines), $match);
        $password = $match[1] ?? $password;

        return true;
    });

    return $password;
}

test('admin creates a TUK officer bound to one TUK and an activation email is sent', function () {
    $this->actingAs($this->admin)
        ->post('/master/petugas-tuk', ['nama' => ' Rina Petugas ', 'tuk' => [$this->tuk->id_tuk, $this->tukLain->id_tuk], 'no_telp' => '0812-3456-7890', 'email' => 'Rina@Example.com'])
        ->assertRedirect(route('master.petugas-tuk.index'))
        ->assertSessionHas('success');

    $user = User::firstWhere('email', 'rina@example.com');

    expect($user->role)->toBe(UserRole::PetugasTuk)
        ->and($user->isVerified())->toBeFalse()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->petugasTuk->nama)->toBe('Rina Petugas')
        ->and($user->petugasTuk->no_telp)->toBe('081234567890')
        ->and($user->petugasTuk->tuk()->orderBy('nama')->pluck('nama')->all())->toBe(['TUK Gowa', 'TUK Sewaktu Makassar']);

    $mail = Notification::sent($user, PetugasTukVerifikasiAkun::class)->first()->toMail($user);
    expect(implode("\n", $mail->introLines))->toContain('TUK Gowa, TUK Sewaktu Makassar')->toContain('Password sementara')
        ->and($mail->actionUrl)->toContain('/petugas-tuk/verifikasi/');
});

test('the officer logs in through the TUK officer portal only after verifying the email', function () {
    $this->actingAs($this->admin)
        ->post('/master/petugas-tuk', ['nama' => 'Rina Petugas', 'tuk' => [$this->tuk->id_tuk], 'email' => 'rina@example.com']);
    auth()->logout();

    $user = User::firstWhere('email', 'rina@example.com');
    $kredensial = ['email' => 'rina@example.com', 'password' => passwordPetugasDariEmail($user)];

    $this->post('/login/petugas_tuk', $kredensial)->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->get(PetugasTukVerifikasiAkun::url($user))
        ->assertInertia(fn (Assert $page) => $page->component('auth/asesor-verification')->where('status', 'activated')->where('role', 'petugas_tuk'));

    // Akun petugas tidak bisa masuk lewat portal peran lain.
    $this->post('/login/asesor', $kredensial)->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post('/login/petugas_tuk', $kredensial)->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
});

test('activation links cannot be swapped between assessors and TUK officers', function () {
    $petugas = PetugasTuk::factory()->create(['id_user' => User::factory()->petugasTuk()->unverified()]);

    // Link asesor dengan tanda tangan sah tidak mengaktifkan akun petugas, dan sebaliknya.
    $this->get(AsesorVerifikasiAkun::url($petugas->user))->assertInertia(fn (Assert $page) => $page->where('status', 'invalid'));
    expect($petugas->user->fresh()->isVerified())->toBeFalse();
});

test('a TUK officer only reaches the attendance pages', function () {
    $petugas = PetugasTuk::factory()->diTuk($this->tuk)->create();

    $this->actingAs($petugas->user)->get('/pelaksanaan')->assertOk();
    $this->actingAs($petugas->user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.role', 'petugas_tuk')
        ->where('auth.user.name', $petugas->nama));

    foreach (['/master/tuk', '/master/petugas-tuk', '/master/asesor', '/penjadwalan/jadwal', '/pendaftaran/verifikasi', '/asesor/penugasan', '/sertifikasi'] as $url) {
        $this->actingAs($petugas->user)->get($url)->assertForbidden();
    }
});

test('admin adds and removes TUKs of an officer and the officer is notified', function () {
    $petugas = PetugasTuk::factory()->diTuk($this->tuk)->create(['nama' => 'Rina Petugas']);
    $data = ['nama' => 'Rina Petugas', 'no_telp' => $petugas->no_telp, 'email' => $petugas->user->email];
    $url = "/master/petugas-tuk/{$petugas->ulid}";

    // Ikut memegang TUK lain tanpa melepas TUK asal.
    $this->actingAs($this->admin)->put($url, [...$data, 'tuk' => [$this->tuk->id_tuk, $this->tukLain->id_tuk]])->assertSessionHas('success');
    expect($petugas->tuk()->count())->toBe(2);

    Notification::assertSentTo($petugas->user, DataAkunPetugasTukDiperbarui::class, function ($n) use ($petugas) {
        return str_contains($n->toArray($petugas->user)['pesan'], 'tuk');
    });

    // Tidak boleh tanpa TUK sama sekali.
    $this->actingAs($this->admin)->put($url, [...$data, 'tuk' => []])->assertSessionHasErrors('tuk');
    expect($petugas->tuk()->count())->toBe(2);

    // Dipindah sepenuhnya ke TUK lain.
    $this->actingAs($this->admin)->put($url, [...$data, 'tuk' => [$this->tukLain->id_tuk]])->assertSessionHas('success');
    expect($petugas->tuk()->pluck('nama')->all())->toBe(['TUK Gowa']);

    // TUK yang sudah dihapus tidak bisa dipilih.
    $tukHapus = Tuk::factory()->create();
    $tukHapus->delete();
    $this->actingAs($this->admin)->put($url, [...$data, 'tuk' => [$this->tukLain->id_tuk, $tukHapus->id_tuk]])->assertSessionHasErrors('tuk.1');
});

test('deactivating an officer logs them out and blocks login until reactivated', function () {
    $petugas = PetugasTuk::factory()->diTuk($this->tuk)->create();
    $petugas->user->forceFill(['password' => 'password'])->save();

    $this->actingAs($this->admin)->post("/master/petugas-tuk/{$petugas->ulid}/nonaktifkan")->assertSessionHas('success');
    expect($petugas->user->fresh()->dikunciAdmin())->toBeTrue();

    $this->actingAs($petugas->user->fresh())->get('/pelaksanaan')->assertRedirect(route('login.role', 'petugas_tuk'));
    $this->assertGuest();

    $this->post('/login/petugas_tuk', ['email' => $petugas->user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($this->admin)->post("/master/petugas-tuk/{$petugas->ulid}/aktifkan")->assertSessionHas('success');
    auth()->logout();

    $this->post('/login/petugas_tuk', ['email' => $petugas->user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($petugas->user);
});

test('an officer who has recorded attendance cannot be deleted', function () {
    $petugas = PetugasTuk::factory()->diTuk($this->tuk)->create();
    $baru = PetugasTuk::factory()->diTuk($this->tuk)->create(['id_user' => User::factory()->petugasTuk()->unverified()]);

    $skema = SkemaSertifikasi::factory()->create();
    $periode = PeriodePendaftaran::factory()->create();
    $jadwal = JadwalAsesmen::create([
        'id_periode' => $periode->id_periode, 'id_skema' => $skema->id_skema, 'id_tuk' => $this->tuk->id_tuk,
        'tanggal' => today(), 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'kuota' => 5, 'status' => StatusJadwal::Definitif,
    ]);
    $penugasan = PenugasanAsesor::tawarkan($jadwal, Asesor::factory()->create());
    $penugasan->terima();
    $permohonan = PermohonanSertifikasi::factory()->create(['id_periode' => $periode->id_periode, 'id_skema' => $skema->id_skema, 'id_tuk' => $this->tuk->id_tuk]);
    $jadwal->peserta()->create(['id_permohonan' => $permohonan->id_permohonan, 'id_penugasan' => $penugasan->id_penugasan])
        ->forceFill(['status_kehadiran' => StatusKehadiran::Hadir, 'waktu_presensi' => now(), 'metode_presensi' => 'scan_qr', 'id_pencatat_presensi' => $petugas->id_user])
        ->save();

    $this->actingAs($this->admin)->delete("/master/petugas-tuk/{$petugas->ulid}")->assertSessionHas('error');
    expect($petugas->fresh())->not->toBeNull();

    $this->actingAs($this->admin)->delete("/master/petugas-tuk/{$baru->ulid}")->assertSessionHas('success');
    expect(PetugasTuk::find($baru->id_petugas_tuk))->toBeNull()
        ->and(User::find($baru->id_user))->toBeNull();
});

test('a TUK that still has officers cannot be deleted', function () {
    PetugasTuk::factory()->diTuk($this->tuk)->create();

    $this->actingAs($this->admin)->delete("/master/tuk/{$this->tuk->ulid}")->assertSessionHas('error');
    expect($this->tuk->fresh()->trashed())->toBeFalse();
});

test('the officer list shows status per account and can be filtered by TUK', function () {
    PetugasTuk::factory()->diTuk($this->tuk)->create(['nama' => 'Ani']);
    PetugasTuk::factory()->diTuk($this->tukLain)->create(['nama' => 'Budi', 'id_user' => User::factory()->petugasTuk()->unverified()]);

    $this->actingAs($this->admin)->get('/master/petugas-tuk')
        ->assertInertia(fn (Assert $page) => $page
            ->component('master/petugas-tuk/index')
            ->has('petugas.data', 2)
            ->where('petugas.data.0.status', 'aktif')
            ->where('petugas.data.1.status', 'menunggu_verifikasi')
            ->where('stats.siap', 1)
            ->where('stats.menunggu_verifikasi', 1));

    $this->actingAs($this->admin)->get("/master/petugas-tuk?tuk={$this->tukLain->id_tuk}")
        ->assertInertia(fn (Assert $page) => $page->has('petugas.data', 1)->where('petugas.data.0.nama', 'Budi'));
});
