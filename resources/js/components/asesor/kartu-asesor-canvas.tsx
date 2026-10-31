import {
    drawKerangka,
    drawKodeBawahFoto,
    drawPasFoto,
    drawQr,
    FONT,
    KARTU_HEIGHT,
    KARTU_WIDTH,
    loadImage,
    WARNA,
    wrapText,
    type KartuCanvasHandle,
} from '@/lib/kartu-canvas';
import { type KartuAsesor } from '@/types';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';

export type KartuAsesorCanvasHandle = KartuCanvasHandle;

interface KartuAsesorCanvasProps {
    asesor: KartuAsesor;
    lembaga: string;
    diterbitkan: string;
    className?: string;
}

async function drawKartu(canvas: HTMLCanvasElement, { asesor, lembaga, diterbitkan }: KartuAsesorCanvasProps) {
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    // Tunggu font web termuat supaya teks tidak digambar dengan font cadangan.
    await document.fonts.ready;

    const foto = asesor.foto_url ? await loadImage(asesor.foto_url).catch(() => null) : null;

    const W = KARTU_WIDTH;
    const H = KARTU_HEIGHT;

    drawKerangka(ctx, lembaga);

    // Judul kartu.
    ctx.fillStyle = WARNA.primer;
    ctx.font = `600 26px ${FONT}`;
    ctx.letterSpacing = '6px';
    ctx.fillText('KARTU TANDA ASESOR', 330, 212);
    ctx.letterSpacing = '0px';

    // Pita "tidak berlaku" di atas bagian bawah foto bila sertifikat asesor sudah lewat masa berlakunya.
    const kotakFoto = drawPasFoto(ctx, foto, asesor.kedaluwarsa ? 'TIDAK BERLAKU' : null);

    if (asesor.kode_asesor) {
        drawKodeBawahFoto(ctx, asesor.kode_asesor, kotakFoto);
    }

    // QR kode asesor di pojok kanan bawah, tepat di atas footer.
    const qrSize = 152;
    const qrX = W - 56 - qrSize;
    const qrY = H - 76 - 16 - qrSize;

    if (asesor.kode_asesor) {
        drawQr(ctx, asesor.kode_asesor, qrX, qrY, qrSize);
    }

    // Data asesor.
    const tx = 330;
    const maxNama = W - tx - 56;
    // Baris data sejajar dengan QR, jadi lebarnya berhenti sebelum QR.
    const maxBaris = qrX - 24 - tx;
    // Baris terakhir harus berakhir di atas garis footer.
    const batasBawah = H - 76 - 14;

    const dataBaris = [
        { label: 'No. Registrasi / MET', nilai: asesor.no_reg, warna: WARNA.teks },
        { label: 'Bidang Keahlian', nilai: asesor.bidang_keahlian ?? '-', warna: WARNA.teks },
        { label: 'Berlaku s.d.', nilai: asesor.masa_berlaku_sertifikat ?? '-', warna: asesor.kedaluwarsa ? WARNA.bahaya : WARNA.teks },
    ];

    // Teks panjang turun ke baris berikutnya, tidak dipotong. Bila semuanya tidak muat di atas footer,
    // ukuran huruf seluruh blok diperkecil bertahap sampai muat.
    const susun = (skala: number) => {
        ctx.font = `600 ${Math.round(40 * skala)}px ${FONT}`;
        let nama = wrapText(ctx, asesor.nama, maxNama);

        // Nama yang sangat panjang bisa turun sampai sejajar QR; saat itu lebarnya ikut dibatasi.
        if (268 + (nama.length - 1) * 46 * skala > qrY - 8) {
            nama = wrapText(ctx, asesor.nama, maxBaris);
        }

        ctx.font = `600 ${Math.round(27 * skala)}px ${FONT}`;
        const isi = dataBaris.map((baris) => wrapText(ctx, baris.nilai, maxBaris));

        let y = 268 + nama.length * 46 * skala;
        let akhir = y;

        const posisi = isi.map((lines) => {
            const label = y;
            const nilai = y + 34 * skala;

            akhir = nilai + (lines.length - 1) * 32 * skala;
            y = akhir + 38 * skala;

            return { label, nilai };
        });

        return { skala, nama, isi, posisi, muat: akhir <= batasBawah };
    };

    let tata = susun(1);

    for (let skala = 0.95; !tata.muat && skala >= 0.6; skala -= 0.05) {
        tata = susun(skala);
    }

    ctx.fillStyle = WARNA.teks;
    ctx.font = `600 ${Math.round(40 * tata.skala)}px ${FONT}`;
    tata.nama.forEach((line, i) => ctx.fillText(line, tx, 268 + i * 46 * tata.skala));

    dataBaris.forEach((baris, i) => {
        ctx.fillStyle = WARNA.teksRedup;
        ctx.font = `500 ${Math.round(19 * tata.skala)}px ${FONT}`;
        ctx.fillText(baris.label.toUpperCase(), tx, tata.posisi[i].label);

        ctx.fillStyle = baris.warna;
        ctx.font = `600 ${Math.round(27 * tata.skala)}px ${FONT}`;
        tata.isi[i].forEach((line, j) => ctx.fillText(line, tx, tata.posisi[i].nilai + j * 32 * tata.skala));
    });

    // Footer.
    ctx.fillStyle = WARNA.garis;
    ctx.fillRect(0, H - 76, W, 2);

    ctx.fillStyle = WARNA.teksRedup;
    ctx.font = `500 19px ${FONT}`;
    ctx.fillText(`Diterbitkan ${diterbitkan}`, 56, H - 32);

    // Instansi panjang turun ke baris berikutnya; hurufnya diperkecil bila lebih dari dua baris.
    if (asesor.instansi) {
        let ukuran = 19;
        let lines = wrapText(ctx, asesor.instansi, 440);

        while (lines.length > 2 && ukuran > 14) {
            ukuran -= 1;
            ctx.font = `500 ${ukuran}px ${FONT}`;
            lines = wrapText(ctx, asesor.instansi, 440);
        }

        // Baris-baris instansi berpusat pada garis teks "Diterbitkan".
        const tinggiBaris = ukuran * 1.25;
        const awal = H - 32 - ((lines.length - 1) * tinggiBaris) / 2;

        ctx.textAlign = 'right';
        lines.forEach((line, i) => ctx.fillText(line, W - 56, awal + i * tinggiBaris));
        ctx.textAlign = 'left';
    }

    ctx.restore();
}

