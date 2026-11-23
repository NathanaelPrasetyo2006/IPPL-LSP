import { DaftarMasalahImport, PemilihFileImport } from '@/components/master/file-import';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { bacaFileImport, labelSumber, unduhTemplateImport, type HasilBaca, type JenisSheet, type Masalah } from '@/lib/import-skema';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Download, LoaderCircle } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

interface ImportSkemaDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

const LABEL_JENIS: Record<JenisSheet, string> = {
    gabungan: 'Skema & unit kompetensi',
    skema: 'Skema',
    unit: 'Unit kompetensi',
};

export default function ImportSkemaDialog({ open, onOpenChange }: ImportSkemaDialogProps) {
    const [files, setFiles] = useState<File[]>([]);
    const [hasil, setHasil] = useState<HasilBaca | null>(null);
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

    // File dibaca ulang setiap daftar file berubah, supaya file skema dan file unit saling melengkapi.
    useEffect(() => {
        setErrorServer([]);

        if (files.length === 0) {
            setHasil(null);
            return;
        }

        let batal = false;
        setMembaca(true);

        bacaFileImport(files)
            .then((data) => !batal && setHasil(data))
            .catch(() => {
                if (!batal) {
                    setHasil({
                        skema: [],
                        unit: [],
                        sumberSkema: [],
                        sumberUnit: [],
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

    // Kelompokkan unit per skema untuk pratinjau.
    const pratinjau = useMemo(() => {
        if (!hasil) {
            return [];
        }

        const judul = new Map(hasil.skema.map((s) => [s.nomor, s.judul]));
        const nomor = [...new Set([...hasil.skema.map((s) => s.nomor), ...hasil.unit.map((u) => u.nomor_skema)])];

        return nomor.map((n) => ({
            nomor: n,
            judul: judul.get(n) ?? null,
            unit: hasil.unit.filter((u) => u.nomor_skema === n),
        }));
    }, [hasil]);

    const masalah = [...(hasil?.masalah ?? []), ...errorServer];

    // Masalah isi file diumumkan lewat toast (mulai dari yang paling atas); rincian per baris tetap
    // tercantum di dialog karena bisa puluhan. Error dari server sudah di-toast oleh lib/toast.
    useEffect(() => {
        const masalahFile = hasil?.masalah ?? [];

        if (membaca || masalahFile.length === 0) {
            return;
        }

        const [pertama] = masalahFile;
        toast.error(masalahFile.length > 1 ? `File berisi ${masalahFile.length} masalah.` : 'File berisi 1 masalah.', {
            id: 'import-skema',
            description: `${pertama.sumber ? `${labelSumber(pertama.sumber)}: ` : ''}${pertama.pesan}`,
        });
    }, [hasil, membaca]);
    const bisaImport = hasil !== null && masalah.length === 0 && (hasil.skema.length > 0 || hasil.unit.length > 0) && !membaca;

    const kirim = () => {
        if (!hasil || !bisaImport) {
            return;
        }

        router.post(
            route('master.skema-sertifikasi.import'),
            { skema: hasil.skema, unit: hasil.unit },
            {
                preserveScroll: true,
                onStart: () => setMengirim(true),
                onFinish: () => setMengirim(false),
                onSuccess: () => onOpenChange(false),
                // Error per baris dari server dikembalikan ke letak barisnya di file.
                onError: (errors) =>
                    setErrorServer(
                        Object.entries(errors).map(([kunci, pesan]) => {
                            const [, jenis, indeks] = kunci.match(/^(skema|unit)\.(\d+)\./) ?? [];
                            const sumber = jenis ? (jenis === 'skema' ? hasil.sumberSkema : hasil.sumberUnit)[Number(indeks)] : undefined;

                            return { sumber: sumber ?? null, pesan };
                        }),
                    ),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !mengirim && onOpenChange(value)}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Import Skema & Unit Kompetensi</DialogTitle>
                    <DialogDescription>
                        Unggah file Excel (.xlsx, .xls, .xlsm, .xlsb), OpenDocument (.ods), Numbers, atau CSV/TSV berisi kode dan nama.
                    </DialogDescription>
                </DialogHeader>

                <div className="bg-muted/40 text-muted-foreground space-y-2 rounded-lg border p-4 text-sm">
                    <p>Kolom dibaca dari judulnya, urutan kolom bebas. Data bisa disusun dengan salah satu cara:</p>
                    <ul className="list-disc space-y-1 pl-5">
                        <li>
                            <span className="text-foreground font-medium">Satu file</span>: kolom kode_skema, nama_skema, kode_unit, judul_unit dalam
                            satu sheet (sel skema boleh digabung atau dikosongkan, mengikuti skema di atasnya), atau skema dan unit di sheet berbeda.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Dua file terpisah</span>: file skema (kode_skema, nama_skema) dan file unit
                            (kode_skema, kode_unit, judul_unit). Pilih keduanya sekaligus.
                        </li>
                    </ul>
                    <p>
                        Ganti semua teks bertanda <code className="text-foreground">&lt;...&gt;</code> pada template. Kode yang sudah terdaftar
                        diperbarui namanya, kode baru ditambahkan. Import tidak menghapus data apa pun.
                    </p>
                    <Button type="button" variant="outline" size="sm" className="mt-1" onClick={() => unduhTemplateImport()}>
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
                                    {s.sheet}: {s.jenis ? `${LABEL_JENIS[s.jenis]}, ${s.jumlahBaris} baris` : 'tidak dipakai'}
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
                            Pratinjau: {pratinjau.length} skema, {hasil.unit.length} unit kompetensi
                        </p>
                        <div className="max-h-72 divide-y overflow-y-auto rounded-lg border text-sm">
                            {pratinjau.map((s) => (
                                <details key={s.nomor} className="group px-3 py-2">
                                    <summary className="flex cursor-pointer items-center gap-2 select-none">
                                        <span className="font-medium tracking-tight">{s.nomor}</span>
                                        <span className={cn('min-w-0 flex-1 truncate', !s.judul && 'text-muted-foreground italic')}>
                                            {s.judul ?? 'nama mengikuti data di sistem'}
                                        </span>
                                        <span className="text-muted-foreground shrink-0 text-xs tabular-nums">{s.unit.length} unit</span>
                                    </summary>
                                    {s.unit.length > 0 && (
                                        <ol className="text-muted-foreground mt-2 list-decimal space-y-0.5 pl-8 text-xs">
                                            {s.unit.map((u) => (
                                                <li key={u.kode}>
                                                    <span className="text-foreground font-medium">{u.kode}</span> &middot; {u.judul}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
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
                        Import data
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
