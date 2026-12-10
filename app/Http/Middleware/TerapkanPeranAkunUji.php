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
     * Peran yang lolos semua middleware role: pada route. Route bisa bertumpuk, mis. grup
     * role:admin,asesor ditambah role:admin di route-nya, sehingga yang berlaku hanya irisannya.
     *
     * @return list<string>
     */
    private function peranRoute(Request $request): array
    {
        $diizinkan = null;

        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                $peran = explode(',', substr($middleware, 5));
                $diizinkan = $diizinkan === null ? $peran : array_values(array_intersect($diizinkan, $peran));
            }
        }

        return $diizinkan ?? [];
    }
}
