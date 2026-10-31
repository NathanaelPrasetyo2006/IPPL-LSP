<?php

namespace App\Http\Controllers\Master;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\StatusAkunAsesi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Akun asesi dikelola admin LSP: lihat daftar, nonaktifkan, dan aktifkan kembali.
 *
 * Akun yang dinonaktifkan admin tidak bisa diaktifkan sendiri oleh asesi lewat OTP. Akun yang
 * dinonaktifkan asesi sendiri tetap bisa diaktifkan asesi, maupun oleh admin dari halaman ini.
 */
class AsesiController extends Controller
{
    /**
     * Pilihan filter status: semua | aktif | nonaktif (oleh asesi sendiri) | dikunci (oleh admin).
     *
     * @var list<string>
     */
    private const STATUS = ['semua', 'aktif', 'nonaktif', 'dikunci'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), self::STATUS, true) ? $request->query('status') : 'semua';

        $asesi = User::query()
            ->where('role', UserRole::Asesi)
            ->with(['dataDiri:id_data_diri,id_user,nama_lengkap,kode_asesi,no_telp'])
            ->withCount('permohonan')
            ->when($status === 'aktif', fn ($query) => $query->whereNull('nonaktif_pada'))
            ->when($status === 'nonaktif', fn ($query) => $query->whereNotNull('nonaktif_pada')->whereNull('dinonaktifkan_oleh'))
            ->when($status === 'dikunci', fn ($query) => $query->whereNotNull('nonaktif_pada')->whereNotNull('dinonaktifkan_oleh'))
            ->when($search !== '', function ($query) use ($search) {
                // lower() dipakai supaya pencarian tetap case-insensitive di PostgreSQL.
                $keyword = '%'.mb_strtolower($search).'%';

                $query->where(function ($query) use ($keyword) {
                    $query->whereRaw('lower(email) like ?', [$keyword])
                        ->orWhereHas('dataDiri', fn ($query) => $query
                            ->whereRaw('lower(nama_lengkap) like ?', [$keyword])
                            ->orWhereRaw('lower(kode_asesi) like ?', [$keyword]));
                });
            })
            ->latest('created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id_user' => $user->id_user,
                'ulid' => $user->ulid,
                'nama' => $user->dataDiri?->nama_lengkap ?? '-',
                'kode_asesi' => $user->dataDiri?->kode_asesi,
                'email' => $user->email,
                'no_telp' => $user->dataDiri?->no_telp,
                'jumlah_permohonan' => $user->permohonan_count,
                'terdaftar' => $user->created_at?->locale('id')->translatedFormat('d M Y'),
                'status' => match (true) {
                    $user->dikunciAdmin() => 'dikunci',
                    $user->isNonaktif() => 'nonaktif',
                    default => 'aktif',
                },
                'nonaktif_sejak' => $user->nonaktif_pada?->locale('id')->translatedFormat('d M Y'),
                'alasan_nonaktif' => $user->alasan_nonaktif,
            ]);

        $akun = User::query()->where('role', UserRole::Asesi);

        return Inertia::render('master/asesi/index', [
            'asesi' => $asesi,
            'filters' => ['search' => $search, 'status' => $status],
            'stats' => [
                'total' => (clone $akun)->count(),
                'aktif' => (clone $akun)->whereNull('nonaktif_pada')->count(),
                'nonaktif' => (clone $akun)->whereNotNull('nonaktif_pada')->whereNull('dinonaktifkan_oleh')->count(),
                'dikunci' => (clone $akun)->whereNotNull('nonaktif_pada')->whereNotNull('dinonaktifkan_oleh')->count(),
            ],
        ]);
    }

    /**
     * Nonaktifkan akun asesi. Sesi yang sedang login otomatis dikeluarkan oleh middleware EnsureAkunAktif.
     */
    public function nonaktifkan(Request $request, User $asesi): RedirectResponse
    {
        $this->pastikanAsesi($asesi);

        $data = $request->validate(
            ['alasan' => ['required', 'string', 'max:500']],
            ['alasan.required' => 'Tuliskan alasan penonaktifan; alasan ini dikirim ke email asesi.'],
        );

        if ($asesi->dikunciAdmin()) {
            return back()->with('error', 'Akun ini sudah dinonaktifkan admin.');
        }

        $asesi->forceFill([
            // Akun yang sudah dinonaktifkan sendiri tetap memakai tanggal nonaktif semula.
            'nonaktif_pada' => $asesi->nonaktif_pada ?? now(),
            'dinonaktifkan_oleh' => $request->user()->id_user,
            'alasan_nonaktif' => trim($data['alasan']),
            'email_baru' => null,
        ])->save();

        return $this->kabari($asesi, new StatusAkunAsesi(false, $asesi->alasan_nonaktif), 'dinonaktifkan');
    }

    /**
     * Aktifkan kembali akun asesi, baik yang dinonaktifkan admin maupun oleh asesi sendiri.
     */
    public function aktifkan(User $asesi): RedirectResponse
    {
        $this->pastikanAsesi($asesi);

        if (! $asesi->isNonaktif()) {
            return back()->with('error', 'Akun ini sudah aktif.');
        }

        // Asesi yang menonaktifkan akunnya sendiri belum memverifikasi ulang email;
        // ia akan diminta memasukkan kode verifikasi saat masuk berikutnya.
        $asesi->forceFill([
            'nonaktif_pada' => null,
            'dinonaktifkan_oleh' => null,
            'alasan_nonaktif' => null,
        ])->save();

        return $this->kabari($asesi, new StatusAkunAsesi(true), 'diaktifkan kembali');
    }

    private function kabari(User $asesi, StatusAkunAsesi $notifikasi, string $tindakan): RedirectResponse
    {
        $nama = $asesi->dataDiri?->nama_lengkap ?? $asesi->email;

        try {
            $asesi->notify($notifikasi);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', "Akun {$nama} {$tindakan}, tetapi email pemberitahuan gagal dikirim. Periksa pengaturan email (MAIL_*) di .env.");
        }

        return back()->with('success', "Akun {$nama} {$tindakan}. Pemberitahuan sudah dikirim ke {$asesi->email}.");
    }

    private function pastikanAsesi(User $user): void
    {
        abort_unless($user->role === UserRole::Asesi, 404);
    }
}
