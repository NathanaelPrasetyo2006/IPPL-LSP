import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type ElemenForm, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, LoaderCircle, Plus, Save, Trash2, X } from 'lucide-react';
import { FormEventHandler, useRef } from 'react';

interface ElemenPageProps {
    unit: {
        id_unit_kompetensi: number;
        ulid: string;
        kode: string;
        judul: string;
        skema: { ulid: string; judul: string; nomor: string } | null;
    };
    elemen: ElemenForm[];
    batas: { elemen: number; pertanyaan: number };
}

/** Elemen di layar diberi kunci lokal supaya React tidak tertukar saat urutan diubah. */
type ElemenLokal = ElemenForm & { kunci: number };

type FormElemen = { elemen: ElemenLokal[] };

const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-10 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden md:text-sm';

export default function ElemenKompetensi({ unit, elemen, batas }: ElemenPageProps) {
    const { flash } = usePage<SharedData>().props;
    const kunciBerikut = useRef(elemen.length);

    const form = useForm<FormElemen>({
        elemen: elemen.length > 0 ? elemen.map((e, i) => ({ ...e, kunci: i })) : [{ id_elemen: null, nama: '', pertanyaan: [''], kunci: 0 }],
    });
    const errors = form.errors as Record<string, string | undefined>;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master/skema-sertifikasi' },
        { title: 'Skema Sertifikasi', href: '/master/skema-sertifikasi' },
        { title: `Elemen ${unit.kode}`, href: '#' },
    ];

    const ubahElemen = (index: number, isi: Partial<ElemenLokal>) =>
        form.setData(
            'elemen',
            form.data.elemen.map((e, i) => (i === index ? { ...e, ...isi } : e)),
        );

    const tambahElemen = () =>
        form.setData('elemen', [...form.data.elemen, { id_elemen: null, nama: '', pertanyaan: [''], kunci: ++kunciBerikut.current }]);

    const pindahElemen = (index: number, arah: -1 | 1) => {
        const daftar = [...form.data.elemen];
        [daftar[index], daftar[index + arah]] = [daftar[index + arah], daftar[index]];
        form.setData('elemen', daftar);
    };

    const hapusElemen = (index: number) =>
        form.setData(
            'elemen',
            form.data.elemen.filter((_, i) => i !== index),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        // Kunci lokal dan penanda "terpakai" tidak perlu dikirim; pertanyaan kosong dibuang server.
        form.transform((data) => ({
            elemen: data.elemen.map((item) => ({ id_elemen: item.id_elemen, nama: item.nama, pertanyaan: item.pertanyaan })),
        }));
        form.put(route('master.unit-kompetensi.elemen.update', unit.ulid), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Elemen ${unit.kode}`} />

            <form id="form-elemen" onSubmit={submit} className="flex flex-col gap-6 p-4 pb-28 md:p-6 md:pb-28">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p className="text-muted-foreground text-sm">
                            {unit.skema?.judul} · <span className="font-mono">{unit.skema?.nomor}</span>
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">{unit.judul}</h1>
                        <p className="text-muted-foreground mt-1 font-mono text-sm">{unit.kode}</p>
                        <p className="text-muted-foreground mt-3 max-w-3xl text-sm">
                            Elemen dan daftar pertanyaan ini dipakai pada formulir Asesmen Mandiri (FR-APL-02). Peserta menilai dirinya K/BK per
                            elemen. Nomor elemen (1, 2, …) dan pertanyaan (1.1, 1.2, …) dibuat otomatis sesuai urutan, jadi nomor yang ikut ditempel
                            dari dokumen akan dibuang.
                        </p>
                    </div>

                    <Button variant="outline" asChild className="shrink-0">
                        <Link href={route('master.skema-sertifikasi.index')}>
                            <ArrowLeft />
                            Kembali
                        </Link>
                    </Button>
                </div>

                {flash.success && (
                    <Alert className="border-emerald-500/40 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {flash.error && (
                    <Alert variant="destructive">
                        <AlertDescription>{flash.error}</AlertDescription>
                    </Alert>
                )}

                <InputError message={errors.elemen} />

                {form.data.elemen.length === 0 && (
                    <p className="bg-card text-muted-foreground rounded-xl border p-6 text-sm shadow-xs">
                        Belum ada elemen. Peserta belum bisa mengisi APL-02 skema ini sampai setiap unit punya elemen.
                    </p>
                )}

                {form.data.elemen.map((item, index) => {
                    const idNama = `elemen-${item.kunci}-nama`;

                    return (
                        <section key={item.kunci} className="bg-card rounded-xl border shadow-xs">
                            <div className="flex items-center justify-between gap-3 border-b px-5 py-3">
                                <h2 className="font-semibold">Elemen {index + 1}</h2>

                                <div className="flex gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        title="Naikkan"
                                        disabled={index === 0}
                                        onClick={() => pindahElemen(index, -1)}
                                    >
                                        <ArrowUp />
                                        <span className="sr-only">Naikkan elemen {index + 1}</span>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        title="Turunkan"
                                        disabled={index === form.data.elemen.length - 1}
                                        onClick={() => pindahElemen(index, 1)}
                                    >
                                        <ArrowDown />
                                        <span className="sr-only">Turunkan elemen {index + 1}</span>
                                    </Button>
                                    {/* span menjaga tooltip tetap muncul walau tombolnya nonaktif. */}
                                    <span title={item.terpakai ? 'Sudah dijawab pada APL-02 yang terkirim, tidak bisa dihapus' : 'Hapus elemen'}>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-8 text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                            disabled={item.terpakai}
                                            onClick={() => hapusElemen(index)}
                                        >
                                            <Trash2 />
                                            <span className="sr-only">Hapus elemen {index + 1}</span>
                                        </Button>
                                    </span>
                                </div>
                            </div>

                            <div className="grid gap-5 p-5">
                                <div className="grid gap-2">
                                    <Label htmlFor={idNama} required>
                                        Nama elemen
                                    </Label>
                                    <Input
                                        id={idNama}
                                        value={item.nama}
                                        maxLength={255}
                                        onChange={(e) => ubahElemen(index, { nama: e.target.value })}
                                        placeholder="Contoh: Melaksanakan peraturan perundangan Sistem Manajemen Keselamatan Kerja (SMK3)"
                                    />
                                    <InputError message={errors[`elemen.${index}.nama`]} />
                                </div>

                                <div className="grid gap-2">
                                    <Label required>Daftar pertanyaan</Label>

                                    <ol className="grid gap-2">
                                        {item.pertanyaan.map((teks, nomor) => (
                                            <li key={nomor} className="grid gap-1">
                                                <div className="flex items-start gap-2">
                                                    <span className="text-muted-foreground w-10 shrink-0 pt-2.5 text-right font-mono text-xs tabular-nums">
                                                        {index + 1}.{nomor + 1}
                                                    </span>
                                                    <textarea
                                                        rows={2}
                                                        maxLength={2000}
                                                        value={teks}
                                                        aria-label={`Pertanyaan ${index + 1}.${nomor + 1}`}
                                                        onChange={(e) =>
                                                            ubahElemen(index, {
                                                                pertanyaan: item.pertanyaan.map((p, i) => (i === nomor ? e.target.value : p)),
                                                            })
                                                        }
                                                        className={cn(
                                                            textareaClass,
                                                            errors[`elemen.${index}.pertanyaan.${nomor}`] && 'border-red-500',
                                                        )}
                                                        placeholder="Apakah anda dapat ..."
                                                    />
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="mt-0.5 size-8 shrink-0"
                                                        title="Hapus pertanyaan"
                                                        disabled={item.pertanyaan.length === 1}
                                                        onClick={() =>
                                                            ubahElemen(index, { pertanyaan: item.pertanyaan.filter((_, i) => i !== nomor) })
                                                        }
                                                    >
                                                        <X />
                                                        <span className="sr-only">
                                                            Hapus pertanyaan {index + 1}.{nomor + 1}
                                                        </span>
                                                    </Button>
                                                </div>
                                                <InputError message={errors[`elemen.${index}.pertanyaan.${nomor}`]} className="ml-12" />
                                            </li>
                                        ))}
                                    </ol>

                                    <InputError message={errors[`elemen.${index}.pertanyaan`]} />

                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="ml-12 justify-self-start"
                                        disabled={item.pertanyaan.length >= batas.pertanyaan}
                                        onClick={() => ubahElemen(index, { pertanyaan: [...item.pertanyaan, ''] })}
                                    >
                                        <Plus />
                                        Tambah pertanyaan
                                    </Button>
                                </div>
                            </div>
                        </section>
                    );
                })}

                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start"
                    onClick={tambahElemen}
                    disabled={form.data.elemen.length >= batas.elemen}
                >
                    <Plus />
                    Tambah elemen
                </Button>
            </form>

            <div className="bg-background/95 supports-backdrop-filter:bg-background/80 sticky bottom-0 z-10 border-t backdrop-blur">
                <div className="flex items-center justify-between gap-3 px-4 py-3 md:px-6">
                    <p className="text-muted-foreground text-sm">
                        {form.data.elemen.length} elemen ·{' '}
                        {form.data.elemen.reduce((jumlah, e) => jumlah + e.pertanyaan.filter((p) => p.trim()).length, 0)} pertanyaan
                        {form.isDirty && <span className="text-amber-600"> · belum disimpan</span>}
                    </p>

                    <Button type="submit" form="form-elemen" disabled={form.processing}>
                        {form.processing ? <LoaderCircle className="animate-spin" /> : <Save />}
                        Simpan
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
