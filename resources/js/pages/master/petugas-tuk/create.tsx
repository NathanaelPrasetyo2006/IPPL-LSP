import PetugasTukForm, { type PetugasTukFormData } from '@/components/master/petugas-tuk-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PilihanTuk } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master/petugas-tuk' },
    { title: 'Akun Petugas TUK', href: '/master/petugas-tuk' },
    { title: 'Buat Akun', href: '/master/petugas-tuk/create' },
];

interface CreatePetugasTukProps {
    pilihan_tuk: PilihanTuk[];
    tuk_terpilih: number | null;
}

export default function CreatePetugasTuk({ pilihan_tuk, tuk_terpilih }: CreatePetugasTukProps) {
    const { data, setData, post, errors, processing } = useForm<PetugasTukFormData>({
        nama: '',
        id_tuk: tuk_terpilih ? String(tuk_terpilih) : '',
        no_telp: '',
        email: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('master.petugas-tuk.store'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buat Akun Petugas TUK" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Buat Akun Petugas TUK</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Petugas TUK memindai E-ID Card peserta untuk presensi pada hari pelaksanaan di TUK-nya.
                    </p>
                </div>

                <PetugasTukForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    pilihanTuk={pilihan_tuk}
                    submitLabel="Buat akun & kirim email"
                    notice={
                        <>
                            <p className="font-medium">Bagaimana akun ini diaktifkan?</p>
                            <ol className="mt-1 list-decimal space-y-0.5 pl-4">
                                <li>Sistem mengirim satu email berisi email login, password sementara, dan link verifikasi.</li>
                                <li>Setelah link diklik, akun aktif dan petugas bisa langsung login lewat portal Petugas TUK.</li>
                                <li>Petugas wajib mengganti password sementara saat login pertama.</li>
                            </ol>
                        </>
                    }
                />
            </div>
        </AppLayout>
    );
}
