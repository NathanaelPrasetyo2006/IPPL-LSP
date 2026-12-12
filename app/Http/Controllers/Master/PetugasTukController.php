<?php

namespace App\Http\Controllers\Master;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\PetugasTukRequest;
use App\Models\JadwalAsesmen;
use App\Models\PesertaJadwal;
use App\Models\PetugasTuk;
use App\Models\Tuk;
use App\Models\User;
use App\Notifications\DataAkunPetugasTukDiperbarui;
use App\Notifications\PetugasTukVerifikasiAkun;
use App\Support\BentrokPetugasTuk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Akun petugas TUK: dibuat admin, diaktifkan petugas lewat link di email, memegang satu atau beberapa TUK.
 * Petugas memindai E-ID Card peserta untuk presensi pada hari pelaksanaan di TUK yang ia pegang.
 */
class PetugasTukController extends Controller
{
    private const PESAN_EMAIL_GAGAL = 'Periksa pengaturan email (MAIL_*) di .env, lalu gunakan tombol Kirim ulang verifikasi.';

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $idTuk = $request->integer('tuk') ?: null;

        // Bentrok dihitung untuk semua petugas yang memegang lebih dari satu TUK, bukan hanya halaman ini,
        // supaya peringatannya tetap terlihat walau petugasnya ada di halaman lain.
        $petugasBanyakTuk = PetugasTuk::query()->has('tuk', '>=', 2)->with('tuk:tuk.id_tuk,tuk.nama')->orderBy('nama')->get();
        $bentrok = BentrokPetugasTuk::hitung($petugasBanyakTuk);

