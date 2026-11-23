<?php

use App\Http\Requests\Master\ElemenKompetensiRequest;
use App\Models\Elemen;
use App\Models\Pertanyaan;
use App\Models\SkemaSertifikasi;
use App\Models\UnitKompetensi;
use App\Models\User;

const URL_IMPORT_ELEMEN = '/master/unit-kompetensi/elemen/import';

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->skema = SkemaSertifikasi::factory()->create(['nomor' => 'SKM-001']);
    $this->unit = UnitKompetensi::factory()->create(['id_skema' => $this->skema->id_skema, 'kode' => 'U.1']);
});

function barisElemen(string $elemen, string $pertanyaan, string $unit = 'U.1', string $skema = 'SKM-001'): array
{
    return ['kode_skema' => $skema, 'kode_unit' => $unit, 'nama_elemen' => $elemen, 'pertanyaan' => $pertanyaan];
}

test('admin imports elements and numbered questions in file order', function () {
    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => [
            barisElemen('1. Menyiapkan alat', '1.1 Apakah anda dapat memilih alat?'),
            barisElemen('Menyiapkan alat', 'Apakah anda dapat memeriksa alat?'),
            ['kode_skema' => ' skm-001 ', 'kode_unit' => 'u.1', 'nama_elemen' => 'Menggunakan alat', 'pertanyaan' => 'Apakah anda dapat memakai tag <div>?'],
        ]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Import berhasil: 2 elemen baru, 3 pertanyaan baru.');

    $elemen = $this->unit->elemen()->with('pertanyaan')->get();

    expect($elemen->pluck('nama_elemen')->all())->toBe(['Menyiapkan alat', 'Menggunakan alat'])
        ->and($elemen[0]->pertanyaan->pluck('nomor')->all())->toBe(['1.1', '1.2'])
        ->and($elemen[1]->pertanyaan->first()->nomor)->toBe('2.1')
        ->and($elemen[1]->pertanyaan->first()->teks_pertanyaan)->toBe('Apakah anda dapat memakai tag <div>?');
});

test('import appends to existing elements without removing or duplicating data', function () {
    $lama = $this->unit->elemen()->create(['nama_elemen' => 'Menyiapkan Alat', 'urutan' => 2]);
    $tetap = $lama->pertanyaan()->create(['nomor' => '2.1', 'teks_pertanyaan' => 'Pertanyaan lama', 'urutan' => 1]);

    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => [
            barisElemen('menyiapkan alat', 'PERTANYAAN LAMA'),
            barisElemen('menyiapkan alat', 'Pertanyaan tambahan'),
            barisElemen('Elemen baru', 'Pertanyaan elemen baru'),
        ]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Import berhasil: 1 elemen baru, 2 pertanyaan baru, 1 pertanyaan dilewati karena sudah ada.');

    expect(Pertanyaan::find($tetap->id_pertanyaan))->not->toBeNull()
        ->and($lama->pertanyaan()->pluck('nomor')->all())->toBe(['2.1', '2.2'])
        ->and($this->unit->elemen()->where('nama_elemen', 'Elemen baru')->value('urutan'))->toBe(3);
});

test('importing the same file twice changes nothing', function () {
    $baris = [barisElemen('Elemen', 'Pertanyaan')];

    $this->actingAs($this->admin)->post(URL_IMPORT_ELEMEN, ['baris' => $baris]);

    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => $baris])
        ->assertSessionHas('success', 'Import selesai tanpa perubahan: semua pertanyaan di file sudah ada di sistem.');

    expect(Elemen::count())->toBe(1)->and(Pertanyaan::count())->toBe(1);
});

test('nothing is saved when any row refers to an unknown skema or unit', function () {
    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => [
            barisElemen('Elemen', 'Pertanyaan'),
            barisElemen('Elemen', 'Pertanyaan', 'U.404'),
            barisElemen('Elemen', 'Pertanyaan', 'U.1', 'SKM-404'),
        ]])
        ->assertSessionHasErrors([
            'baris.1.kode_unit' => 'Unit U.404 tidak ada di skema SKM-001.',
            'baris.2.kode_skema' => 'Skema SKM-404 belum terdaftar. Import skema dan unitnya terlebih dahulu.',
        ]);

    expect(Elemen::count())->toBe(0);
});

test('limits count existing data', function () {
    $elemen = $this->unit->elemen()->create(['nama_elemen' => 'Penuh', 'urutan' => 1]);

    foreach (range(1, ElemenKompetensiRequest::MAKS_PERTANYAAN) as $nomor) {
        $elemen->pertanyaan()->create(['nomor' => "1.{$nomor}", 'teks_pertanyaan' => "P{$nomor}", 'urutan' => $nomor]);
    }

    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => [barisElemen('Penuh', 'Pertanyaan berlebih')]])
        ->assertSessionHasErrors(['baris.0.pertanyaan']);

    expect($elemen->pertanyaan()->count())->toBe(ElemenKompetensiRequest::MAKS_PERTANYAAN);
});

test('unchanged template placeholders are rejected', function () {
    $this->actingAs($this->admin)
        ->post(URL_IMPORT_ELEMEN, ['baris' => [
            ['kode_skema' => '<kode skema 1>', 'kode_unit' => '<kode unit 1>', 'nama_elemen' => '<nama elemen 1>', 'pertanyaan' => '<pertanyaan 1>'],
        ]])
        ->assertSessionHasErrors(['baris.0.kode_skema', 'baris.0.kode_unit', 'baris.0.nama_elemen', 'baris.0.pertanyaan']);

    $this->actingAs($this->admin)
        ->post('/master/skema-sertifikasi/import', [
            'skema' => [['nomor' => '<kode skema 1>', 'judul' => '<nama skema 1>']],
            'unit' => [['nomor_skema' => '<kode skema 1>', 'kode' => '<kode unit 1>', 'judul' => '<judul unit 1>']],
        ])
        ->assertSessionHasErrors(['skema.0.nomor', 'skema.0.judul', 'unit.0.kode', 'unit.0.judul']);

    expect(Elemen::count())->toBe(0)->and(SkemaSertifikasi::count())->toBe(1);
});

test('asesor can not import elements', function () {
    $this->actingAs(User::factory()->asesor()->create())
        ->post(URL_IMPORT_ELEMEN, ['baris' => [barisElemen('Elemen', 'Pertanyaan')]])
        ->assertForbidden();
});
