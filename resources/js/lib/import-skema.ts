/**
 * Membaca file import skema & unit kompetensi (Excel, ODS, Numbers, CSV/TSV) di browser.
 *
 * Kolom dikenali dari judulnya, jadi susunan kolom bebas. Bentuk yang didukung:
 * - satu sheet gabungan: kode_skema, nama_skema, kode_unit, judul_unit (sel skema boleh
 *   digabung/dikosongkan di baris berikutnya, otomatis mengikuti skema di atasnya);
 * - sheet atau file terpisah: kode_skema + nama_skema, lalu kode_skema + kode_unit + judul_unit.
 * Judul lama yang memakai spasi (mis. "Kode Skema") tetap terbaca.
 */

/** Ekstensi untuk atribut accept pada input file. */
export const FORMAT_DITERIMA = '.xlsx,.xlsm,.xlsb,.xls,.xltx,.xltm,.ods,.fods,.numbers,.csv,.tsv,.txt';

export const MAKS_FILE = 5;

export const MAKS_UKURAN_MB = 10;

export interface SumberBaris {
    file: string;
    sheet: string;
    baris: number;
}

// Type alias (bukan interface) supaya bisa langsung dikirim sebagai data request Inertia.
export type SkemaImport = {
    nomor: string;
    /** Kosong bila file hanya merujuk kode skema (mis. file unit saja); skema itu harus sudah terdaftar. */
    judul: string | null;
};

export type UnitImport = {
    nomor_skema: string;
    kode: string;
    judul: string;
};

export type JenisSheet = 'gabungan' | 'skema' | 'unit';

export interface RingkasanSheet {
    file: string;
    sheet: string;
    jenis: JenisSheet | null;
    jumlahBaris: number;
}

export interface Masalah {
    sumber: SumberBaris | null;
    pesan: string;
}

export interface HasilBaca {
    skema: SkemaImport[];
    unit: UnitImport[];
    /** Asal tiap baris, sejajar dengan indeks skema/unit, untuk menunjuk letak error dari server. */
    sumberSkema: SumberBaris[];
    sumberUnit: SumberBaris[];
    sheet: RingkasanSheet[];
    masalah: Masalah[];
}

type Kolom = 'kode_skema' | 'nama_skema' | 'kode_unit' | 'nama_unit';

type KolomMentah = Kolom | 'kode' | 'nama';

const BARIS_CARI_JUDUL = 20;

export const bersihkanTeks = (nilai: unknown) =>
    String(nilai ?? '')
        .replace(/\s+/g, ' ')
        .trim();

// Kode diseragamkan seperti di form tambah: tanpa spasi dan huruf besar.
export const bersihkanKode = (nilai: unknown) =>
    String(nilai ?? '')
        .replace(/\s/g, '')
        .toUpperCase();

export const samaNama = (a: string, b: string) => a.localeCompare(b, 'id', { sensitivity: 'accent' }) === 0;

/**
 * Isi template yang belum diganti, mis. "<kode skema 1>". Polanya spesifik supaya teks wajar
 * seperti "<div>" pada soal web tetap diterima. Sama dengan App\Rules\BukanPlaceholder.
 */
export const adalahPlaceholder = (nilai: unknown) =>
    /^<\s*(?:(?:kode|nama|judul)[\s_]*(?:skema|unit|elemen)|pertanyaan)[\s_]*[\d.]*\s*>$/i.test(bersihkanTeks(nilai));

/** Pesan untuk satu baris yang masih memuat placeholder, atau null bila tidak ada. */
export function pesanPlaceholder(sel: unknown[]): string | null {
    const tersisa = sel.filter(adalahPlaceholder).map(bersihkanTeks);

    return tersisa.length > 0 ? `Masih berisi placeholder ${tersisa.join(', ')}. Ganti dengan data sebenarnya.` : null;
}

export const labelSumber = (sumber: SumberBaris) => `${sumber.file} › ${sumber.sheet}, baris ${sumber.baris}`;

/**
 * Tebak arti satu judul kolom, mis. "Kode Unit Kompetensi" → kode_unit, "Nama Skema" → nama_skema.
 * Judul umum seperti "Kode" atau "Judul" ditentukan belakangan dari isi sheet.
 */
