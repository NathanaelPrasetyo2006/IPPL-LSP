import KartuPesertaCanvas from '@/components/sertifikasi/kartu-peserta-canvas';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cetakKartu, namaFileKartu, unduhKartu, type KartuCanvasHandle } from '@/lib/kartu-canvas';
import { type BreadcrumbItem, type KartuPeserta, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ClipboardList, Download, Printer, QrCode, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';

interface KartuProps {
    kartu: KartuPeserta;
    permohonan: { ulid: string; nomor: string };
    lembaga: string;
}

export default function KartuPesertaPage({ kartu, permohonan, lembaga }: KartuProps) {
    const { flash } = usePage<SharedData>().props;
    const kartuRef = useRef<KartuCanvasHandle>(null);
    const [downloading, setDownloading] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pendaftaran Sertifikasi', href: '/sertifikasi' },
        { title: permohonan.nomor, href: route('sertifikasi.show', permohonan.ulid) },
        { title: 'E-ID Card', href: '#' },
    ];

    const download = async () => {
        setDownloading(true);

        try {
            await unduhKartu(kartuRef.current, namaFileKartu('e-id-card', kartu.nomor));
        } finally {
            setDownloading(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`E-ID Card ${kartu.nomor}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">E-ID Card Peserta</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Kartu identitas peserta asesmen skema {kartu.skema}. Bawa kartu ini (cetak atau di ponsel) saat asesmen di TUK.
                        </p>
                    </div>

                    <Button asChild variant="outline" className="shrink-0">
                        <Link href={route('sertifikasi.apl-02', permohonan.ulid)}>
                            <ClipboardList />
                            Lihat APL-02
                        </Link>
                    </Button>
                </div>

                {flash.success && (
                    <Alert className="max-w-3xl border-emerald-500/40 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {!kartu.berlaku && (
                    <Alert variant="destructive" className="max-w-3xl">
                        <TriangleAlert className="size-4" />
                        <AlertDescription>
                            Kartu ini tidak berlaku lagi karena status permohonan {permohonan.nomor} sudah berubah. Hubungi admin LSP bila ada
                            pertanyaan.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="bg-card max-w-3xl rounded-xl border shadow-xs">
                    <div className="bg-muted/40 flex justify-center rounded-t-xl p-6 md:p-10">
                        <KartuPesertaCanvas
                            ref={kartuRef}
                            kartu={kartu}
                            lembaga={lembaga}
                            className="h-auto w-full max-w-[540px] rounded-[18px] shadow-xl"
                        />
                    </div>

                    <div className="flex flex-col gap-3 border-t px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-muted-foreground text-xs">
                            PNG 1012 × 638 px, setara 300 dpi pada ukuran kartu ID standar (85,6 × 54 mm).
                        </p>

                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => cetakKartu(kartuRef.current, `E-ID Card ${kartu.nomor}`)}>
                                <Printer />
                                Cetak / PDF
                            </Button>

                            <Button onClick={download} disabled={downloading}>
                                <Download />
                                Unduh kartu
                            </Button>
                        </div>
                    </div>
                </div>

                <div className="bg-card text-muted-foreground flex max-w-3xl items-start gap-3 rounded-xl border p-4 text-sm shadow-xs">
                    <QrCode className="text-foreground mt-0.5 size-5 shrink-0" />
                    <p>
                        QR pada kartu mengarah ke halaman cek keabsahan, sehingga petugas TUK bisa memastikan kartu asli dan masih berlaku tanpa perlu
                        masuk ke sistem.{' '}
                        <a href={kartu.url_verifikasi} target="_blank" rel="noreferrer" className="text-foreground font-medium underline">
                            Buka halaman cek keabsahan
                        </a>
                    </p>
                </div>
            </div>
        </AppLayout>
    );
}
