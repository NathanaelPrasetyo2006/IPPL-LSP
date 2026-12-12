import InputError from '@/components/input-error';
import BentrokPetugasAlert from '@/components/pelaksanaan/bentrok-petugas-alert';
import PemindaiQr from '@/components/pelaksanaan/pemindai-qr';
import { KehadiranBadge } from '@/components/pendaftaran/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { eksporPresensi } from '@/lib/ekspor-presensi';
import { pesanStatusHttp } from '@/lib/toast';
import { cn } from '@/lib/utils';
import {
    type BentrokPetugasJadwal,
    type BreadcrumbItem,
    type HasilPeriksaQr,
    type JadwalBentrok,
    type JadwalRingkas,
    type Kehadiran,
    type KelompokPelaksanaan,
    type MetodePresensi,
    type PesertaPelaksanaan,
    type RekapPresensi,
} from '@/types';
import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarX2,
    CircleAlert,
    CircleCheck,
    CircleX,
    DoorOpen,
    FileSpreadsheet,
    FileText,
    LoaderCircle,
    MapPin,
    MapPinOff,
    MoreHorizontal,
    Pencil,
    RotateCcw,
    Search,
    ShieldAlert,
    UserCheck,
    UserRound,
    UserX,
    UsersRound,
} from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';
import { toast } from 'sonner';

interface ShowProps {
    jadwal: JadwalRingkas;
    akses: {
        peran: 'admin' | 'asesor' | 'petugas_tuk';
        admin: boolean;
        kelompok_saya: string | null;
        /** Hanya petugas TUK, pada hari pelaksanaan. */
        bisa_pindai: boolean;
        /** Petugas TUK pada hari pelaksanaan, atau admin untuk koreksi setelah harinya lewat. */
        bisa_catat_manual: boolean;
        alasan_ditutup: string | null;
        /** Hari pelaksanaan: daftar diperbarui berkala untuk semua peran. */
        pantau_langsung: boolean;
        bisa_atur_ruang: boolean;
        bisa_ekspor: boolean;
        /** Hanya admin: TUK jadwal ini belum punya petugas yang siap memindai. */
        tanpa_petugas: boolean;
        /** Hanya admin: petugas TUK ini yang juga memegang jadwal bersamaan di TUK lain. */
        bentrok_petugas: BentrokPetugasJadwal | null;
        /** Hanya petugas: jadwalnya sendiri di TUK lain yang bersamaan dengan jadwal ini. */
        bentrok_saya: JadwalBentrok[] | null;
    };
    kelompok: KelompokPelaksanaan[];
    peserta: PesertaPelaksanaan[];
    rekap: RekapPresensi;
    diperbarui: string;
}

/** Daftar presensi disegarkan berkala supaya beberapa petugas TUK, admin, dan asesor melihat data yang sama. */
const INTERVAL_SEGAR_MS = 5000;

const SEMUA = 'semua';

/** Nomor kartu yang diketik dicatat sebagai presensi manual; isi QR (alamat/kode verifikasi) sebagai pindaian. */
const metodeDariKode = (kode: string): MetodePresensi => (/^EID-/i.test(kode.trim()) ? 'manual' : 'scan_qr');

function bacaCookie(nama: string): string {
    const baris = document.cookie.split('; ').find((c) => c.startsWith(`${nama}=`));

    return baris ? decodeURIComponent(baris.slice(nama.length + 1)) : '';
}

const nomorUrut = (nomor: number | null) => (nomor ? String(nomor).padStart(2, '0') : '-');

function FotoPeserta({ url, nama, className }: { url: string | null; nama: string; className?: string }) {
    const [gagal, setGagal] = useState(false);

    if (!url || gagal) {
        return (
            <div className={cn('bg-muted text-muted-foreground flex items-center justify-center rounded-lg', className)}>
                <UserRound className="size-1/2" />
            </div>
        );
    }

    return <img src={url} alt={`Pas foto ${nama}`} className={cn('rounded-lg object-cover', className)} onError={() => setGagal(true)} />;
}

function KartuRekap({ label, nilai, tone }: { label: string; nilai: number; tone: string }) {
    return (
        <div className="bg-card rounded-xl border p-4 shadow-xs">
            <p className={cn('text-3xl font-bold tracking-tight tabular-nums', tone)}>{nilai}</p>
            <p className="text-muted-foreground mt-1 text-sm">{label}</p>
        </div>
    );
}

