import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { type StatusPeriode } from '@/types';
import { Link } from '@inertiajs/react';
import { Lock, UsersRound } from 'lucide-react';
import { FormEventHandler } from 'react';

export type JadwalFormData = {
    id_periode: string;
    id_skema: string;
    id_tuk: string;
    tanggal: string;
    jam_mulai: string;
    jam_selesai: string;
    kuota: string;
    ruang: string;
    keterangan: string;
};

export interface PeriodeOption {
    id_periode: number;
    nama: string;
    status: StatusPeriode;
    skema: {
        id_skema: number;
        judul: string;
        nomor: string;
        /** TUK tempat skema ini diujikan pada periode tersebut; `siap` = peserta yang siap tetapi belum dijadwalkan. */
        lokasi: { id_tuk: number; nama: string; alamat: string; siap: number }[];
    }[];
}

interface JadwalFormProps {
    data: JadwalFormData;
    setData: <K extends keyof JadwalFormData>(key: K, value: JadwalFormData[K]) => void;
    errors: Partial<Record<keyof JadwalFormData, string>>;
    processing: boolean;
    periodeOptions: PeriodeOption[];
    /** Sudah ditawarkan ke asesor: periode, skema, TUK, tanggal, dan jam tidak boleh diubah. */
    identitasTerkunci?: boolean;
    onSubmit: FormEventHandler;
    submitLabel: string;
    batalHref: string;
}

const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-20 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden md:text-sm';

