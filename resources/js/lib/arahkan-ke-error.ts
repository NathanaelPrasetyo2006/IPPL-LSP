/** Elemen yang bisa difokuskan sebagai "isian" milik sebuah pesan error, urut dari yang paling tepat. */
const ISIAN = [
    'input:not([type=hidden]):not([disabled])',
    'textarea:not([disabled])',
    'select:not([disabled])',
    'button[role=combobox]:not([disabled])',
    'button[role=checkbox]:not([disabled])',
    'button[role=radio]:not([disabled])',
    'button:not([disabled])',
].join(', ');

/** Batas naik ke elemen induk saat mencari isian di sekitar pesan error. */
const MAKS_NAIK = 3;

const terlihat = (el: Element) => el.getClientRects().length > 0;

/** Isian terdekat dari pesan error; diutamakan yang letaknya sebelum pesan, yaitu isian yang dimaksud. */
function isianUntuk(pesan: HTMLElement): HTMLElement | null {
    let wadah = pesan.parentElement;

    for (let naik = 0; wadah && naik < MAKS_NAIK; naik++, wadah = wadah.parentElement) {
        const kandidat = Array.from(wadah.querySelectorAll<HTMLElement>(ISIAN)).filter(terlihat);
        const sebelumPesan = kandidat.filter((el) => el.compareDocumentPosition(pesan) & Node.DOCUMENT_POSITION_FOLLOWING);
        const isian = sebelumPesan[0] ?? kandidat[0];

        if (isian) {
            return isian;
        }
    }

    return null;
}

/**
 * Gulir ke penanda error pertama dari atas (urut tampilan, bukan urut aturan validasi di server)
 * lalu fokuskan isiannya, supaya pengguna membetulkan form berurutan dari atas ke bawah.
 *
 * @returns Pesan error isian tersebut, atau null bila belum ada penanda error yang tampil.
 */
export function arahkanKeError(): string | null {
    const pesan = Array.from(document.querySelectorAll<HTMLElement>('[data-input-error]')).find(terlihat);

    if (!pesan) {
        return null;
    }

    const isian = isianUntuk(pesan);

    // Isian diletakkan di tengah layar supaya label di atasnya ikut terlihat.
    (isian ?? pesan).scrollIntoView({ behavior: 'smooth', block: 'center' });
    isian?.focus({ preventScroll: true });

    return pesan.textContent?.trim() || null;
}