        $petugas = PetugasTuk::query()
            ->with(['user:id_user,email,must_change_password,email_verified_at,nonaktif_pada', 'tuk' => fn ($q) => $q->orderBy('tuk.nama')])
            ->when($idTuk, fn (Builder $query) => $query->whereHas('tuk', fn (Builder $q) => $q->whereKey($idTuk)))
            ->when($search !== '', function (Builder $query) use ($search) {
                // lower() dipakai supaya pencarian tetap case-insensitive di PostgreSQL.
                $keyword = '%'.mb_strtolower($search).'%';

                $query->where(fn (Builder $query) => $query
                    ->whereRaw('lower(nama) like ?', [$keyword])
                    ->orWhere('no_telp', 'like', $keyword)
                    ->orWhereHas('user', fn (Builder $q) => $q->whereRaw('lower(email) like ?', [$keyword]))
                    ->orWhereHas('tuk', fn (Builder $q) => $q->whereRaw('lower(tuk.nama) like ?', [$keyword])));
            })
            ->orderBy('nama')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (PetugasTuk $p) => [
                'id_petugas_tuk' => $p->id_petugas_tuk,
                'ulid' => $p->ulid,
                'nama' => $p->nama,
                'no_telp' => $p->no_telp,
                'email' => $p->user?->email,
                'tuk' => $p->tuk->pluck('nama')->all(),
                'status' => $this->status($p->user),
                'bentrok' => BentrokPetugasTuk::tampilkan($bentrok->get($p->id_petugas_tuk, [])),
            ]);

        $akun = User::query()->where('role', UserRole::PetugasTuk);

        return Inertia::render('master/petugas-tuk/index', [
            'petugas' => $petugas,
            'filters' => ['search' => $search, 'tuk' => $idTuk],
            'pilihan_tuk' => $this->pilihanTuk(),
            'stats' => [
                'total' => PetugasTuk::count(),
                'siap' => PetugasTuk::query()->siapBertugas()->count(),
                'menunggu_verifikasi' => (clone $akun)->whereNull('email_verified_at')->count(),
                'nonaktif' => (clone $akun)->whereNotNull('nonaktif_pada')->count(),
            ],
            'tuk_kekurangan' => $this->tukTanpaPetugas(),
            'petugas_bentrok' => $petugasBanyakTuk
                ->filter(fn (PetugasTuk $p) => $bentrok->has($p->id_petugas_tuk))
                ->map(fn (PetugasTuk $p) => [
                    'ulid' => $p->ulid,
                    'nama' => $p->nama,
                    'bentrok' => BentrokPetugasTuk::tampilkan($bentrok->get($p->id_petugas_tuk)),
                ])
                ->values(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('master/petugas-tuk/create', [
            'pilihan_tuk' => $this->pilihanTuk(),
            // Dari peringatan "TUK tanpa petugas", TUK-nya langsung terpilih.
            'tuk_terpilih' => $request->integer('tuk') ?: null,
        ]);
    }

    /**
     * Simpan akun petugas baru lalu kirim email berisi password sementara & link verifikasi.
     */
    public function store(PetugasTukRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $petugas = DB::transaction(function () use ($data) {
            $user = User::create([
                'email' => $data['email'],
                // Diganti password sementara saat email dikirim; akun belum bisa login sampai diverifikasi.
                'password' => Str::password(32),
                'role' => UserRole::PetugasTuk,
                'must_change_password' => true,
            ]);

            $petugas = PetugasTuk::create([
                'id_user' => $user->id_user,
                'nama' => $data['nama'],
                'no_telp' => $data['no_telp'] ?? null,
            ]);
            $petugas->tuk()->sync($data['tuk']);

            return $petugas;
        });

        if (! $this->kirimAktivasi($petugas)) {
            return to_route('master.petugas-tuk.index')
                ->with('error', "Akun petugas TUK {$petugas->nama} berhasil dibuat, tetapi email aktivasi gagal dikirim. ".self::PESAN_EMAIL_GAGAL)
                ->with('warning', $this->peringatanBentrok($petugas));
        }

        return to_route('master.petugas-tuk.index')
            ->with('success', "Akun petugas TUK {$petugas->nama} berhasil dibuat. Password sementara & link verifikasi sudah dikirim ke {$data['email']}.")
            ->with('warning', $this->peringatanBentrok($petugas));
    }

    public function edit(PetugasTuk $petugasTuk): Response
    {
        $petugasTuk->load(['user:id_user,email,email_verified_at', 'tuk']);

        return Inertia::render('master/petugas-tuk/edit', [
            'petugas' => [
                'ulid' => $petugasTuk->ulid,
                'nama' => $petugasTuk->nama,
                'tuk' => $petugasTuk->idTuk(),
                'no_telp' => $petugasTuk->no_telp,
                'email' => $petugasTuk->user?->email,
                'terverifikasi' => (bool) $petugasTuk->user?->isVerified(),
            ],
            'pilihan_tuk' => $this->pilihanTuk(),
        ]);
    }

    /**
     * Perbarui data petugas, termasuk TUK yang ia pegang (mis. menambah TUK untuk menutup kekurangan petugas).
     */
    public function update(PetugasTukRequest $request, PetugasTuk $petugasTuk): RedirectResponse
    {
        $data = $request->validated();
        $user = $petugasTuk->user;
        $petugasTuk->loadMissing('tuk');

        // Bila email akun yang belum aktif dikoreksi, password sementara & link verifikasi dikirim ulang ke email baru.
        $kirimUlang = $user && ! $user->isVerified() && $user->email !== $data['email'];

        $namaTuk = fn (array $id) => Tuk::query()->whereKey($id)->orderBy('nama')->pluck('nama')->join(', ') ?: null;

        $sebelum = ['Nama' => $petugasTuk->nama, 'TUK' => $namaTuk($petugasTuk->idTuk()), 'No. telepon' => $petugasTuk->no_telp, 'Email login' => $user?->email];
        $sesudah = ['Nama' => $data['nama'], 'TUK' => $namaTuk($data['tuk']), 'No. telepon' => $data['no_telp'] ?? null, 'Email login' => $data['email']];
        $perubahan = [];

        foreach ($sebelum as $label => $lama) {
            if ($lama !== $sesudah[$label]) {
                $perubahan[$label] = [$lama, $sesudah[$label]];
            }
        }

        DB::transaction(function () use ($data, $petugasTuk, $user) {
            $petugasTuk->update([
                'nama' => $data['nama'],
                'no_telp' => $data['no_telp'] ?? null,
            ]);
            $petugasTuk->tuk()->sync($data['tuk']);

            $user?->update(['email' => $data['email']]);
        });

        $peringatan = $this->peringatanBentrok($petugasTuk);

        if ($kirimUlang && ! $this->kirimAktivasi($petugasTuk->refresh())) {
            return to_route('master.petugas-tuk.index')
                ->with('error', 'Data akun petugas TUK diperbarui, tetapi email aktivasi ke alamat baru gagal dikirim. '.self::PESAN_EMAIL_GAGAL)
                ->with('warning', $peringatan);
        }

        // Petugas yang sudah aktif perlu tahu data akunnya diubah admin, terutama bila TUK-nya berubah.
        if ($user?->isVerified() && $perubahan !== []) {
            $notifikasi = new DataAkunPetugasTukDiperbarui($perubahan);
            $user->notify($notifikasi);

            // Email lama ikut dikabari supaya pemilik akun tahu bila email login diganti tanpa sepengetahuannya.
            if (isset($perubahan['Email login'])) {
                Notification::route('mail', $perubahan['Email login'][0])->notify($notifikasi);
            }
        }

        return to_route('master.petugas-tuk.index')
            ->with('success', $kirimUlang
                ? "Data akun petugas TUK diperbarui dan link verifikasi dikirim ulang ke {$data['email']}."
                : 'Data akun petugas TUK berhasil diperbarui.')
            ->with('warning', $peringatan);
    }

    public function resendVerification(PetugasTuk $petugasTuk): RedirectResponse
    {
        $user = $petugasTuk->user;

        if (! $user || $user->isVerified()) {
            return back()->with('error', 'Akun petugas TUK ini sudah terverifikasi.');
        }

        if (! $this->kirimAktivasi($petugasTuk)) {
            return back()->with('error', 'Email aktivasi gagal dikirim. Periksa pengaturan email (MAIL_*) di .env, lalu coba lagi.');
        }

        return back()->with('success', "Password sementara & link verifikasi dikirim ulang ke {$user->email}.");
    }

    /**
     * Cabut akses petugas (mis. tidak lagi bertugas) tanpa menghapus jejaknya sebagai pencatat presensi.
     * Sesi yang sedang login otomatis dikeluarkan oleh middleware EnsureAkunAktif.
     */
    public function nonaktifkan(Request $request, PetugasTuk $petugasTuk): RedirectResponse
    {
        $user = $petugasTuk->user;

        if ($user->isNonaktif()) {
            return back()->with('error', 'Akun petugas TUK ini sudah nonaktif.');
        }

        $user->forceFill(['nonaktif_pada' => now(), 'dinonaktifkan_oleh' => $request->user()->id_user])->save();

        return back()->with('success', "Akun petugas TUK {$petugasTuk->nama} dinonaktifkan dan tidak bisa lagi masuk.");
    }

    public function aktifkan(PetugasTuk $petugasTuk): RedirectResponse
    {
        $user = $petugasTuk->user;

        if (! $user->isNonaktif()) {
            return back()->with('error', 'Akun petugas TUK ini sudah aktif.');
        }

        $user->forceFill(['nonaktif_pada' => null, 'dinonaktifkan_oleh' => null, 'alasan_nonaktif' => null])->save();

        return back()->with('success', "Akun petugas TUK {$petugasTuk->nama} diaktifkan kembali.");
    }

    /**
     * Hapus akun petugas beserta akun loginnya, selama belum pernah mencatat presensi.
     */
    public function destroy(PetugasTuk $petugasTuk): RedirectResponse
    {
        // Pencatat presensi adalah bagian dari bukti pelaksanaan; akun seperti ini cukup dinonaktifkan.
        if (PesertaJadwal::query()->where('id_pencatat_presensi', $petugasTuk->id_user)->exists()) {
            return back()->with('error', "{$petugasTuk->nama} sudah pernah mencatat presensi dan tidak dapat dihapus. Nonaktifkan akunnya bila tidak lagi bertugas.");
        }

        // Baris petugas ikut terhapus lewat cascade dari users.
        DB::transaction(fn () => $petugasTuk->user?->delete() ?? $petugasTuk->delete());

        return to_route('master.petugas-tuk.index')
            ->with('success', 'Akun petugas TUK berhasil dihapus.');
    }

    /**
     * TUK aktif untuk pilihan formulir. TUK yang sudah dihapus tidak pernah tertaut ke petugas,
     * karena penghapusan TUK melepaskannya dari petugas lebih dulu.
     *
     * @return list<array{id_tuk: int, nama: string}>
     */
    private function pilihanTuk(): array
    {
        return Tuk::query()
            ->orderBy('nama')
            ->get(['id_tuk', 'nama'])
            ->map(fn (Tuk $t) => ['id_tuk' => $t->id_tuk, 'nama' => $t->nama])
            ->all();
    }

    /**
     * TUK yang punya jadwal hari ini atau mendatang tetapi belum punya petugas yang siap bertugas.
     * Tanpa petugas, presensi di TUK itu tidak bisa dicatat pada hari pelaksanaan.
     *
     * @return list<array{id_tuk: int, nama: string, jadwal_terdekat: string, jumlah_jadwal: int}>
     */
    private function tukTanpaPetugas(): array
    {
        $jadwal = JadwalAsesmen::query()
            ->whereDate('tanggal', '>=', JadwalAsesmen::hariIni())
            ->whereDoesntHave('tuk.petugas', fn (Builder $q) => $q->siapBertugas())
            ->with('tuk:id_tuk,nama')
            ->orderBy('tanggal')
            ->get(['id_jadwal', 'id_tuk', 'tanggal']);

        return $jadwal->groupBy('id_tuk')
            ->map(fn ($daftar) => [
                'id_tuk' => $daftar->first()->id_tuk,
                'nama' => $daftar->first()->tuk->nama,
                'jadwal_terdekat' => $daftar->first()->tanggalLengkap(),
                'jumlah_jadwal' => $daftar->count(),
            ])
            ->values()
            ->all();
    }

    /**
     * Peringatan bila TUK yang dipegang petugas punya jadwal bersamaan di TUK berbeda. Tidak menolak
     * penyimpanan, karena TUK tersebut bisa saja punya petugas lain.
     */
    private function peringatanBentrok(PetugasTuk $petugas): ?string
    {
        $bentrok = BentrokPetugasTuk::hitung(collect([$petugas->load('tuk:tuk.id_tuk,tuk.nama')]))->get($petugas->id_petugas_tuk, []);

        if ($bentrok === []) {
            return null;
        }

        return "{$petugas->nama} memegang jadwal yang bersamaan di TUK berbeda: ".BentrokPetugasTuk::kalimat($bentrok).'. Pastikan setiap TUK tersebut punya petugas lain, atau ubah jadwalnya.';
    }

    /**
     * Buat password sementara baru lalu kirim bersama link verifikasi dalam satu email.
     *
     * @return bool false bila email gagal dikirim (kesalahan sudah dicatat ke log)
     */
    private function kirimAktivasi(PetugasTuk $petugas): bool
    {
        $user = $petugas->user;
        $password = Str::password(12, symbols: false);
        $tuk = $petugas->tuk()->orderBy('tuk.nama')->pluck('tuk.nama')->all();

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
        ])->save();

        try {
            $user->notify(new PetugasTukVerifikasiAkun($petugas->nama, $tuk, $password));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /**
     * Tahap akun: menunggu verifikasi → masih password sementara → aktif, atau dinonaktifkan admin.
     */
    private function status(?User $user): string
    {
        return match (true) {
            (bool) $user?->isNonaktif() => 'nonaktif',
            ! $user?->isVerified() => 'menunggu_verifikasi',
            $user->must_change_password => 'password_sementara',
            default => 'aktif',
        };
    }
}