/**
 * Kartu Tanda Asesor yang digambar di <canvas>, sehingga bisa langsung diunduh
 * sebagai PNG resolusi cetak tanpa proses di server.
 */
const KartuAsesorCanvas = forwardRef<KartuAsesorCanvasHandle, KartuAsesorCanvasProps>(function KartuAsesorCanvas(props, ref) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const [ready, setReady] = useState(false);

    useImperativeHandle(ref, () => ({
        toBlob: () =>
            new Promise((resolve) => {
                if (!canvasRef.current || !ready) {
                    resolve(null);
                    return;
                }

                canvasRef.current.toBlob(resolve, 'image/png');
            }),
        toDataUrl: () => (canvasRef.current && ready ? canvasRef.current.toDataURL('image/png') : null),
    }));

    const { asesor, lembaga, diterbitkan } = props;

    useEffect(() => {
        let cancelled = false;

        if (canvasRef.current) {
            setReady(false);
            drawKartu(canvasRef.current, { asesor, lembaga, diterbitkan }).then(() => !cancelled && setReady(true));
        }

        return () => {
            cancelled = true;
        };
    }, [asesor, lembaga, diterbitkan]);

    return (
        <canvas
            ref={canvasRef}
            width={KARTU_WIDTH}
            height={KARTU_HEIGHT}
            className={props.className}
            role="img"
            aria-label={`Kartu Tanda Asesor ${asesor.nama}, kode asesor ${asesor.kode_asesor ?? '-'}, no. registrasi ${asesor.no_reg}`}
        />
    );
});

export default KartuAsesorCanvas;
