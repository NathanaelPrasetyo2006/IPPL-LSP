import InputError from '@/components/input-error';
import { Panel } from '@/components/pendaftaran/permohonan-detail';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type Apl02Elemen, type Apl02Formulir, type Apl02Jawaban, type BreadcrumbItem, type PenilaianApl02, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, Clock, IdCard, LoaderCircle, Save, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Apl02Props extends Apl02Formulir {
    /** asesi: pemilik permohonan; admin: melihat APL-02 yang sudah dikirim. */
    mode: 'asesi' | 'admin';
    bisaUbah: boolean;
    maksBukti: number;
}

// Type alias (bukan interface) supaya bisa dipakai sebagai data useForm.
type JawabanForm = {
    penilaian: PenilaianApl02 | null;
    bukti: string;
};

type FormApl02 = {
    jawaban: Record<string, JawabanForm>;
    pernyataan: boolean;
};

const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-16 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-70 md:text-sm';

const PILIHAN: { nilai: PenilaianApl02; label: string; keterangan: string; aktif: string }[] = [
    { nilai: 'K', label: 'K', keterangan: 'Kompeten', aktif: 'border-emerald-600 bg-emerald-600 text-white' },
    { nilai: 'BK', label: 'BK', keterangan: 'Belum kompeten', aktif: 'border-red-600 bg-red-600 text-white' },
];

function KepalaFormulir({ kepala }: { kepala: Apl02Formulir['kepala'] }) {
    const baris: [string, React.ReactNode][] = [
        [
            'Skema sertifikasi',
            <>
                <span className="font-medium">{kepala.skema.judul}</span>
                <span className="text-muted-foreground block font-mono text-xs">{kepala.skema.nomor}</span>
            </>,
        ],
        ['TUK', kepala.tuk ?? '-'],
        ['Nama asesor', kepala.asesor ? `${kepala.asesor}${kepala.no_reg_asesor ? ` (${kepala.no_reg_asesor})` : ''}` : 'Ditetapkan admin LSP'],
        ['Nama peserta', `${kepala.peserta} (${kepala.kode_asesi})`],
        ['Tanggal asesmen', kepala.tanggal ?? 'Dijadwalkan admin LSP'],
    ];

    return (
        <dl className="divide-y text-sm">
            {baris.map(([label, nilai]) => (
                <div key={label} className="grid gap-1 py-2 first:pt-0 last:pb-0 sm:grid-cols-[11rem_1fr] sm:gap-3">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd>{nilai}</dd>
                </div>
            ))}
        </dl>
    );
}

interface ElemenRowProps {
    elemen: Apl02Elemen;
    jawaban: JawabanForm;
    asesor: Apl02Jawaban | undefined;
    bisaUbah: boolean;
    maksBukti: number;
    error?: string;
    errorBukti?: string;
    onChange: (jawaban: JawabanForm) => void;
}

