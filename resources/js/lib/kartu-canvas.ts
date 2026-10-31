import QRCode from 'qrcode';

/**
 * Bahan bersama untuk kartu yang digambar di <canvas> (Kartu Tanda Asesor dan E-ID Card peserta):
 * ukuran kartu ID, warna, logo, menggambar teks/foto/QR, serta unduh PNG dan cetak.
 */

/** Ukuran kartu ID standar CR80 (85,6 × 54 mm) pada resolusi cetak ±300 dpi. */
export const KARTU_WIDTH = 1012;
export const KARTU_HEIGHT = 638;

export const FONT = '"Instrument Sans", ui-sans-serif, system-ui, sans-serif';

export const WARNA = {
    primer: '#1e3a8a',
    primerTerang: '#2563eb',
    aksen: '#f59e0b',
    teks: '#0f172a',
    teksRedup: '#64748b',
    garis: '#e2e8f0',
    bahaya: '#dc2626',
};

/** Path ikon logo aplikasi (sama dengan AppLogoIcon), viewBox 40 × 42. */
export const LOGO_PATH =
    'M17.2 5.63325L8.6 0.855469L0 5.63325V32.1434L16.2 41.1434L32.4 32.1434V23.699L40 19.4767V9.85547L31.4 5.07769L22.8 9.85547V18.2999L17.2 21.411V5.63325ZM38 18.2999L32.4 21.411V15.2545L38 12.1434V18.2999ZM36.9409 10.4439L31.4 13.5221L25.8591 10.4439L31.4 7.36561L36.9409 10.4439ZM24.8 18.2999V12.1434L30.4 15.2545V21.411L24.8 18.2999ZM23.8 20.0323L29.3409 23.1105L16.2 30.411L10.6591 27.3328L23.8 20.0323ZM7.6 27.9212L15.2 32.1434V38.2999L2 30.9666V7.92116L7.6 11.0323V27.9212ZM8.6 9.29991L3.05913 6.22165L8.6 3.14339L14.1409 6.22165L8.6 9.29991ZM30.4 24.8101L17.2 32.1434V38.2999L30.4 30.9666V24.8101ZM9.6 11.0323L15.2 7.92117V22.5221L9.6 25.6333V11.0323Z';

export interface KartuCanvasHandle {
    /** Gambar kartu sebagai PNG, atau null bila canvas belum siap. */
    toBlob: () => Promise<Blob | null>;
    toDataUrl: () => string | null;
}

export function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = src;
    });
}

export function roundedRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
    ctx.beginPath();
    ctx.roundRect(x, y, w, h, r);
}

/**
 * Wrap text: teks turun ke baris berikutnya selebar maxWidth, tanpa batas baris dan tanpa dipotong.
 * Kata yang lebih panjang dari satu baris (mis. nomor tanpa spasi) dipecah per huruf.
 */
export function wrapText(ctx: CanvasRenderingContext2D, text: string, maxWidth: number): string[] {
    const lines: string[] = [];
    let current = '';

    for (const word of text.split(/\s+/).filter(Boolean)) {
        const candidate = current ? `${current} ${word}` : word;

        if (ctx.measureText(candidate).width <= maxWidth) {
            current = candidate;
            continue;
        }

        if (current) {
            lines.push(current);
        }

        current = '';

        for (const huruf of word) {
            if (current && ctx.measureText(current + huruf).width > maxWidth) {
                lines.push(current);
                current = huruf;
            } else {
                current += huruf;
            }
        }
    }

    if (current) {
        lines.push(current);
    }

    return lines.length > 0 ? lines : ['-'];
}

/**
 * QR di atas pelat putih, dengan zona tenang 2 modul supaya mudah dipindai.
 * Modul digambar sebagai kotak biasa sehingga tetap tajam saat kartu dicetak.
 */
export function drawQr(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, size: number) {
    const { modules } = QRCode.create(text, { errorCorrectionLevel: 'M' });
    const tepi = 2;
    const modul = Math.floor(size / (modules.size + tepi * 2));
    const offset = (size - modul * modules.size) / 2;

    ctx.fillStyle = '#ffffff';
    roundedRect(ctx, x, y, size, size, 12);
    ctx.fill();

    ctx.fillStyle = WARNA.teks;

    for (let row = 0; row < modules.size; row++) {
        for (let col = 0; col < modules.size; col++) {
            if (modules.get(row, col)) {
                ctx.fillRect(x + offset + col * modul, y + offset + row * modul, modul, modul);
            }
        }
    }
}

/** Gambar foto mengisi kotak tanpa distorsi (seperti object-fit: cover). */
export function drawCover(ctx: CanvasRenderingContext2D, image: HTMLImageElement, x: number, y: number, w: number, h: number) {
    const scale = Math.max(w / image.width, h / image.height);
    const sw = w / scale;
    const sh = h / scale;

    ctx.drawImage(image, (image.width - sw) / 2, (image.height - sh) / 2, sw, sh, x, y, w, h);
}