function kenaliKolom(judul: string): KolomMentah | null {
    const kata = judul
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim()
        .split(' ')
        .filter(Boolean);

    if (kata.length === 0) {
        return null;
    }

    const ada = (...daftar: string[]) => daftar.some((k) => kata.includes(k));
    const hanya = (...daftar: string[]) => kata.every((k) => daftar.includes(k));

    // Kolom milik file soal APL-02; tanpa ini "nama_elemen" terbaca sebagai judul unit dan menimpanya.
    if (ada('elemen', 'element', 'pertanyaan', 'soal', 'question')) {
        return null;
    }

    const kode = ada('kode', 'kd', 'code', 'nomor', 'no', 'number');
    const nama = ada('nama', 'judul', 'name', 'title');
    const unit = ada('unit', 'uk');
    const skema = ada('skema', 'scheme', 'skm');

    if (unit && !skema) {
        return kode ? 'kode_unit' : nama || hanya('unit', 'uk', 'kompetensi') ? 'nama_unit' : null;
    }

    if (skema && !unit) {
        return kode ? 'kode_skema' : nama || hanya('skema', 'scheme', 'sertifikasi') ? 'nama_skema' : null;
    }

    if (!unit && !skema) {
        // "No" saja biasanya nomor urut baris, bukan kode.
        if (ada('kode', 'kd', 'code')) {
            return 'kode';
        }

        return nama ? 'nama' : null;
    }

    return null;
}

/**
 * Cari baris judul kolom di bagian atas sheet: baris pertama yang memuat kolom kode dan minimal dua kolom dikenali.
 */
function cariJudulKolom(baris: unknown[][]): { indeks: number; kolom: Partial<Record<KolomMentah, number>> } | null {
    for (let indeks = 0; indeks < Math.min(baris.length, BARIS_CARI_JUDUL); indeks++) {
        const kolom: Partial<Record<KolomMentah, number>> = {};

        baris[indeks].forEach((sel, posisi) => {
            const jenis = kenaliKolom(bersihkanTeks(sel));

            if (jenis && kolom[jenis] === undefined) {
                kolom[jenis] = posisi;
            }
        });

        const punyaKode = kolom.kode_skema !== undefined || kolom.kode_unit !== undefined || kolom.kode !== undefined;

        if (punyaKode && Object.keys(kolom).length >= 2) {
            return { indeks, kolom };
        }
    }

    return null;
}

/**
 * Kolom umum "Kode"/"Nama" mengisi kolom yang masih kosong. Bila skema dan unit sama-sama kosong,
 * nama sheet/file yang jelas (mis. "Unit Kompetensi") menentukan; bila tidak, dipilih yang pasangannya
 * sudah ada (mis. "Kode" + "Nama Skema" → kode skema). "Kode Skema" + "Kode" + "Judul" dianggap sheet unit.
 */
function tetapkanKolom(kolom: Partial<Record<KolomMentah, number>>, petunjuk: string): Partial<Record<Kolom, number>> {
    const { kode, nama, ...pasti } = kolom;
    const namaUnit = /unit|kompetensi|\buk\b/i.test(petunjuk);
    const namaSkema = /skema|scheme/i.test(petunjuk);
    const tebakan = namaUnit === namaSkema ? null : namaUnit ? 'unit' : 'skema';

    const isi = (posisi: number | undefined, kolomSkema: Kolom, kolomUnit: Kolom, pasanganSkema: Kolom, pasanganUnit: Kolom) => {
        if (posisi === undefined) {
            return;
        }

        const kosongSkema = pasti[kolomSkema] === undefined;
        const kosongUnit = pasti[kolomUnit] === undefined;

        if (kosongSkema && kosongUnit) {
            const adaSkema = pasti[pasanganSkema] !== undefined;
            const adaUnit = pasti[pasanganUnit] !== undefined;
            const milik = tebakan ?? (adaSkema === adaUnit ? (adaSkema ? 'unit' : 'skema') : adaSkema ? 'skema' : 'unit');

            pasti[milik === 'skema' ? kolomSkema : kolomUnit] = posisi;
        } else if (kosongSkema || kosongUnit) {
            pasti[kosongSkema ? kolomSkema : kolomUnit] = posisi;
        }
    };

    isi(kode, 'kode_skema', 'kode_unit', 'nama_skema', 'nama_unit');
    isi(nama, 'nama_skema', 'nama_unit', 'kode_skema', 'kode_unit');

    return pasti;
}

