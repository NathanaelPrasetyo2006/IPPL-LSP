import InputError from '@/components/input-error';
import ConfirmDeleteDialog from '@/components/master/confirm-delete-dialog';
import BentrokPetugasAlert from '@/components/pelaksanaan/bentrok-petugas-alert';
import { StatusJadwalBadge, StatusPenugasanBadge } from '@/components/pendaftaran/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BentrokPetugasJadwal, type BreadcrumbItem, type JadwalRingkas, type PenugasanRingkas, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarCheck,
    CircleAlert,
    FileText,
    LoaderCircle,
    MapPin,
    Pencil,
    ScanQrCode,
    Search,
    Send,
    Shuffle,
    Trash2,
    UserRoundCheck,
    UsersRound,
    X,
} from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface PenugasanItem extends PenugasanRingkas {
    jumlah_peserta: number;
}

interface PesertaItem {
    id_permohonan: number;
    ulid: string;
    nomor: string;
    nama: string;
    kode_asesi: string;
    kartu: string | null;
    id_penugasan: number | null;
}

interface AsesorOption {
    id_asesor: number;
    nama: string;
    no_reg: string;
    kode_asesor: string | null;
    bidang_keahlian: string | null;
    alasan_tidak_tersedia: string | null;
}

interface ShowJadwalProps {
    jadwal: JadwalRingkas & { jumlah_peserta: number; bisa_diubah: boolean };
    penugasan: PenugasanItem[];
    /** Draf: semua kandidat peserta beserta plotting-nya. Definitif: hanya peserta yang di-plot. */
    peserta: PesertaItem[];
    asesorOptions: AsesorOption[];
    kendalaTetapkan: string[];
    bentrokPetugas: BentrokPetugasJadwal | null;
}

/** Plotting di layar: id_permohonan → id_penugasan (kosong = tidak dijadwalkan). */
type Plot = Record<number, string>;

const BELUM = 'belum';

function Info({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</dt>
            <dd className="mt-1 text-sm font-medium">{children}</dd>
        </div>
    );
}

const plotAwal = (peserta: PesertaItem[]): Plot =>
    Object.fromEntries(peserta.map((p) => [p.id_permohonan, p.id_penugasan ? p.id_penugasan.toString() : '']));