function ElemenRow({ elemen, jawaban, asesor, bisaUbah, maksBukti, error, errorBukti, onChange }: ElemenRowProps) {
    const idBukti = `bukti-${elemen.id_elemen}`;

    return (
        <li className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_17rem] lg:gap-6">
            <div className="min-w-0">
                <p className="font-medium">
                    {elemen.nomor}. {elemen.nama}
                </p>
                <ol className="text-muted-foreground mt-2 space-y-1.5 text-sm">
                    {elemen.pertanyaan.map((p) => (
                        <li key={p.nomor} className="flex gap-2">
                            <span className="text-foreground shrink-0 font-mono text-xs leading-5 tabular-nums">{p.nomor}</span>
                            <span>{p.teks_pertanyaan}</span>
                        </li>
                    ))}
                </ol>
            </div>

            <div className="grid content-start gap-3">
                <div>
                    <p className="mb-1.5 text-xs font-medium">Penilaian {bisaUbah && <span className="text-red-600">*</span>}</p>
                    <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label={`Penilaian elemen ${elemen.nomor}`}>
                        {PILIHAN.map((pilihan) => {
                            const dipilih = jawaban.penilaian === pilihan.nilai;

                            return (
                                <button
                                    key={pilihan.nilai}
                                    type="button"
                                    role="radio"
                                    aria-checked={dipilih}
                                    disabled={!bisaUbah}
                                    onClick={() => onChange({ ...jawaban, penilaian: pilihan.nilai })}
                                    className={cn(
                                        'flex flex-col items-center rounded-lg border px-2 py-1.5 text-sm transition-colors disabled:cursor-default',
                                        dipilih ? pilihan.aktif : 'hover:bg-muted/60 enabled:cursor-pointer',
                                        !dipilih && !bisaUbah && 'opacity-50',
                                        error && !dipilih && 'border-red-500',
                                    )}
                                >
                                    <span className="font-semibold">{pilihan.label}</span>
                                    <span className={cn('text-[11px]', !dipilih && 'text-muted-foreground')}>{pilihan.keterangan}</span>
                                </button>
                            );
                        })}
                    </div>
                    <InputError message={error} className="mt-1.5" />
                </div>

                <div>
                    <label htmlFor={idBukti} className="mb-1.5 block text-xs font-medium">
                        Bukti kompetensi
                    </label>
                    {bisaUbah ? (
                        <>
                            <textarea
                                id={idBukti}
                                rows={2}
                                maxLength={maksBukti}
                                value={jawaban.bukti}
                                onChange={(e) => onChange({ ...jawaban, bukti: e.target.value })}
                                className={cn(textareaClass, errorBukti && 'border-red-500')}
                                placeholder="Mis. sertifikat pelatihan, laporan proyek, surat keterangan kerja"
                            />
                            <InputError message={errorBukti} className="mt-1.5" />
                        </>
                    ) : (
                        <p className={cn('text-sm whitespace-pre-line', !jawaban.bukti && 'text-muted-foreground')}>{jawaban.bukti || '-'}</p>
                    )}
                </div>

                {!bisaUbah && (
                    <div className="text-muted-foreground flex items-center gap-1.5 text-xs">
                        <span>Diisi asesor:</span>
                        {(['v', 'a', 't', 'm'] as const).map((kolom) => (
                            <span
                                key={kolom}
                                className={cn(
                                    'flex size-5 items-center justify-center rounded border font-semibold uppercase',
                                    asesor?.[kolom] && 'border-emerald-600 bg-emerald-600 text-white',
                                )}
                                title={{ v: 'Valid', a: 'Asli', t: 'Terkini', m: 'Memadai' }[kolom]}
                            >
                                {kolom}
                            </span>
                        ))}
                    </div>
                )}
            </div>
        </li>
    );
}

