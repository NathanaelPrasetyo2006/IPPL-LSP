import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { type BentrokPetugasJadwal } from '@/types';
import { Link } from '@inertiajs/react';
import { CalendarX2 } from 'lucide-react';

/**
 * Peringatan untuk admin: petugas TUK jadwal ini juga memegang jadwal bersamaan di TUK lain.
 * Merah bila tidak ada petugas TUK ini yang bebas, kuning bila masih ada petugas lain.
 */
export default function BentrokPetugasAlert({ bentrok, tuk }: { bentrok: BentrokPetugasJadwal; tuk: string }) {
    const bahaya = bentrok.tanpa_petugas_bebas;

    return (
        <div
            className={cn(
                'flex flex-col gap-3 rounded-xl border p-4 text-sm sm:flex-row sm:items-start sm:justify-between',
                bahaya
                    ? 'border-red-500/40 bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200'
                    : 'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
            )}
        >
            <div className="flex items-start gap-3">
                <CalendarX2 className="mt-0.5 size-4 shrink-0" />
                <div>
                    <p className="font-medium">
                        {bahaya
                            ? `Semua petugas ${tuk} juga dijadwalkan di TUK lain pada jam yang sama`
                            : `Sebagian petugas ${tuk} juga dijadwalkan di TUK lain pada jam yang sama`}
                    </p>
                    <ul className="mt-1 list-disc space-y-0.5 pl-5">
                        {bentrok.petugas.map((p) => (
                            <li key={p.nama}>
                                <span className="font-medium">{p.nama}</span>: {p.jadwal.map((j) => `${j.tuk} (${j.waktu}, ${j.skema})`).join('; ')}
                            </li>
                        ))}
                    </ul>
                    <p className="mt-1">
                        {bahaya
                            ? 'Satu orang tidak bisa memindai di dua tempat sekaligus. Tambahkan petugas lain ke TUK ini atau ubah salah satu jadwal.'
                            : 'Pastikan petugas yang bebas hadir di TUK ini.'}
                    </p>
                </div>
            </div>
            <Button variant="outline" size="sm" className="shrink-0 bg-white/70 dark:bg-transparent" asChild>
                <Link href={route('master.petugas-tuk.index')}>Kelola petugas TUK</Link>
            </Button>
        </div>
    );
}
