import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    /** Akun khusus testing yang bisa berpindah peran. */
    akun_uji: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    items?: NavItem[];
    /** Batasi menu ke peran tertentu; kosong berarti tampil untuk semua peran. */
    roles?: UserRole[];
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: Flash;
    notifikasi: NotifikasiShared | null;
    [key: string]: unknown;
}

export interface Flash {
    /** Id unik per flash, supaya toast tidak tampil dua kali untuk flash yang sama. */
    id?: string | null;
    success?: string | null;
    error?: string | null;
    warning?: string | null;
    status?: string | null;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    from: number | null;
    to: number | null;
    per_page: number;
    last_page: number;
    total: number;
}

export interface SkemaSertifikasi {
    id_skema: number;
    /** Kode acak untuk URL; id tidak pernah ditampilkan di alamat halaman. */
    ulid: string;
    judul: string;
    nomor: string;
    unit_kompetensi_count?: number;
    unit_kompetensi?: UnitKompetensi[];
}

export interface UnitKompetensi {
    id_unit_kompetensi: number;
    ulid: string;
    id_skema: number;
    kode: string;
    judul: string;
    urutan: number;
    /** Jumlah elemen asesmen mandiri (FR-APL-02) yang sudah disiapkan admin. */
    elemen_count?: number;
}

export type UserRole = 'admin' | 'asesor' | 'petugas_tuk' | 'asesi';