export default function ShowJadwal({ jadwal, penugasan, peserta, asesorOptions, kendalaTetapkan, bentrokPetugas }: ShowJadwalProps) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const draf = jadwal.bisa_diubah;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Penjadwalan', href: '/penjadwalan/jadwal' },
        { title: 'Jadwal Uji Kompetensi', href: '/penjadwalan/jadwal' },
        { title: jadwal.tanggal_singkat, href: '#' },
    ];

    const asesorSiap = penugasan.filter((p) => p.status === 'diterima');

    // ---- Plotting ----
    const [plotTersimpan, setPlotTersimpan] = useState<Plot>(() => plotAwal(peserta));
    const [plot, setPlot] = useState<Plot>(plotTersimpan);
    const [menyimpanPlot, setMenyimpanPlot] = useState(false);

    // Data dari server berganti setelah simpan/aksi lain: plotting di layar ikut disegarkan.
    const kunciPeserta = peserta.map((p) => `${p.id_permohonan}:${p.id_penugasan ?? ''}`).join(',');
    const [kunciTerakhir, setKunciTerakhir] = useState(kunciPeserta);

    if (kunciTerakhir !== kunciPeserta) {
        const baru = plotAwal(peserta);
        setKunciTerakhir(kunciPeserta);
        setPlotTersimpan(baru);
        setPlot(baru);
    }

    const terplot = Object.values(plot).filter(Boolean).length;
    const plotBerubah = peserta.some((p) => (plot[p.id_permohonan] ?? '') !== (plotTersimpan[p.id_permohonan] ?? ''));
    const melebihiKuota = terplot > jadwal.kuota;

    const jumlahPerAsesor = useMemo(() => {
        const jumlah: Record<string, number> = {};

        Object.values(plot).forEach((id) => {
            if (id) {
                jumlah[id] = (jumlah[id] ?? 0) + 1;
            }
        });

        return jumlah;
    }, [plot]);

    /** Isi peserta yang belum di-plot ke asesor dengan peserta paling sedikit, sampai kuota penuh. */
    const bagiRata = () => {
        const baru = { ...plot };
        const jumlah: Record<string, number> = Object.fromEntries(asesorSiap.map((p) => [p.id_penugasan.toString(), 0]));
        let total = 0;

        Object.values(baru).forEach((id) => {
            if (id && id in jumlah) {
                jumlah[id]++;
                total++;
            }
        });

        for (const p of peserta) {
            if (total >= jadwal.kuota) {
                break;
            }

            if (!baru[p.id_permohonan]) {
                const tujuan = Object.entries(jumlah).sort((a, b) => a[1] - b[1])[0][0];
                baru[p.id_permohonan] = tujuan;
                jumlah[tujuan]++;
                total++;
            }
        }

        setPlot(baru);
    };

    const simpanPlot = () => {
        router.put(
            route('penjadwalan.jadwal.plotting', jadwal.ulid),
            {
                plot: Object.entries(plot)
                    .filter(([, id]) => id)
                    .map(([idPermohonan, idPenugasan]) => ({ id_permohonan: Number(idPermohonan), id_penugasan: Number(idPenugasan) })),
            },
            { preserveScroll: true, onStart: () => setMenyimpanPlot(true), onFinish: () => setMenyimpanPlot(false) },
        );
    };

    const errorPlot = errors.plot ?? Object.entries(errors).find(([key]) => key.startsWith('plot.'))?.[1];

    // ---- Penawaran asesor ----
    const [dialogTawar, setDialogTawar] = useState(false);
    const [cariAsesor, setCariAsesor] = useState('');
    const tawar = useForm<{ asesor: number[] }>({ asesor: [] });

    const asesorTampil = useMemo(() => {
        const keyword = cariAsesor.trim().toLowerCase();

        return keyword
            ? asesorOptions.filter((a) => `${a.nama} ${a.no_reg} ${a.kode_asesor ?? ''} ${a.bidang_keahlian ?? ''}`.toLowerCase().includes(keyword))
            : asesorOptions;
    }, [cariAsesor, asesorOptions]);

    const bukaDialogTawar = () => {
        tawar.reset();
        tawar.clearErrors();
        setCariAsesor('');
        setDialogTawar(true);
    };

    const kirimTawaran: FormEventHandler = (e) => {
        e.preventDefault();

        tawar.post(route('penjadwalan.jadwal.penugasan.store', jadwal.ulid), {
            preserveScroll: true,
            onSuccess: () => setDialogTawar(false),
        });
    };

    // ---- Batalkan penugasan ----
    const [targetBatal, setTargetBatal] = useState<PenugasanItem | null>(null);
    const [membatalkan, setMembatalkan] = useState(false);

    const batalkanPenugasan = () => {
        if (!targetBatal) {
            return;
        }

        router.delete(route('penjadwalan.penugasan.destroy', targetBatal.ulid), {
            preserveScroll: true,
            onStart: () => setMembatalkan(true),
            onFinish: () => {
                setMembatalkan(false);
                setTargetBatal(null);
            },
        });
    };

    // ---- Tetapkan & hapus ----
    const [konfirmasiTetapkan, setKonfirmasiTetapkan] = useState(false);
    const [menetapkan, setMenetapkan] = useState(false);
    const [konfirmasiHapus, setKonfirmasiHapus] = useState(false);
    const [menghapus, setMenghapus] = useState(false);

    const tetapkan = () => {
        router.post(
            route('penjadwalan.jadwal.tetapkan', jadwal.ulid),
            {},
            {
                preserveScroll: true,
                onStart: () => setMenetapkan(true),
                onFinish: () => {
                    setMenetapkan(false);
                    setKonfirmasiTetapkan(false);
                },
            },
        );
    };

    const hapus = () => {
        router.delete(route('penjadwalan.jadwal.destroy', jadwal.ulid), {
            onStart: () => setMenghapus(true),
            onFinish: () => setMenghapus(false),
        });
    };

    const bisaDitetapkan = draf && kendalaTetapkan.length === 0 && !plotBerubah;
    const adaPenugasanAktif = penugasan.some((p) => p.status === 'menunggu' || p.status === 'diterima');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Jadwal ${jadwal.skema.judul}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p className="text-muted-foreground text-sm font-medium">Jadwal uji kompetensi</p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">{jadwal.skema.judul}</h1>
                        <div className="text-muted-foreground mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <StatusJadwalBadge status={jadwal.status} />
                            <span>
                                {jadwal.tanggal} · {jadwal.waktu}
                            </span>
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={route('penjadwalan.jadwal.index')}>
                                <ArrowLeft />
                                Kembali
                            </Link>
                        </Button>

                        {!draf && (
                            <Button asChild>
                                <Link href={route('pelaksanaan.show', jadwal.ulid)}>
                                    <ScanQrCode />
                                    Pelaksanaan & presensi
                                </Link>
                            </Button>
                        )}

                        {draf && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={route('penjadwalan.jadwal.edit', jadwal.ulid)}>
                                        <Pencil />
                                        Ubah
                                    </Link>
                                </Button>

                                <span title={adaPenugasanAktif ? 'Batalkan penawaran asesor lebih dulu' : 'Hapus draf jadwal'}>
                                    <Button
                                        variant="outline"
                                        className="text-red-600 hover:text-red-700 dark:text-red-400"
                                        disabled={adaPenugasanAktif}
                                        onClick={() => setKonfirmasiHapus(true)}
                                    >
                                        <Trash2 />
                                        Hapus
                                    </Button>
                                </span>

                                <Button onClick={() => setKonfirmasiTetapkan(true)} disabled={!bisaDitetapkan}>
                                    <CalendarCheck />
                                    Tetapkan jadwal
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {draf && (kendalaTetapkan.length > 0 || plotBerubah) && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <p className="font-medium">Sebelum jadwal bisa ditetapkan:</p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5">
                                {plotBerubah && <li>Simpan dulu perubahan plotting peserta.</li>}
                                {kendalaTetapkan.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                {bentrokPetugas && <BentrokPetugasAlert bentrok={bentrokPetugas} tuk={jadwal.tuk.nama} />}

                {!draf && (
                    <div className="flex items-start gap-3 rounded-xl border border-emerald-500/40 bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <CalendarCheck className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Jadwal ditetapkan {jadwal.ditetapkan_pada}. Peserta sudah menerima pemberitahuan jadwal (tanggal, waktu, TUK/ruang, dan
                            asesor) lewat email dan notifikasi.
                        </p>
                    </div>
                )}

                <section className="bg-card rounded-xl border p-5 shadow-xs">
                    <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Info label="Hari/tanggal">{jadwal.tanggal}</Info>
                        <Info label="Waktu">{jadwal.waktu}</Info>
                        <Info label="Periode">{jadwal.periode?.nama ?? '-'}</Info>
                        <Info label="Peserta">
                            <span className="tabular-nums">
                                {jadwal.jumlah_peserta} / {jadwal.kuota}
                            </span>
                        </Info>
                        <div className="sm:col-span-2">
                            <Info label="Lokasi TUK">
                                <span className="flex items-start gap-1.5">
                                    <MapPin className="text-muted-foreground mt-0.5 size-3.5 shrink-0" />
                                    <span>
                                        {jadwal.tuk.nama}
                                        <span className="text-muted-foreground block text-xs font-normal">{jadwal.tuk.alamat}</span>
                                    </span>
                                </span>
                            </Info>
                        </div>
                        <Info label="Ruang">{jadwal.ruang || <span className="text-muted-foreground font-normal">Belum diisi</span>}</Info>
                        <Info label="Skema">
                            <span className="font-mono text-xs">{jadwal.skema.nomor}</span>
                        </Info>
                        {jadwal.keterangan && (
                            <div className="sm:col-span-2 xl:col-span-4">
                                <Info label="Keterangan untuk peserta">
                                    <span className="font-normal whitespace-pre-line">{jadwal.keterangan}</span>
                                </Info>
                            </div>
                        )}
                    </dl>
                </section>

                <section className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-semibold">Penugasan asesor</h2>
                            <p className="text-muted-foreground text-xs">
                                Asesor yang menerima penawaran mendapat Surat Tugas otomatis dan bisa diberi peserta.
                            </p>
                        </div>

                        {draf && (
                            <Button onClick={bukaDialogTawar} disabled={jadwal.sudah_lewat}>
                                <Send />
                                Kirim penawaran
                            </Button>
                        )}
                    </div>

                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="pl-5">Asesor</TableHead>
                                <TableHead className="w-40">Status</TableHead>
                                <TableHead>Respons</TableHead>
                                <TableHead className="w-24">Peserta</TableHead>
                                <TableHead className="w-48 pr-5 text-right">Surat tugas</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {penugasan.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={5} className="text-muted-foreground py-10 text-center">
                                        Belum ada penawaran. Kirim penawaran penugasan ke satu atau beberapa asesor.
                                    </TableCell>
                                </TableRow>
                            )}

                            {penugasan.map((p) => (
                                <TableRow key={p.id_penugasan} className={cn((p.status === 'ditolak' || p.status === 'dibatalkan') && 'opacity-70')}>
                                    <TableCell className="pl-5">
                                        <span className="block font-medium">{p.asesor.nama}</span>
                                        <span className="text-muted-foreground block text-xs">{p.asesor.no_reg}</span>
                                        {p.nomor_kelompok && (
                                            <span className="mt-0.5 block text-xs font-medium text-sky-700 dark:text-sky-400">
                                                Kelompok {p.nomor_kelompok}
                                                {p.ruang_kelompok && ` · ${p.ruang_kelompok}`}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <StatusPenugasanBadge status={p.status} />
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-normal">
                                        <span className="text-muted-foreground block text-xs">Dikirim {p.dikirim_pada}</span>
                                        {p.direspons_pada && (
                                            <span className="text-muted-foreground block text-xs">Direspons {p.direspons_pada}</span>
                                        )}
                                        {p.alasan_penolakan && (
                                            <span className="mt-1 block text-xs text-red-700 dark:text-red-400">Alasan: {p.alasan_penolakan}</span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm tabular-nums">{p.status === 'diterima' ? p.jumlah_peserta : '-'}</TableCell>
                                    <TableCell className="pr-5">
                                        <div className="flex items-center justify-end gap-1">
                                            {p.surat_tugas_berlaku && (
                                                <Button variant="ghost" size="sm" asChild>
                                                    <a href={route('surat-tugas.show', p.ulid)} target="_blank" rel="noreferrer">
                                                        <FileText />
                                                        {p.nomor_surat_tugas}
                                                    </a>
                                                </Button>
                                            )}

                                            {draf && (p.status === 'menunggu' || p.status === 'diterima') && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                                    title={p.status === 'menunggu' ? 'Tarik penawaran' : 'Batalkan penugasan'}
                                                    onClick={() => setTargetBatal(p)}
                                                >
                                                    <X />
                                                    <span className="sr-only">Batalkan penugasan {p.asesor.nama}</span>
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </section>

                <section className="bg-card rounded-xl border shadow-xs">
                    <div className="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 className="font-semibold">{draf ? 'Plotting peserta ke asesor' : 'Peserta & asesor'}</h2>
                            <p className="text-muted-foreground text-xs">
                                {draf
                                    ? 'Peserta skema dan lokasi ini yang APL-01-nya diterima dan sudah mengirim APL-02.'
                                    : `${peserta.length} peserta pada jadwal ini.`}
                            </p>
                        </div>

                        {draf && asesorSiap.length > 0 && peserta.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className={cn('text-sm tabular-nums', melebihiKuota ? 'font-medium text-red-600' : 'text-muted-foreground')}>
                                    {terplot} / {jadwal.kuota} kuota
                                </span>
                                <Button variant="outline" size="sm" onClick={bagiRata} disabled={terplot >= Math.min(jadwal.kuota, peserta.length)}>
                                    <Shuffle />
                                    Bagi rata otomatis
                                </Button>
                                <Button variant="outline" size="sm" onClick={() => setPlot(plotAwal([]))} disabled={terplot === 0}>
                                    Kosongkan
                                </Button>
                                <Button size="sm" onClick={simpanPlot} disabled={!plotBerubah || melebihiKuota || menyimpanPlot}>
                                    {menyimpanPlot && <LoaderCircle className="animate-spin" />}
                                    Simpan plotting
                                </Button>
                            </div>
                        )}
                    </div>

                    {draf && asesorSiap.length > 0 && (
                        <div className="flex flex-wrap gap-2 border-b px-4 py-3">
                            {asesorSiap.map((p) => (
                                <span key={p.id_penugasan} className="bg-muted inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs">
                                    <UserRoundCheck className="size-3.5" />
                                    {p.asesor.nama}
                                    <span className="text-muted-foreground tabular-nums">· {jumlahPerAsesor[p.id_penugasan] ?? 0} peserta</span>
                                </span>
                            ))}
                        </div>
                    )}

                    <InputError message={errorPlot} />

                    {draf && asesorSiap.length === 0 ? (
                        <p className="text-muted-foreground p-10 text-center text-sm">
                            Plotting bisa dilakukan setelah ada asesor yang menerima penugasan.
                            {peserta.length > 0 && ` Saat ini ada ${peserta.length} peserta yang siap dijadwalkan.`}
                        </p>
                    ) : (
                        <Table>
                            <TableHeader className="bg-muted/50">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-5">Peserta</TableHead>
                                    <TableHead>Kode asesi</TableHead>
                                    <TableHead>E-ID Card</TableHead>
                                    <TableHead className="w-72 pr-5">Asesor</TableHead>
                                </TableRow>
                            </TableHeader>

                            <TableBody>
                                {peserta.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={4} className="text-muted-foreground py-10 text-center">
                                            <UsersRound className="mx-auto mb-2 size-6" />
                                            Belum ada peserta yang siap dijadwalkan untuk skema dan lokasi ini.
                                        </TableCell>
                                    </TableRow>
                                )}

                                {peserta.map((p) => {
                                    const nilai = plot[p.id_permohonan] ?? '';
                                    const asesor = penugasan.find((item) => item.id_penugasan.toString() === nilai);

                                    return (
                                        <TableRow key={p.id_permohonan} className={cn(draf && !nilai && 'bg-muted/20')}>
                                            <TableCell className="pl-5">
                                                <Link
                                                    href={route('pendaftaran.verifikasi.show', p.ulid)}
                                                    className="font-medium text-amber-700 hover:underline dark:text-amber-500"
                                                >
                                                    {p.nama}
                                                </Link>
                                                <span className="text-muted-foreground block font-mono text-xs">{p.nomor}</span>
                                            </TableCell>
                                            <TableCell className="font-mono text-xs">{p.kode_asesi}</TableCell>
                                            <TableCell className="font-mono text-xs">{p.kartu ?? '-'}</TableCell>
                                            <TableCell className="pr-5">
                                                {draf ? (
                                                    <Select
                                                        value={nilai || BELUM}
                                                        onValueChange={(value) =>
                                                            setPlot({ ...plot, [p.id_permohonan]: value === BELUM ? '' : value })
                                                        }
                                                    >
                                                        <SelectTrigger aria-label={`Asesor untuk ${p.nama}`}>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value={BELUM}>— Tidak dijadwalkan —</SelectItem>
                                                            {asesorSiap.map((item) => (
                                                                <SelectItem key={item.id_penugasan} value={item.id_penugasan.toString()}>
                                                                    {item.asesor.nama}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                ) : (
                                                    <span className="text-sm">{asesor?.asesor.nama ?? '-'}</span>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                </section>
            </div>

            <Dialog open={dialogTawar} onOpenChange={(open) => !tawar.processing && setDialogTawar(open)}>
                <DialogContent className="sm:max-w-xl">
                    <form onSubmit={kirimTawaran} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Kirim penawaran penugasan</DialogTitle>
                            <DialogDescription>
                                {jadwal.skema.judul} · {jadwal.tanggal}, {jadwal.waktu} · {jadwal.tuk.nama}. Asesor terpilih menerima email dan
                                notifikasi untuk menerima atau menolak.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="relative">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                value={cariAsesor}
                                onChange={(e) => setCariAsesor(e.target.value)}
                                placeholder="Cari nama, no. registrasi, bidang keahlian..."
                                className="pl-9"
                                aria-label="Cari asesor"
                            />
                        </div>

                        <div className="max-h-80 divide-y overflow-y-auto rounded-lg border">
                            {asesorTampil.length === 0 && (
                                <p className="text-muted-foreground p-6 text-center text-sm">
                                    {asesorOptions.length === 0 ? 'Semua asesor sudah ditawari jadwal ini.' : 'Asesor tidak ditemukan.'}
                                </p>
                            )}

                            {asesorTampil.map((a) => {
                                const tersedia = a.alasan_tidak_tersedia === null;
                                const dipilih = tawar.data.asesor.includes(a.id_asesor);

                                return (
                                    <label
                                        key={a.id_asesor}
                                        className={cn(
                                            'flex items-start gap-3 px-3 py-2.5 text-sm',
                                            tersedia ? 'hover:bg-muted/50 cursor-pointer' : 'cursor-not-allowed opacity-60',
                                        )}
                                    >
                                        <Checkbox
                                            className="mt-0.5"
                                            checked={dipilih}
                                            disabled={!tersedia}
                                            onCheckedChange={(checked) =>
                                                tawar.setData(
                                                    'asesor',
                                                    checked
                                                        ? [...tawar.data.asesor, a.id_asesor]
                                                        : tawar.data.asesor.filter((id) => id !== a.id_asesor),
                                                )
                                            }
                                        />
                                        <span className="min-w-0">
                                            <span className="block font-medium">{a.nama}</span>
                                            <span className="text-muted-foreground block text-xs">
                                                {a.no_reg}
                                                {a.bidang_keahlian && ` · ${a.bidang_keahlian}`}
                                            </span>
                                            {!tersedia && (
                                                <span className="block text-xs text-red-700 dark:text-red-400">{a.alasan_tidak_tersedia}</span>
                                            )}
                                        </span>
                                    </label>
                                );
                            })}
                        </div>

                        <InputError message={tawar.errors.asesor ?? Object.entries(tawar.errors).find(([key]) => key.startsWith('asesor.'))?.[1]} />

                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setDialogTawar(false)} disabled={tawar.processing}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={tawar.data.asesor.length === 0 || tawar.processing}>
                                {tawar.processing && <LoaderCircle className="animate-spin" />}
                                Kirim ke {tawar.data.asesor.length} asesor
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={targetBatal !== null} onOpenChange={(open) => !open && !membatalkan && setTargetBatal(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{targetBatal?.status === 'diterima' ? 'Batalkan penugasan asesor?' : 'Tarik penawaran?'}</DialogTitle>
                        <DialogDescription>
                            {targetBatal?.status === 'diterima'
                                ? `${targetBatal?.asesor.nama} sudah menerima tugas ini. Surat tugas ${targetBatal?.nomor_surat_tugas} akan dinyatakan tidak berlaku dan asesor diberi tahu.`
                                : `Penawaran ke ${targetBatal?.asesor.nama} ditarik dan asesor diberi tahu. Anda bisa menawarkannya kembali nanti.`}
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setTargetBatal(null)} disabled={membatalkan}>
                            Tidak jadi
                        </Button>
                        <Button variant="destructive" onClick={batalkanPenugasan} disabled={membatalkan}>
                            {membatalkan && <LoaderCircle className="animate-spin" />}
                            Ya, batalkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={konfirmasiTetapkan} onOpenChange={(open) => !menetapkan && setKonfirmasiTetapkan(open)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Tetapkan jadwal ini?</DialogTitle>
                        <DialogDescription>
                            {terplot} peserta dan {asesorSiap.length} asesor akan menerima pemberitahuan jadwal definitif: {jadwal.tanggal},{' '}
                            {jadwal.waktu} di {jadwal.tuk.nama}
                            {jadwal.ruang ? `, ${jadwal.ruang}` : ''}. Setelah ditetapkan, jadwal, penugasan, dan plotting tidak dapat diubah lagi.
                        </DialogDescription>
                    </DialogHeader>

                    {!jadwal.ruang && (
                        <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                            Ruang belum diisi; pemberitahuan hanya menyebut lokasi TUK.
                        </p>
                    )}

                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setKonfirmasiTetapkan(false)} disabled={menetapkan}>
                            Periksa lagi
                        </Button>
                        <Button onClick={tetapkan} disabled={menetapkan}>
                            {menetapkan && <LoaderCircle className="animate-spin" />}
                            Ya, tetapkan & kirim
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDeleteDialog
                open={konfirmasiHapus}
                onOpenChange={setKonfirmasiHapus}
                processing={menghapus}
                onConfirm={hapus}
                title="Hapus draf jadwal?"
                description={
                    <>
                        Draf jadwal <span className="text-foreground font-medium">{jadwal.skema.judul}</span> pada {jadwal.tanggal} akan dihapus
                        permanen.
                    </>
                }
            />
        </AppLayout>
    );
}