interface UnitMentah {
    /** Skema yang berlaku di baris ini; bisa hanya nama (dicocokkan belakangan) atau kosong. */
    skema: { nomor: string | null; nama: string | null } | null;
    kode: string;
    judul: string;
    sumber: SumberBaris;
}

class PengumpulData {
    skema = new Map<string, { data: SkemaImport; sumber: SumberBaris }>();
    unit: UnitMentah[] = [];
    sheet: RingkasanSheet[] = [];
    masalah: Masalah[] = [];
    /** Sheet unit yang tidak punya kolom skema; unitnya ikut skema satu-satunya di file, bila ada. */
    sheetTanpaSkema = new Set<string>();

    tambahSkema(nomor: string, judul: string | null, sumber: SumberBaris) {
        const lama = this.skema.get(nomor);

        if (!lama) {
            this.skema.set(nomor, { data: { nomor, judul }, sumber });
            return;
        }

        if (judul && lama.data.judul && !samaNama(judul, lama.data.judul)) {
            this.masalah.push({
                sumber,
                pesan: `Kode skema ${nomor} bernama "${judul}", padahal di ${labelSumber(lama.sumber)} bernama "${lama.data.judul}".`,
            });
            return;
        }

        if (judul && !lama.data.judul) {
            lama.data.judul = judul;
        }
    }

    bacaSheet(file: string, sheet: string, baris: unknown[][], barisAwal: number) {
        const judulKolom = cariJudulKolom(baris);

        // Sheet lain seperti petunjuk pengisian dilewati; baru dianggap masalah bila seluruh file tidak terbaca (lihat selesai()).
        if (!judulKolom) {
            this.sheet.push({ file, sheet, jenis: null, jumlahBaris: 0 });
            return;
        }

        const kolom = tetapkanKolom(judulKolom.kolom, `${sheet} ${file}`);
        const punyaUnit = kolom.kode_unit !== undefined || kolom.nama_unit !== undefined;
        const jenis: JenisSheet = punyaUnit ? (kolom.kode_skema !== undefined && kolom.nama_skema !== undefined ? 'gabungan' : 'unit') : 'skema';

        const kurang = punyaUnit
            ? [kolom.kode_unit === undefined && 'kode_unit', kolom.nama_unit === undefined && 'judul_unit']
            : [kolom.nama_skema === undefined && 'nama_skema'];
        const kolomKurang = kurang.filter(Boolean);

        if (kolomKurang.length > 0) {
            this.sheet.push({ file, sheet, jenis, jumlahBaris: 0 });
            this.masalah.push({ sumber: null, pesan: `${file} › ${sheet}: kolom ${kolomKurang.join(' dan ')} tidak ditemukan.` });
            return;
        }

        const kunciSheet = `${file}\u0000${sheet}`;
        const sel = (isi: unknown[], posisi: number | undefined) => (posisi === undefined ? '' : isi[posisi]);

        // Skema yang sedang berlaku, untuk sel skema yang digabung atau dikosongkan di baris bawahnya.
        let skemaAktif: UnitMentah['skema'] = null;
        let jumlahBaris = 0;

        for (let indeks = judulKolom.indeks + 1; indeks < baris.length; indeks++) {
            const isi = baris[indeks];
            const sumber: SumberBaris = { file, sheet, baris: barisAwal + indeks + 1 };

            const kodeSkema = bersihkanKode(sel(isi, kolom.kode_skema));
            const namaSkema = bersihkanTeks(sel(isi, kolom.nama_skema));
            const kodeUnit = bersihkanKode(sel(isi, kolom.kode_unit));
            const judulUnit = bersihkanTeks(sel(isi, kolom.nama_unit));

            if (!kodeSkema && !namaSkema && !kodeUnit && !judulUnit) {
                continue;
            }

            jumlahBaris++;

            const placeholder = pesanPlaceholder([
                sel(isi, kolom.kode_skema),
                sel(isi, kolom.nama_skema),
                sel(isi, kolom.kode_unit),
                sel(isi, kolom.nama_unit),
            ]);

            if (placeholder) {
                this.masalah.push({ sumber, pesan: placeholder });

                // Baris di bawahnya yang mengikuti skema ini tidak perlu ikut dilaporkan "tanpa kode skema".
                if (kodeSkema) {
                    skemaAktif = { nomor: kodeSkema, nama: null };
                }

                continue;
            }

            if (kodeSkema) {
                skemaAktif = { nomor: kodeSkema, nama: namaSkema || null };

                if (kolom.nama_skema !== undefined) {
                    this.tambahSkema(kodeSkema, namaSkema || null, sumber);
                }
            } else if (namaSkema) {
                if (kolom.kode_skema !== undefined) {
                    this.masalah.push({ sumber, pesan: `Kode skema untuk "${namaSkema}" kosong.` });
                    skemaAktif = null;
                    continue;
                }

                // Sheet unit yang hanya menyebut nama skema: dicocokkan dengan skema di file lain.
                skemaAktif = { nomor: null, nama: namaSkema };
            }

            if (!punyaUnit || (!kodeUnit && !judulUnit)) {
                continue;
            }

            if (!kodeUnit) {
                this.masalah.push({ sumber, pesan: `Kode unit untuk "${judulUnit}" kosong.` });
                continue;
            }

            if (!judulUnit) {
                this.masalah.push({ sumber, pesan: `Judul unit ${kodeUnit} kosong.` });
                continue;
            }

            if (!skemaAktif && kolom.kode_skema === undefined && kolom.nama_skema === undefined) {
                this.sheetTanpaSkema.add(kunciSheet);
            }

            this.unit.push({ skema: skemaAktif, kode: kodeUnit, judul: judulUnit, sumber });
        }

        this.sheet.push({ file, sheet, jenis, jumlahBaris });
    }

