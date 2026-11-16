import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    bacaFileImport,
    FORMAT_DITERIMA,
    labelSumber,
    MAKS_FILE,
    MAKS_UKURAN_MB,
    unduhTemplateImport,
    type HasilBaca,
    type JenisSheet,
    type Masalah,
} from '@/lib/import-skema';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, LoaderCircle, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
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

const MAKS_MASALAH_TAMPIL = 30;

export default function ImportSkemaDialog({ open, onOpenChange }: ImportSkemaDialogProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [hasil, setHasil] = useState<HasilBaca | null>(null);
    const [membaca, setMembaca] = useState(false);
    const [mengirim, setMengirim] = useState(false);
    const [errorServer, setErrorServer] = useState<Masalah[]>([]);
    const [seret, setSeret] = useState(false);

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

    const tambahFile = (daftar: FileList | null) => {
        if (!daftar) {
            return;
        }

        const baru = [...daftar];
        const terlaluBesar = baru.filter((file) => file.size > MAKS_UKURAN_MB * 1024 * 1024);
        const dipakai = baru.filter((file) => !terlaluBesar.includes(file));

        // File bernama sama dianggap pengganti file sebelumnya.
        const gabung = [...files.filter((file) => !dipakai.some((b) => b.name === file.name)), ...dipakai];

        setFiles(gabung.slice(0, MAKS_FILE));

        terlaluBesar.forEach((file) => toast.error(`${file.name} melebihi ${MAKS_UKURAN_MB} MB.`));
        gabung.slice(MAKS_FILE).forEach((file) => toast.error(`${file.name} tidak dipakai karena maksimal ${MAKS_FILE} file.`));

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    const hapusFile = (nama: string) => setFiles((lama) => lama.filter((file) => file.name !== nama));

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
                            <span className="text-foreground font-medium">Satu file</span>: kolom Kode Skema, Nama Skema, Kode Unit, Judul Unit dalam
                            satu sheet (sel skema boleh digabung atau dikosongkan, mengikuti skema di atasnya), atau skema dan unit di sheet berbeda.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Dua file terpisah</span>: file skema (Kode Skema, Nama Skema) dan file unit
                            (Kode Skema, Kode Unit, Judul Unit). Pilih keduanya sekaligus.
                        </li>
                    </ul>
                    <p>Kode yang sudah terdaftar diperbarui namanya, kode baru ditambahkan. Import tidak menghapus data apa pun.</p>
                    <Button type="button" variant="outline" size="sm" className="mt-1" onClick={() => unduhTemplateImport()}>
                        <Download />
                        Unduh template
                    </Button>
                </div>

                <label
                    onDragOver={(e) => {
                        e.preventDefault();
                        setSeret(true);
                    }}
                    onDragLeave={() => setSeret(false)}
                    onDrop={(e) => {
                        e.preventDefault();
                        setSeret(false);
                        tambahFile(e.dataTransfer.files);
                    }}
                    className={cn(
                        'hover:bg-muted/40 flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed p-6 text-center text-sm transition-colors',
                        seret && 'border-primary bg-muted/40',
                    )}
                >
                    <Upload className="text-muted-foreground size-6" />
                    <span className="font-medium">Klik untuk memilih file atau seret file ke sini</span>
                    <span className="text-muted-foreground text-xs">
                        Maksimal {MAKS_FILE} file, masing-masing {MAKS_UKURAN_MB} MB
                    </span>
                    <input
                        ref={inputRef}
                        type="file"
                        multiple
                        accept={FORMAT_DITERIMA}
                        className="sr-only"
                        onChange={(e) => tambahFile(e.target.files)}
                    />
                </label>

                {files.length > 0 && (
                    <ul className="divide-y rounded-lg border text-sm">
                        {files.map((file) => {
                            const sheet = hasil?.sheet.filter((s) => s.file === file.name) ?? [];

                            return (
                                <li key={file.name} className="flex items-start gap-3 px-3 py-2">
                                    <FileSpreadsheet className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">{file.name}</p>
                                        {sheet.map((s) => (
                                            <p key={s.sheet} className="text-muted-foreground text-xs">
                                                {s.sheet}: {s.jenis ? `${LABEL_JENIS[s.jenis]}, ${s.jumlahBaris} baris` : 'tidak dipakai'}
                                            </p>
                                        ))}
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-7"
                                        onClick={() => hapusFile(file.name)}
                                        disabled={mengirim}
                                    >
                                        <X />
                                        <span className="sr-only">Hapus {file.name}</span>
                                    </Button>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {membaca && (
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <LoaderCircle className="size-4 animate-spin" />
                        Membaca file...
                    </p>
                )}

                {!membaca && masalah.length > 0 && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            <p className="font-medium">Perbaiki {masalah.length} masalah berikut di file, lalu pilih ulang filenya:</p>
                            <ul className="mt-2 list-disc space-y-1 pl-5">
                                {masalah.slice(0, MAKS_MASALAH_TAMPIL).map((m, index) => (
                                    <li key={index}>
                                        {m.sumber && <span className="font-medium">{labelSumber(m.sumber)}: </span>}
                                        {m.pesan}
                                    </li>
                                ))}
                            </ul>
                            {masalah.length > MAKS_MASALAH_TAMPIL && (
                                <p className="mt-2">...dan {masalah.length - MAKS_MASALAH_TAMPIL} masalah lainnya.</p>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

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