export interface User {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Tuk {
    id_tuk: number;
    ulid: string;
    nama: string;
    /** Alamat lengkap: detail jalan beserta kelurahan, kecamatan, kota/kabupaten, dan provinsi. */
    alamat: string;
}

export interface AsesorAccount {
    id_asesor: number;
    ulid: string;
    kode_asesor: string | null;
    nama: string;
    no_reg: string;
    email: string | null;
    dibuat_pada: string | null;
    status: AsesorStatus;
}

/** Tahap akun asesor: menunggu verifikasi email → masih password sementara → aktif. */
export type AsesorStatus = 'menunggu_verifikasi' | 'password_sementara' | 'aktif';

/** Tahap akun petugas TUK; berbeda dari asesor, akun petugas bisa dinonaktifkan admin. */
export type PetugasTukStatus = AsesorStatus | 'nonaktif';

export interface PetugasTukAccount {
    id_petugas_tuk: number;
    ulid: string;
    nama: string;
    no_telp: string | null;
    email: string | null;
    /** Nama TUK yang dipegang, urut abjad. */
    tuk: string[];
    status: PetugasTukStatus;
    /** Pasangan jadwal bersamaan di TUK berbeda yang sama-sama dipegang petugas ini. */
    bentrok: BentrokJadwalPetugas[];
}

/** Dua jadwal pada tanggal yang sama dan jam beririsan di TUK berbeda (BentrokPetugasTuk::tampilkan). */
export interface BentrokJadwalPetugas {
    tanggal: string;
    jadwal: JadwalBentrok[];
}

/** Pilihan TUK pada formulir akun petugas. */
export interface PilihanTuk {
    id_tuk: number;
    nama: string;
}

/** Biodata yang diisi sendiri oleh asesor dari portalnya. */
export interface AsesorBiodata {
    kode_asesor: string | null;
    nama: string;
    no_reg: string;
    email: string;
    lengkap: boolean;
    foto_url: string | null;
    nik: string | null;
    tempat_lahir: string | null;
    tgl_lahir: string | null;
    jenis_kelamin: string | null;
    no_telp: string | null;
    alamat: string | null;
    provinsi: string | null;
    kota: string | null;
    kecamatan: string | null;
    kelurahan: string | null;
    pendidikan_terakhir: string | null;
    instansi: string | null;
    bidang_keahlian: string | null;
    masa_berlaku_sertifikat: string | null;
    diperbarui_pada: string | null;
}

export interface AsesorBiodataOptions {
    jenis_kelamin: Record<string, string>;
    pendidikan: Record<string, string>;
    /** Batas karakter isian teks bebas, sama dengan validasi di server. */
    batas_karakter: Record<'tempat_lahir' | 'bidang_keahlian' | 'instansi' | 'alamat', number>;
}

/** Data yang dicetak pada Kartu Tanda Asesor. */
export interface KartuAsesor {
    kode_asesor: string | null;
    nama: string;
    no_reg: string;
    lengkap: boolean;
    foto_url: string | null;
    bidang_keahlian: string | null;
    instansi: string | null;
    masa_berlaku_sertifikat: string | null;
    kedaluwarsa: boolean;
}

export interface NotifikasiItem {
    id: string;
    judul: string;
    pesan: string;
    tipe: 'info' | 'sukses' | 'gagal' | 'peringatan';
    dibaca: boolean;
    waktu: string | null;
}

export interface NotifikasiShared {
    belum_dibaca: number;
    terbaru: NotifikasiItem[];
}

export type StatusPeriode = 'dibuka' | 'dijadwalkan' | 'ditutup';

export interface SkemaOption {
    id_skema: number;
    judul: string;
    nomor: string;
    unit_kompetensi_count?: number;
}

export interface PeriodePendaftaran {
    id_periode: number;
    ulid: string;
    nama: string;
    tanggal_buka: string;
    tanggal_tutup: string;
    kuota: number | null;
    kuota_terpakai: number;
    aktif: boolean;
    status: StatusPeriode;
    skema: SkemaOption[];
    jumlah_permohonan: number;
    permohonan_menunggu: number;
}

export type StatusPermohonan = 'diajukan' | 'diterima' | 'ditolak' | 'dibatalkan';

export interface PermohonanRingkas {
    id_permohonan: number;
    ulid: string;
    nomor: string;
    status: StatusPermohonan;
    status_label: string;
    skema: { id_skema: number; ulid: string; judul: string; nomor: string } | null;
    periode: { id_periode: number; ulid: string; nama: string } | null;
    lokasi: Tuk | null;
    /** Permohonan berjalan yang lokasinya dikosongkan admin dan harus dipilih ulang oleh asesi. */
    perlu_pilih_lokasi: boolean;
    nama_asesi: string | null;
    kode_asesi: string | null;
    diajukan_pada: string | null;
    diverifikasi_pada: string | null;
}

export interface DokumenPermohonan {
    jenis: string;
    label: string;
    wajib: boolean;
    identitas: boolean;
    ada: boolean;
    nama_file: string | null;
    ukuran: number | null;
    url: string | null;
}

export interface PermohonanDetail extends Omit<PermohonanRingkas, 'skema'> {
    tujuan_asesmen: string;
    catatan_verifikasi: string | null;
    cek_dokumen: Record<string, boolean>;
    verifikator: string | null;
    skema: {
        id_skema: number;
        ulid: string;
        judul: string;
        nomor: string;
        unit_kompetensi: { id_unit_kompetensi: number; kode: string; judul: string }[];
    };
    pemohon: Record<string, string | null> & { nama_lengkap: string; kode_asesi: string };
    dokumen: DokumenPermohonan[];
    riwayat_lokasi: RiwayatLokasi[];
    riwayat_status: RiwayatStatus[];
}

/** Satu perubahan status permohonan: diajukan, diterima/ditolak, diajukan ulang, dibatalkan. */
export interface RiwayatStatus {
    id_riwayat_status: number;
    status: StatusPermohonan;
    label: string;
    catatan: string | null;
    oleh: string | null;
    waktu: string | null;
}

export interface RiwayatLokasi {
    id_riwayat: number;
    waktu: string | null;
    lokasi_lama: string | null;
    lokasi_baru: string | null;
    keterangan: string;
    oleh: string | null;
}

/** Definisi jenis dokumen APL-01 dari server (JenisDokumen::definisi). */
export interface JenisDokumenDef {
    jenis: string;
    label: string;
    wajib: boolean;
    identitas: boolean;
    accept: string;
    maks_mb: number;
}

/** Keadaan kode OTP dari server (KodeVerifikasi::status), dalam detik. */
export interface OtpStatus {
    terkirim: boolean;
    kedaluwarsa_dalam: number;
    kirim_ulang_dalam: number;
    sisa_kirim_ulang: number;
}

/** Status akun asesi: aktif, dinonaktifkan sendiri oleh asesi, atau dikunci (dinonaktifkan) admin. */
export type StatusAkunAsesi = 'aktif' | 'nonaktif' | 'dikunci';

export interface AkunAsesi {
    id_user: number;
    ulid: string;
    nama: string;
    kode_asesi: string | null;
    email: string;
    no_telp: string | null;
    jumlah_permohonan: number;
    terdaftar: string | null;
    status: StatusAkunAsesi;
    nonaktif_sejak: string | null;
    alasan_nonaktif: string | null;
}

/** Satu elemen kompetensi di editor admin; id kosong berarti elemen baru. Type alias supaya bisa dipakai useForm. */
export type ElemenForm = {
    id_elemen: number | null;
    nama: string;
    pertanyaan: string[];
    /** Sudah dijawab pada APL-02 yang terkirim, jadi tidak bisa dihapus. */
    terpakai?: boolean;
};

/** Keadaan FR-APL-02 sebuah permohonan: belum dibuka, draf, atau sudah dikirim. */
export type StatusApl02 = 'baru' | 'draf' | 'terkirim';

export interface Apl02Ringkas {
    status: StatusApl02;
    diajukan_pada: string | null;
    /** Nomor E-ID Card bila sudah terbit. */
    kartu: string | null;
}

export interface Apl02Elemen {
    id_elemen: number;
    nomor: number;
    nama: string;
    pertanyaan: { nomor: string; teks_pertanyaan: string }[];
}

export interface Apl02Unit {
    id_unit_kompetensi: number;
    kode: string;
    judul: string;
    elemen: Apl02Elemen[];
}

export type PenilaianApl02 = 'K' | 'BK';

export interface Apl02Jawaban {
    penilaian: PenilaianApl02 | null;
    bukti: string | null;
    /** Kolom V, A, T, M diisi asesor. */
    v?: boolean;
    a?: boolean;
    t?: boolean;
    m?: boolean;
}

export interface Apl02Formulir {
    permohonan: { ulid: string; nomor: string };
    kepala: {
        skema: { judul: string; nomor: string };
        tuk: string | null;
        asesor: string | null;
        no_reg_asesor: string | null;
        peserta: string;
        kode_asesi: string;
        tanggal: string | null;
    };
    unit: Apl02Unit[];
    jawaban: Record<string, Apl02Jawaban>;
    status: StatusApl02;
    diajukan_pada: string | null;
    rekomendasi: { catatan: string | null; portofolio: boolean; uji_kompetensi: boolean } | null;
    kartu: string | null;
    unit_belum_siap: string[];
}

/** Data yang dicetak pada E-ID Card peserta. */
export interface KartuPeserta {
    nomor: string;
    nama: string;
    kode_asesi: string;
    skema: string;
    nomor_skema: string;
    tuk: string | null;
    periode: string | null;
    nomor_permohonan: string;
    foto_url: string | null;
    diterbitkan: string;
    url_verifikasi: string;
    berlaku: boolean;
}

/** Jadwal uji kompetensi: masih disusun (draf) atau sudah ditetapkan dan diumumkan (definitif). */
export type StatusJadwal = 'draf' | 'definitif';

export type StatusPenugasan = 'menunggu' | 'diterima' | 'ditolak' | 'dibatalkan';

/** Bentuk jadwal dari JadwalPresenter::jadwal. */
export interface JadwalRingkas {
    id_jadwal: number;
    ulid: string;
    periode: { ulid: string; nama: string } | null;
    skema: { judul: string; nomor: string };
    tuk: { nama: string; alamat: string };
    /** Mis. "Senin, 16 November 2026". */
    tanggal: string;
    tanggal_singkat: string;
    /** Mis. "08.00–12.00 WITA". */
    waktu: string;
    ruang: string | null;
    keterangan: string | null;
    kuota: number;
    status: StatusJadwal;
    ditetapkan_pada: string | null;
    sudah_lewat: boolean;
}

/** Bentuk penawaran penugasan dari JadwalPresenter::penugasan. */
export interface PenugasanRingkas {
    id_penugasan: number;
    ulid: string;
    status: StatusPenugasan;
    alasan_penolakan: string | null;
    dikirim_pada: string;
    direspons_pada: string | null;
    nomor_surat_tugas: string | null;
    surat_tugas_berlaku: boolean;
    /** Nomor kelompok asesmen; terisi saat jadwal ditetapkan. */
    nomor_kelompok: number | null;
    /** Ruang khusus kelompok ini; null berarti mengikuti ruang jadwal. */
    ruang_kelompok: string | null;
    asesor: { id_asesor: number; nama: string; no_reg: string; kode_asesor: string | null };
}

/** Jadwal definitif yang ditampilkan ke peserta, lengkap dengan asesornya. */
export interface JadwalPeserta extends JadwalRingkas {
    asesor: { nama: string; no_reg: string };
    kelompok: { nama: string; nomor_urut: number | null; ruang: string | null } | null;
    kehadiran: { status: Kehadiran; jam: string | null; metode: string | null };
}

/** Kehadiran peserta pada hari pelaksanaan; yang belum dicatat sampai harinya lewat dianggap tidak hadir. */
export type Kehadiran = 'hadir' | 'tidak_hadir' | 'belum';

export type MetodePresensi = 'scan_qr' | 'manual';

export interface RekapPresensi {
    total: number;
    hadir: number;
    tidak_hadir: number;
    belum: number;
}

/** Bentuk peserta dari PelaksanaanPresenter::peserta. */
export interface PesertaPelaksanaan {
    /** ULID permohonan; dipakai di URL presensi. */
    ulid: string;
    nomor_permohonan: string;
    nama: string;
    kode_asesi: string;
    nomor_kartu: string | null;
    alasan_kartu_tidak_berlaku: string | null;
    foto_url: string | null;
    id_penugasan: number;
    kelompok: string | null;
    nomor_urut: number | null;
    ruang: string | null;
    asesor: string;
    kehadiran: Kehadiran;
    jam_presensi: string | null;
    metode_presensi: MetodePresensi | null;
    pencatat: string | null;
    keterangan_presensi: string | null;
    /** Null untuk petugas TUK, yang hanya memeriksa identitas. */
    apl02_url: string | null;
}

/** Bentuk kelompok dari PelaksanaanPresenter::kelompok. */
export interface KelompokPelaksanaan {
    id_penugasan: number;
    ulid: string;
    nomor: number | null;
    nama: string | null;
    ruang: string | null;
    ruang_kelompok: string | null;
    asesor: { nama: string; no_reg: string };
    rekap: RekapPresensi;
}

/** Ringkasan jadwal yang menabrak jadwal lain, dari BentrokPetugasTuk. */
export interface JadwalBentrok {
    ulid: string;
    tuk: string;
    waktu: string;
    skema: string;
}

/** Petugas TUK suatu jadwal yang juga memegang jadwal bersamaan di TUK lain (BentrokPetugasTuk::untukJadwal). */
export interface BentrokPetugasJadwal {
    petugas: { nama: string; jadwal: JadwalBentrok[] }[];
    /** Semua petugas TUK ini bentrok: tidak ada yang pasti bisa hadir. */
    tanpa_petugas_bebas: boolean;
}

/** Hasil validasi QR E-ID Card dari PresensiController::periksa. */
export interface HasilPeriksaQr {
    hasil: 'valid' | 'sudah_hadir' | 'kelompok_lain' | 'ditolak';
    pesan: string;
    peserta: (Partial<PesertaPelaksanaan> & { nama: string; nomor_kartu: string | null; kode_asesi: string }) | PesertaPelaksanaan | null;
}
