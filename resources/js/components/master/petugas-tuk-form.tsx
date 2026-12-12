import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type PilihanTuk } from '@/types';
import { Link } from '@inertiajs/react';
import { MailCheck, Search } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

export type PetugasTukFormData = {
    nama: string;
    /** Id TUK yang dipegang petugas; minimal satu. */
    tuk: number[];
    no_telp: string;
    email: string;
};

interface PetugasTukFormProps {
    data: PetugasTukFormData;
    setData: <K extends keyof PetugasTukFormData>(key: K, value: PetugasTukFormData[K]) => void;
    /** Galat per TUK (mis. "tuk.0") ikut ditampilkan di bawah daftar TUK. */
    errors: Partial<Record<string, string>>;
    processing: boolean;
    onSubmit: FormEventHandler;
    submitLabel: string;
    pilihanTuk: PilihanTuk[];
    /** Keterangan alur aktivasi di bawah form. */
    notice?: React.ReactNode;
}

export default function PetugasTukForm({ data, setData, errors, processing, onSubmit, submitLabel, pilihanTuk, notice }: PetugasTukFormProps) {
    const [cariTuk, setCariTuk] = useState('');

    const tukTampil = useMemo(() => {
        const kata = cariTuk.trim().toLowerCase();

        return kata ? pilihanTuk.filter((tuk) => tuk.nama.toLowerCase().includes(kata)) : pilihanTuk;
    }, [pilihanTuk, cariTuk]);

    const galatTuk = errors.tuk ?? Object.entries(errors).find(([kunci]) => kunci.startsWith('tuk.'))?.[1];

    const aturTuk = (idTuk: number, dipilih: boolean) => {
        setData('tuk', dipilih ? [...data.tuk, idTuk] : data.tuk.filter((id) => id !== idTuk));
    };

    return (
        <form onSubmit={onSubmit} className="bg-card max-w-3xl rounded-xl border shadow-xs">
            <div className="space-y-6 p-6">
                <div className="grid gap-6 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="nama" required>
                            Nama petugas
                        </Label>

                        <Input
                            id="nama"
                            value={data.nama}
                            onChange={(e) => setData('nama', e.target.value)}
                            required
                            autoFocus
                            autoComplete="off"
                            placeholder="Nama lengkap"
                        />

                        <InputError message={errors.nama} />
                    </div>
                </div>

                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm leading-none font-medium">
                        TUK yang dipegang <span className="text-destructive">*</span>
                    </legend>

                    {pilihanTuk.length > 6 && (
                        <div className="relative">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                value={cariTuk}
                                onChange={(e) => setCariTuk(e.target.value)}
                                placeholder="Cari TUK..."
                                className="pl-9"
                                aria-label="Cari TUK"
                            />
                        </div>
                    )}

                    <div className="max-h-64 overflow-y-auto rounded-lg border">
                        {pilihanTuk.length === 0 && <p className="text-muted-foreground p-4 text-sm">Belum ada TUK. Tambahkan TUK lebih dulu.</p>}
                        {pilihanTuk.length > 0 && tukTampil.length === 0 && (
                            <p className="text-muted-foreground p-4 text-sm">Tidak ada TUK yang cocok.</p>
                        )}
                        <ul className="divide-y">
                            {tukTampil.map((tuk) => {
                                const id = `tuk-${tuk.id_tuk}`;

                                return (
                                    <li key={tuk.id_tuk}>
                                        <label htmlFor={id} className="hover:bg-muted/50 flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm">
                                            <Checkbox
                                                id={id}
                                                checked={data.tuk.includes(tuk.id_tuk)}
                                                onCheckedChange={(checked) => aturTuk(tuk.id_tuk, checked === true)}
                                            />
                                            {tuk.nama}
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>

                    <p className="text-muted-foreground text-xs">
                        {data.tuk.length > 0 ? `${data.tuk.length} TUK dipilih. ` : ''}
                        Petugas hanya bisa membuka jadwal dan mencatat presensi di TUK yang dipilih. Satu petugas boleh memegang beberapa TUK yang
                        jadwalnya tidak bersamaan.
                    </p>

                    <InputError message={galatTuk} />
                </fieldset>

                <div className="grid gap-6 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="email" required>
                            Email
                        </Label>

                        <Input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                            autoComplete="off"
                            placeholder="petugas@lsp.example.id"
                        />

                        <p className="text-muted-foreground text-xs">Dipakai untuk login; password sementara & link verifikasi dikirim ke sini.</p>

                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="no_telp">No. telepon</Label>

                        <Input
                            id="no_telp"
                            type="tel"
                            inputMode="tel"
                            value={data.no_telp}
                            onChange={(e) => setData('no_telp', e.target.value)}
                            autoComplete="off"
                            placeholder="Contoh: 081234567890"
                        />

                        <p className="text-muted-foreground text-xs">Opsional, untuk dihubungi admin pada hari pelaksanaan.</p>

                        <InputError message={errors.no_telp} />
                    </div>
                </div>

                {notice && (
                    <div className="flex items-start gap-3 rounded-lg border border-sky-500/30 bg-sky-50 p-3 dark:bg-sky-950/40">
                        <MailCheck className="mt-0.5 size-4 shrink-0 text-sky-600 dark:text-sky-400" />
                        <div className="text-sm text-sky-800 dark:text-sky-300">{notice}</div>
                    </div>
                )}
            </div>

            <div className="bg-muted/30 flex items-center gap-3 rounded-b-xl border-t px-6 py-4">
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>

                <Button type="button" variant="outline" asChild>
                    <Link href={route('master.petugas-tuk.index')}>Batal</Link>
                </Button>
            </div>
        </form>
    );
}
