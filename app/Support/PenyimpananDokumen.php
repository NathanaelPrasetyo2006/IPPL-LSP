<?php

namespace App\Support;

use App\Enums\JenisDokumen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penyimpanan dokumen asesi di disk privat (storage/app/private).
 *
 * Struktur folder (dibuat otomatis oleh Laravel saat file pertama disimpan):
 *   asesi/{kode_asesi}_{nama}/identitas/ktp_20261018-101500_ab12.jpg
 *   asesi/{kode_asesi}_{nama}/apl-01/{nomor_permohonan}/ijazah_20261018-101500_cd34.pdf
 */
class PenyimpananDokumen
{
    public const DISK = 'local';

    /**
     * Simpan file dengan nama yang mudah dibaca: jenis + waktu unggah + akhiran acak
     * (supaya unggahan ulang tidak menimpa file lama sebelum data tersimpan).
     *
     * @throws ValidationException bila file gagal ditulis ke disk (disk penuh, izin folder salah)
     */
    public static function simpan(UploadedFile $file, string $folder, JenisDokumen $jenis): string
    {
        $nama = sprintf('%s_%s_%s.%s', $jenis->value, now()->format('Ymd-His'), Str::lower(Str::random(4)), $file->extension());

        // Disk dikonfigurasi 'throw' => false, jadi kegagalan menulis hanya terlihat dari nilai false.
        $path = $file->storeAs($folder, $nama, self::DISK);

        if (! is_string($path) || $path === '') {
            report(new RuntimeException("Gagal menyimpan dokumen {$jenis->value} ke {$folder}."));

            throw ValidationException::withMessages([
                "dokumen.{$jenis->value}" => "File {$jenis->label()} gagal disimpan di server. Coba unggah ulang; bila terus gagal, hubungi admin LSP.",
            ]);
        }

        return $path;
    }

    /**
     * Salin file yang sudah tersimpan ke folder lain dengan pola nama yang sama seperti simpan().
     *
     * @throws ValidationException bila file sumber sudah tidak ada atau gagal disalin
     */
    public static function salin(string $path, string $folder, JenisDokumen $jenis): string
    {
        $tujuan = sprintf('%s/%s_%s_%s.%s', $folder, $jenis->value, now()->format('Ymd-His'), Str::lower(Str::random(4)), pathinfo($path, PATHINFO_EXTENSION));

        // Tanpa pemeriksaan ini permohonan tercatat punya dokumen yang filenya tidak pernah ada.
        if (! Storage::disk(self::DISK)->exists($path) || ! Storage::disk(self::DISK)->copy($path, $tujuan)) {
            report(new RuntimeException("Gagal menyalin dokumen {$jenis->value} dari {$path}."));

            throw ValidationException::withMessages([
                "dokumen.{$jenis->value}" => "File {$jenis->label()} dari permohonan sebelumnya tidak ditemukan di server. Unggah ulang file ini.",
            ]);
        }

        return $tujuan;
    }

    /**
     * @param  list<string|null>  $paths
     */
    public static function hapus(array $paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    /**
     * Tampilkan file di browser (inline) dengan nama unduhan yang rapi.
     */
    public static function tampilkan(string $path, string $namaUnduhan): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($path), 404, 'File dokumen tidak ditemukan.');

        return Storage::disk(self::DISK)->response($path, $namaUnduhan, [
            'Cache-Control' => 'private, max-age=600',
        ]);
    }
}