    selesai(): HasilBaca {
        for (const file of new Set(this.sheet.map((s) => s.file))) {
            if (this.sheet.every((s) => s.file !== file || s.jenis === null)) {
                this.masalah.push({
                    sumber: null,
                    pesan: `${file}: judul kolom tidak dikenali. Gunakan judul kode_skema, nama_skema, kode_unit, judul_unit.`,
                });
            }
        }

        const daftarSkema = [...this.skema.values()];
        const unit: UnitImport[] = [];
        const sumberUnit: SumberBaris[] = [];
        const sudahAda = new Map<string, UnitMentah>();
        const sheetBermasalah = new Set<string>();

        for (const mentah of this.unit) {
            const nomor = this.cariNomorSkema(mentah, daftarSkema, sheetBermasalah);

            if (!nomor) {
                continue;
            }

            const kunci = `${nomor}|${mentah.kode}`;
            const lama = sudahAda.get(kunci);

            if (lama) {
                if (!samaNama(lama.judul, mentah.judul)) {
                    this.masalah.push({
                        sumber: mentah.sumber,
                        pesan: `Unit ${mentah.kode} di skema ${nomor} berjudul "${mentah.judul}", padahal di ${labelSumber(lama.sumber)} berjudul "${lama.judul}".`,
                    });
                }

                continue;
            }

            sudahAda.set(kunci, mentah);
            unit.push({ nomor_skema: nomor, kode: mentah.kode, judul: mentah.judul });
            sumberUnit.push(mentah.sumber);
        }

        if (daftarSkema.length === 0 && unit.length === 0 && this.masalah.length === 0) {
            this.masalah.push({ sumber: null, pesan: 'Tidak ada data skema maupun unit kompetensi di file yang dipilih.' });
        }

        return {
            skema: daftarSkema.map((s) => s.data),
            sumberSkema: daftarSkema.map((s) => s.sumber),
            unit,
            sumberUnit,
            sheet: this.sheet,
            masalah: this.masalah,
        };
    }

