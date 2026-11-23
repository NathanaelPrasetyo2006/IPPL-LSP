<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Support\AkunUji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pindah peran aktif, khusus akun uji.
 */
class PeranAkunUjiController extends Controller
{
    public function __invoke(Request $request, UserRole $role): RedirectResponse
    {
        abort_unless($request->user()->isAkunUji(), 403);

        AkunUji::masukSebagai($request, $request->user(), $role);

        return to_route('dashboard')->with('success', "Sekarang memakai peran {$role->label()}.");
    }
}
