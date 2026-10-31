<?php

use App\Models\AsesmenMandiri;
use App\Models\Elemen;
use App\Models\PermohonanSertifikasi;
use App\Models\UnitKompetensi;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->unit = UnitKompetensi::factory()->create();
});

function urlElemen(UnitKompetensi $unit): string
{
    return "/master/unit-kompetensi/{$unit->ulid}/elemen";
}

test('admin saves elements with numbered questions, stripping pasted numbering', function () {
    $this->actingAs($this->admin)
        ->put(urlElemen($this->unit), [
            'elemen' => [
                ['id_elemen' => null, 'nama' => '1. Melaksanakan peraturan SMK3', 'pertanyaan' => ['1.1 Apakah anda dapat mengidentifikasi K3?', '', '1.2. Apakah anda dapat membuat daftar simak?']],
                ['id_elemen' => null, 'nama' => 'Melaksanakan RUTR', 'pertanyaan' => ['Apakah anda menyiapkan ketentuan RUTR?']],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $elemen = $this->unit->elemen()->with('pertanyaan')->get();

    expect($elemen)->toHaveCount(2)
        ->and($elemen[0]->nama_elemen)->toBe('Melaksanakan peraturan SMK3')
        ->and($elemen[0]->pertanyaan->pluck('nomor')->all())->toBe(['1.1', '1.2'])
        ->and($elemen[0]->pertanyaan->pluck('teks_pertanyaan')->all())->toBe(['Apakah anda dapat mengidentifikasi K3?', 'Apakah anda dapat membuat daftar simak?'])
        ->and($elemen[1]->pertanyaan->first()->nomor)->toBe('2.1');
});

test('reordering keeps existing elements and removed ones are deleted', function () {
    $satu = $this->unit->elemen()->create(['nama_elemen' => 'Satu', 'urutan' => 1]);
    $dua = $this->unit->elemen()->create(['nama_elemen' => 'Dua', 'urutan' => 2]);
    $tiga = $this->unit->elemen()->create(['nama_elemen' => 'Tiga', 'urutan' => 3]);

    $this->actingAs($this->admin)
        ->put(urlElemen($this->unit), [
            'elemen' => [
                ['id_elemen' => $tiga->id_elemen, 'nama' => 'Tiga', 'pertanyaan' => ['P']],
                ['id_elemen' => $satu->id_elemen, 'nama' => 'Satu baru', 'pertanyaan' => ['Q']],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect($this->unit->elemen()->pluck('nama_elemen', 'id_elemen')->all())->toBe([
        $tiga->id_elemen => 'Tiga',
        $satu->id_elemen => 'Satu baru',
    ])
        ->and(Elemen::find($dua->id_elemen))->toBeNull();
});

test('elements answered in a submitted APL-02 cannot be deleted', function () {
    $elemen = $this->unit->elemen()->create(['nama_elemen' => 'Terpakai', 'urutan' => 1]);
    $permohonan = PermohonanSertifikasi::factory()->create(['id_skema' => $this->unit->id_skema]);

    $asesmen = AsesmenMandiri::create([
        'id_permohonan' => $permohonan->id_permohonan,
        'id_skema' => $permohonan->id_skema,
        'id_data_diri' => $permohonan->id_data_diri,
        'diajukan_pada' => now(),
    ]);
    $asesmen->hasil()->create(['id_elemen' => $elemen->id_elemen, 'penilaian' => 'K']);

    $this->actingAs($this->admin)
        ->put(urlElemen($this->unit), ['elemen' => []])
        ->assertSessionHasErrors('elemen');

    expect(Elemen::find($elemen->id_elemen))->not->toBeNull();
});

test('elements of another unit cannot be smuggled in, and asesor cannot edit', function () {
    $lain = UnitKompetensi::factory()->create()->elemen()->create(['nama_elemen' => 'Lain', 'urutan' => 1]);

    $this->actingAs($this->admin)
        ->put(urlElemen($this->unit), ['elemen' => [['id_elemen' => $lain->id_elemen, 'nama' => 'Curian', 'pertanyaan' => ['P']]]])
        ->assertSessionHas('error');

    expect($lain->fresh()->nama_elemen)->toBe('Lain');

    $this->actingAs(User::factory()->asesor()->create())->get(urlElemen($this->unit))->assertForbidden();
});
