<?php

use App\Http\Controllers\Auth\AktivasiAkunController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Models\DataDiri;
use App\Models\User;
use App\Notifications\StatusAkunAsesi;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create();
    $this->asesi = User::factory()->create(['email' => 'budi@example.com']);
    DataDiri::factory()->create(['id_user' => $this->asesi->id_user, 'nama_lengkap' => 'Budi Santoso']);
});

test('admin sees asesi accounts with their status and can filter them', function () {
    $nonaktif = User::factory()->create(['nonaktif_pada' => now()]);
    DataDiri::factory()->create(['id_user' => $nonaktif->id_user]);

    $this->actingAs($this->admin)
        ->get('/master/asesi')
        ->assertInertia(fn ($page) => $page
            ->component('master/asesi/index')
            ->has('asesi.data', 2)
            ->where('stats.aktif', 1)
            ->where('stats.nonaktif', 1));

    $this->actingAs($this->admin)
        ->get('/master/asesi?status=nonaktif')
        ->assertInertia(fn ($page) => $page
            ->has('asesi.data', 1)
            ->where('asesi.data.0.status', 'nonaktif'));
});

test('admin deactivates an asesi with a reason, which logs them out and emails them', function () {
    $this->actingAs($this->admin)
        ->post("/master/asesi/{$this->asesi->ulid}/nonaktifkan", ['alasan' => ''])
        ->assertSessionHasErrors('alasan');

    $this->actingAs($this->admin)
        ->post("/master/asesi/{$this->asesi->ulid}/nonaktifkan", ['alasan' => 'Data identitas tidak valid'])
        ->assertSessionHas('success');

    $asesi = $this->asesi->fresh();

    expect($asesi->dikunciAdmin())->toBeTrue()
        ->and($asesi->alasan_nonaktif)->toBe('Data identitas tidak valid')
        ->and($asesi->hasVerifiedEmail())->toBeTrue();

    Notification::assertSentTo($asesi, StatusAkunAsesi::class);

    // Sesi yang masih login langsung dikeluarkan.
    $this->actingAs($asesi)->get('/dashboard')->assertRedirect(route('login.role', 'asesi'));
    $this->assertGuest();
});

test('an asesi locked by admin cannot reactivate the account by themselves', function () {
    $this->asesi->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $this->admin->id_user])->save();

    $this->post('/login/asesi', ['email' => 'budi@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => AuthenticatedSessionController::PESAN_DIKUNCI_ADMIN]);

    $this->post('/register', [
        'nama_lengkap' => 'Budi Santoso',
        'no_telp' => '081234567890',
        'email' => 'budi@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'persetujuan' => true,
    ])->assertSessionHasErrors(['email' => AuthenticatedSessionController::PESAN_DIKUNCI_ADMIN]);

    $this->post('/forgot-password/asesi', ['email' => 'budi@example.com'])
        ->assertSessionHasErrors(['email' => AuthenticatedSessionController::PESAN_DIKUNCI_ADMIN]);

    // Sesi aktivasi yang dibuat sebelum dikunci pun tidak bisa dipakai.
    $this->withSession([AktivasiAkunController::SESSION => ['id_user' => $this->asesi->id_user, 'asal' => 'login']])
        ->get('/aktivasi-akun')
        ->assertRedirect(route('login.role', 'asesi'));

    $this->assertGuest();
});

test('admin reactivates an asesi so they can log in again', function () {
    $this->asesi->forceFill([
        'nonaktif_pada' => now(),
        'dinonaktifkan_oleh' => $this->admin->id_user,
        'alasan_nonaktif' => 'Salah data',
    ])->save();

    $this->actingAs($this->admin)
        ->post("/master/asesi/{$this->asesi->ulid}/aktifkan")
        ->assertSessionHas('success');

    $asesi = $this->asesi->fresh();

    expect($asesi->isNonaktif())->toBeFalse()
        ->and($asesi->dinonaktifkan_oleh)->toBeNull()
        ->and($asesi->alasan_nonaktif)->toBeNull();

    Notification::assertSentTo($asesi, StatusAkunAsesi::class);

    auth()->logout();

    $this->post('/login/asesi', ['email' => 'budi@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($asesi);
});

test('only asesi accounts can be managed here, and only by admin', function () {
    $asesor = User::factory()->asesor()->create();

    $this->actingAs($this->admin)
        ->post("/master/asesi/{$asesor->ulid}/nonaktifkan", ['alasan' => 'x'])
        ->assertNotFound();

    $this->actingAs($asesor)->get('/master/asesi')->assertForbidden();
    $this->actingAs($this->asesi)->post("/master/asesi/{$this->asesi->ulid}/aktifkan")->assertForbidden();
});
