<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\AkunUji;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TerapkanPeranAkunUji
{
    /**
     * Terapkan peran aktif akun uji. Bila halaman yang dibuka milik peran lain (mis. dari link
     * di email notifikasi), peran ikut berpindah supaya tidak berujung 403.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isAkunUji()) {
            $peran = UserRole::tryFrom((string) $request->session()->get(AkunUji::SESSION)) ?? $user->role;
            $diizinkan = $this->peranRoute($request);

            if ($diizinkan !== [] && ! in_array($peran->value, $diizinkan, true)) {
                $peran = UserRole::from($diizinkan[0]);
            }

            AkunUji::masukSebagai($request, $user, $peran);
        }

        return $next($request);
    }

    /**
     * @return list<string>
     */
    private function peranRoute(Request $request): array
    {
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                return explode(',', substr($middleware, 5));
            }
        }

        return [];
    }
}
