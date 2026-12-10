<?php

use App\Enums\StatusJadwal;
use App\Enums\StatusPenugasan;
use App\Enums\StatusPermohonan;
use App\Enums\TujuanOtp;
use App\Models\Asesor;
use App\Models\JadwalAsesmen;
use App\Models\KodeOtp;
use App\Models\PenugasanAsesor;
use App\Models\PeriodePendaftaran;
use App\Models\PermohonanSertifikasi;
use App\Models\SkemaSertifikasi;
use App\Models\Tuk;
use App\Models\User;
use App\Support\KodeVerifikasi;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Server email menolak setiap pengiriman, mis. SMTP mati atau kredensial MAIL_* salah.
 */
function serverEmailMati(): void
{
    Event::listen(NotificationSending::class, function (NotificationSending $event) {
        if ($event->channel === 'mail') {
            throw new TransportException('Connection to smtp:587 refused.');
        }
    });
}

function jadwalUji(array $atribut = []): JadwalAsesmen
{
    $skema = SkemaSertifikasi::factory()->create();
    $tuk = $atribut['tuk'] ?? Tuk::factory()->create();
    $periode = PeriodePendaftaran::factory()->create();

    unset($atribut['tuk']);

    return JadwalAsesmen::create([
        'id_periode' => $periode->id_periode,
        'id_skema' => $skema->id_skema,
        'id_tuk' => $tuk->id_tuk,
        'tanggal' => today()->addDays(10),
        'jam_mulai' => '08:00',
        'jam_selesai' => '12:00',
        'kuota' => 10,
        'status' => StatusJadwal::Draf,
        ...$atribut,
    ]);
}

test('registration still succeeds when the verification email cannot be sent, and the code can be resent right away', function () {
    serverEmailMati();

    $this->post('/register', [
        'nama_lengkap' => 'Siti Aminah',
        'no_telp' => '081234567890',
        'email' => 'siti@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'persetujuan' => true,
    ])
        ->assertRedirect(route('verifikasi-email.show'))
        ->assertSessionHas('error', KodeVerifikasi::PESAN_GAGAL_KIRIM);

    $user = User::firstWhere('email', 'siti@example.com');
    $status = KodeVerifikasi::status($user, TujuanOtp::VerifikasiEmail);

    // Kode yang tidak pernah sampai tidak dihitung: tidak ada jeda dan kuota harian tetap utuh.
    expect($user)->not->toBeNull()
        ->and($status['terkirim'])->toBeFalse()
        ->and($status['kirim_ulang_dalam'])->toBe(0)
        ->and($status['sisa_kirim_ulang'])->toBe(KodeVerifikasi::MAKS_KIRIM_ULANG_PER_HARI);
});

test('a failed OTP email is reported on the code field instead of a server error', function () {
    $user = User::factory()->create();
    serverEmailMati();

    expect(fn () => KodeVerifikasi::kirim($user, TujuanOtp::ResetPassword))
        ->toThrow(ValidationException::class, KodeVerifikasi::PESAN_GAGAL_KIRIM);

    expect(KodeOtp::query()->where('id_user', $user->id_user)->exists())->toBeFalse();
});

test('changing the email again during the resend wait does not swap the pending address', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'lama@example.com']);

    $this->actingAs($user)->patch('/settings/profile', ['email' => 'milik-saya@example.com'])->assertSessionHasNoErrors();

    // Masih dalam jeda kirim ulang: kode yang berlaku adalah kode untuk alamat pertama.
    $this->actingAs($user)->patch('/settings/profile', ['email' => 'bukan-milik-saya@example.com'])
        ->assertSessionHasErrors('email');

    expect($user->fresh()->email_baru)->toBe('milik-saya@example.com');
});

test('creating an asesor reports a failed activation email instead of a server error', function () {
    $admin = User::factory()->admin()->create();
    serverEmailMati();

    $this->actingAs($admin)
        ->post('/master/asesor', ['nama' => 'Budi Santoso', 'no_reg' => 'MET.001.2026', 'email' => 'budi@example.com'])
        ->assertRedirect(route('master.asesor.index'))
        ->assertSessionHas('error', fn (string $pesan) => str_contains($pesan, 'email aktivasi gagal dikirim'));

    expect(User::firstWhere('email', 'budi@example.com'))->not->toBeNull();
});

test('an asesor can not accept an offer the admin has just withdrawn', function () {
    $jadwal = jadwalUji();
    $asesor = Asesor::factory()->create(['id_user' => User::factory()->asesor()]);
    $penugasan = PenugasanAsesor::tawarkan($jadwal, $asesor);

    // Admin menarik penawaran dari halaman yang dimuat lebih dulu.
    $diAdmin = PenugasanAsesor::find($penugasan->id_penugasan);
    expect($diAdmin->batalkan(StatusPenugasan::Menunggu))->toBeTrue();

    expect($penugasan->terima())->toBeFalse()
        ->and($penugasan->status)->toBe(StatusPenugasan::Dibatalkan)
        ->and($penugasan->nomor_surat_tugas)->toBeNull();
});

test('an asesor can not answer an offer once its schedule has been finalised', function () {
    $jadwal = jadwalUji();
    $asesor = Asesor::factory()->create(['id_user' => User::factory()->asesor()]);
    $penugasan = PenugasanAsesor::tawarkan($jadwal, $asesor);

    $jadwal->update(['status' => StatusJadwal::Definitif]);

    expect($penugasan->tolak('Berhalangan hadir pada tanggal tersebut.'))->toBeFalse()
        ->and($penugasan->status)->toBe(StatusPenugasan::Menunggu);
});

test('an application cancelled by the asesi can not be cancelled again or overwritten', function () {
    Notification::fake();
    $permohonan = PermohonanSertifikasi::factory()->create(['status' => StatusPermohonan::Diajukan]);
    $asesi = $permohonan->dataDiri->user;

    $this->actingAs($asesi)->post(route('sertifikasi.batal', $permohonan))->assertSessionHas('success');
    $this->actingAs($asesi)->post(route('sertifikasi.batal', $permohonan))->assertSessionHas('error');

    expect($permohonan->fresh()->status)->toBe(StatusPermohonan::Dibatalkan)
        ->and($permohonan->riwayatStatus()->where('status', StatusPermohonan::Dibatalkan)->count())->toBe(1);
});

test('a TUK used by an upcoming schedule can not be deleted', function () {
    $admin = User::factory()->admin()->create();
    $tuk = Tuk::factory()->create();
    jadwalUji(['tuk' => $tuk]);

    $this->actingAs($admin)->delete(route('master.tuk.destroy', $tuk))->assertSessionHas('error');

    expect($tuk->fresh()->trashed())->toBeFalse();
});

test('a registration period that already has schedules can not be deleted', function () {
    $admin = User::factory()->admin()->create();
    $jadwal = jadwalUji();

    $this->actingAs($admin)->delete(route('pendaftaran.periode.destroy', $jadwal->periode))->assertSessionHas('error');

    expect(PeriodePendaftaran::find($jadwal->id_periode))->not->toBeNull();
});