const today = () => {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

export default function JadwalForm({
    data,
    setData,
    errors,
    processing,
    periodeOptions,
    identitasTerkunci = false,
    onSubmit,
    submitLabel,
    batalHref,
}: JadwalFormProps) {
    const periode = periodeOptions.find((item) => item.id_periode.toString() === data.id_periode);
    const skema = periode?.skema.find((item) => item.id_skema.toString() === data.id_skema);
    const lokasi = skema?.lokasi.find((item) => item.id_tuk.toString() === data.id_tuk);

    // Pilihan bertingkat: mengganti periode/skema mengosongkan pilihan di bawahnya.
    const pilihPeriode = (value: string) => {
        setData('id_periode', value);
        setData('id_skema', '');
        setData('id_tuk', '');
    };

    const pilihSkema = (value: string) => {
        setData('id_skema', value);

        const lokasiSkema = periode?.skema.find((item) => item.id_skema.toString() === value)?.lokasi ?? [];
        setData('id_tuk', lokasiSkema.length === 1 ? lokasiSkema[0].id_tuk.toString() : '');
    };

    return (
        <form onSubmit={onSubmit} className="bg-card max-w-3xl rounded-xl border shadow-xs">
            <div className="space-y-6 p-6">
                {identitasTerkunci && (
                    <p className="bg-muted/60 text-muted-foreground flex items-start gap-2 rounded-lg px-3 py-2 text-sm">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        Jadwal ini sudah ditawarkan ke asesor, sehingga periode, skema, lokasi, tanggal, dan jam tidak dapat diubah. Batalkan
                        penawaran asesor lebih dulu bila perlu mengubahnya.
                    </p>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="id_periode" required>
                        Periode pendaftaran
                    </Label>
                    <Select value={data.id_periode} onValueChange={pilihPeriode} disabled={identitasTerkunci}>
                        <SelectTrigger id="id_periode">
                            <SelectValue placeholder="Pilih periode" />
                        </SelectTrigger>
                        <SelectContent>
                            {periodeOptions.map((item) => (
                                <SelectItem key={item.id_periode} value={item.id_periode.toString()}>
                                    {item.nama}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.id_periode} />
                </div>

                <div className="grid gap-6 md:grid-cols-2">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="id_skema" required>
                            Skema sertifikasi
                        </Label>
                        <Select value={data.id_skema} onValueChange={pilihSkema} disabled={identitasTerkunci || !periode}>
                            <SelectTrigger id="id_skema">
                                <SelectValue placeholder={periode ? 'Pilih skema' : 'Pilih periode dulu'} />
                            </SelectTrigger>
                            <SelectContent>
                                {periode?.skema.map((item) => (
                                    <SelectItem key={item.id_skema} value={item.id_skema.toString()}>
                                        {item.judul}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {skema && <p className="text-muted-foreground text-xs">{skema.nomor}</p>}
                        <InputError message={errors.id_skema} />
                    </div>

                    <div className="grid content-start gap-2">
                        <Label htmlFor="id_tuk" required>
                            Lokasi TUK
                        </Label>
                        <Select value={data.id_tuk} onValueChange={(value) => setData('id_tuk', value)} disabled={identitasTerkunci || !skema}>
                            <SelectTrigger id="id_tuk">
                                <SelectValue placeholder={skema ? 'Pilih lokasi' : 'Pilih skema dulu'} />
                            </SelectTrigger>
                            <SelectContent>
                                {skema?.lokasi.map((item) => (
                                    <SelectItem key={item.id_tuk} value={item.id_tuk.toString()}>
                                        {item.nama}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {lokasi && (
                            <>
                                <p className="text-muted-foreground text-xs">{lokasi.alamat}</p>
                                <p className="flex items-center gap-1.5 text-xs font-medium text-blue-700 dark:text-blue-400">
                                    <UsersRound className="size-3.5" />
                                    {lokasi.siap} peserta siap dijadwalkan di lokasi ini
                                </p>
                            </>
                        )}
                        <InputError message={errors.id_tuk} />
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="tanggal" required>
                            Tanggal uji
                        </Label>
                        <DateInput
                            id="tanggal"
                            value={data.tanggal}
                            min={identitasTerkunci ? undefined : today()}
                            onChange={(e) => setData('tanggal', e.target.value)}
                            disabled={identitasTerkunci}
                            required
                        />
                        <InputError message={errors.tanggal} />
                    </div>

                    <div className="grid content-start gap-2">
                        <Label htmlFor="jam_mulai" required>
                            Jam mulai
                        </Label>
                        <Input
                            id="jam_mulai"
                            type="time"
                            value={data.jam_mulai}
                            onChange={(e) => setData('jam_mulai', e.target.value)}
                            disabled={identitasTerkunci}
                            required
                        />
                        <InputError message={errors.jam_mulai} />
                    </div>

                    <div className="grid content-start gap-2">
                        <Label htmlFor="jam_selesai" required>
                            Jam selesai
                        </Label>
                        <Input
                            id="jam_selesai"
                            type="time"
                            value={data.jam_selesai}
                            onChange={(e) => setData('jam_selesai', e.target.value)}
                            disabled={identitasTerkunci}
                            required
                        />
                        <InputError message={errors.jam_selesai} />
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="kuota" required>
                            Kuota peserta
                        </Label>
                        <Input
                            id="kuota"
                            type="number"
                            min={1}
                            max={500}
                            value={data.kuota}
                            onChange={(e) => setData('kuota', e.target.value)}
                            required
                            placeholder="Contoh: 20"
                        />
                        <InputError message={errors.kuota} />
                    </div>

                    <div className="grid content-start gap-2 md:col-span-2">
                        <Label htmlFor="ruang">Ruang</Label>
                        <Input
                            id="ruang"
                            value={data.ruang}
                            onChange={(e) => setData('ruang', e.target.value)}
                            maxLength={100}
                            autoComplete="off"
                            placeholder="Contoh: Lab Komputer 2, Lantai 3"
                        />
                        <p className="text-muted-foreground text-xs">Boleh diisi menyusul, sebelum jadwal ditetapkan.</p>
                        <InputError message={errors.ruang} />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="keterangan">Keterangan untuk peserta</Label>
                    <textarea
                        id="keterangan"
                        className={textareaClass}
                        value={data.keterangan}
                        onChange={(e) => setData('keterangan', e.target.value)}
                        maxLength={1000}
                        placeholder="Contoh: Peserta membawa laptop dan alat tulis sendiri."
                    />
                    <InputError message={errors.keterangan} />
                </div>
            </div>

            <div className="flex justify-end gap-2 border-t px-6 py-4">
                <Button variant="outline" asChild>
                    <Link href={batalHref}>Batal</Link>
                </Button>
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}