    private cariNomorSkema(mentah: UnitMentah, daftarSkema: { data: SkemaImport }[], sheetBermasalah: Set<string>): string | null {
        if (mentah.skema?.nomor) {
            return mentah.skema.nomor;
        }

        if (mentah.skema?.nama) {
            const nama = mentah.skema.nama;
            const cocok = daftarSkema.filter((s) => s.data.judul && samaNama(s.data.judul, nama));

            if (cocok.length === 1) {
                return cocok[0].data.nomor;
            }

            this.masalah.push({
                sumber: mentah.sumber,
                pesan:
                    cocok.length === 0
                        ? `Skema "${nama}" tidak ditemukan di file. Tambahkan kolom kode_skema pada sheet unit.`
                        : `Ada lebih dari satu skema bernama "${nama}". Tambahkan kolom kode_skema pada sheet unit.`,
            });

            return null;
        }

        // Sheet unit tanpa kolom skema hanya bisa diimport bila file lain berisi tepat satu skema.
        if (daftarSkema.length === 1) {
            return daftarSkema[0].data.nomor;
        }

        const kunciSheet = `${mentah.sumber.file}\u0000${mentah.sumber.sheet}`;

        if (!sheetBermasalah.has(kunciSheet)) {
            sheetBermasalah.add(kunciSheet);
            this.masalah.push({
                sumber: this.sheetTanpaSkema.has(kunciSheet) ? null : mentah.sumber,
                pesan: this.sheetTanpaSkema.has(kunciSheet)
                    ? `${mentah.sumber.file} › ${mentah.sumber.sheet}: unit tidak menyebut skemanya. Tambahkan kolom kode_skema.`
                    : 'Unit ini tidak memiliki kode skema.',
            });
        }

        return null;
    }
}

const fileTeks = (nama: string) => /\.(csv|tsv|txt)$/i.test(nama);

/**
 * Baca setiap sheet berisi data dari semua file. Dipakai bersama oleh import skema dan import soal APL-02.
 */
export async function bacaSemuaSheet(
    files: File[],
    terimaSheet: (file: string, sheet: string, baris: unknown[][], barisAwal: number) => void,
    laporkan: (masalah: Masalah) => void,
) {
    // Dimuat saat dibutuhkan saja supaya halaman daftar skema tetap ringan.
    const XLSX = await import('xlsx');

    for (const file of files) {
        let buku: import('xlsx').WorkBook;

        try {
            // CSV dibaca sebagai teks UTF-8 dan tanpa konversi angka, supaya kode seperti 001 tidak berubah menjadi 1.
            buku = fileTeks(file.name)
                ? XLSX.read(await file.text(), { type: 'string', raw: true })
                : XLSX.read(await file.arrayBuffer(), { type: 'array', cellFormula: false, cellHTML: false });
        } catch {
            laporkan({ sumber: null, pesan: `${file.name}: file tidak bisa dibaca. Pastikan formatnya Excel, ODS, atau CSV.` });
            continue;
        }

        if (buku.SheetNames.every((namaSheet) => !buku.Sheets[namaSheet]?.['!ref'])) {
            laporkan({ sumber: null, pesan: `${file.name}: file kosong.` });
            continue;
        }

        for (const namaSheet of buku.SheetNames) {
            const lembar = buku.Sheets[namaSheet];

            if (!lembar?.['!ref']) {
                continue;
            }

            const barisAwal = XLSX.utils.decode_range(lembar['!ref']).s.r;
            const baris = XLSX.utils.sheet_to_json<unknown[]>(lembar, { header: 1, raw: false, defval: '', blankrows: true });

            terimaSheet(file.name, namaSheet, baris, barisAwal);
        }
    }
}

/**
 * Baca semua sheet dari semua file lalu gabungkan menjadi satu daftar skema dan unit.
 */
export async function bacaFileImport(files: File[]): Promise<HasilBaca> {
    const pengumpul = new PengumpulData();

    await bacaSemuaSheet(
        files,
        (file, sheet, baris, barisAwal) => pengumpul.bacaSheet(file, sheet, baris, barisAwal),
        (masalah) => pengumpul.masalah.push(masalah),
    );

    return pengumpul.selesai();
}

/**
 * Template satu sheet gabungan. Isinya placeholder yang harus diganti (import menolaknya bila
 * tertinggal). Sel skema yang kosong otomatis mengikuti skema di atasnya.
 */
export async function unduhTemplateImport() {
    const XLSX = await import('xlsx');

    const lembar = XLSX.utils.aoa_to_sheet([
        ['kode_skema', 'nama_skema', 'kode_unit', 'judul_unit'],
        ['<kode skema 1>', '<nama skema 1>', '<kode unit 1>', '<judul unit 1>'],
        ['', '', '<kode unit 2>', '<judul unit 2>'],
        ['<kode skema 2>', '<nama skema 2>', '<kode unit 3>', '<judul unit 3>'],
    ]);
    lembar['!cols'] = [{ wch: 18 }, { wch: 32 }, { wch: 18 }, { wch: 60 }];

    const buku = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(buku, lembar, 'Skema dan Unit');
    XLSX.writeFile(buku, 'template-import-skema-unit.xlsx');
}
