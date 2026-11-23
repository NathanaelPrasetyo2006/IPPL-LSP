import { bacaSemuaSheet, bersihkanKode, bersihkanTeks, pesanPlaceholder, type Masalah, type SumberBaris } from '@/lib/import-skema';

/**
 * Membaca file import elemen & pertanyaan asesmen mandiri (FR-APL-02) di browser.
 *
 * Kolom: kode_skema, kode_unit, nama_elemen, pertanyaan. Satu baris berisi satu pertanyaan.
 * Sel skema, unit, dan elemen boleh digabung/dikosongkan, otomatis mengikuti baris di atasnya.
 */

// Type alias (bukan interface) supaya bisa langsung dikirim sebagai data request Inertia.
export type BarisElemen = {
    kode_skema: string;
    kode_unit: string;
    nama_elemen: string;
    pertanyaan: string;
};

export interface RingkasanSheetElemen {
    file: string;
    sheet: string;
    dipakai: boolean;
    jumlahBaris: number;
}

export interface HasilBacaElemen {
    baris: BarisElemen[];
    /** Asal tiap baris, sejajar dengan indeks baris, untuk menunjuk letak error dari server. */
    sumber: SumberBaris[];
    sheet: RingkasanSheetElemen[];
    masalah: Masalah[];
}

type KolomElemen = keyof BarisElemen;

const BARIS_CARI_JUDUL = 20;

// Nomor yang ikut ditempel dari dokumen dibuang, sama seperti di form elemen.
const tanpaNomor = (teks: string) => teks.replace(/^\d+(\.\d+)*\.?\s+/, '');

function kenaliKolom(judul: string): KolomElemen | null {
    const kata = judul
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim()
        .split(' ')
        .filter(Boolean);

    const ada = (...daftar: string[]) => daftar.some((k) => kata.includes(k));
    const kode = ada('kode', 'kd', 'code', 'nomor', 'no', 'number');

    if (ada('pertanyaan', 'soal', 'question')) {
        return kode ? null : 'pertanyaan';
    }

    if (ada('elemen', 'element')) {
        return kode ? null : 'nama_elemen';
    }

    if (kode && ada('unit', 'uk')) {
        return 'kode_unit';
    }

    return kode && ada('skema', 'scheme', 'skm') ? 'kode_skema' : null;
}

function cariJudulKolom(baris: unknown[][]): { indeks: number; kolom: Partial<Record<KolomElemen, number>> } | null {
    for (let indeks = 0; indeks < Math.min(baris.length, BARIS_CARI_JUDUL); indeks++) {
        const kolom: Partial<Record<KolomElemen, number>> = {};

        baris[indeks].forEach((sel, posisi) => {
            const jenis = kenaliKolom(bersihkanTeks(sel));

            if (jenis && kolom[jenis] === undefined) {
                kolom[jenis] = posisi;
            }
        });

        if (kolom.nama_elemen !== undefined && kolom.pertanyaan !== undefined) {
            return { indeks, kolom };
        }
    }

    return null;
}

/**
 * Baca semua sheet dari semua file menjadi daftar pertanyaan. Pertanyaan yang persis sama
 * di elemen yang sama cukup dikirim sekali.
 */
