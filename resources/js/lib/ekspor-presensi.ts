import { type JadwalRingkas, type Kehadiran, type KelompokPelaksanaan, type PesertaPelaksanaan, type RekapPresensi } from '@/types';

const LABEL_KEHADIRAN: Record<Kehadiran, string> = {
    hadir: 'Hadir',
    tidak_hadir: 'Tidak hadir',
    belum: 'Belum presensi',
};

const persen = (n: number, total: number) => (total > 0 ? `${Math.round((n / total) * 100)}%` : '-');

/** Nama file aman untuk semua sistem operasi, mis. "Presensi_SKM-001_14-Des-2026_2026-12-14.xlsx". */
function namaFile(jadwal: JadwalRingkas, hariIni: string): string {
    const bersih = (teks: string) => teks.replace(/[\\/:*?"<>|\s]+/g, '-').replace(/-+/g, '-');

    return `Presensi_${bersih(jadwal.skema.nomor)}_${bersih(jadwal.tanggal_singkat)}_${hariIni}.xlsx`;
}

/**
 * Laporan presensi satu jadwal sebagai file Excel: sheet "Presensi" berisi satu baris per peserta,
 * sheet "Rekap Kelompok" berisi ringkasan per kelompok. Data diambil dari halaman yang sedang dibuka,
 * jadi isinya sama dengan yang terlihat (termasuk pembaruan langsung terakhir).
 */
export async function eksporPresensi({
    jadwal,
    kelompok,
    peserta,
    rekap,
    diperbarui,
}: {
    jadwal: JadwalRingkas;
    kelompok: KelompokPelaksanaan[];
    peserta: PesertaPelaksanaan[];
    rekap: RekapPresensi;
    diperbarui: string;
}) {
    const XLSX = await import('xlsx');
    const sekarang = new Date();
    const hariIni = `${sekarang.getFullYear()}-${String(sekarang.getMonth() + 1).padStart(2, '0')}-${String(sekarang.getDate()).padStart(2, '0')}`;

    const kepala = [
        ['Laporan Presensi Uji Kompetensi'],
        ['Skema', `${jadwal.skema.judul} (${jadwal.skema.nomor})`],
        ['Tanggal', `${jadwal.tanggal}, ${jadwal.waktu}`],
        ['TUK', `${jadwal.tuk.nama}${jadwal.ruang ? `, ${jadwal.ruang}` : ''}`],
        [
            'Rekap',
            `${rekap.total} peserta · ${rekap.hadir} hadir (${persen(rekap.hadir, rekap.total)}) · ${rekap.tidak_hadir} tidak hadir · ${rekap.belum} belum presensi`,
        ],
        ['Data per', `${hariIni} pukul ${diperbarui}`],
        [],
    ];

    const kolom = [
        'Kelompok',
        'No. Urut',
        'Nama Peserta',
        'Kode Asesi',
        'No. Permohonan',
        'No. E-ID Card',
        'Asesor',
        'Ruang',
        'Kehadiran',
        'Jam Presensi',
        'Metode',
        'Dicatat Oleh',
        'Keterangan',
    ];

    const baris = peserta.map((p) => [
        p.kelompok ?? '-',
        p.nomor_urut ?? '',
        p.nama,
        p.kode_asesi,
        p.nomor_permohonan,
        p.nomor_kartu ?? '-',
        p.asesor,
        p.ruang ?? '-',
        LABEL_KEHADIRAN[p.kehadiran],
        p.jam_presensi ?? '',
        p.metode_presensi === 'scan_qr' ? 'Scan QR' : p.metode_presensi === 'manual' ? 'Manual' : '',
        p.pencatat ?? '',
        p.keterangan_presensi ?? '',
    ]);

    const lembarPresensi = XLSX.utils.aoa_to_sheet([...kepala, kolom, ...baris]);
    lembarPresensi['!cols'] = [12, 9, 30, 16, 20, 18, 26, 18, 15, 14, 10, 24, 32].map((wch) => ({ wch }));
    // Filter di baris judul kolom memudahkan menyaring per kelompok atau status kehadiran.
    lembarPresensi['!autofilter'] = {
        ref: XLSX.utils.encode_range({ s: { r: kepala.length, c: 0 }, e: { r: kepala.length + baris.length, c: kolom.length - 1 } }),
    };

    const lembarRekap = XLSX.utils.aoa_to_sheet([
        ['Kelompok', 'Asesor', 'No. MET', 'Ruang', 'Peserta', 'Hadir', 'Tidak Hadir', 'Belum Presensi', '% Hadir'],
        ...kelompok.map((k) => [
            k.nama ?? '-',
            k.asesor.nama,
            k.asesor.no_reg,
            k.ruang ?? '-',
            k.rekap.total,
            k.rekap.hadir,
            k.rekap.tidak_hadir,
            k.rekap.belum,
            persen(k.rekap.hadir, k.rekap.total),
        ]),
        ['Total', '', '', '', rekap.total, rekap.hadir, rekap.tidak_hadir, rekap.belum, persen(rekap.hadir, rekap.total)],
    ]);
    lembarRekap['!cols'] = [12, 26, 20, 18, 9, 9, 12, 15, 9].map((wch) => ({ wch }));

    const buku = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(buku, lembarPresensi, 'Presensi');
    XLSX.utils.book_append_sheet(buku, lembarRekap, 'Rekap Kelompok');
    XLSX.writeFile(buku, namaFile(jadwal, hariIni));
}
