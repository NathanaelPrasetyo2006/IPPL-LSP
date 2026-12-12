<?php

use App\Enums\UserRole;
use App\Models\Asesor;
use App\Models\DataDiri;
use App\Models\PetugasTuk;
use App\Models\Tuk;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Notification;

const EMAIL_AKUN_UJI = 'akun.uji@example.com';

beforeEach(function () {
    config(['akun_uji.email' => EMAIL_AKUN_UJI]);
    Notification::fake();
});

function siapkanAkunUji(): User
{
    test()->artisan('akun-uji:siapkan')->assertSuccessful();

    $user = User::query()->firstWhere('email', EMAIL_AKUN_UJI);
    $user->forceFill(['password' => 'password', 'must_change_password' => false])->save();

    return $user;
}

test('the test account can log in through every portal', function (string $role) {
    $user = siapkanAkunUji();

    $this->post("/login/{$role}", ['email' => EMAIL_AKUN_UJI, 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('auth.user.role', $role)
        ->where('auth.akun_uji', true));

    expect($user->fresh()->role)->toBe(UserRole::Admin);
})->with(['admin', 'asesor', 'petugas_tuk', 'asesi']);

test('switching role opens the pages of each role', function () {
    Tuk::factory()->create(['nama' => 'TUK Uji']);
    $user = siapkanAkunUji();

    $this->actingAs($user)->post('/akun-uji/peran/asesor')->assertRedirect(route('dashboard'));
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'asesor')->where('auth.user.name', 'Asesor Uji'));
    $this->get('/asesor/biodata')->assertOk();
    $this->get('/asesor/penugasan')->assertOk();

    $this->post('/akun-uji/peran/petugas_tuk');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'petugas_tuk')->where('auth.user.name', 'Petugas TUK Uji'));
    $this->get('/pelaksanaan')->assertOk()->assertInertia(fn ($page) => $page->where('tuk_saya', ['TUK Uji']));

    $this->post('/akun-uji/peran/asesi');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'asesi')->where('auth.user.name', 'Asesi Uji'));
    $this->get('/sertifikasi')->assertOk();

    $this->post('/akun-uji/peran/admin');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'admin'));
    $this->get('/master/asesi')->assertOk();
    $this->get('/penjadwalan/jadwal')->assertOk();
});

test('a link belonging to another role switches the active role', function () {
    $user = siapkanAkunUji();

    $this->actingAs($user)->withSession(['peran_akun_uji' => 'admin'])->get('/asesor/penugasan')->assertOk();

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'asesor'));
});

test('the active role is never written to the database', function () {
    $user = siapkanAkunUji();

    $this->actingAs($user)->post('/akun-uji/peran/asesi');
    $this->patch('/settings/profile', ['email' => 'baru@example.com'])->assertSessionHasNoErrors();

    $segar = $user->fresh();

    expect($segar->role)->toBe(UserRole::Admin)->and($segar->email_baru)->toBe('baru@example.com');
});

test('the test account can recover after deactivating itself', function () {
    $user = siapkanAkunUji();
    $user->forceFill(['nonaktif_pada' => now(), 'email_verified_at' => null])->save();

    $this->post('/login/asesi', ['email' => EMAIL_AKUN_UJI, 'password' => 'password'])
        ->assertRedirect(route('aktivasi.show'));
});

test('other accounts keep the one account one role rule', function () {
    $asesi = User::factory()->create(['password' => 'password']);

    $this->post('/login/admin', ['email' => $asesi->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($asesi)->post('/akun-uji/peran/admin')->assertForbidden();
    $this->get('/master/asesi')->assertForbidden();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.role', 'asesi')->where('auth.akun_uji', false));
});

test('the test account is disabled in production', function () {
    $user = siapkanAkunUji();

    // CSRF hanya dilewati otomatis di env testing, padahal yang diuji di sini aturan akun uji.
    $this->withoutMiddleware(ValidateCsrfToken::class);
    app()->detectEnvironment(fn () => 'production');

    $this->post('/login/asesor', ['email' => EMAIL_AKUN_UJI, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($user)->post('/akun-uji/peran/asesor')->assertForbidden();
    $this->artisan('akun-uji:siapkan')->assertFailed();
});

test('the setup command is safe to run again and keeps existing data', function () {
    $user = User::factory()->create(['email' => EMAIL_AKUN_UJI, 'password' => 'password-lama']);
    DataDiri::create(['id_user' => $user->id_user, 'nama_lengkap' => 'Nama Lama', 'no_telp' => '08111111111']);
    $hash = $user->fresh()->password;

    $this->artisan('akun-uji:siapkan')->assertSuccessful();
    $this->artisan('akun-uji:siapkan')->assertSuccessful();

    $segar = $user->fresh();

    expect($segar->role)->toBe(UserRole::Admin)
        ->and($segar->password)->toBe($hash)
        ->and($segar->isVerified())->toBeTrue()
        ->and(Asesor::query()->where('id_user', $user->id_user)->count())->toBe(1)
        ->and(DataDiri::query()->where('id_user', $user->id_user)->sole()->nama_lengkap)->toBe('Nama Lama')
        // Belum ada TUK, jadi data petugas TUK menyusul saat perintah dijalankan lagi.
        ->and(PetugasTuk::query()->where('id_user', $user->id_user)->sole()->tuk()->exists())->toBeFalse();

    // Setelah ada TUK, petugas uji memegang semua TUK; TUK baru sesudahnya tidak ditambahkan diam-diam.
    $tuk = Tuk::factory()->count(2)->create();
    $this->artisan('akun-uji:siapkan')->assertSuccessful();
    Tuk::factory()->create();
    $this->artisan('akun-uji:siapkan')->assertSuccessful();

    expect(PetugasTuk::query()->where('id_user', $user->id_user)->sole()->tuk()->pluck('tuk.id_tuk')->sort()->values()->all())
        ->toBe($tuk->pluck('id_tuk')->sort()->values()->all());
});

test('the setup command requires the email to be configured', function () {
    config(['akun_uji.email' => null]);

    $this->artisan('akun-uji:siapkan')->assertFailed();

    expect(User::count())->toBe(0);
});