/** Latar putih berornamen, header bergradasi dengan logo dan nama lembaga. Clip kartu tetap aktif sampai ctx.restore(). */
export function drawKerangka(ctx: CanvasRenderingContext2D, lembaga: string) {
    const W = KARTU_WIDTH;
    const H = KARTU_HEIGHT;

    ctx.clearRect(0, 0, W, H);

    roundedRect(ctx, 0, 0, W, H, 36);
    ctx.save();
    ctx.clip();

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);

    // Ornamen lingkaran samar di kanan bawah.
    ctx.fillStyle = 'rgba(37, 99, 235, 0.06)';
    ctx.beginPath();
    ctx.arc(W - 40, H - 30, 260, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(W - 40, H - 30, 170, 0, Math.PI * 2);
    ctx.fill();

    // Header.
    const header = ctx.createLinearGradient(0, 0, W, 0);
    header.addColorStop(0, WARNA.primer);
    header.addColorStop(1, WARNA.primerTerang);
    ctx.fillStyle = header;
    ctx.fillRect(0, 0, W, 150);

    ctx.fillStyle = WARNA.aksen;
    ctx.fillRect(0, 150, W, 8);

    // Logo.
    ctx.save();
    ctx.translate(48, 34);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.15)';
    roundedRect(ctx, 0, 0, 84, 84, 18);
    ctx.fill();
    ctx.translate(18, 16);
    ctx.scale(1.2, 1.2);
    ctx.fillStyle = '#ffffff';
    ctx.fill(new Path2D(LOGO_PATH), 'evenodd');
    ctx.restore();

    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#ffffff';
    // Nama lembaga yang panjang diperkecil hurufnya, tidak dipotong.
    let ukuranLembaga = 42;
    ctx.font = `600 ${ukuranLembaga}px ${FONT}`;

    while (ctx.measureText(lembaga.toUpperCase()).width > W - 220 && ukuranLembaga > 20) {
        ukuranLembaga -= 1;
        ctx.font = `600 ${ukuranLembaga}px ${FONT}`;
    }

    ctx.fillText(lembaga.toUpperCase(), 156, 80);

    ctx.fillStyle = 'rgba(255, 255, 255, 0.85)';
    ctx.font = `500 24px ${FONT}`;
    ctx.fillText('LEMBAGA SERTIFIKASI PROFESI', 156, 116);
}

/**
 * Pas foto 3 × 4 berbingkai putih. Pita merah di bagian bawah foto bila `pita` diisi (mis. kartu tidak berlaku).
 */
export function drawPasFoto(ctx: CanvasRenderingContext2D, foto: HTMLImageElement | null, pita: string | null) {
    const fx = 56;
    const fy = 196;
    const fw = 228;
    const fh = 304;

    ctx.save();
    ctx.shadowColor = 'rgba(15, 23, 42, 0.18)';
    ctx.shadowBlur = 18;
    ctx.shadowOffsetY = 6;
    ctx.fillStyle = '#ffffff';
    roundedRect(ctx, fx - 8, fy - 8, fw + 16, fh + 16, 20);
    ctx.fill();
    ctx.restore();

    ctx.save();
    roundedRect(ctx, fx, fy, fw, fh, 14);
    ctx.clip();
    ctx.fillStyle = '#f1f5f9';
    ctx.fillRect(fx, fy, fw, fh);

    if (foto) {
        drawCover(ctx, foto, fx, fy, fw, fh);
    } else {
        ctx.fillStyle = WARNA.teksRedup;
        ctx.font = `500 22px ${FONT}`;
        ctx.textAlign = 'center';
        ctx.fillText('Pas foto', fx + fw / 2, fy + fh / 2);
        ctx.textAlign = 'left';
    }

    if (pita) {
        ctx.fillStyle = 'rgba(220, 38, 38, 0.92)';
        ctx.fillRect(fx, fy + fh - 54, fw, 54);
        ctx.fillStyle = '#ffffff';
        ctx.font = `600 24px ${FONT}`;
        ctx.textAlign = 'center';
        ctx.fillText(pita, fx + fw / 2, fy + fh - 19);
        ctx.textAlign = 'left';
    }
    ctx.restore();

    return { fx, fy, fw, fh };
}

/** Teks di bawah foto, seperti nomor pada kartu identitas. */
export function drawKodeBawahFoto(ctx: CanvasRenderingContext2D, kode: string, foto: { fx: number; fy: number; fw: number; fh: number }) {
    ctx.fillStyle = WARNA.teks;
    ctx.font = `600 24px ${FONT}`;
    ctx.letterSpacing = '2px';
    ctx.textAlign = 'center';
    ctx.fillText(kode, foto.fx + foto.fw / 2, foto.fy + foto.fh + 44);
    ctx.textAlign = 'left';
    ctx.letterSpacing = '0px';
}

/** Unduh kartu sebagai file PNG. */
export async function unduhKartu(handle: KartuCanvasHandle | null, namaFile: string) {
    const blob = await handle?.toBlob();

    if (!blob) {
        return;
    }

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = namaFile;
    link.click();
    URL.revokeObjectURL(url);
}

/** Cetak di jendela terpisah dengan ukuran kertas pas kartu, sekaligus jalur "Simpan sebagai PDF". */
export function cetakKartu(handle: KartuCanvasHandle | null, judul: string) {
    const dataUrl = handle?.toDataUrl();
    const win = dataUrl ? window.open('', '_blank', 'width=720,height=520') : null;

    if (!dataUrl || !win) {
        return;
    }

    win.document.write(`<!doctype html>
<html><head><title>${judul}</title>
<style>
@page { size: 85.6mm 54mm; margin: 0; }
html, body { margin: 0; padding: 0; }
img { display: block; width: 85.6mm; height: 54mm; }
</style></head>
<body><img src="${dataUrl}" alt="${judul}"></body></html>`);
    win.document.close();

    const img = win.document.querySelector('img');
    const doPrint = () => {
        win.focus();
        win.print();
    };

    if (img?.complete) {
        doPrint();
    } else {
        img?.addEventListener('load', doPrint);
    }
}

/** Nama file aman dari sebuah kode, mis. "EID-2026-00001" → "e-id-card-eid-2026-00001.png". */
export function namaFileKartu(awalan: string, kode: string): string {
    return `${awalan}-${kode
        .replace(/[^A-Za-z0-9]+/g, '-')
        .replace(/^-|-$/g, '')
        .toLowerCase()}.png`;
}