export async function bacaFileElemen(files: File[]): Promise<HasilBacaElemen> {
    const hasil: HasilBacaElemen = { baris: [], sumber: [], sheet: [], masalah: [] };
    const sudahAda = new Set<string>();

    const bacaSheet = (file: string, sheet: string, baris: unknown[][], barisAwal: number) => {
        const judulKolom = cariJudulKolom(baris);

        // Sheet lain seperti petunjuk pengisian dilewati; baru jadi masalah bila seluruh file tidak terbaca.
        if (!judulKolom) {
            hasil.sheet.push({ file, sheet, dipakai: false, jumlahBaris: 0 });
            return;
        }

        const { kolom } = judulKolom;
        const kurang = (['kode_skema', 'kode_unit'] as const).filter((nama) => kolom[nama] === undefined);

        if (kurang.length > 0) {
            hasil.sheet.push({ file, sheet, dipakai: true, jumlahBaris: 0 });
            hasil.masalah.push({ sumber: null, pesan: `${file} › ${sheet}: kolom ${kurang.join(' dan ')} tidak ditemukan.` });
            return;
        }

        const sel = (isi: unknown[], posisi: number | undefined) => (posisi === undefined ? '' : isi[posisi]);

        let skemaAktif = '';
        let unitAktif = '';
        let elemenAktif = '';
        let jumlahBaris = 0;

        for (let indeks = judulKolom.indeks + 1; indeks < baris.length; indeks++) {
            const isi = baris[indeks];
            const sumber: SumberBaris = { file, sheet, baris: barisAwal + indeks + 1 };

            const selMentah = [sel(isi, kolom.kode_skema), sel(isi, kolom.kode_unit), sel(isi, kolom.nama_elemen), sel(isi, kolom.pertanyaan)];
            const kodeSkema = bersihkanKode(selMentah[0]);
            const kodeUnit = bersihkanKode(selMentah[1]);
            const namaElemen = tanpaNomor(bersihkanTeks(selMentah[2]));
            const pertanyaan = tanpaNomor(bersihkanTeks(selMentah[3]));

            if (!kodeSkema && !kodeUnit && !namaElemen && !pertanyaan) {
                continue;
            }

            jumlahBaris++;

            // Pindah skema/unit memutus sel kosong di bawahnya, supaya elemen tidak terbawa ke unit lain.
            if (kodeSkema && kodeSkema !== skemaAktif) {
                skemaAktif = kodeSkema;
                unitAktif = '';
                elemenAktif = '';
            }

            if (kodeUnit && kodeUnit !== unitAktif) {
                unitAktif = kodeUnit;
                elemenAktif = '';
            }

            if (namaElemen) {
                elemenAktif = namaElemen;
            }

            const placeholder = pesanPlaceholder(selMentah);

            if (placeholder) {
                hasil.masalah.push({ sumber, pesan: placeholder });
                continue;
            }

            const kosong = [
                !skemaAktif && 'kode_skema',
                !unitAktif && 'kode_unit',
                !elemenAktif && 'nama_elemen',
                !pertanyaan && 'pertanyaan',
            ].filter(Boolean);

            if (kosong.length > 0) {
                hasil.masalah.push({ sumber, pesan: `Kolom ${kosong.join(', ')} kosong.` });
                continue;
            }

            const kunci = [skemaAktif, unitAktif, elemenAktif.toLowerCase(), pertanyaan.toLowerCase()].join('\u0000');

            if (sudahAda.has(kunci)) {
                continue;
            }

            sudahAda.add(kunci);
            hasil.baris.push({ kode_skema: skemaAktif, kode_unit: unitAktif, nama_elemen: elemenAktif, pertanyaan });
            hasil.sumber.push(sumber);
        }

        hasil.sheet.push({ file, sheet, dipakai: true, jumlahBaris });
    };

    await bacaSemuaSheet(files, bacaSheet, (masalah) => hasil.masalah.push(masalah));

    for (const file of new Set(hasil.sheet.map((s) => s.file))) {
        if (hasil.sheet.every((s) => s.file !== file || !s.dipakai)) {
            hasil.masalah.push({
                sumber: null,
                pesan: `${file}: judul kolom tidak dikenali. Gunakan judul kode_skema, kode_unit, nama_elemen, pertanyaan.`,
            });
        }
    }

    if (hasil.baris.length === 0 && hasil.masalah.length === 0) {
        hasil.masalah.push({ sumber: null, pesan: 'Tidak ada elemen dan pertanyaan di file yang dipilih.' });
    }

    return hasil;
}

/**
 * Template satu sheet. Isinya placeholder yang harus diganti (import menolaknya bila tertinggal).
 * Sel yang kosong otomatis mengikuti baris di atasnya.
 */
export async function unduhTemplateElemen() {
    const XLSX = await import('xlsx');

    const lembar = XLSX.utils.aoa_to_sheet([
        ['kode_skema', 'kode_unit', 'nama_elemen', 'pertanyaan'],
        ['<kode skema 1>', '<kode unit 1>', '<nama elemen 1>', '<pertanyaan 1>'],
        ['', '', '', '<pertanyaan 2>'],
        ['', '', '<nama elemen 2>', '<pertanyaan 3>'],
        ['', '<kode unit 2>', '<nama elemen 3>', '<pertanyaan 4>'],
        ['<kode skema 2>', '<kode unit 3>', '<nama elemen 4>', '<pertanyaan 5>'],
    ]);
    lembar['!cols'] = [{ wch: 18 }, { wch: 18 }, { wch: 45 }, { wch: 70 }];

    const buku = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(buku, lembar, 'Elemen dan Pertanyaan');
    XLSX.writeFile(buku, 'template-import-soal-apl-02.xlsx');
}
