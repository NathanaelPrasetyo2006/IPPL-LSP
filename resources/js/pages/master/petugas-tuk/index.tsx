import ConfirmDeleteDialog from '@/components/master/confirm-delete-dialog';
import StatCard from '@/components/master/stat-card';
import TablePagination from '@/components/master/table-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import {
    type BentrokJadwalPetugas,
    type BreadcrumbItem,
    type Paginated,
    type PetugasTukAccount,
    type PetugasTukStatus,
    type PilihanTuk,
} from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CalendarX2,
    CircleCheck,
    KeyRound,
    LoaderCircle,
    MailWarning,
    MapPinOff,
    Pencil,
    Plus,
    Power,
    ScanQrCode,
    Search,
    Send,
    Trash2,
    UsersRound,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master/petugas-tuk' },
    { title: 'Akun Petugas TUK', href: '/master/petugas-tuk' },
];

interface TukKekurangan {
    id_tuk: number;
    nama: string;
    jadwal_terdekat: string;
    jumlah_jadwal: number;
}

interface IndexProps {
    petugas: Paginated<PetugasTukAccount>;
    filters: { search: string; tuk: number | null };
    pilihan_tuk: PilihanTuk[];
    stats: { total: number; siap: number; menunggu_verifikasi: number; nonaktif: number };
    tuk_kekurangan: TukKekurangan[];
    /** Petugas yang memegang jadwal bersamaan di TUK berbeda, dari semua halaman. */
    petugas_bentrok: { ulid: string; nama: string; bentrok: BentrokJadwalPetugas[] }[];
}

const SEMUA = 'semua';

const STATUS: Record<PetugasTukStatus, { label: string; icon: typeof KeyRound; className: string }> = {
    menunggu_verifikasi: {
        label: 'Menunggu verifikasi',
        icon: MailWarning,
        className: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-950/50 dark:text-amber-400 dark:ring-amber-500/30',
    },
    password_sementara: {
        label: 'Password sementara',
        icon: KeyRound,
        className: 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-950/50 dark:text-sky-400 dark:ring-sky-500/30',
    },
    aktif: {
        label: 'Aktif',
        icon: CircleCheck,
        className: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950/50 dark:text-emerald-400 dark:ring-emerald-500/30',
    },
    nonaktif: {
        label: 'Nonaktif',
        icon: Ban,
        className: 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-800/60 dark:text-slate-400 dark:ring-slate-500/30',
    },
};

function StatusBadge({ status }: { status: PetugasTukStatus }) {
    const { label, icon: Icon, className } = STATUS[status];

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
                className,
            )}
        >
            <Icon className="size-3" />
            {label}
        </span>
    );
}

/** Mis. "Sen, 14 Des 2026: TUK A 08.00–12.00 WITA ↔ TUK B 09.00–11.00 WITA". */
const uraianBentrok = (b: BentrokJadwalPetugas) => `${b.tanggal}: ${b.jadwal.map((j) => `${j.tuk} ${j.waktu}`).join(' ↔ ')}`;