type AksiManual = { peserta: PesertaPelaksanaan; status: 'hadir' | 'tidak_hadir' };

export default function ShowPelaksanaan({ jadwal, akses, kelompok, peserta, rekap, diperbarui }: ShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pelaksanaan Asesmen', href: '/pelaksanaan' },
        { title: jadwal.tanggal_singkat, href: '#' },
    ];

    // Hanya pada hari pelaksanaan data berubah dari perangkat lain (pemindai petugas TUK).
    // `akses` ikut disegarkan supaya pemindai tertutup sendiri begitu hari pelaksanaan berganti.
    usePoll(INTERVAL_SEGAR_MS, { only: ['peserta', 'kelompok', 'rekap', 'diperbarui', 'akses'] }, { autoStart: akses.pantau_langsung });

    const [mengekspor, setMengekspor] = useState(false);

    const ekspor = async () => {
        setMengekspor(true);

        try {
            await eksporPresensi({ jadwal, kelompok, peserta, rekap, diperbarui });
        } catch {
            toast.error('Laporan presensi gagal dibuat. Muat ulang halaman lalu coba lagi.');
        } finally {
            setMengekspor(false);
        }
    };

    // ---- Pindai QR ----
    const [hasil, setHasil] = useState<(HasilPeriksaQr & { kode: string }) | null>(null);
    const [memeriksa, setMemeriksa] = useState(false);
    const [mencatat, setMencatat] = useState(false);

    const periksa = async (kode: string) => {
        if (memeriksa || hasil) {
            return;
        }

        setMemeriksa(true);

        try {
            const respons = await fetch(route('pelaksanaan.periksa', jadwal.ulid), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': bacaCookie('XSRF-TOKEN'),
                },
                body: JSON.stringify({ kode }),
            });

            if (respons.status === 422) {
                const isi = (await respons.json()) as { errors?: Record<string, string[]>; message?: string };
                toast.error(Object.values(isi.errors ?? {})[0]?.[0] ?? isi.message ?? 'Hasil pindaian tidak valid.');
            } else if (!respons.ok) {
                toast.error(pesanStatusHttp(respons.status));
            } else {
                setHasil({ ...((await respons.json()) as HasilPeriksaQr), kode });
            }
        } catch {
            toast.error('Tidak dapat terhubung ke server. Periksa koneksi internet Anda lalu coba lagi.');
        } finally {
            setMemeriksa(false);
        }
    };

    const catatHadirDariPindaian = () => {
        if (!hasil?.peserta || hasil.hasil !== 'valid' || !('ulid' in hasil.peserta) || !hasil.peserta.ulid) {
            return;
        }

        router.post(
            route('pelaksanaan.presensi.store', [jadwal.ulid, hasil.peserta.ulid]),
            { status: 'hadir', metode: metodeDariKode(hasil.kode), kode: hasil.kode },
            {
                preserveScroll: true,
                onStart: () => setMencatat(true),
                onFinish: () => setMencatat(false),
                onSuccess: () => setHasil(null),
            },
        );
    };

    const tolakIdentitas = () => {
        toast.warning('Identitas tidak sesuai: kehadiran tidak dicatat. Minta peserta menunjukkan kartu identitas asli dan hubungi admin LSP.');
        setHasil(null);
    };

    // ---- Catat manual dari daftar ----
    const [aksiManual, setAksiManual] = useState<AksiManual | null>(null);
    const manual = useForm({ keterangan: '' });

    const bukaAksiManual = (aksi: AksiManual) => {
        manual.reset();
        manual.clearErrors();
        setAksiManual(aksi);
    };

    const kirimManual: FormEventHandler = (e) => {
        e.preventDefault();

        if (!aksiManual) {
            return;
        }

        manual.transform((data) => ({ ...data, status: aksiManual.status, metode: 'manual' }));
        manual.post(route('pelaksanaan.presensi.store', [jadwal.ulid, aksiManual.peserta.ulid]), {
            preserveScroll: true,
            onSuccess: () => setAksiManual(null),
        });
    };

    const batalkanPresensi = (p: PesertaPelaksanaan) => {
        router.delete(route('pelaksanaan.presensi.destroy', [jadwal.ulid, p.ulid]), { preserveScroll: true });
    };

    // ---- Ruang kelompok (admin) ----
    const [kelompokDiubah, setKelompokDiubah] = useState<KelompokPelaksanaan | null>(null);
    const ruang = useForm({ ruang_kelompok: '' });

    const bukaUbahRuang = (k: KelompokPelaksanaan) => {
        ruang.setData('ruang_kelompok', k.ruang_kelompok ?? '');
        ruang.clearErrors();
        setKelompokDiubah(k);
    };

    const simpanRuang: FormEventHandler = (e) => {
        e.preventDefault();

        if (kelompokDiubah) {
            ruang.put(route('pelaksanaan.kelompok.update', [jadwal.ulid, kelompokDiubah.ulid]), {
                preserveScroll: true,
                onSuccess: () => setKelompokDiubah(null),
            });
        }
    };

    // ---- Filter daftar ----
    const [cari, setCari] = useState('');
    const [filterKehadiran, setFilterKehadiran] = useState<Kehadiran | typeof SEMUA>(SEMUA);

    const pesertaTampil = useMemo(() => {
        const kata = cari.trim().toLowerCase();

        return peserta.filter(
            (p) =>
                (filterKehadiran === SEMUA || p.kehadiran === filterKehadiran) &&
                (!kata || `${p.nama} ${p.kode_asesi} ${p.nomor_kartu ?? ''} ${p.nomor_permohonan}`.toLowerCase().includes(kata)),
        );
    }, [peserta, cari, filterKehadiran]);

    const persenHadir = rekap.total > 0 ? Math.round((rekap.hadir / rekap.total) * 100) : 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Presensi ${jadwal.skema.judul}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p className="text-muted-foreground text-sm font-medium">
                            Pelaksanaan asesmen{akses.kelompok_saya ? ` · ${akses.kelompok_saya}` : ''}
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">{jadwal.skema.judul}</h1>
                        <div className="text-muted-foreground mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                            <span>
                                {jadwal.tanggal} · {jadwal.waktu}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <MapPin className="size-3.5" />
                                {jadwal.tuk.nama}
                                {jadwal.ruang && `, ${jadwal.ruang}`}
                            </span>
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                        {akses.pantau_langsung && (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 ring-1 ring-emerald-600/20 ring-inset dark:bg-emerald-950/50 dark:text-emerald-400">
                                <span className="relative flex size-2">
                                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-75" />
                                    <span className="relative inline-flex size-2 rounded-full bg-emerald-500" />
                                </span>
                                Langsung · diperbarui {diperbarui}
                            </span>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={route('pelaksanaan.index')}>
                                <ArrowLeft />
                                Kembali
                            </Link>
                        </Button>
                        {akses.admin && (
                            <Button variant="outline" asChild>
                                <Link href={route('penjadwalan.jadwal.show', jadwal.ulid)}>Detail jadwal</Link>
                            </Button>
                        )}
                        {akses.bisa_ekspor && (
                            <Button onClick={ekspor} disabled={mengekspor || peserta.length === 0}>
                                {mengekspor ? <LoaderCircle className="animate-spin" /> : <FileSpreadsheet />}
                                Ekspor laporan
                            </Button>
                        )}
                    </div>
                </div>

                {akses.tanpa_petugas && (
                    <div className="flex flex-col gap-3 rounded-xl border border-red-500/40 bg-red-50 p-4 text-sm text-red-900 sm:flex-row sm:items-center sm:justify-between dark:bg-red-950/40 dark:text-red-200">
                        <p className="flex items-start gap-3">
                            <MapPinOff className="mt-0.5 size-4 shrink-0" />
                            <span>
                                {jadwal.tuk.nama} belum punya petugas TUK yang aktif. Tanpa petugas, E-ID Card peserta tidak bisa dipindai pada hari
                                pelaksanaan. Buat akun petugas, atau tambahkan TUK ini ke petugas yang sudah ada.
                            </span>
                        </p>
                        <Button variant="outline" size="sm" className="shrink-0 bg-white/70 dark:bg-transparent" asChild>
                            <Link href={route('master.petugas-tuk.index')}>Kelola petugas TUK</Link>
                        </Button>
                    </div>
                )}

                {akses.bentrok_petugas && <BentrokPetugasAlert bentrok={akses.bentrok_petugas} tuk={jadwal.tuk.nama} />}

                {akses.bentrok_saya && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <CalendarX2 className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <p className="font-medium">Anda juga memegang jadwal lain pada jam yang sama</p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5">
                                {akses.bentrok_saya.map((j) => (
                                    <li key={j.ulid}>
                                        <Link href={route('pelaksanaan.show', j.ulid)} className="font-medium underline-offset-2 hover:underline">
                                            {j.tuk}
                                        </Link>{' '}
                                        · {j.waktu} · {j.skema}
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-1">Koordinasikan dengan admin LSP siapa yang memindai di masing-masing TUK.</p>
                        </div>
                    </div>
                )}

                {akses.alasan_ditutup && (
                    <div
                        className={cn(
                            'flex items-start gap-3 rounded-xl border p-4 text-sm',
                            // Selama hari pelaksanaan ini hanya keterangan peran (admin/asesor memantau), bukan presensi yang ditutup.
                            akses.pantau_langsung
                                ? 'border-sky-500/40 bg-sky-50 text-sky-900 dark:bg-sky-950/40 dark:text-sky-200'
                                : 'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
                        )}
                    >
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        <p>
                            {akses.alasan_ditutup}{' '}
                            {akses.pantau_langsung ? 'Daftar di bawah diperbarui otomatis.' : 'Daftar di bawah hanya untuk dilihat.'}
                        </p>
                    </div>
                )}

                {!akses.bisa_pindai && akses.bisa_catat_manual && (
                    <div className="flex items-start gap-3 rounded-xl border border-sky-500/40 bg-sky-50 p-4 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Hari pelaksanaan sudah lewat. Sebagai admin, Anda masih bisa mengoreksi catatan presensi dari daftar peserta (mis. dari
                            daftar hadir kertas). Peserta yang tidak dicatat dianggap tidak hadir.
                        </p>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <KartuRekap label="Peserta" nilai={rekap.total} tone="" />
                    <KartuRekap label={`Hadir (${persenHadir}%)`} nilai={rekap.hadir} tone="text-emerald-600 dark:text-emerald-400" />
                    <KartuRekap label="Belum presensi" nilai={rekap.belum} tone="text-slate-500" />
                    <KartuRekap label="Tidak hadir" nilai={rekap.tidak_hadir} tone="text-red-600 dark:text-red-400" />
                </div>

                <div className={cn('grid gap-6', akses.bisa_pindai && 'xl:grid-cols-[24rem_minmax(0,1fr)]')}>
                    {akses.bisa_pindai && (
                        <aside className="flex flex-col gap-4 xl:sticky xl:top-4 xl:self-start">
                            <section className="bg-card rounded-xl border p-4 shadow-xs">
                                <h2 className="font-semibold">Pindai E-ID Card</h2>
                                <p className="text-muted-foreground mb-4 text-xs">
                                    QR divalidasi lalu identitas peserta ditampilkan. Cocokkan wajah dengan pas foto sebelum mencatat hadir.
                                </p>
                                <PemindaiQr onPindai={periksa} dijeda={memeriksa || hasil !== null} memeriksa={memeriksa} />
                            </section>

                            {hasil && (
                                <HasilPindaian
                                    hasil={hasil}
                                    mencatat={mencatat}
                                    onCatat={catatHadirDariPindaian}
                                    onTolak={tolakIdentitas}
                                    onLanjut={() => setHasil(null)}
                                />
                            )}
                        </aside>
                    )}

                    <div className="flex min-w-0 flex-col gap-4">
                        <div className="flex flex-col gap-3 sm:flex-row">
                            <div className="relative flex-1">
                                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input
                                    value={cari}
                                    onChange={(e) => setCari(e.target.value)}
                                    placeholder="Cari nama, kode asesi, atau nomor E-ID Card"
                                    className="pl-9"
                                    aria-label="Cari peserta"
                                />
                            </div>
                            <Select value={filterKehadiran} onValueChange={(v) => setFilterKehadiran(v as Kehadiran | typeof SEMUA)}>
                                <SelectTrigger className="sm:w-48" aria-label="Filter kehadiran">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={SEMUA}>Semua kehadiran</SelectItem>
                                    <SelectItem value="belum">Belum presensi</SelectItem>
                                    <SelectItem value="hadir">Hadir</SelectItem>
                                    <SelectItem value="tidak_hadir">Tidak hadir</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {kelompok.length === 0 && (
                            <div className="bg-card text-muted-foreground rounded-xl border p-10 text-center text-sm shadow-xs">
                                Belum ada peserta pada jadwal ini.
                            </div>
                        )}

                        {kelompok.map((k) => {
                            const anggota = pesertaTampil.filter((p) => p.id_penugasan === k.id_penugasan);

                            return (
                                <section key={k.id_penugasan} className="bg-card rounded-xl border shadow-xs">
                                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="min-w-0">
                                            <h2 className="flex items-center gap-2 font-semibold">
                                                <UsersRound className="text-muted-foreground size-4" />
                                                {k.nama ?? 'Kelompok'}
                                                <span className="text-muted-foreground text-sm font-normal">· {k.asesor.nama}</span>
                                            </h2>
                                            <p className="text-muted-foreground mt-0.5 flex flex-wrap items-center gap-x-3 text-xs">
                                                <span className="inline-flex items-center gap-1">
                                                    <DoorOpen className="size-3.5" />
                                                    {k.ruang ?? 'Ruang belum ditentukan'}
                                                </span>
                                                <span className="tabular-nums">
                                                    {k.rekap.hadir}/{k.rekap.total} hadir
                                                    {k.rekap.belum > 0 && ` · ${k.rekap.belum} belum`}
                                                    {k.rekap.tidak_hadir > 0 && ` · ${k.rekap.tidak_hadir} tidak hadir`}
                                                </span>
                                            </p>
                                        </div>

                                        {akses.bisa_atur_ruang && (
                                            <Button variant="outline" size="sm" className="shrink-0" onClick={() => bukaUbahRuang(k)}>
                                                <Pencil />
                                                Atur ruang
                                            </Button>
                                        )}
                                    </div>

                                    <Table>
                                        <TableHeader className="bg-muted/50">
                                            <TableRow className="hover:bg-transparent">
                                                <TableHead className="w-14 pl-4">No.</TableHead>
                                                <TableHead>Peserta</TableHead>
                                                <TableHead className="hidden md:table-cell">E-ID Card</TableHead>
                                                <TableHead>Kehadiran</TableHead>
                                                <TableHead className="w-12 pr-4" />
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {anggota.length === 0 && (
                                                <TableRow className="hover:bg-transparent">
                                                    <TableCell colSpan={5} className="text-muted-foreground py-8 text-center text-sm">
                                                        Tidak ada peserta yang cocok dengan pencarian.
                                                    </TableCell>
                                                </TableRow>
                                            )}

                                            {anggota.map((p) => (
                                                <TableRow key={p.ulid}>
                                                    <TableCell className="pl-4 font-mono text-sm tabular-nums">{nomorUrut(p.nomor_urut)}</TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        <div className="flex items-center gap-3">
                                                            <FotoPeserta url={p.foto_url} nama={p.nama} className="size-10 shrink-0" />
                                                            <div className="min-w-0">
                                                                <span className="block font-medium">{p.nama}</span>
                                                                <span className="text-muted-foreground block font-mono text-xs">{p.kode_asesi}</span>
                                                            </div>
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="hidden md:table-cell">
                                                        <span className="font-mono text-xs">{p.nomor_kartu ?? '-'}</span>
                                                        {p.alasan_kartu_tidak_berlaku && (
                                                            <span className="flex items-center gap-1 text-xs text-red-600 dark:text-red-400">
                                                                <ShieldAlert className="size-3" />
                                                                Tidak berlaku
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        <KehadiranBadge status={p.kehadiran} />
                                                        {p.jam_presensi && (
                                                            <span className="text-muted-foreground mt-1 block text-xs">
                                                                {p.jam_presensi} · {p.metode_presensi === 'scan_qr' ? 'scan QR' : 'manual'}
                                                                {p.pencatat && ` · ${p.pencatat}`}
                                                            </span>
                                                        )}
                                                        {p.keterangan_presensi && (
                                                            <span className="text-muted-foreground block text-xs italic">
                                                                {p.keterangan_presensi}
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="pr-4 text-right">
                                                        {(akses.bisa_catat_manual || p.apl02_url) && (
                                                            <DropdownMenu>
                                                                <DropdownMenuTrigger asChild>
                                                                    <Button variant="ghost" size="icon" aria-label={`Aksi untuk ${p.nama}`}>
                                                                        <MoreHorizontal />
                                                                    </Button>
                                                                </DropdownMenuTrigger>
                                                                <DropdownMenuContent align="end">
                                                                    {akses.bisa_catat_manual && p.kehadiran !== 'hadir' && (
                                                                        <DropdownMenuItem
                                                                            onSelect={() => bukaAksiManual({ peserta: p, status: 'hadir' })}
                                                                        >
                                                                            <UserCheck />
                                                                            Catat hadir (manual)
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                    {akses.bisa_catat_manual && p.kehadiran !== 'tidak_hadir' && (
                                                                        <DropdownMenuItem
                                                                            onSelect={() => bukaAksiManual({ peserta: p, status: 'tidak_hadir' })}
                                                                        >
                                                                            <UserX />
                                                                            Catat tidak hadir
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                    {akses.bisa_catat_manual && p.jam_presensi && (
                                                                        <DropdownMenuItem onSelect={() => batalkanPresensi(p)}>
                                                                            <RotateCcw />
                                                                            Batalkan catatan
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                    {akses.bisa_catat_manual && p.apl02_url && <DropdownMenuSeparator />}
                                                                    {p.apl02_url && (
                                                                        <DropdownMenuItem asChild>
                                                                            <Link href={p.apl02_url}>
                                                                                <FileText />
                                                                                Lihat APL-02
                                                                            </Link>
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                </DropdownMenuContent>
                                                            </DropdownMenu>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </section>
                            );
                        })}
                    </div>
                </div>
            </div>

            <Dialog open={aksiManual !== null} onOpenChange={(open) => !open && !manual.processing && setAksiManual(null)}>
                <DialogContent className="sm:max-w-md">
                    {aksiManual && (
                        <form onSubmit={kirimManual} className="grid gap-4">
                            <DialogHeader>
                                <DialogTitle>{aksiManual.status === 'hadir' ? 'Catat hadir secara manual' : 'Catat tidak hadir'}</DialogTitle>
                                <DialogDescription>
                                    {aksiManual.status === 'hadir'
                                        ? 'Gunakan bila QR tidak bisa dipindai. Cocokkan wajah peserta dengan pas foto dan kartu identitas aslinya.'
                                        : 'Peserta ini akan tercatat tidak hadir pada uji kompetensi ini.'}
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex items-center gap-4 rounded-lg border p-3">
                                <FotoPeserta url={aksiManual.peserta.foto_url} nama={aksiManual.peserta.nama} className="h-24 w-18 shrink-0" />
                                <div className="min-w-0 text-sm">
                                    <p className="font-semibold">{aksiManual.peserta.nama}</p>
                                    <p className="text-muted-foreground font-mono text-xs">{aksiManual.peserta.kode_asesi}</p>
                                    <p className="text-muted-foreground font-mono text-xs">{aksiManual.peserta.nomor_kartu ?? 'Tanpa E-ID Card'}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {aksiManual.peserta.kelompok} · No. {nomorUrut(aksiManual.peserta.nomor_urut)}
                                    </p>
                                </div>
                            </div>

                            {aksiManual.status === 'hadir' && aksiManual.peserta.alasan_kartu_tidak_berlaku && (
                                <p className="text-sm text-red-600 dark:text-red-400">{aksiManual.peserta.alasan_kartu_tidak_berlaku}</p>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="keterangan">Keterangan</Label>
                                <Input
                                    id="keterangan"
                                    value={manual.data.keterangan}
                                    onChange={(e) => manual.setData('keterangan', e.target.value)}
                                    maxLength={255}
                                    placeholder={
                                        aksiManual.status === 'hadir' ? 'Mis. QR rusak, dicek dengan KTP' : 'Mis. sakit, ada surat keterangan'
                                    }
                                />
                                <InputError message={manual.errors.keterangan} />
                            </div>

                            <DialogFooter className="gap-2">
                                <Button type="button" variant="outline" onClick={() => setAksiManual(null)} disabled={manual.processing}>
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    variant={aksiManual.status === 'hadir' ? 'default' : 'destructive'}
                                    disabled={manual.processing}
                                >
                                    {manual.processing && <LoaderCircle className="animate-spin" />}
                                    {aksiManual.status === 'hadir' ? 'Catat hadir' : 'Catat tidak hadir'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog open={kelompokDiubah !== null} onOpenChange={(open) => !open && !ruang.processing && setKelompokDiubah(null)}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={simpanRuang} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Ruang {kelompokDiubah?.nama}</DialogTitle>
                            <DialogDescription>
                                Kosongkan untuk mengikuti ruang jadwal{jadwal.ruang ? ` (${jadwal.ruang})` : ''}. Bila ruang berubah, peserta dan
                                asesor kelompok ini diberi tahu.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="ruang_kelompok">Ruang kelompok</Label>
                            <Input
                                id="ruang_kelompok"
                                value={ruang.data.ruang_kelompok}
                                onChange={(e) => ruang.setData('ruang_kelompok', e.target.value)}
                                maxLength={100}
                                placeholder={jadwal.ruang ?? 'Mis. Lab Komputer 3'}
                                autoFocus
                            />
                            <InputError message={ruang.errors.ruang_kelompok} />
                        </div>

                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setKelompokDiubah(null)} disabled={ruang.processing}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={ruang.processing}>
                                {ruang.processing && <LoaderCircle className="animate-spin" />}
                                Simpan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

const NADA_HASIL: Record<HasilPeriksaQr['hasil'], string> = {
    valid: 'border-emerald-500/50 bg-emerald-50 dark:bg-emerald-950/40',
    sudah_hadir: 'border-amber-500/50 bg-amber-50 dark:bg-amber-950/40',
    kelompok_lain: 'border-sky-500/50 bg-sky-50 dark:bg-sky-950/40',
    ditolak: 'border-red-500/50 bg-red-50 dark:bg-red-950/40',
};

const JUDUL_HASIL: Record<HasilPeriksaQr['hasil'], string> = {
    valid: 'E-ID Card valid',
    sudah_hadir: 'Sudah tercatat hadir',
    kelompok_lain: 'Peserta kelompok lain',
    ditolak: 'Ditolak',
};

function HasilPindaian({
    hasil,
    mencatat,
    onCatat,
    onTolak,
    onLanjut,
}: {
    hasil: HasilPeriksaQr;
    mencatat: boolean;
    onCatat: () => void;
    onTolak: () => void;
    onLanjut: () => void;
}) {
    const p = hasil.peserta;
    const Ikon = hasil.hasil === 'valid' ? CircleCheck : hasil.hasil === 'ditolak' ? CircleX : CircleAlert;

    return (
        <section className={cn('rounded-xl border p-4 shadow-xs', NADA_HASIL[hasil.hasil])} aria-live="polite">
            <h2 className="flex items-center gap-2 font-semibold">
                <Ikon className="size-5" />
                {JUDUL_HASIL[hasil.hasil]}
            </h2>
            <p className="mt-1 text-sm">{hasil.pesan}</p>

            {p && (
                <div className="mt-3 flex gap-4 rounded-lg bg-white/70 p-3 dark:bg-black/20">
                    {hasil.hasil !== 'ditolak' && hasil.hasil !== 'kelompok_lain' && (
                        <FotoPeserta url={p.foto_url ?? null} nama={p.nama} className="h-32 w-24 shrink-0" />
                    )}
                    <dl className="min-w-0 space-y-1 text-sm">
                        <div>
                            <dt className="sr-only">Nama</dt>
                            <dd className="text-base font-semibold">{p.nama}</dd>
                        </div>
                        <dd className="text-muted-foreground font-mono text-xs">
                            {p.kode_asesi} · {p.nomor_kartu ?? '-'}
                        </dd>
                        {p.kelompok && (
                            <dd>
                                {p.kelompok}
                                {p.nomor_urut ? ` · No. ${nomorUrut(p.nomor_urut)}` : ''}
                            </dd>
                        )}
                        {p.ruang && <dd className="text-muted-foreground text-xs">Ruang {p.ruang}</dd>}
                        {p.asesor && <dd className="text-muted-foreground text-xs">Asesor {p.asesor}</dd>}
                    </dl>
                </div>
            )}

            <div className="mt-4 flex flex-wrap gap-2">
                {hasil.hasil === 'valid' ? (
                    <>
                        <Button onClick={onCatat} disabled={mencatat} autoFocus>
                            {mencatat ? <LoaderCircle className="animate-spin" /> : <UserCheck />}
                            Identitas sesuai, catat hadir
                        </Button>
                        <Button variant="outline" className="bg-white/70 dark:bg-transparent" onClick={onTolak} disabled={mencatat}>
                            Tidak sesuai
                        </Button>
                    </>
                ) : (
                    <Button variant="outline" className="bg-white/70 dark:bg-transparent" onClick={onLanjut} autoFocus>
                        Lanjut pindai
                    </Button>
                )}
            </div>
        </section>
    );
}
