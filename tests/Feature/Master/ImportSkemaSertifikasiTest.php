<?php

use App\Models\SkemaSertifikasi;
use App\Models\UnitKompetensi;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

test('admin imports new skema with their units in file order', function () {
    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'skm 001', 'judul' => '  Junior   Web Developer ']],
            'unit' => [
                ['nomor_skema' => 'SKM001', 'kode' => 'j.620100.002.01', 'judul' => 'Menganalisis Skalabilitas'],
                ['nomor_skema' => 'SKM001', 'kode' => 'J.620100.001.01', 'judul' => 'Menganalisis Tools'],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Import berhasil: 1 skema baru, 2 unit kompetensi baru.');

    $skema = SkemaSertifikasi::sole();

    expect($skema->nomor)->toBe('SKM001')
        ->and($skema->judul)->toBe('Junior Web Developer')
        ->and($skema->unitKompetensi()->orderBy('urutan')->pluck('kode')->all())->toBe(['J.620100.002.01', 'J.620100.001.01']);
});

test('import updates names of existing codes and appends new units after existing ones', function () {
    $skema = SkemaSertifikasi::factory()->create(['nomor' => 'SKM-001', 'judul' => 'Nama Lama']);
    $lama = UnitKompetensi::factory()->create(['id_skema' => $skema->id_skema, 'kode' => 'U.1', 'judul' => 'Judul Lama', 'urutan' => 3]);
    $tetap = UnitKompetensi::factory()->create(['id_skema' => $skema->id_skema, 'kode' => 'U.2', 'judul' => 'Tidak Ada di File', 'urutan' => 4]);

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'SKM-001', 'judul' => 'Nama Baru']],
            'unit' => [
                ['nomor_skema' => 'SKM-001', 'kode' => 'U.1', 'judul' => 'Judul Baru'],
                ['nomor_skema' => 'SKM-001', 'kode' => 'U.3', 'judul' => 'Unit Tambahan'],
            ],
        ])
        ->assertSessionHas('success', 'Import berhasil: 1 skema diperbarui, 1 unit kompetensi baru, 1 unit kompetensi diperbarui.');

    expect($skema->fresh()->judul)->toBe('Nama Baru')
        ->and($lama->fresh()->judul)->toBe('Judul Baru')
        ->and($lama->fresh()->urutan)->toBe(3)
        // Data yang tidak ada di file tidak dihapus.
        ->and($tetap->fresh()->trashed())->toBeFalse()
        ->and($skema->unitKompetensi()->where('kode', 'U.3')->value('urutan'))->toBe(5);
});

test('a unit file alone can be imported into skema that already exist', function () {
    $skema = SkemaSertifikasi::factory()->create(['nomor' => 'SKM-001']);

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [],
            'unit' => [['nomor_skema' => 'SKM-001', 'kode' => 'U.1', 'judul' => 'Satu']],
        ])
        ->assertSessionHasNoErrors();

    expect($skema->unitKompetensi()->count())->toBe(1);
});

test('import is rejected when a unit refers to an unknown skema or a new skema has no name', function () {
    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'SKM-BARU', 'judul' => null]],
            'unit' => [
                ['nomor_skema' => 'SKM-BARU', 'kode' => 'U.1', 'judul' => 'Satu'],
                ['nomor_skema' => 'SKM-ENTAH', 'kode' => 'U.2', 'judul' => 'Dua'],
            ],
        ])
        ->assertSessionHasErrors([
            'skema.0.judul' => 'Nama skema SKM-BARU wajib diisi karena skema ini belum terdaftar.',
            'unit.1.nomor_skema' => 'Skema SKM-ENTAH untuk unit U.2 tidak ada di file maupun di sistem.',
        ]);

    expect(SkemaSertifikasi::count())->toBe(0)->and(UnitKompetensi::count())->toBe(0);
});

test('codes of deleted skema can be imported again as new skema', function () {
    SkemaSertifikasi::factory()->create(['nomor' => 'SKM-001'])->delete();

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'SKM-001', 'judul' => 'Skema Baru']],
            'unit' => [],
        ])
        ->assertSessionHas('success', 'Import berhasil: 1 skema baru.');

    expect(SkemaSertifikasi::count())->toBe(1);
});

test('duplicate rows and empty imports are rejected', function () {
    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'S1', 'judul' => 'A'], ['nomor' => 's1', 'judul' => 'B']],
            'unit' => [],
        ])
        ->assertSessionHasErrors(['skema.0.nomor', 'skema.1.nomor']);

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => 'S1', 'judul' => 'A']],
            'unit' => [
                ['nomor_skema' => 'S1', 'kode' => 'U1', 'judul' => 'X'],
                ['nomor_skema' => 'S1', 'kode' => 'u1', 'judul' => 'Y'],
            ],
        ])
        ->assertSessionHasErrors(['unit.1.kode']);

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', ['skema' => [], 'unit' => []])
        ->assertSessionHasErrors(['import']);

    expect(SkemaSertifikasi::count())->toBe(0);
});

test('asesor can not import skema', function () {
    $this->actingAs(User::factory()->asesor()->create())
        ->post('/master/skema-sertifikasi/import', ['skema' => [['nomor' => 'S1', 'judul' => 'A']], 'unit' => []])
        ->assertForbidden();
});
