import InputError from '@/components/input-error';
import { KehadiranBadge, StatusJadwalBadge, StatusPenugasanBadge } from '@/components/pendaftaran/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type JadwalRingkas, type Kehadiran, type PenugasanRingkas } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, CircleX, FileText, LoaderCircle, MapPin, ScanQrCode } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ShowProps {
    penugasan: PenugasanRingkas & {
        jadwal: JadwalRingkas;
        bisa_direspons: boolean;
        nama_kelompok: string | null;
        ruang: string | null;
        bisa_pelaksanaan: boolean;
    };
    peserta: {
        nomor: string;
        ulid: string;
        nama: string;
        kode_asesi: string;
        kartu: string | null;
        nomor_urut: number | null;
        /** Terisi setelah jadwal ditetapkan. */
        kehadiran: Kehadiran | null;
        apl02_url: string | null;
    }[];
}

const MAKS_ALASAN = 500;

const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-28 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden md:text-sm';

function Info({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</dt>
            <dd className="mt-1 text-sm font-medium">{children}</dd>
        </div>
    );
}

export default function ShowPenugasan({ penugasan, peserta }: ShowProps) {
    const jadwal = penugasan.jadwal;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Penugasan Asesor', href: '/asesor/penugasan' },
        { title: jadwal.tanggal_singkat, href: '#' },
    ];

    const [konfirmasiTerima, setKonfirmasiTerima] = useState(false);
    const [menerima, setMenerima] = useState(false);
    const [dialogTolak, setDialogTolak] = useState(false);
    const tolak = useForm({ alasan: '' });

    const terima = () => {
        router.post(
            route('asesor.penugasan.terima', penugasan.ulid),
            {},
            {
                onStart: () => setMenerima(true),
                onFinish: () => {
                    setMenerima(false);
                    setKonfirmasiTerima(false);
                },
            },
        );
    };

    const kirimTolak: FormEventHandler = (e) => {
        e.preventDefault();

        tolak.post(route('asesor.penugasan.tolak', penugasan.ulid), { onSuccess: () => setDialogTolak(false) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Penugasan ${jadwal.skema.judul}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p className="text-muted-foreground text-sm font-medium">Penawaran penugasan asesor</p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">{jadwal.skema.judul}</h1>
                        <div className="mt-2 flex flex-wrap items-center gap-2">
                            <StatusPenugasanBadge status={penugasan.status} />
                            {penugasan.status === 'diterima' && <StatusJadwalBadge status={jadwal.status} />}
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={route('asesor.penugasan.index')}>
                                <ArrowLeft />
                                Kembali
                            </Link>
                        </Button>

                        {penugasan.bisa_pelaksanaan && (
                            <Button asChild>
                                <Link href={route('pelaksanaan.show', jadwal.ulid)}>
                                    <ScanQrCode />
                                    Pelaksanaan & presensi
                                </Link>
                            </Button>
                        )}

                        {penugasan.surat_tugas_berlaku && (
                            <Button variant={penugasan.bisa_pelaksanaan ? 'outline' : 'default'} asChild>
                                <Link href={route('surat-tugas.show', penugasan.ulid)}>
                                    <FileText />
                                    Surat Tugas
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {penugasan.bisa_direspons && (
                    <div className="flex flex-col gap-4 rounded-xl border border-amber-500/40 bg-amber-50 p-5 text-amber-900 sm:flex-row sm:items-center dark:bg-amber-950/40 dark:text-amber-200">
                        <div className="min-w-0 flex-1">
                            <h2 className="font-semibold">Apakah Anda bersedia menguji pada jadwal ini?</h2>
                            <p className="mt-1 text-sm opacity-90">
                                Bila menerima, Surat Tugas Asesor terbit otomatis. Bila menolak, sertakan alasannya agar admin LSP bisa mencari
                                pengganti.
                            </p>
                        </div>

                        <div className="flex shrink-0 gap-2">
                            <Button variant="outline" className="bg-white/70 dark:bg-transparent" onClick={() => setDialogTolak(true)}>
                                <CircleX />
                                Tolak
                            </Button>
                            <Button onClick={() => setKonfirmasiTerima(true)}>
                                <CircleCheck />
                                Terima
                            </Button>
                        </div>
                    </div>
                )}

                {penugasan.status === 'ditolak' && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            Anda menolak penawaran ini {penugasan.direspons_pada}. Alasan: {penugasan.alasan_penolakan}
                        </AlertDescription>
                    </Alert>
                )}

                {penugasan.status === 'dibatalkan' && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            Penugasan ini dibatalkan oleh admin LSP
                            {penugasan.nomor_surat_tugas && `; surat tugas ${penugasan.nomor_surat_tugas} tidak berlaku lagi`}.
                        </AlertDescription>
                    </Alert>
                )}

                <section className="bg-card rounded-xl border p-5 shadow-xs">
                    <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Info label="Hari/tanggal">{jadwal.tanggal}</Info>
                        <Info label="Waktu">{jadwal.waktu}</Info>
                        <Info label="Skema">
                            {jadwal.skema.judul}
                            <span className="text-muted-foreground block font-mono text-xs font-normal">{jadwal.skema.nomor}</span>
                        </Info>
                        <Info label="Ruang">{penugasan.ruang || jadwal.ruang || '-'}</Info>
                        {penugasan.nama_kelompok && <Info label="Kelompok">{penugasan.nama_kelompok}</Info>}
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
                        <Info label="Penawaran dikirim">{penugasan.dikirim_pada}</Info>
                        {penugasan.nomor_surat_tugas && <Info label="No. surat tugas">{penugasan.nomor_surat_tugas}</Info>}
                    </dl>
                </section>

                {penugasan.status === 'diterima' && (
                    <section className="bg-card rounded-xl border shadow-xs">
                        <div className="border-b p-4">
                            <h2 className="font-semibold">Peserta yang Anda nilai</h2>
                            <p className="text-muted-foreground text-xs">
                                {jadwal.status === 'definitif'
                                    ? `${peserta.length} peserta, sudah ditetapkan.`
                                    : 'Daftar sementara; bisa berubah sampai jadwal ditetapkan admin LSP.'}
                            </p>
                        </div>

                        <Table>
                            <TableHeader className="bg-muted/50">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="w-14 pl-5">No.</TableHead>
                                    <TableHead>Nama peserta</TableHead>
                                    <TableHead>Kode asesi</TableHead>
                                    <TableHead>E-ID Card</TableHead>
                                    <TableHead>Kehadiran</TableHead>
                                    <TableHead className="pr-5 text-right">APL-02</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {peserta.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={6} className="text-muted-foreground py-10 text-center">
                                            Admin LSP belum menempatkan peserta untuk Anda.
                                        </TableCell>
                                    </TableRow>
                                )}

                                {peserta.map((p) => (
                                    <TableRow key={p.ulid}>
                                        <TableCell className="pl-5 font-mono text-sm tabular-nums">
                                            {p.nomor_urut ? String(p.nomor_urut).padStart(2, '0') : '-'}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            {p.nama}
                                            <span className="text-muted-foreground block font-mono text-xs font-normal">{p.nomor}</span>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">{p.kode_asesi}</TableCell>
                                        <TableCell className="font-mono text-xs">{p.kartu ?? '-'}</TableCell>
                                        <TableCell>{p.kehadiran ? <KehadiranBadge status={p.kehadiran} /> : '-'}</TableCell>
                                        <TableCell className="pr-5 text-right">
                                            {p.apl02_url ? (
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={p.apl02_url}>
                                                        <FileText />
                                                        Lihat
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <span className="text-muted-foreground text-xs">-</span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>
                )}
            </div>

            <Dialog open={konfirmasiTerima} onOpenChange={(open) => !menerima && setKonfirmasiTerima(open)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Terima penugasan ini?</DialogTitle>
                        <DialogDescription>
                            Anda bersedia menguji skema {jadwal.skema.judul} pada {jadwal.tanggal}, {jadwal.waktu} di {jadwal.tuk.nama}. Surat tugas
                            langsung terbit setelah Anda menerima.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setKonfirmasiTerima(false)} disabled={menerima}>
                            Batal
                        </Button>
                        <Button onClick={terima} disabled={menerima}>
                            {menerima && <LoaderCircle className="animate-spin" />}
                            Ya, saya bersedia
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={dialogTolak} onOpenChange={(open) => !tolak.processing && setDialogTolak(open)}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={kirimTolak} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Tolak penugasan</DialogTitle>
                            <DialogDescription>Alasan penolakan akan diteruskan ke admin LSP.</DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="alasan" required>
                                Alasan penolakan
                            </Label>
                            <textarea
                                id="alasan"
                                className={textareaClass}
                                value={tolak.data.alasan}
                                onChange={(e) => tolak.setData('alasan', e.target.value)}
                                maxLength={MAKS_ALASAN}
                                autoFocus
                                placeholder="Contoh: Pada tanggal tersebut saya bertugas di luar kota."
                            />
                            <p className="text-muted-foreground text-right text-xs tabular-nums">
                                {tolak.data.alasan.length} / {MAKS_ALASAN}
                            </p>
                            <InputError message={tolak.errors.alasan} />
                        </div>

                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setDialogTolak(false)} disabled={tolak.processing}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={tolak.data.alasan.trim().length < 10 || tolak.processing}>
                                {tolak.processing && <LoaderCircle className="animate-spin" />}
                                Kirim penolakan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
