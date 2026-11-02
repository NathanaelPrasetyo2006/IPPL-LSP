import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { type JadwalRingkas, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Printer, TriangleAlert } from 'lucide-react';

interface SuratTugasProps {
    surat: {
        nomor: string;
        terbit: string;
        berlaku: boolean;
        asesor: { nama: string; no_reg: string; kode_asesor: string | null; bidang_keahlian: string | null; instansi: string | null };
        jadwal: JadwalRingkas;
        peserta: { nama: string; kode_asesi: string; nomor: string }[];
    };
    lembaga: string;
    kembali: string;
}

function Baris({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <tr className="align-top">
            <td className="w-48 py-0.5 pr-2">{label}</td>
            <td className="w-3 py-0.5">:</td>
            <td className="py-0.5 font-medium">{children}</td>
        </tr>
    );
}

/**
 * Surat Tugas Asesor dalam ukuran A4, dicetak atau disimpan sebagai PDF lewat dialog cetak browser.
 * Halaman ini sengaja tanpa sidebar supaya hasil cetaknya bersih.
 */
export default function SuratTugas({ surat, lembaga, kembali }: SuratTugasProps) {
    const { flash } = usePage<SharedData>().props;
    const { asesor, jadwal } = surat;

    return (
        <div className="min-h-screen bg-neutral-200 py-6 dark:bg-neutral-900 print:bg-white print:py-0">
            <Head title={`Surat Tugas ${surat.nomor}`} />
            <style>{'@page { size: A4; margin: 16mm 18mm; }'}</style>

            <div className="mx-auto mb-4 flex max-w-[210mm] flex-col gap-3 px-4 print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Button variant="outline" asChild className="bg-white dark:bg-neutral-800">
                        <Link href={kembali}>
                            <ArrowLeft />
                            Kembali
                        </Link>
                    </Button>
                    <Button onClick={() => window.print()} disabled={!surat.berlaku}>
                        <Printer />
                        Cetak / Simpan PDF
                    </Button>
                </div>

                {flash.success && (
                    <p className="rounded-lg border border-emerald-500/40 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{flash.success}</p>
                )}

                {!surat.berlaku && (
                    <p className="flex items-start gap-2 rounded-lg border border-red-500/40 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        Surat tugas ini tidak berlaku lagi karena penugasannya dibatalkan oleh admin LSP.
                    </p>
                )}
            </div>

            <article className="relative mx-auto min-h-[297mm] max-w-[210mm] bg-white px-[18mm] py-[16mm] font-serif text-[11.5pt] leading-relaxed text-black shadow-lg print:min-h-0 print:max-w-none print:p-0 print:shadow-none">
                {!surat.berlaku && (
                    <span className="pointer-events-none absolute inset-0 flex [transform:rotate(-30deg)] items-center justify-center text-[64pt] font-bold tracking-widest text-red-600/15 select-none">
                        DIBATALKAN
                    </span>
                )}

                <header className="flex items-center gap-4 border-b-[3px] border-double border-black pb-3">
                    <AppLogoIcon className="size-14 shrink-0 fill-current text-blue-900" />
                    <div className="flex-1 text-center">
                        <p className="font-sans text-[16pt] font-bold tracking-wide uppercase">{lembaga}</p>
                        <p className="font-sans text-[10pt]">Lembaga Sertifikasi Profesi</p>
                    </div>
                    <span className="size-14 shrink-0" />
                </header>

                <div className="mt-6 text-center">
                    <h1 className="text-[13pt] font-bold tracking-wider underline underline-offset-4">SURAT TUGAS ASESOR</h1>
                    <p>Nomor: {surat.nomor}</p>
                </div>

                <p className="mt-6">Yang bertanda tangan di bawah ini, Pimpinan {lembaga}, dengan ini menugaskan kepada:</p>

                <table className="mt-2 ml-6">
                    <tbody>
                        <Baris label="Nama">{asesor.nama}</Baris>
                        <Baris label="No. Registrasi Asesor">{asesor.no_reg}</Baris>
                        {asesor.kode_asesor && <Baris label="Kode Asesor">{asesor.kode_asesor}</Baris>}
                        {asesor.bidang_keahlian && <Baris label="Bidang Keahlian">{asesor.bidang_keahlian}</Baris>}
                        {asesor.instansi && <Baris label="Instansi">{asesor.instansi}</Baris>}
                    </tbody>
                </table>

                <p className="mt-4">untuk melaksanakan tugas sebagai Asesor Kompetensi pada uji kompetensi dengan rincian sebagai berikut:</p>

                <table className="mt-2 ml-6">
                    <tbody>
                        <Baris label="Skema Sertifikasi">{jadwal.skema.judul}</Baris>
                        <Baris label="Nomor Skema">{jadwal.skema.nomor}</Baris>
                        <Baris label="Hari/Tanggal">{jadwal.tanggal}</Baris>
                        <Baris label="Waktu">{jadwal.waktu}</Baris>
                        <Baris label="Tempat Uji Kompetensi">
                            {jadwal.tuk.nama}
                            <span className="block font-normal">{jadwal.tuk.alamat}</span>
                        </Baris>
                        {jadwal.ruang && <Baris label="Ruang">{jadwal.ruang}</Baris>}
                        {jadwal.periode && <Baris label="Periode">{jadwal.periode.nama}</Baris>}
                        {surat.peserta.length > 0 && <Baris label="Jumlah Peserta">{surat.peserta.length} orang (daftar terlampir)</Baris>}
                    </tbody>
                </table>

                <p className="mt-4 text-justify">
                    Asesor wajib melaksanakan asesmen sesuai standar kompetensi dan pedoman yang berlaku, menjaga kerahasiaan materi uji, bersikap
                    objektif dan tidak memihak, serta menyerahkan seluruh rekaman asesmen kepada {lembaga} setelah pelaksanaan.
                </p>

                <p className="mt-3">Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>

                <div className="mt-10 ml-auto w-64 text-center">
                    <p>Diterbitkan, {surat.terbit}</p>
                    <p>Pimpinan {lembaga}</p>
                    <div className="h-20" />
                    <p>(.............................................)</p>
                </div>

                <p className="mt-10 border-t pt-2 font-sans text-[8pt] text-neutral-500">
                    Surat tugas ini diterbitkan secara elektronik oleh sistem {lembaga} saat asesor menerima penugasan.
                </p>

                {surat.peserta.length > 0 && (
                    <section className="mt-12 break-before-page print:mt-0">
                        <p className="text-[10pt]">Lampiran Surat Tugas Nomor {surat.nomor}</p>
                        <h2 className="mt-2 mb-3 text-center font-bold">DAFTAR PESERTA UJI KOMPETENSI</h2>

                        <table className="w-full border-collapse text-[10.5pt]">
                            <thead>
                                <tr>
                                    {['No.', 'Nama Peserta', 'Kode Asesi', 'No. Permohonan'].map((judul) => (
                                        <th key={judul} className="border border-black px-2 py-1 text-left">
                                            {judul}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {surat.peserta.map((p, i) => (
                                    <tr key={p.nomor}>
                                        <td className="w-10 border border-black px-2 py-1 text-center">{i + 1}</td>
                                        <td className="border border-black px-2 py-1">{p.nama}</td>
                                        <td className="border border-black px-2 py-1 font-mono text-[9.5pt]">{p.kode_asesi}</td>
                                        <td className="border border-black px-2 py-1 font-mono text-[9.5pt]">{p.nomor}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                )}
            </article>
        </div>
    );
}
