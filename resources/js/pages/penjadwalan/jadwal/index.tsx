import StatCard from '@/components/master/stat-card';
import TablePagination from '@/components/master/table-pagination';
import { StatusJadwalBadge } from '@/components/pendaftaran/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Paginated, type SharedData, type StatusJadwal } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarCheck, FilePen, Hourglass, Plus, UsersRound } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Penjadwalan', href: '/penjadwalan/jadwal' },
    { title: 'Jadwal Uji Kompetensi', href: '/penjadwalan/jadwal' },
];

interface JadwalItem {
    id_jadwal: number;
    ulid: string;
    skema: { judul: string; nomor: string };
    tuk: string;
    periode: string | null;
    tanggal: string;
    waktu: string;
    ruang: string | null;
    kuota: number;
    jumlah_peserta: number;
    asesor_diterima: number;
    asesor_menunggu: number;
    status: StatusJadwal;
    sudah_lewat: boolean;
}

interface IndexProps {
    jadwal: Paginated<JadwalItem>;
    filters: { status: StatusJadwal | null };
    stats: {
        draf: number;
        definitif_mendatang: number;
        menunggu_respons: number;
        peserta_belum_dijadwalkan: number;
    };
}

const SEMUA = 'semua';

export default function JadwalIndex({ jadwal, filters, stats }: IndexProps) {
    const { flash } = usePage<SharedData>().props;

    const filter = (status: string) => {
        router.get(route('penjadwalan.jadwal.index'), status === SEMUA ? {} : { status }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jadwal Uji Kompetensi" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Jadwal Uji Kompetensi</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Susun draf jadwal, tawarkan ke asesor, plot peserta, lalu tetapkan jadwal agar peserta menerima pemberitahuan.
                        </p>
                    </div>

                    <Button asChild className="shrink-0">
                        <Link href={route('penjadwalan.jadwal.create')}>
                            <Plus />
                            Buat Jadwal
                        </Link>
                    </Button>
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
                    <StatCard icon={FilePen} tone="bg-slate-500" value={stats.draf} label="Draf Jadwal" />
                    <StatCard icon={CalendarCheck} tone="bg-emerald-600" value={stats.definitif_mendatang} label="Jadwal Definitif Mendatang" />
                    <StatCard icon={Hourglass} tone="bg-amber-500" value={stats.menunggu_respons} label="Penawaran Menunggu Respons Asesor" />
                    <StatCard icon={UsersRound} tone="bg-blue-600" value={stats.peserta_belum_dijadwalkan} label="Peserta Siap, Belum Dijadwalkan" />
                </div>

                <div className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                        <h2 className="text-base font-semibold">Daftar Jadwal</h2>

                        <Select value={filters.status ?? SEMUA} onValueChange={filter}>
                            <SelectTrigger className="sm:w-48" aria-label="Filter status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={SEMUA}>Semua status</SelectItem>
                                <SelectItem value="draf">Draf</SelectItem>
                                <SelectItem value="definitif">Definitif</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="pl-5">Tanggal & waktu</TableHead>
                                <TableHead>Skema</TableHead>
                                <TableHead>Lokasi</TableHead>
                                <TableHead className="w-28">Asesor</TableHead>
                                <TableHead className="w-28">Peserta</TableHead>
                                <TableHead className="w-32 pr-5">Status</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {jadwal.data.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={6} className="text-muted-foreground py-14 text-center">
                                        {filters.status ? (
                                            'Tidak ada jadwal dengan status ini.'
                                        ) : (
                                            <>
                                                Belum ada jadwal. Klik <span className="text-foreground font-medium">Buat Jadwal</span> untuk menyusun
                                                draf.
                                            </>
                                        )}
                                    </TableCell>
                                </TableRow>
                            )}

                            {jadwal.data.map((item) => (
                                <TableRow key={item.id_jadwal} className={cn(item.sudah_lewat && 'opacity-60')}>
                                    <TableCell className="pl-5">
                                        <Link
                                            href={route('penjadwalan.jadwal.show', item.ulid)}
                                            className="font-medium whitespace-nowrap text-amber-700 hover:underline dark:text-amber-500"
                                        >
                                            {item.tanggal}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs tabular-nums">{item.waktu}</span>
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        <span className="block text-sm font-medium">{item.skema.judul}</span>
                                        <span className="text-muted-foreground block text-xs">{item.periode}</span>
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-normal">
                                        {item.tuk}
                                        {item.ruang && <span className="text-muted-foreground block text-xs">{item.ruang}</span>}
                                    </TableCell>
                                    <TableCell className="text-sm tabular-nums">
                                        {item.asesor_diterima} siap
                                        {item.asesor_menunggu > 0 && (
                                            <span className="block text-xs text-amber-600 dark:text-amber-400">{item.asesor_menunggu} menunggu</span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm tabular-nums">
                                        {item.jumlah_peserta} / {item.kuota}
                                    </TableCell>
                                    <TableCell className="pr-5">
                                        <StatusJadwalBadge status={item.status} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>

                    {jadwal.total > 0 && (
                        <TablePagination
                            from={jadwal.from}
                            to={jadwal.to}
                            total={jadwal.total}
                            prevPageUrl={jadwal.prev_page_url}
                            nextPageUrl={jadwal.next_page_url}
                        />
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
