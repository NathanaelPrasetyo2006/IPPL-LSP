<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Satu akun khusus testing yang bisa memakai semua peran. Di database perannya admin (supaya
 * menerima notifikasi admin); peran yang sedang dipakai hanya disimpan di session.
 */
final class AkunUji
{
    public const SESSION = 'peran_akun_uji';

    /**
     * Email akun uji, atau null bila fitur ini mati. Tidak pernah berlaku di production.
     */
    public static function email(): ?string
    {
        $email = config('akun_uji.email');

        return filled($email) && ! app()->isProduction() ? mb_strtolower(trim($email)) : null;
    }

    public static function masukSebagai(Request $request, User $user, UserRole $role): void
    {
        if (! $user->isAkunUji()) {
            return;
        }

        $request->session()->put(self::SESSION, $role->value);
        $user->pakaiPeran($role);
    }
}
