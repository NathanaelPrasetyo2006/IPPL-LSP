import { DaftarMasalahImport, PemilihFileImport } from '@/components/master/file-import';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { bacaFileElemen, unduhTemplateElemen, type HasilBacaElemen } from '@/lib/import-elemen';
import { labelSumber, type Masalah } from '@/lib/import-skema';
import { router } from '@inertiajs/react';
import { Download, LoaderCircle } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

interface ImportElemenDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export default function ImportElemenDialog({ open, onOpenChange }: ImportElemenDialogProps) {
    const [files, setFiles] = useState<File[]>([]);
    const [hasil, setHasil] = useState<HasilBacaElemen | null>(null);
    const [membaca, setMembaca] = useState(false);
    const [mengirim, setMengirim] = useState(false);
    const [errorServer, setErrorServer] = useState<Masalah[]>([]);

    // Mulai dari kosong setiap dialog dibuka.
    useEffect(() => {
        if (open) {
            setFiles([]);
            setHasil(null);
            setErrorServer([]);
        }
    }, [open]);

    useEffect(() => {
        setErrorServer([]);

        if (files.length === 0) {
            setHasil(null);
            return;
        }

        let batal = false;
        setMembaca(true);

        bacaFileElemen(files)
            .then((data) => !batal && setHasil(data))
            .catch(() => {
                if (!batal) {
                    setHasil({
                        baris: [],
                        sumber: [],
                        sheet: [],
                        masalah: [{ sumber: null, pesan: 'File gagal dibaca. Muat ulang halaman lalu coba lagi.' }],
                    });
                }
            })
            .finally(() => !batal && setMembaca(false));

        return () => {
            batal = true;
        };
    }, [files]);

    // Kelompokkan pertanyaan per unit lalu per elemen untuk pratinjau.
    const pratinjau = useMemo(() => {
        const unit = new Map<string, { skema: string; kode: string; elemen: Map<string, number> }>();

        for (const baris of hasil?.baris ?? []) {
            const kunci = `${baris.kode_skema}|${baris.kode_unit}`;
            const item = unit.get(kunci) ?? { skema: baris.kode_skema, kode: baris.kode_unit, elemen: new Map<string, number>() };

            item.elemen.set(baris.nama_elemen, (item.elemen.get(baris.nama_elemen) ?? 0) + 1);
            unit.set(kunci, item);
        }

        return [...unit.values()];
    }, [hasil]);

    const masalah = [...(hasil?.masalah ?? []), ...errorServer];

    // Masalah isi file diumumkan lewat toast; error dari server sudah di-toast oleh lib/toast.
    useEffect(() => {
        const masalahFile = hasil?.masalah ?? [];

        if (membaca || masalahFile.length === 0) {
            return;
        }

        const [pertama] = masalahFile;
        toast.error(`File berisi ${masalahFile.length} masalah.`, {
            id: 'import-elemen',
            description: `${pertama.sumber ? `${labelSumber(pertama.sumber)}: ` : ''}${pertama.pesan}`,
        });
    }, [hasil, membaca]);

    const bisaImport = hasil !== null && masalah.length === 0 && hasil.baris.length > 0 && !membaca;

    const kirim = () => {
        if (!hasil || !bisaImport) {
            return;
        }

        router.post(
            route('master.unit-kompetensi.elemen.import'),
            { baris: hasil.baris },
            {
                preserveScroll: true,
                onStart: () => setMengirim(true),
                onFinish: () => setMengirim(false),
                onSuccess: () => onOpenChange(false),
                // Error per baris dari server dikembalikan ke letak barisnya di file.
                onError: (errors) =>
                    setErrorServer(
                        Object.entries(errors).map(([kunci, pesan]) => {
                            const [, indeks] = kunci.match(/^baris\.(\d+)\./) ?? [];

                            return { sumber: indeks === undefined ? null : (hasil.sumber[Number(indeks)] ?? null), pesan };
                        }),
                    ),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !mengirim && onOpenChange(value)}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Import Soal APL-02</DialogTitle>
                    <DialogDescription>
                        Unggah file Excel, OpenDocument (.ods), Numbers, atau CSV/TSV berisi elemen dan pertanyaan asesmen mandiri.
                    </DialogDescription>
                </DialogHeader>

                <div className="bg-muted/40 text-muted-foreground space-y-2 rounded-lg border p-4 text-sm">
                    <p>
                        Gunakan kolom <code className="text-foreground">kode_skema</code>, <code className="text-foreground">kode_unit</code>,{' '}
                        <code className="text-foreground">nama_elemen</code>, dan <code className="text-foreground">pertanyaan</code>. Satu baris
                        berisi satu pertanyaan. Sel skema, unit, dan elemen boleh dikosongkan untuk mengikuti baris di atasnya.
                    </p>
                    <p>
                        Ganti semua teks bertanda <code className="text-foreground">&lt;...&gt;</code> pada template. Skema dan unit harus sudah
                        terdaftar. Pertanyaan baru ditambahkan, yang sudah ada dilewati, dan import tidak menghapus data apa pun.
                    </p>
                    <Button type="button" variant="outline" size="sm" className="mt-1" onClick={() => unduhTemplateElemen()}>
                        <Download />
                        Unduh template
                    </Button>
                </div>

                <PemilihFileImport
                    files={files}
                    onChange={setFiles}
                    disabled={mengirim}
                    keterangan={(file) =>
                        hasil?.sheet
                            .filter((s) => s.file === file.name)
                            .map((s) => (
                                <p key={s.sheet} className="text-muted-foreground text-xs">
                                    {s.sheet}: {s.dipakai ? `${s.jumlahBaris} baris` : 'tidak dipakai'}
                                </p>
                            ))
                    }
                />

                {membaca && (
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <LoaderCircle className="size-4 animate-spin" />
                        Membaca file...
                    </p>
                )}

                {!membaca && masalah.length > 0 && <DaftarMasalahImport masalah={masalah} />}

                {!membaca && hasil && pratinjau.length > 0 && (
                    <div className="space-y-2">
                        <p className="text-sm font-medium">
                            Pratinjau: {pratinjau.length} unit, {pratinjau.reduce((n, u) => n + u.elemen.size, 0)} elemen, {hasil.baris.length}{' '}
                            pertanyaan
                        </p>
                        <div className="max-h-72 divide-y overflow-y-auto rounded-lg border text-sm">
                            {pratinjau.map((u) => (
                                <details key={`${u.skema}|${u.kode}`} className="px-3 py-2">
                                    <summary className="flex cursor-pointer items-center gap-2 select-none">
                                        <span className="font-medium tracking-tight">{u.kode}</span>
                                        <span className="text-muted-foreground min-w-0 flex-1 truncate">{u.skema}</span>
                                        <span className="text-muted-foreground shrink-0 text-xs tabular-nums">{u.elemen.size} elemen</span>
                                    </summary>
                                    <ol className="text-muted-foreground mt-2 list-decimal space-y-0.5 pl-8 text-xs">
                                        {[...u.elemen].map(([nama, jumlah]) => (
                                            <li key={nama}>
                                                <span className="text-foreground font-medium">{nama}</span> &middot; {jumlah} pertanyaan
                                            </li>
                                        ))}
                                    </ol>
                                </details>
                            ))}
                        </div>
                    </div>
                )}

                <DialogFooter className="gap-2">
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={mengirim}>
                        Batal
                    </Button>
                    <Button type="button" onClick={kirim} disabled={!bisaImport || mengirim}>
                        {mengirim && <LoaderCircle className="size-4 animate-spin" />}
                        Import soal
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
