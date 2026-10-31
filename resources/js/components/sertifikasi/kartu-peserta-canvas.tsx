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
import { type KartuPeserta } from '@/types';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';

interface KartuPesertaCanvasProps {
    kartu: KartuPeserta;
    lembaga: string;
    className?: string;
}

async function drawKartu(canvas: HTMLCanvasElement, { kartu, lembaga }: KartuPesertaCanvasProps) {
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    // Tunggu font web termuat supaya teks tidak digambar dengan font cadangan.
    await document.fonts.ready;

    const foto = kartu.foto_url ? await loadImage(kartu.foto_url).catch(() => null) : null;

    const W = KARTU_WIDTH;
    const H = KARTU_HEIGHT;

    drawKerangka(ctx, lembaga);

    ctx.fillStyle = WARNA.primer;
    ctx.font = `600 26px ${FONT}`;
    ctx.letterSpacing = '6px';
    ctx.fillText('E-ID CARD PESERTA', 330, 212);
    ctx.letterSpacing = '0px';

    const kotakFoto = drawPasFoto(ctx, foto, kartu.berlaku ? null : 'TIDAK BERLAKU');
    drawKodeBawahFoto(ctx, kartu.nomor, kotakFoto);

    // QR berisi alamat halaman cek keabsahan kartu, di pojok kanan bawah tepat di atas footer.
    const qrSize = 152;
    const qrX = W - 56 - qrSize;
    const qrY = H - 76 - 16 - qrSize;

    drawQr(ctx, kartu.url_verifikasi, qrX, qrY, qrSize);

    const tx = 330;
    const maxNama = W - tx - 56;
    // Baris data sejajar dengan QR, jadi lebarnya berhenti sebelum QR.
    const maxBaris = qrX - 24 - tx;
    // Baris terakhir harus berakhir di atas garis footer.
    const batasBawah = H - 76 - 14;

    const dataBaris = [
        { label: 'Kode Asesi', nilai: kartu.kode_asesi },
        { label: 'Skema Sertifikasi', nilai: kartu.skema },
        { label: 'Tempat Uji Kompetensi', nilai: kartu.tuk ?? '-' },
    ];

    // Teks panjang turun ke baris berikutnya, tidak dipotong. Bila semuanya tidak muat di atas footer,
    // ukuran huruf seluruh blok diperkecil bertahap sampai muat.
    const susun = (skala: number) => {
        ctx.font = `600 ${Math.round(40 * skala)}px ${FONT}`;
        let nama = wrapText(ctx, kartu.nama, maxNama);

        // Nama yang sangat panjang bisa turun sampai sejajar QR; saat itu lebarnya ikut dibatasi.
        if (268 + (nama.length - 1) * 46 * skala > qrY - 8) {
            nama = wrapText(ctx, kartu.nama, maxBaris);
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

    for (let skala = 0.95; !tata.muat && skala >= 0.55; skala -= 0.05) {
        tata = susun(skala);
    }

    ctx.fillStyle = WARNA.teks;
    ctx.font = `600 ${Math.round(40 * tata.skala)}px ${FONT}`;
    tata.nama.forEach((line, i) => ctx.fillText(line, tx, 268 + i * 46 * tata.skala));

    dataBaris.forEach((baris, i) => {
        ctx.fillStyle = WARNA.teksRedup;
        ctx.font = `500 ${Math.round(19 * tata.skala)}px ${FONT}`;
        ctx.fillText(baris.label.toUpperCase(), tx, tata.posisi[i].label);

        ctx.fillStyle = WARNA.teks;
        ctx.font = `600 ${Math.round(27 * tata.skala)}px ${FONT}`;
        tata.isi[i].forEach((line, j) => ctx.fillText(line, tx, tata.posisi[i].nilai + j * 32 * tata.skala));
    });

    // Footer.
    ctx.fillStyle = WARNA.garis;
    ctx.fillRect(0, H - 76, W, 2);

    ctx.fillStyle = WARNA.teksRedup;
    ctx.font = `500 19px ${FONT}`;
    ctx.fillText(`Diterbitkan ${kartu.diterbitkan}`, 56, H - 32);

    // Periode & nomor skema yang panjang diperkecil hurufnya supaya tidak menabrak teks "Diterbitkan".
    const keterangan = kartu.periode ? `${kartu.periode} · ${kartu.nomor_skema}` : kartu.nomor_skema;
    const lebarKeterangan = W - 56 - (56 + ctx.measureText(`Diterbitkan ${kartu.diterbitkan}`).width + 32);
    let ukuran = 19;

    while (ctx.measureText(keterangan).width > lebarKeterangan && ukuran > 12) {
        ukuran -= 1;
        ctx.font = `500 ${ukuran}px ${FONT}`;
    }

    ctx.textAlign = 'right';
    ctx.fillText(keterangan, W - 56, H - 32);
    ctx.textAlign = 'left';

    ctx.restore();
}

/**
 * E-ID Card peserta asesmen yang digambar di <canvas>, sehingga bisa langsung diunduh
 * sebagai PNG resolusi cetak tanpa proses di server.
 */
const KartuPesertaCanvas = forwardRef<KartuCanvasHandle, KartuPesertaCanvasProps>(function KartuPesertaCanvas(props, ref) {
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

    const { kartu, lembaga } = props;

    useEffect(() => {
        let cancelled = false;

        if (canvasRef.current) {
            setReady(false);
            drawKartu(canvasRef.current, { kartu, lembaga }).then(() => !cancelled && setReady(true));
        }

        return () => {
            cancelled = true;
        };
    }, [kartu, lembaga]);

    return (
        <canvas
            ref={canvasRef}
            width={KARTU_WIDTH}
            height={KARTU_HEIGHT}
            className={props.className}
            role="img"
            aria-label={`E-ID Card peserta ${kartu.nama}, nomor kartu ${kartu.nomor}, skema ${kartu.skema}`}
        />
    );
});

export default KartuPesertaCanvas;