export default function PetugasTukIndex({ petugas, filters, pilihan_tuk, stats, tuk_kekurangan, petugas_bentrok }: IndexProps) {
    const getInitials = useInitials();

    const [search, setSearch] = useState(filters.search);
    const [target, setTarget] = useState<PetugasTukAccount | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [prosesId, setProsesId] = useState<number | null>(null);
    const isFirstRender = useRef(true);

    const muatUlang = (params: { search?: string; tuk?: number | null }) => {
        const query = { search: params.search ?? search, tuk: params.tuk === undefined ? filters.tuk : params.tuk };

        router.get(
            route('master.petugas-tuk.index'),
            { ...(query.search ? { search: query.search } : {}), ...(query.tuk ? { tuk: query.tuk } : {}) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Pencarian dikirim setelah user berhenti mengetik supaya tidak membanjiri request.
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timeout = setTimeout(() => muatUlang({ search }), 300);

        return () => clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const destroy = () => {
        if (!target) {
            return;
        }

        router.delete(route('master.petugas-tuk.destroy', target.ulid), {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setTarget(null);
            },
        });
    };

    const aksi = (item: PetugasTukAccount, nama: 'resend-verification' | 'nonaktifkan' | 'aktifkan') => {
        router.post(
            route(`master.petugas-tuk.${nama}`, item.ulid),
            {},
            {
                preserveScroll: true,
                onStart: () => setProsesId(item.id_petugas_tuk),
                onFinish: () => setProsesId(null),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Master Data Akun Petugas TUK" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Akun Petugas TUK</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Petugas memindai E-ID Card peserta untuk presensi pada hari pelaksanaan. Satu petugas boleh memegang beberapa TUK, dan
                            satu TUK boleh punya beberapa petugas.
                        </p>
                    </div>

                    <Button asChild className="shrink-0">
                        <Link href={route('master.petugas-tuk.create')}>
                            <Plus />
                            Buat Akun Petugas
                        </Link>
                    </Button>
                </div>

                {tuk_kekurangan.length > 0 && (
                    <div className="rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <p className="flex items-center gap-2 font-semibold">
                            <MapPinOff className="size-4 shrink-0" />
                            {tuk_kekurangan.length} TUK punya jadwal tetapi belum punya petugas aktif
                        </p>
                        <p className="mt-1">
                            Tanpa petugas, presensi di TUK tersebut tidak bisa dicatat pada hari pelaksanaan (admin hanya bisa mengoreksi setelah
                            harinya lewat). Buat akun petugas baru, atau tambahkan TUK ini ke petugas yang sudah ada lewat tombol ubah.
                        </p>
                        <ul className="mt-3 grid gap-2 md:grid-cols-2">
                            {tuk_kekurangan.map((tuk) => (
                                <li
                                    key={tuk.id_tuk}
                                    className="flex items-center justify-between gap-3 rounded-lg bg-white/70 px-3 py-2 dark:bg-black/20"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{tuk.nama}</span>
                                        <span className="block text-xs opacity-80">
                                            Terdekat {tuk.jadwal_terdekat}
                                            {tuk.jumlah_jadwal > 1 && ` · ${tuk.jumlah_jadwal} jadwal`}
                                        </span>
                                    </span>
                                    <Button size="sm" variant="outline" className="shrink-0 bg-white/70 dark:bg-transparent" asChild>
                                        <Link href={route('master.petugas-tuk.create', { tuk: tuk.id_tuk })}>
                                            <Plus />
                                            Petugas
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {petugas_bentrok.length > 0 && (
                    <div className="rounded-xl border border-red-500/40 bg-red-50 p-4 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-200">
                        <p className="flex items-center gap-2 font-semibold">
                            <CalendarX2 className="size-4 shrink-0" />
                            {petugas_bentrok.length} petugas memegang jadwal yang bersamaan di TUK berbeda
                        </p>
                        <p className="mt-1">
                            Satu orang tidak bisa memindai di dua tempat sekaligus. Pastikan TUK tersebut punya petugas lain, kurangi TUK yang
                            dipegang petugas, atau ubah salah satu jadwal.
                        </p>
                        <ul className="mt-3 space-y-2">
                            {petugas_bentrok.map((p) => (
                                <li key={p.ulid} className="flex items-start justify-between gap-3 rounded-lg bg-white/70 px-3 py-2 dark:bg-black/20">
                                    <span className="min-w-0">
                                        <span className="block font-medium">{p.nama}</span>
                                        {p.bentrok.map((b) => (
                                            <span key={b.jadwal.map((j) => j.ulid).join('-')} className="block text-xs opacity-80">
                                                {uraianBentrok(b)}
                                            </span>
                                        ))}
                                    </span>
                                    <Button size="sm" variant="outline" className="shrink-0 bg-white/70 dark:bg-transparent" asChild>
                                        <Link href={route('master.petugas-tuk.edit', p.ulid)}>
                                            <Pencil />
                                            Ubah TUK
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard icon={UsersRound} tone="bg-blue-600" value={stats.total} label="Total Akun Petugas" />
                    <StatCard icon={ScanQrCode} tone="bg-emerald-600" value={stats.siap} label="Siap Bertugas" />
                    <StatCard icon={MailWarning} tone="bg-amber-500" value={stats.menunggu_verifikasi} label="Menunggu Verifikasi Email" />
                    <StatCard icon={Ban} tone="bg-slate-500" value={stats.nonaktif} label="Dinonaktifkan" />
                </div>

                <div className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center lg:justify-between">
                        <h2 className="text-base font-semibold">Daftar Akun Petugas TUK</h2>

                        <div className="flex flex-col gap-3 sm:flex-row">
                            <Select
                                value={filters.tuk ? String(filters.tuk) : SEMUA}
                                onValueChange={(v) => muatUlang({ tuk: v === SEMUA ? null : Number(v) })}
                            >
                                <SelectTrigger className="sm:w-56" aria-label="Filter TUK">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={SEMUA}>Semua TUK</SelectItem>
                                    {pilihan_tuk.map((tuk) => (
                                        <SelectItem key={tuk.id_tuk} value={String(tuk.id_tuk)}>
                                            {tuk.nama}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <div className="relative sm:w-72">
                                <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama, email, telepon, atau TUK..."
                                    className="pl-9"
                                    aria-label="Cari akun petugas TUK"
                                />
                            </div>
                        </div>
                    </div>

                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-14 pl-5">No</TableHead>
                                <TableHead>Nama Petugas</TableHead>
                                <TableHead className="w-56">TUK</TableHead>
                                <TableHead className="w-64">Email</TableHead>
                                <TableHead className="w-44">Status Akun</TableHead>
                                <TableHead className="w-40 pr-5 text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {petugas.data.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={6} className="text-muted-foreground py-14 text-center">
                                        {filters.search || filters.tuk
                                            ? 'Tidak ada petugas yang cocok dengan filter.'
                                            : 'Belum ada akun petugas TUK.'}
                                    </TableCell>
                                </TableRow>
                            )}

                            {petugas.data.map((item, index) => {
                                const belumVerifikasi = item.status === 'menunggu_verifikasi';
                                const nonaktif = item.status === 'nonaktif';
                                const diproses = prosesId === item.id_petugas_tuk;

                                return (
                                    <TableRow key={item.id_petugas_tuk} className={cn(nonaktif && 'opacity-70')}>
                                        <TableCell className="text-muted-foreground pl-5 tabular-nums">{(petugas.from ?? 0) + index}</TableCell>

                                        <TableCell>
                                            <div className="flex items-center gap-3">
                                                <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold">
                                                    {getInitials(item.nama)}
                                                </span>

                                                <div className="min-w-0">
                                                    <Link
                                                        href={route('master.petugas-tuk.edit', item.ulid)}
                                                        className="font-medium text-amber-700 hover:underline dark:text-amber-500"
                                                    >
                                                        {item.nama}
                                                    </Link>
                                                    {item.no_telp && <p className="text-muted-foreground font-mono text-xs">{item.no_telp}</p>}
                                                </div>
                                            </div>
                                        </TableCell>

                                        <TableCell className="text-sm whitespace-normal">
                                            {item.tuk.length === 0 ? (
                                                <span className="text-muted-foreground">-</span>
                                            ) : (
                                                <ul className="space-y-0.5">
                                                    {item.tuk.map((nama) => (
                                                        <li key={nama}>{nama}</li>
                                                    ))}
                                                </ul>
                                            )}
                                            {item.bentrok.length > 0 && (
                                                <span
                                                    title={item.bentrok.map(uraianBentrok).join('\n')}
                                                    className="mt-1 inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-medium text-red-700 ring-1 ring-red-600/20 ring-inset dark:bg-red-950/50 dark:text-red-400"
                                                >
                                                    <CalendarX2 className="size-3" />
                                                    {item.bentrok.length} jadwal bentrok
                                                </span>
                                            )}
                                        </TableCell>

                                        <TableCell className="text-muted-foreground">{item.email ?? '-'}</TableCell>

                                        <TableCell>
                                            <StatusBadge status={item.status} />
                                        </TableCell>

                                        <TableCell className="pr-5">
                                            <div className="flex justify-end gap-1">
                                                {belumVerifikasi && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        title="Kirim ulang link verifikasi"
                                                        className="size-8 text-sky-600 hover:bg-sky-50 hover:text-sky-700 dark:text-sky-400 dark:hover:bg-sky-950/50"
                                                        disabled={diproses}
                                                        onClick={() => aksi(item, 'resend-verification')}
                                                    >
                                                        {diproses ? <LoaderCircle className="animate-spin" /> : <Send />}
                                                        <span className="sr-only">Kirim ulang link verifikasi ke {item.nama}</span>
                                                    </Button>
                                                )}

                                                {!belumVerifikasi && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        title={nonaktif ? 'Aktifkan kembali' : 'Nonaktifkan akun'}
                                                        className={cn(
                                                            'size-8',
                                                            nonaktif
                                                                ? 'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 dark:text-emerald-400 dark:hover:bg-emerald-950/50'
                                                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-slate-800/60',
                                                        )}
                                                        disabled={diproses}
                                                        onClick={() => aksi(item, nonaktif ? 'aktifkan' : 'nonaktifkan')}
                                                    >
                                                        {diproses ? <LoaderCircle className="animate-spin" /> : <Power />}
                                                        <span className="sr-only">
                                                            {nonaktif ? 'Aktifkan kembali' : 'Nonaktifkan'} {item.nama}
                                                        </span>
                                                    </Button>
                                                )}

                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:text-amber-400 dark:hover:bg-amber-950/50"
                                                    asChild
                                                    title="Ubah akun atau TUK yang dipegang"
                                                >
                                                    <Link href={route('master.petugas-tuk.edit', item.ulid)}>
                                                        <Pencil />
                                                        <span className="sr-only">Ubah {item.nama}</span>
                                                    </Link>
                                                </Button>

                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Hapus akun"
                                                    className="size-8 text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                                    onClick={() => setTarget(item)}
                                                >
                                                    <Trash2 />
                                                    <span className="sr-only">Hapus {item.nama}</span>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>

                    {petugas.total > 0 && (
                        <TablePagination
                            from={petugas.from}
                            to={petugas.to}
                            total={petugas.total}
                            prevPageUrl={petugas.prev_page_url}
                            nextPageUrl={petugas.next_page_url}
                        />
                    )}
                </div>
            </div>

            <ConfirmDeleteDialog
                open={target !== null}
                onOpenChange={(open) => !open && setTarget(null)}
                processing={deleting}
                onConfirm={destroy}
                title="Hapus akun petugas TUK?"
                description={
                    <>
                        Akun <span className="text-foreground font-medium">{target?.nama}</span> ({target?.tuk.join(', ')}) akan dihapus permanen
                        beserta akun loginnya.
                    </>
                }
                note="Petugas yang sudah pernah mencatat presensi tidak dapat dihapus; nonaktifkan akunnya bila tidak lagi bertugas."
            />
        </AppLayout>
    );
}