export default function Apl02(props: Apl02Props) {
    const { permohonan, kepala, unit, jawaban, status, diajukan_pada, rekomendasi, kartu, unit_belum_siap, mode, bisaUbah, maksBukti } = props;
    const { flash } = usePage<SharedData>().props;

    const semuaElemen = unit.flatMap((u) => u.elemen);

    const form = useForm<FormApl02>({
        jawaban: Object.fromEntries(
            semuaElemen.map((e) => [e.id_elemen, { penilaian: jawaban[e.id_elemen]?.penilaian ?? null, bukti: jawaban[e.id_elemen]?.bukti ?? '' }]),
        ),
        pernyataan: false,
    });

    const [konfirmasi, setKonfirmasi] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;

    const terisi = semuaElemen.filter((e) => form.data.jawaban[e.id_elemen]?.penilaian).length;
    const jumlahBk = semuaElemen.filter((e) => form.data.jawaban[e.id_elemen]?.penilaian === 'BK').length;

    const simpan = (kirim: boolean) => {
        form.transform((data) => ({ ...data, kirim }));
        form.post(route('sertifikasi.apl-02.store', permohonan.ulid), {
            preserveScroll: true,
            onSuccess: () => setKonfirmasi(false),
            // Error per elemen ditampilkan di formulir; dialog ditutup supaya isian yang salah terlihat.
            onError: (e) => Object.keys(e).some((kunci) => kunci !== 'pernyataan') && setKonfirmasi(false),
        });
    };

    const breadcrumbs: BreadcrumbItem[] =
        mode === 'admin'
            ? [
                  { title: 'Verifikasi APL-01', href: '/pendaftaran/verifikasi' },
                  { title: permohonan.nomor, href: route('pendaftaran.verifikasi.show', permohonan.ulid) },
                  { title: 'APL-02', href: '#' },
              ]
            : [
                  { title: 'Pendaftaran Sertifikasi', href: '/sertifikasi' },
                  { title: permohonan.nomor, href: route('sertifikasi.show', permohonan.ulid) },
                  { title: 'Asesmen Mandiri', href: '#' },
              ];

    const kembali = mode === 'admin' ? route('pendaftaran.verifikasi.show', permohonan.ulid) : route('sertifikasi.show', permohonan.ulid);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`APL-02 ${permohonan.nomor}`} />

            <div className={cn('flex flex-col gap-6 p-4 md:p-6', bisaUbah && 'pb-28')}>
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p className="text-muted-foreground font-mono text-sm">FR-APL-02 · {permohonan.nomor}</p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Asesmen Mandiri</h1>
                        <div className="text-muted-foreground mt-2 flex flex-wrap items-center gap-2 text-sm">
                            {status === 'terkirim' ? (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-600/20 ring-inset dark:bg-emerald-950/50 dark:text-emerald-400">
                                    <CircleCheck className="size-3" />
                                    Terkirim
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-amber-600/20 ring-inset dark:bg-amber-950/50 dark:text-amber-400">
                                    <Clock className="size-3" />
                                    {status === 'draf' ? 'Draf' : 'Belum diisi'}
                                </span>
                            )}
                            {diajukan_pada && <span>Dikirim {diajukan_pada}</span>}
                        </div>
                    </div>

                    <div className="flex shrink-0 gap-2">
                        {mode === 'asesi' && kartu && (
                            <Button asChild>
                                <Link href={route('sertifikasi.kartu', permohonan.ulid)}>
                                    <IdCard />
                                    E-ID Card
                                </Link>
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={kembali}>
                                <ArrowLeft />
                                Kembali
                            </Link>
                        </Button>
                    </div>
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

                {status !== 'terkirim' && unit_belum_siap.length > 0 && (
                    <Alert className="border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <TriangleAlert className="size-4" />
                        <AlertDescription>
                            Daftar pertanyaan asesmen mandiri untuk unit {unit_belum_siap.join(', ')} belum disiapkan admin LSP. Formulir bisa diisi
                            setelah lengkap; Anda akan melihatnya di halaman ini.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <Panel title="Identitas Asesmen">
                        <KepalaFormulir kepala={kepala} />
                    </Panel>

                    {mode === 'asesi' && bisaUbah && (
                        <Panel title="Petunjuk Pengisian">
                            <ol className="text-muted-foreground list-decimal space-y-1.5 pl-4 text-sm">
                                <li>Pelajari elemen dan pertanyaan setiap unit kompetensi.</li>
                                <li>
                                    Pilih <b className="text-foreground">K</b> bila Anda menilai diri sudah kompeten, atau{' '}
                                    <b className="text-foreground">BK</b> bila belum.
                                </li>
                                <li>Tuliskan bukti kompetensi yang relevan untuk elemen yang Anda nilai K.</li>
                                <li>Simpan draf kapan saja; setelah dikirim, isian tidak bisa diubah dan E-ID Card terbit otomatis.</li>
                            </ol>
                        </Panel>
                    )}
                </div>

                {unit.map((u, index) => (
                    <section key={u.id_unit_kompetensi} className="bg-card rounded-xl border shadow-xs">
                        <div className="flex flex-col gap-1 border-b px-5 py-4 sm:flex-row sm:items-baseline sm:gap-3">
                            <span className="text-muted-foreground shrink-0 text-xs font-semibold tracking-wide uppercase">
                                Unit Kompetensi-{index + 1}
                            </span>
                            <div className="min-w-0">
                                <h2 className="font-semibold">{u.judul}</h2>
                                <p className="text-muted-foreground font-mono text-xs">{u.kode}</p>
                            </div>
                        </div>

                        {u.elemen.length === 0 ? (
                            <p className="text-muted-foreground p-5 text-sm">Elemen untuk unit ini belum disiapkan admin LSP.</p>
                        ) : (
                            <ul className="divide-y">
                                {u.elemen.map((e) => (
                                    <ElemenRow
                                        key={e.id_elemen}
                                        elemen={e}
                                        jawaban={form.data.jawaban[e.id_elemen] ?? { penilaian: null, bukti: '' }}
                                        asesor={jawaban[e.id_elemen]}
                                        bisaUbah={bisaUbah}
                                        maksBukti={maksBukti}
                                        error={errors[`jawaban.${e.id_elemen}.penilaian`]}
                                        errorBukti={errors[`jawaban.${e.id_elemen}.bukti`]}
                                        onChange={(isi) => form.setData('jawaban', { ...form.data.jawaban, [e.id_elemen]: isi })}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                ))}

                {status === 'terkirim' && (
                    <Panel title="Rekomendasi Asesor" description="Diisi asesor setelah meninjau asesmen mandiri dan bukti kompetensi.">
                        {rekomendasi && (rekomendasi.portofolio || rekomendasi.uji_kompetensi || rekomendasi.catatan) ? (
                            <div className="grid gap-2 text-sm">
                                {rekomendasi.portofolio && <p>Asesmen dilanjutkan melalui asesmen portofolio.</p>}
                                {rekomendasi.uji_kompetensi && <p>Asesmen dilanjutkan melalui uji kompetensi.</p>}
                                {rekomendasi.catatan && <p className="whitespace-pre-line">{rekomendasi.catatan}</p>}
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">Belum ada rekomendasi dari asesor.</p>
                        )}
                    </Panel>
                )}
            </div>

            {bisaUbah && (
                <div className="bg-background/95 supports-backdrop-filter:bg-background/80 sticky bottom-0 z-10 border-t backdrop-blur">
                    <div className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between md:px-6">
                        <div className="text-sm">
                            <p className="font-medium tabular-nums">
                                {terisi} dari {semuaElemen.length} elemen dinilai
                            </p>
                            <div className="bg-muted mt-1.5 h-1.5 w-48 overflow-hidden rounded-full">
                                <div
                                    className="h-full rounded-full bg-emerald-600 transition-all"
                                    style={{ width: `${semuaElemen.length ? (terisi / semuaElemen.length) * 100 : 0}%` }}
                                />
                            </div>
                        </div>

                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => simpan(false)} disabled={form.processing}>
                                {form.processing && !konfirmasi ? <LoaderCircle className="animate-spin" /> : <Save />}
                                Simpan draf
                            </Button>
                            <Button onClick={() => setKonfirmasi(true)} disabled={form.processing}>
                                <Send />
                                Kirim APL-02
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <Dialog open={konfirmasi} onOpenChange={(open) => !form.processing && setKonfirmasi(open)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Kirim asesmen mandiri?</DialogTitle>
                        <DialogDescription>
                            Setelah dikirim, isian tidak bisa diubah lagi dan E-ID Card peserta Anda terbit otomatis.
                            {terisi < semuaElemen.length && (
                                <span className="mt-2 block font-medium text-red-600">
                                    Masih ada {semuaElemen.length - terisi} elemen yang belum dinilai.
                                </span>
                            )}
                            {jumlahBk > 0 && (
                                <span className="text-foreground mt-2 block">Anda menilai {jumlahBk} elemen sebagai belum kompeten (BK).</span>
                            )}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-1.5">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="pernyataan"
                                checked={form.data.pernyataan}
                                onCheckedChange={(checked) => form.setData('pernyataan', checked === true)}
                            />
                            <Label htmlFor="pernyataan" className="text-sm leading-snug font-normal">
                                Saya menyatakan penilaian mandiri ini saya isi sendiri secara jujur dan objektif, dan bukti yang saya cantumkan benar.
                            </Label>
                        </div>
                        <InputError message={form.errors.pernyataan} />
                    </div>

                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setKonfirmasi(false)} disabled={form.processing}>
                            Periksa lagi
                        </Button>
                        <Button onClick={() => simpan(true)} disabled={form.processing || !form.data.pernyataan}>
                            {form.processing && <LoaderCircle className="animate-spin" />}
                            Ya, kirim
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
