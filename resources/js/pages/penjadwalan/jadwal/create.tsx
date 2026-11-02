import JadwalForm, { type JadwalFormData, type PeriodeOption } from '@/components/penjadwalan/jadwal-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Penjadwalan', href: '/penjadwalan/jadwal' },
    { title: 'Jadwal Uji Kompetensi', href: '/penjadwalan/jadwal' },
    { title: 'Buat', href: '#' },
];

export default function CreateJadwal({ periodeOptions }: { periodeOptions: PeriodeOption[] }) {
    const { data, setData, post, errors, processing } = useForm<JadwalFormData>({
        // Periode yang sedang dibuka biasanya yang akan dijadwalkan.
        id_periode: (periodeOptions.find((periode) => periode.status === 'dibuka') ?? periodeOptions[0])?.id_periode.toString() ?? '',
        id_skema: '',
        id_tuk: '',
        tanggal: '',
        jam_mulai: '08:00',
        jam_selesai: '12:00',
        kuota: '',
        ruang: '',
        keterangan: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('penjadwalan.jadwal.store'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buat Jadwal Uji" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Buat Draf Jadwal Uji</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Tentukan skema, lokasi, tanggal, dan kuota. Setelah tersimpan, tawarkan penugasan ke asesor lalu plot peserta.
                    </p>
                </div>

                <JadwalForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    periodeOptions={periodeOptions}
                    onSubmit={submit}
                    submitLabel="Simpan draf"
                    batalHref={route('penjadwalan.jadwal.index')}
                />
            </div>
        </AppLayout>
    );
}
