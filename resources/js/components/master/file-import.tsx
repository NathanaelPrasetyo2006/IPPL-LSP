import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FORMAT_DITERIMA, labelSumber, MAKS_FILE, MAKS_UKURAN_MB, type Masalah } from '@/lib/import-skema';
import { cn } from '@/lib/utils';
import { FileSpreadsheet, Upload, X } from 'lucide-react';
import { type ReactNode, useRef, useState } from 'react';
import { toast } from 'sonner';

interface PemilihFileImportProps {
    files: File[];
    onChange: (files: File[]) => void;
    disabled?: boolean;
    /** Keterangan di bawah nama file, mis. isi tiap sheet. */
    keterangan?: (file: File) => ReactNode;
}

/** Area pilih/seret file beserta daftar file terpilih untuk dialog import. */
export function PemilihFileImport({ files, onChange, disabled = false, keterangan }: PemilihFileImportProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [seret, setSeret] = useState(false);

    const tambahFile = (daftar: FileList | null) => {
        if (!daftar) {
            return;
        }

        const baru = [...daftar];
        const terlaluBesar = baru.filter((file) => file.size > MAKS_UKURAN_MB * 1024 * 1024);
        const dipakai = baru.filter((file) => !terlaluBesar.includes(file));

        // File bernama sama dianggap pengganti file sebelumnya.
        const gabung = [...files.filter((file) => !dipakai.some((b) => b.name === file.name)), ...dipakai];

        onChange(gabung.slice(0, MAKS_FILE));

        terlaluBesar.forEach((file) => toast.error(`${file.name} melebihi ${MAKS_UKURAN_MB} MB.`));
        gabung.slice(MAKS_FILE).forEach((file) => toast.error(`${file.name} tidak dipakai karena maksimal ${MAKS_FILE} file.`));

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    return (
        <>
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
                    {files.map((file) => (
                        <li key={file.name} className="flex items-start gap-3 px-3 py-2">
                            <FileSpreadsheet className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">{file.name}</p>
                                {keterangan?.(file)}
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-7"
                                onClick={() => onChange(files.filter((f) => f.name !== file.name))}
                                disabled={disabled}
                            >
                                <X />
                                <span className="sr-only">Hapus {file.name}</span>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

const MAKS_MASALAH_TAMPIL = 30;

/** Rincian masalah per baris file. */
export function DaftarMasalahImport({ masalah }: { masalah: Masalah[] }) {
    return (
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
                {masalah.length > MAKS_MASALAH_TAMPIL && <p className="mt-2">...dan {masalah.length - MAKS_MASALAH_TAMPIL} masalah lainnya.</p>}
            </AlertDescription>
        </Alert>
    );
}
