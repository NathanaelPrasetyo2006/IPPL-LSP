import PetugasTukForm, { type PetugasTukFormData } from '@/components/master/petugas-tuk-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PilihanTuk } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master/petugas-tuk' },
    { title: 'Akun Petugas TUK', href: '/master/petugas-tuk' },
    { title: 'Ubah', href: '#' },
];

interface EditPetugasTukProps {
    petugas: {
        ulid: string;
        nama: string;
        tuk: number[];
        no_telp: string | null;
        email: string | null;
        terverifikasi: boolean;
    };
    pilihan_tuk: PilihanTuk[];
}

export default function EditPetugasTuk({ petugas, pilihan_tuk }: EditPetugasTukProps) {
    const { data, setData, put, errors, processing } = useForm<PetugasTukFormData>({
        nama: petugas.nama,
        tuk: petugas.tuk,
        no_telp: petugas.no_telp ?? '',
        email: petugas.email ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('master.petugas-tuk.update', petugas.ulid));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ubah ${petugas.nama}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Ubah Akun Petugas TUK</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Perbarui identitas, TUK yang dipegang, dan email login <span className="font-medium">{petugas.nama}</span>.
                    </p>
                </div>

                <PetugasTukForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    pilihanTuk={pilihan_tuk}
                    submitLabel="Simpan perubahan"
                    notice={
                        petugas.terverifikasi
                            ? 'Akun ini sudah aktif. Bila TUK diubah, petugas langsung memegang jadwal di TUK yang dipilih dan diberi tahu lewat notifikasi.'
                            : 'Akun ini belum diverifikasi. Bila email diubah, password sementara & link verifikasi baru otomatis dikirim ke email tersebut.'
                    }
                />
            </div>
        </AppLayout>
    );
}
