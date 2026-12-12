import TablePagination from '@/components/master/table-pagination';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Paginated, type RekapPresensi } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarX2, MapPinOff } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pelaksanaan Asesmen', href: '/pelaksanaan' }];

type Waktu = 'hari-ini' | 'mendatang' | 'selesai';

interface JadwalItem {
    ulid: string;
    skema: { judul: string; nomor: string };
    tuk: string;
    tanggal: string;
    waktu: string;
    ruang: string | null;
    jumlah_kelompok: number;
    hari_ini: boolean;
    sudah_lewat: boolean;
    /** Hanya untuk admin: TUK jadwal ini belum punya petugas yang siap memindai. */
    tanpa_petugas: boolean;
    /** Keterangan bentrok petugas (admin: tidak ada petugas bebas; petugas: dirinya sendiri bentrok). */
    bentrok_petugas: string | null;
    rekap: RekapPresensi;
}

interface IndexProps {
    jadwal: Paginated<JadwalItem>;
    filters: { waktu: Waktu | null };
    /** Nama TUK yang dipegang petugas; null untuk admin dan asesor. */
    tuk_saya: string[] | null;
}

const SEMUA = 'semua';

function BilahKehadiran({ rekap }: { rekap: RekapPresensi }) {
    const persen = (n: number) => (rekap.total > 0 ? (n / rekap.total) * 100 : 0);

    return (
        <div className="min-w-36">
            <div className="bg-muted flex h-2 overflow-hidden rounded-full" aria-hidden>
                <div className="bg-emerald-500" style={{ width: `${persen(rekap.hadir)}%` }} />
                <div className="bg-red-500" style={{ width: `${persen(rekap.tidak_hadir)}%` }} />
            </div>
            <p className="text-muted-foreground mt-1 text-xs tabular-nums">
                {rekap.hadir}/{rekap.total} hadir
                {rekap.tidak_hadir > 0 && ` · ${rekap.tidak_hadir} tidak hadir`}
            </p>
        </div>
    );
}

const DESKRIPSI = {
    admin: 'Jadwal uji yang sudah ditetapkan. Pantau presensi semua kelompok secara langsung pada hari pelaksanaan dan ekspor laporannya. E-ID Card peserta dipindai oleh petugas TUK.',
    asesor: 'Jadwal uji yang Anda tangani. Pada hari pelaksanaan, pantau kehadiran peserta kelompok Anda yang dicatat petugas TUK.',
} as const;

export default function PelaksanaanIndex({ jadwal, filters, tuk_saya }: IndexProps) {
    const { role, isAdmin } = useRole();
    const petugas = role === 'petugas_tuk';
    // Admin dan petugas TUK memegang semua kelompok jadwal; asesor hanya kelompoknya.
    const semuaKelompok = isAdmin || petugas;

    const filter = (waktu: string) => {
        router.get(route('pelaksanaan.index'), waktu === SEMUA ? {} : { waktu }, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pelaksanaan Asesmen" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">{petugas ? 'Presensi Peserta' : 'Pelaksanaan Asesmen'}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {petugas
                            ? `Jadwal uji di ${tuk_saya?.length ? tuk_saya.join(', ') : 'TUK Anda'}. Pada hari pelaksanaan, buka jadwalnya lalu pindai E-ID Card setiap peserta yang datang.`
                            : DESKRIPSI[isAdmin ? 'admin' : 'asesor']}
                    </p>
                </div>

                <div className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                        <h2 className="text-base font-semibold">Jadwal Definitif</h2>

                        <Select value={filters.waktu ?? SEMUA} onValueChange={filter}>
                            <SelectTrigger className="sm:w-48" aria-label="Filter waktu">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={SEMUA}>Semua jadwal</SelectItem>
                                <SelectItem value="hari-ini">Hari ini</SelectItem>
                                <SelectItem value="mendatang">Akan datang</SelectItem>
                                <SelectItem value="selesai">Sudah lewat</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="pl-5">Tanggal & waktu</TableHead>
                                <TableHead>Skema</TableHead>
                                <TableHead>Lokasi</TableHead>
                                {semuaKelompok && <TableHead className="w-24">Kelompok</TableHead>}
                                <TableHead className="w-48 pr-5">Presensi</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {jadwal.data.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={semuaKelompok ? 5 : 4} className="text-muted-foreground py-14 text-center">
                                        {filters.waktu ? 'Tidak ada jadwal pada rentang ini.' : 'Belum ada jadwal uji yang ditetapkan.'}
                                    </TableCell>
                                </TableRow>
                            )}

                            {jadwal.data.map((item) => (
                                <TableRow key={item.ulid} className={cn(item.sudah_lewat && 'opacity-70')}>
                                    <TableCell className="pl-5">
                                        <Link
                                            href={route('pelaksanaan.show', item.ulid)}
                                            className="font-medium whitespace-nowrap text-amber-700 hover:underline dark:text-amber-500"
                                        >
                                            {item.tanggal}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs tabular-nums">{item.waktu}</span>
                                        {item.hari_ini && (
                                            <span className="mt-1 inline-flex rounded-full bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                                                Hari ini
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        <span className="block text-sm font-medium">{item.skema.judul}</span>
                                        <span className="text-muted-foreground block font-mono text-xs">{item.skema.nomor}</span>
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-normal">
                                        {item.tuk}
                                        {item.ruang && <span className="text-muted-foreground block text-xs">{item.ruang}</span>}
                                        {item.tanpa_petugas && (
                                            <Link
                                                href={route('master.petugas-tuk.index')}
                                                className="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700 ring-1 ring-amber-600/20 ring-inset hover:underline dark:bg-amber-950/50 dark:text-amber-400"
                                            >
                                                <MapPinOff className="size-3" />
                                                Belum ada petugas TUK
                                            </Link>
                                        )}
                                        {item.bentrok_petugas && (
                                            <>
                                                <span className="mt-1 flex w-fit items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-medium text-red-700 ring-1 ring-red-600/20 ring-inset dark:bg-red-950/50 dark:text-red-400">
                                                    <CalendarX2 className="size-3" />
                                                    Petugas bentrok
                                                </span>
                                                <span className="mt-0.5 block text-xs text-red-700 dark:text-red-400">{item.bentrok_petugas}</span>
                                            </>
                                        )}
                                    </TableCell>
                                    {semuaKelompok && <TableCell className="text-sm tabular-nums">{item.jumlah_kelompok}</TableCell>}
                                    <TableCell className="pr-5">
                                        <BilahKehadiran rekap={item.rekap} />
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
