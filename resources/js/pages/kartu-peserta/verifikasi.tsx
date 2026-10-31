import AuthLayout from '@/layouts/auth-layout';
import { cn } from '@/lib/utils';
import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, ShieldAlert } from 'lucide-react';

interface VerifikasiProps {
    kartu: {
        nomor: string;
        nama: string;
        kode_asesi: string;
        skema: string;
        nomor_skema: string;
        periode: string | null;
        tuk: string | null;
        diterbitkan: string;
        berlaku: boolean;
    } | null;
    lembaga: string;
}

/**
 * Tujuan QR pada E-ID Card. Bisa dibuka siapa pun tanpa login, jadi hanya data seperlunya yang ditampilkan.
 */
export default function VerifikasiKartuPeserta({ kartu, lembaga }: VerifikasiProps) {
    const status = !kartu
        ? {
              icon: CircleX,
              judul: 'Kartu tidak ditemukan',
              pesan: `Kode pada QR tidak terdaftar di ${lembaga}. Kartu ini kemungkinan tidak asli.`,
              kelas: 'bg-red-600',
          }
        : kartu.berlaku
          ? { icon: CircleCheck, judul: 'Kartu asli dan berlaku', pesan: `E-ID Card ini diterbitkan oleh ${lembaga}.`, kelas: 'bg-emerald-600' }
          : {
                icon: ShieldAlert,
                judul: 'Kartu tidak berlaku',
                pesan: `Kartu ini asli, tetapi sudah tidak berlaku. Peserta perlu menghubungi admin ${lembaga}.`,
                kelas: 'bg-amber-500',
            };

    return (
        <AuthLayout title="Cek Keabsahan E-ID Card" description="Hasil pemindaian QR pada kartu peserta asesmen." className="max-w-md">
            <Head title="Cek Keabsahan E-ID Card" />

            <div className="flex items-start gap-3">
                <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-full text-white', status.kelas)}>
                    <status.icon className="size-5" />
                </span>
                <div>
                    <p className="font-semibold">{status.judul}</p>
                    <p className="text-muted-foreground mt-0.5 text-sm">{status.pesan}</p>
                </div>
            </div>

            {kartu && (
                <dl className="mt-6 divide-y rounded-lg border text-sm">
                    {(
                        [
                            ['No. kartu', kartu.nomor],
                            ['Nama peserta', kartu.nama],
                            ['Kode asesi', kartu.kode_asesi],
                            ['Skema sertifikasi', `${kartu.skema} (${kartu.nomor_skema})`],
                            ['Periode', kartu.periode],
                            ['Tempat uji (TUK)', kartu.tuk],
                            ['Diterbitkan', kartu.diterbitkan],
                        ] as const
                    ).map(([label, nilai]) => (
                        <div key={label} className="grid grid-cols-[8.5rem_1fr] gap-3 px-3 py-2">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="font-medium break-words">{nilai ?? '-'}</dd>
                        </div>
                    ))}
                </dl>
            )}
        </AuthLayout>
    );
}
