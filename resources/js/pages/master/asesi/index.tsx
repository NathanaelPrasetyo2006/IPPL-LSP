import InputError from '@/components/input-error';
import StatCard from '@/components/master/stat-card';
import TablePagination from '@/components/master/table-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type AkunAsesi, type BreadcrumbItem, type Paginated, type SharedData, type StatusAkunAsesi } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CircleCheck, LoaderCircle, Lock, Search, UserCheck, UserMinus, UserRoundX, Users } from 'lucide-react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master/asesi' },
    { title: 'Akun Asesi', href: '/master/asesi' },
];

type FilterStatus = 'semua' | StatusAkunAsesi;

interface IndexProps {
    asesi: Paginated<AkunAsesi>;
    filters: { search: string; status: FilterStatus };
    stats: { total: number; aktif: number; nonaktif: number; dikunci: number };
}

const STATUS: Record<StatusAkunAsesi, { label: string; icon: typeof Lock; className: string }> = {
    aktif: {
        label: 'Aktif',
        icon: CircleCheck,
        className: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950/50 dark:text-emerald-400 dark:ring-emerald-500/30',
    },
    nonaktif: {
        label: 'Nonaktif (oleh asesi)',
        icon: UserMinus,
        className: 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-800/60 dark:text-slate-300 dark:ring-slate-500/30',
    },
    dikunci: {
        label: 'Dinonaktifkan admin',
        icon: Lock,
        className: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-950/50 dark:text-red-400 dark:ring-red-500/30',
    },
};

const FILTER: { nilai: FilterStatus; label: string }[] = [
    { nilai: 'semua', label: 'Semua' },
    { nilai: 'aktif', label: 'Aktif' },
    { nilai: 'nonaktif', label: 'Nonaktif oleh asesi' },
    { nilai: 'dikunci', label: 'Dinonaktifkan admin' },
];

const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-20 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden md:text-sm';

