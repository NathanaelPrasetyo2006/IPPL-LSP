import { arahkanKeError } from '@/lib/arahkan-ke-error';
import { type Flash } from '@/types';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';

/** Satu toast validasi saja: kiriman berikutnya menggantikan toast sebelumnya, bukan menumpuk. */
const ID_TOAST_VALIDASI = 'validasi-form';

/** Batas percobaan (per frame) menunggu React merender penanda error setelah respons datang. */
const MAKS_FRAME = 10;

/**
 * Pesan flash dari server (session success/error/warning/status) ditampilkan sebagai toast.
 * Tiap flash membawa id unik dari HandleInertiaRequests, jadi flash yang ikut terbawa
 * pada partial reload atau render ulang tidak muncul dua kali.
 */
const flashTampil = new Set<string>();

export function tampilkanFlash(flash: Flash | null | undefined): void {
    if (!flash?.id || flashTampil.has(flash.id)) {
        return;
    }

    flashTampil.add(flash.id);

    if (flash.error) {
        toast.error(flash.error);
    }

    if (flash.success) {
        toast.success(flash.success);
    }

    if (flash.warning) {
        // Peringatan dibiarkan lebih lama karena biasanya perlu ditindaklanjuti.
        toast.warning(flash.warning, { duration: 10000 });
    }

    if (flash.status) {
        toast.info(flash.status);
    }
}

/**
 * Error validasi ditampilkan sebagai toast berisi kesalahan paling atas di form, lalu halaman
 * digulir dan difokuskan ke isian itu. Isian lain yang salah tetap bertanda merah, dan pengguna
 * membetulkannya berurutan dari atas: setelah dikirim ulang, toast pindah ke kesalahan berikutnya.
 */
function tampilkanErrorValidasi(errors: Record<string, string>): void {
    const semua = Object.values(errors).filter(Boolean);

    if (semua.length === 0) {
        return;
    }

    const tampilkan = (pesan: string) =>
        toast.error(pesan, {
            id: ID_TOAST_VALIDASI,
            description: semua.length > 1 ? `Masih ada ${semua.length - 1} isian lain yang perlu diperbaiki.` : undefined,
        });

    // Penanda error baru ada setelah React merender ulang; dicoba beberapa frame.
    let sisa = MAKS_FRAME;
    const coba = () => {
        const pesan = arahkanKeError();

        if (pesan) {
            tampilkan(pesan);
        } else if (--sisa > 0) {
            requestAnimationFrame(coba);
        } else {
            // Error tanpa isian yang tampil (mis. kolom di dialog yang tertutup): urutan aturan di server.
            tampilkan(semua[0]);
        }
    };

    requestAnimationFrame(coba);
}

/** Respons bukan halaman Inertia (403, 404, 419, 500, ...). */
export function pesanStatusHttp(status: number): string {
    if (status === 403) return 'Anda tidak memiliki akses untuk tindakan ini.';
    if (status === 404) return 'Data tidak ditemukan atau sudah dihapus. Muat ulang halaman lalu coba lagi.';
    if (status === 413) return 'Ukuran file yang diunggah terlalu besar.';
    if (status === 419) return 'Sesi Anda sudah berakhir. Muat ulang halaman lalu coba lagi.';
    if (status === 429) return 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.';
    if (status === 503) return 'Aplikasi sedang dalam pemeliharaan. Coba lagi beberapa saat lagi.';
    if (status >= 500) return 'Terjadi kesalahan pada server. Coba lagi beberapa saat lagi.';

    return `Permintaan tidak dapat diproses (kode ${status}).`;
}

/**
 * Pasang sekali di app.tsx: semua penanganan error dan pesan flash tampil sebagai toast.
 */
export function pasangToast(): void {
    router.on('success', (event) => tampilkanFlash(event.detail.page.props.flash as Flash | undefined));

    router.on('error', (event) => tampilkanErrorValidasi(event.detail.errors as Record<string, string>));

    router.on('invalid', (event) => {
        toast.error(pesanStatusHttp(event.detail.response.status));

        // Saat pengembangan, halaman error Laravel tetap ditampilkan untuk debugging.
        if (import.meta.env.PROD) {
            event.preventDefault();
        }
    });

    router.on('exception', (event) => {
        toast.error('Tidak dapat terhubung ke server. Periksa koneksi internet Anda lalu coba lagi.');

        if (import.meta.env.PROD) {
            event.preventDefault();
        }
    });
}

/**
 * Matikan validasi bawaan browser (gelembung "Please fill out this field") di semua form, termasuk
 * yang muncul belakangan seperti isi dialog. Validasi tetap dijalankan server dan hasilnya tampil
 * sebagai toast lewat pasangToast(), berurutan dari isian paling atas.
 */
export function matikanValidasiBawaan(): void {
    const matikan = (akar: ParentNode) => {
        akar.querySelectorAll('form:not([novalidate])').forEach((form) => form.setAttribute('novalidate', ''));
    };

    matikan(document);

    new MutationObserver((perubahan) => {
        for (const { addedNodes } of perubahan) {
            addedNodes.forEach((node) => {
                if (node instanceof HTMLFormElement) {
                    node.noValidate = true;
                } else if (node instanceof Element) {
                    matikan(node);
                }
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
}
