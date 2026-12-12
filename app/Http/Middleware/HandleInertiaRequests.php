<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user()
                    ? [...$request->user()->toArray(), 'name' => $request->user()->namaTampilan()]
                    : null,
                'akun_uji' => (bool) $request->user()?->isAkunUji(),
            ],
            // Closure supaya query hanya jalan bila ada pengguna login dan props ini diminta.
            'notifikasi' => fn () => $request->user() ? [
                'belum_dibaca' => $request->user()->unreadNotifications()->count(),
                'terbaru' => $request->user()->notifications()->latest()->limit(8)->get()->map(fn ($notifikasi) => [
                    'id' => $notifikasi->id,
                    'judul' => $notifikasi->data['judul'] ?? 'Notifikasi',
                    'pesan' => $notifikasi->data['pesan'] ?? '',
                    'tipe' => $notifikasi->data['tipe'] ?? 'info',
                    'dibaca' => $notifikasi->read_at !== null,
                    'waktu' => $notifikasi->created_at?->locale('id')->diffForHumans(),
                ]),
            ] : null,
            'flash' => $this->flash($request),
        ]);
    }

    /**
     * Pesan flash yang ditampilkan sebagai toast. Id unik per respons supaya toast yang sama
     * tidak muncul dua kali saat props lama ikut terbawa (partial reload, render ulang).
     *
     * @return array{id: string|null, success: mixed, error: mixed, warning: mixed, status: mixed}
     */
    private function flash(Request $request): array
    {
        $pesan = [
            'success' => $request->session()->get('success'),
            'error' => $request->session()->get('error'),
            // Berhasil, tetapi ada hal yang perlu diperhatikan (mis. jadwal petugas bentrok).
            'warning' => $request->session()->get('warning'),
            'status' => $request->session()->get('status'),
        ];

        return ['id' => array_filter($pesan) ? (string) Str::uuid() : null, ...$pesan];
    }
}