function StatusBadge({ status }: { status: StatusAkunAsesi }) {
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

export default function AsesiIndex({ asesi, filters, stats }: IndexProps) {
    const { flash } = usePage<SharedData>().props;
    const getInitials = useInitials();

    const [search, setSearch] = useState(filters.search);
    const isFirstRender = useRef(true);

    const [targetNonaktif, setTargetNonaktif] = useState<AkunAsesi | null>(null);
    const [targetAktif, setTargetAktif] = useState<AkunAsesi | null>(null);
    const [mengaktifkan, setMengaktifkan] = useState(false);

    const nonaktifForm = useForm({ alasan: '' });

    const muat = (params: { search?: string; status?: FilterStatus }) => {
        const gabungan = { search: params.search ?? search, status: params.status ?? filters.status };

        router.get(
            route('master.asesi.index'),
            Object.fromEntries(Object.entries(gabungan).filter(([kunci, nilai]) => nilai && !(kunci === 'status' && nilai === 'semua'))),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Pencarian dikirim setelah user berhenti mengetik supaya tidak membanjiri request.
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timeout = setTimeout(() => muat({ search }), 300);

        return () => clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const nonaktifkan: FormEventHandler = (e) => {
        e.preventDefault();

        if (!targetNonaktif) {
            return;
        }

        nonaktifForm.post(route('master.asesi.nonaktifkan', targetNonaktif.ulid), {
            preserveScroll: true,
            onSuccess: () => {
                setTargetNonaktif(null);
                nonaktifForm.reset();
            },
        });
    };

    const aktifkan = () => {
        if (!targetAktif) {
            return;
        }

        router.post(
            route('master.asesi.aktifkan', targetAktif.ulid),
            {},
            {
                preserveScroll: true,
                onStart: () => setMengaktifkan(true),
                onFinish: () => {
                    setMengaktifkan(false);
                    setTargetAktif(null);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Master Data Akun Asesi" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Akun Asesi</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Asesi mendaftar sendiri. Admin dapat menonaktifkan akun yang bermasalah dan mengaktifkannya kembali; data serta riwayat
                        permohonan tetap tersimpan.
                    </p>
                </div>

                {flash.success && (
                    <Alert className="border-emerald-500/40 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {flash.error && (
                    <Alert variant="destructive">
                        <AlertDescription>{flash.error}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard icon={Users} tone="bg-blue-600" value={stats.total} label="Total Akun Asesi" />
                    <StatCard icon={UserCheck} tone="bg-emerald-600" value={stats.aktif} label="Akun Aktif" />
                    <StatCard icon={UserMinus} tone="bg-slate-500" value={stats.nonaktif} label="Dinonaktifkan Asesi Sendiri" />
                    <StatCard icon={Lock} tone="bg-red-600" value={stats.dikunci} label="Dinonaktifkan Admin" />
                </div>

                <div className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-wrap gap-1.5" role="tablist" aria-label="Saring status akun">
                            {FILTER.map((f) => (
                                <button
                                    key={f.nilai}
                                    type="button"
                                    role="tab"
                                    aria-selected={filters.status === f.nilai}
                                    onClick={() => muat({ status: f.nilai })}
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                                        filters.status === f.nilai ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                                    )}
                                >
                                    {f.label}
                                </button>
                            ))}
                        </div>

                        <div className="relative lg:w-72">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari nama, kode asesi, atau email..."
                                className="pl-9"
                                aria-label="Cari akun asesi"
                            />
                        </div>
                    </div>

                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-14 pl-5">No</TableHead>
                                <TableHead>Nama Asesi</TableHead>
                                <TableHead className="w-64">Kontak</TableHead>
                                <TableHead className="w-28 text-center">Permohonan</TableHead>
                                <TableHead className="w-56">Status Akun</TableHead>
                                <TableHead className="w-40 pr-5 text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {asesi.data.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={6} className="text-muted-foreground py-14 text-center">
                                        {filters.search || filters.status !== 'semua' ? 'Tidak ada akun asesi yang cocok.' : 'Belum ada akun asesi.'}
                                    </TableCell>
                                </TableRow>
                            )}

                            {asesi.data.map((item, index) => (
                                <TableRow key={item.id_user}>
                                    <TableCell className="text-muted-foreground pl-5 tabular-nums">{(asesi.from ?? 0) + index}</TableCell>

                                    <TableCell>
                                        <div className="flex items-center gap-3">
                                            <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold">
                                                {getInitials(item.nama)}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="font-medium">{item.nama}</p>
                                                <p className="text-muted-foreground font-mono text-xs">
                                                    {item.kode_asesi ?? '-'} · daftar {item.terdaftar}
                                                </p>
                                            </div>
                                        </div>
                                    </TableCell>

                                    <TableCell className="text-sm">
                                        <p className="break-all">{item.email}</p>
                                        <p className="text-muted-foreground">{item.no_telp ?? '-'}</p>
                                    </TableCell>

                                    <TableCell className="text-center tabular-nums">{item.jumlah_permohonan}</TableCell>

                                    <TableCell>
                                        <StatusBadge status={item.status} />
                                        {item.nonaktif_sejak && <p className="text-muted-foreground mt-1 text-xs">sejak {item.nonaktif_sejak}</p>}
                                        {item.alasan_nonaktif && (
                                            <p className="text-muted-foreground mt-0.5 line-clamp-2 text-xs" title={item.alasan_nonaktif}>
                                                Alasan: {item.alasan_nonaktif}
                                            </p>
                                        )}
                                    </TableCell>

                                    <TableCell className="pr-5 text-right">
                                        {item.status === 'aktif' ? (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                                onClick={() => {
                                                    nonaktifForm.reset();
                                                    nonaktifForm.clearErrors();
                                                    setTargetNonaktif(item);
                                                }}
                                            >
                                                <UserRoundX />
                                                Nonaktifkan
                                            </Button>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="text-emerald-700 hover:bg-emerald-50 hover:text-emerald-800 dark:text-emerald-400 dark:hover:bg-emerald-950/50"
                                                onClick={() => setTargetAktif(item)}
                                            >
                                                <UserCheck />
                                                Aktifkan
                                            </Button>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>

                    {asesi.total > 0 && (
                        <TablePagination
                            from={asesi.from}
                            to={asesi.to}
                            total={asesi.total}
                            prevPageUrl={asesi.prev_page_url}
                            nextPageUrl={asesi.next_page_url}
                        />
                    )}
                </div>
            </div>

            <Dialog open={targetNonaktif !== null} onOpenChange={(open) => !open && !nonaktifForm.processing && setTargetNonaktif(null)}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={nonaktifkan} className="grid gap-5">
                        <DialogHeader>
                            <DialogTitle>Nonaktifkan akun asesi?</DialogTitle>
                            <DialogDescription>
                                <span className="text-foreground font-medium">{targetNonaktif?.nama}</span> ({targetNonaktif?.email}) langsung
                                dikeluarkan dari sistem dan tidak bisa masuk maupun mengaktifkan akunnya sendiri. Data dan riwayat permohonan tetap
                                tersimpan; E-ID Card miliknya ditandai tidak berlaku.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="alasan" required>
                                Alasan
                            </Label>
                            <textarea
                                id="alasan"
                                rows={3}
                                maxLength={500}
                                value={nonaktifForm.data.alasan}
                                onChange={(e) => nonaktifForm.setData('alasan', e.target.value)}
                                className={textareaClass}
                                placeholder="Mis. data identitas tidak valid; dikirim ke email asesi"
                                required
                                autoFocus
                            />
                            <InputError message={nonaktifForm.errors.alasan} />
                        </div>

                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setTargetNonaktif(null)} disabled={nonaktifForm.processing}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={nonaktifForm.processing}>
                                {nonaktifForm.processing && <LoaderCircle className="animate-spin" />}
                                Nonaktifkan akun
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={targetAktif !== null} onOpenChange={(open) => !open && !mengaktifkan && setTargetAktif(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Aktifkan kembali akun asesi?</DialogTitle>
                        <DialogDescription>
                            <span className="text-foreground font-medium">{targetAktif?.nama}</span> bisa masuk lagi dengan email dan password
                            lamanya.
                            {targetAktif?.status === 'nonaktif' &&
                                ' Karena akun ini dinonaktifkan sendiri, asesi akan diminta memverifikasi email saat masuk.'}
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setTargetAktif(null)} disabled={mengaktifkan}>
                            Batal
                        </Button>
                        <Button onClick={aktifkan} disabled={mengaktifkan}>
                            {mengaktifkan && <LoaderCircle className="animate-spin" />}
                            Aktifkan akun
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
