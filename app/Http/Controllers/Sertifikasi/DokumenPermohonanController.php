<?php

namespace App\Http\Controllers\Sertifikasi;

use App\Enums\JenisDokumen;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PermohonanSertifikasi;
use App\Support\PenyimpananDokumen;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Buka dokumen APL-01 dari disk privat. Hanya admin LSP, pemilik permohonan, asesor yang menilai
 * peserta tersebut (setelah jadwalnya ditetapkan), dan petugas TUK tempat peserta diuji. Petugas TUK
 * hanya boleh membuka pas foto, untuk mencocokkan wajah peserta saat presensi.
 */
class DokumenPermohonanController extends Controller
{
    public function __invoke(Request $request, PermohonanSertifikasi $permohonan, string $jenis): StreamedResponse
    {
        $user = $request->user();
        $jenis = JenisDokumen::tryFrom($jenis);

        abort_unless(
            $user->role === UserRole::Admin
                || $permohonan->dataDiri?->id_user === $user->id_user
                || ($user->role === UserRole::Asesor && $permohonan->dinilaiOleh($user->asesor))
                || ($user->role === UserRole::PetugasTuk && $jenis === JenisDokumen::PasFoto && $permohonan->dipresensiOleh($user->petugasTuk)),
            403,
        );

        $jenis ?? abort(404);

        $path = $jenis->identitas()
            ? $permohonan->dataDiri->{$jenis->kolomDataDiri()}
            : $permohonan->dokumen()->where('jenis', $jenis->value)->value('path');

        abort_unless($path, 404);

        $ext = pathinfo($path, PATHINFO_EXTENSION);

        return PenyimpananDokumen::tampilkan($path, "{$permohonan->nomor}_{$jenis->value}.{$ext}");
    }
}
