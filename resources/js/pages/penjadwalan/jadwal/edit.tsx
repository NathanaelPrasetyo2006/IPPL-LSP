import JadwalForm, { type JadwalFormData, type PeriodeOption } from '@/components/penjadwalan/jadwal-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface EditJadwalProps {
    jadwal: {
        ulid: string;
        id_periode: number;
        id_skema: number;
        id_tuk: number;
        tanggal: string;
        jam_mulai: string;
        jam_selesai: string;
        kuota: number;
        ruang: string | null;
        keterangan: string | null;
    };
    identitasTerkunci: boolean;
    jumlahPeserta: number;
    periodeOptions: PeriodeOption[];
}

export default function EditJadwal({ jadwal, identitasTerkunci, jumlahPeserta, periodeOptions }: EditJadwalProps) {
    const { data, setData, put, errors, processing } = useForm<JadwalFormData>({
        id_periode: jadwal.id_periode.toString(),
        id_skema: jadwal.id_skema.toString(),
        id_tuk: jadwal.id_tuk.toString(),
        tanggal: jadwal.tanggal,
        jam_mulai: jadwal.jam_mulai,
        jam_selesai: jadwal.jam_selesai,
        kuota: jadwal.kuota.toString(),
        ruang: jadwal.ruang ?? '',
        keterangan: jadwal.keterangan ?? '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Penjadwalan', href: '/penjadwalan/jadwal' },
        { title: 'Jadwal Uji Kompetensi', href: '/penjadwalan/jadwal' },
        { title: 'Ubah', href: '#' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('penjadwalan.jadwal.update', jadwal.ulid));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ubah Jadwal Uji" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Ubah Draf Jadwal Uji</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {jumlahPeserta > 0
                            ? `Sudah ada ${jumlahPeserta} peserta di-plot; kuota tidak boleh kurang dari jumlah tersebut.`
                            : 'Perubahan baru diumumkan ke peserta setelah jadwal ditetapkan.'}
                    </p>
                </div>

                <JadwalForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    periodeOptions={periodeOptions}
                    identitasTerkunci={identitasTerkunci}
                    onSubmit={submit}
                    submitLabel="Simpan perubahan"
                    batalHref={route('penjadwalan.jadwal.show', jadwal.ulid)}
                />
            </div>
        </AppLayout>
    );
}
