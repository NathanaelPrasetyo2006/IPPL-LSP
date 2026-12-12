<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aktivasi akun yang dibuat admin LSP (asesor dan petugas TUK) dari link verifikasi di email.
 * Peran yang dituju ditentukan route (asesor.verifikasi atau petugas-tuk.verifikasi).
 */
class AsesorVerificationController extends Controller
{
    /**
     * Password sementara sudah dikirim di email yang sama, jadi pemilik akun bisa langsung login setelahnya.
     */
    public function __invoke(Request $request, User $user, string $hash): Response
    {
        $peran = UserRole::tryFrom((string) $request->route('peran')) ?? UserRole::Asesor;

        // Tanda tangan dicek manual agar link kedaluwarsa tetap mendapat halaman yang jelas.
        $valid = $request->hasValidSignature()
            && $user->role === $peran
            && hash_equals(sha1($user->email), $hash);

        if (! $valid) {
            return $this->render('invalid', $user, $peran);
        }

        if ($user->isVerified()) {
            return $this->render('already', $user, $peran);
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->render('activated', $user, $peran);
    }

    private function render(string $status, User $user, UserRole $peran): Response
    {
        return Inertia::render('auth/asesor-verification', [
            'status' => $status,
            'email' => $status === 'invalid' ? null : $user->email,
            'role' => $peran->value,
        ]);
    }
}
