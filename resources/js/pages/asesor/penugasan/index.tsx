import StatCard from '@/components/master/stat-card';
import { StatusJadwalBadge, StatusPenugasanBadge } from '@/components/pendaftaran/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type JadwalRingkas, type PenugasanRingkas, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, ChevronRight, Clock, MapPin, UsersRound } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Penugasan Asesor', href: '/asesor/penugasan' }];

interface PenugasanItem extends PenugasanRingkas {
    jadwal: JadwalRingkas;
    jumlah_peserta: number;
}

interface IndexProps {
    penugasan: PenugasanItem[];
    stats: { menunggu: number; mendatang: number };
}

export default function PenugasanIndex({ penugasan, stats }: IndexProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Penugasan Asesor" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Penugasan Asesor</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Penawaran tugas menguji dari admin LSP. Konfirmasi kesediaan Anda; surat tugas terbit otomatis saat Anda menerima.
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

                <div className="grid gap-4 sm:grid-cols-2">
                    <StatCard icon={Clock} tone="bg-amber-500" value={stats.menunggu} label="Penawaran Menunggu Konfirmasi" />
                    <StatCard icon={CalendarCheck} tone="bg-emerald-600" value={stats.mendatang} label="Tugas Mendatang" />
                </div>

                {penugasan.length === 0 ? (
                    <div className="bg-card text-muted-foreground rounded-xl border p-10 text-center text-sm shadow-xs">
                        <CalendarDays className="mx-auto mb-3 size-8" />
                        Belum ada penawaran penugasan untuk Anda.
                    </div>
                ) : (
                    <ul className="grid gap-3">
                        {penugasan.map((p) => (
                            <li key={p.id_penugasan}>
                                <Link
                                    href={route('asesor.penugasan.show', p.ulid)}
                                    className={cn(
                                        'group bg-card hover:border-foreground/20 flex items-center gap-4 rounded-xl border p-4 shadow-xs transition-all hover:shadow-md',
                                        p.status === 'menunggu' && 'border-amber-500/50',
                                        (p.jadwal.sudah_lewat || p.status === 'ditolak' || p.status === 'dibatalkan') && 'opacity-70',
                                    )}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusPenugasanBadge status={p.status} />
                                            {p.status === 'diterima' && <StatusJadwalBadge status={p.jadwal.status} />}
                                        </div>
                                        <p className="mt-2 font-semibold">{p.jadwal.skema.judul}</p>
                                        <div className="text-muted-foreground mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                            <span className="inline-flex items-center gap-1.5">
                                                <CalendarDays className="size-3.5" />
                                                {p.jadwal.tanggal}, {p.jadwal.waktu}
                                            </span>
                                            <span className="inline-flex items-center gap-1.5">
                                                <MapPin className="size-3.5" />
                                                {p.jadwal.tuk.nama}
                                                {p.jadwal.ruang && ` · ${p.jadwal.ruang}`}
                                            </span>
                                            {p.status === 'diterima' && (
                                                <span className="inline-flex items-center gap-1.5">
                                                    <UsersRound className="size-3.5" />
                                                    {p.jumlah_peserta} peserta
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <ChevronRight className="text-muted-foreground size-5 shrink-0 transition-transform group-hover:translate-x-0.5" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
