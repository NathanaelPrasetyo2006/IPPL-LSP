import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { type PilihanTuk } from '@/types';
import { Link } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { FormEventHandler } from 'react';

export type PetugasTukFormData = {
    nama: string;
    id_tuk: string;
    no_telp: string;
    email: string;
};

interface PetugasTukFormProps {
    data: PetugasTukFormData;
    setData: (key: keyof PetugasTukFormData, value: string) => void;
    errors: Partial<Record<keyof PetugasTukFormData, string>>;
    processing: boolean;
    onSubmit: FormEventHandler;
    submitLabel: string;
    pilihanTuk: PilihanTuk[];
    /** Keterangan alur aktivasi di bawah form. */
    notice?: React.ReactNode;
}

export default function PetugasTukForm({ data, setData, errors, processing, onSubmit, submitLabel, pilihanTuk, notice }: PetugasTukFormProps) {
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

                    <div className="grid gap-2">
                        <Label htmlFor="id_tuk" required>
                            TUK
                        </Label>

                        <Select value={data.id_tuk} onValueChange={(value) => setData('id_tuk', value)}>
                            <SelectTrigger id="id_tuk" aria-invalid={errors.id_tuk ? true : undefined}>
                                <SelectValue placeholder={pilihanTuk.length > 0 ? 'Pilih TUK' : 'Belum ada TUK'} />
                            </SelectTrigger>
                            <SelectContent>
                                {pilihanTuk.map((tuk) => (
                                    <SelectItem key={tuk.id_tuk} value={String(tuk.id_tuk)}>
                                        {tuk.nama}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <p className="text-muted-foreground text-xs">
                            Petugas hanya bisa membuka jadwal dan mencatat presensi di TUK ini. Pindahkan ke TUK lain bila ada yang kekurangan
                            petugas.
                        </p>

                        <InputError message={errors.id_tuk} />
                    </div>
                </div>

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
