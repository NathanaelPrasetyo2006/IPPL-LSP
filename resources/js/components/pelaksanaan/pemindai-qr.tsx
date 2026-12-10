import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import jsQR from 'jsqr';
import { Camera, CameraOff, LoaderCircle, ScanLine, SwitchCamera } from 'lucide-react';
import { FormEventHandler, useCallback, useEffect, useRef, useState } from 'react';

interface PemindaiQrProps {
    /** Dipanggil dengan isi QR (atau teks yang diketik/dikirim pemindai genggam). */
    onPindai: (teks: string) => void;
    /** Pindaian dijeda selama hasil sebelumnya sedang diperiksa atau dikonfirmasi petugas. */
    dijeda: boolean;
    memeriksa: boolean;
}

/** Jarak minimal antar-pemindaian frame; jsQR cukup berat untuk ponsel kelas menengah. */
const JEDA_FRAME_MS = 150;
/** QR yang sama tidak diproses ulang dalam rentang ini, supaya kartu yang masih di depan kamera tidak terkirim berkali-kali. */
const JEDA_QR_SAMA_MS = 4000;
/** Sisi terpanjang gambar yang dipindai; cukup untuk QR E-ID Card dan jauh lebih ringan dari resolusi penuh kamera. */
const SISI_MAKS = 640;

function pesanErrorKamera(error: unknown): string {
    const nama = error instanceof DOMException ? error.name : '';

    if (nama === 'NotAllowedError' || nama === 'SecurityError') {
        return 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser, atau ketik nomor E-ID Card di kolom bawah.';
    }

    if (nama === 'NotFoundError' || nama === 'OverconstrainedError') {
        return 'Kamera tidak ditemukan di perangkat ini. Gunakan pemindai genggam atau ketik nomor E-ID Card.';
    }

    if (nama === 'NotReadableError') {
        return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.';
    }

    return 'Kamera tidak dapat dinyalakan. Gunakan pemindai genggam atau ketik nomor E-ID Card.';
}

/**
 * Pemindai QR E-ID Card lewat kamera perangkat, plus kolom isian untuk pemindai genggam (yang
 * "mengetik" isi QR lalu Enter) atau nomor kartu yang diketik manual bila QR rusak.
 */
export default function PemindaiQr({ onPindai, dijeda, memeriksa }: PemindaiQrProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const frameRef = useRef<number | null>(null);
    const terakhirRef = useRef<{ teks: string; waktu: number }>({ teks: '', waktu: 0 });
    const dijedaRef = useRef(dijeda);
    const onPindaiRef = useRef(onPindai);
    /**
     * Naik setiap kali kamera dimatikan (termasuk saat komponen dilepas). Permintaan kamera yang masih
     * menunggu izin browser membandingkannya setelah await: bila berubah, stream-nya langsung dihentikan
     * supaya kamera tidak tetap menyala setelah pengguna pindah halaman.
     */
    const percobaanRef = useRef(0);

    const [kameraAktif, setKameraAktif] = useState(false);
    const [menyalakan, setMenyalakan] = useState(false);
    const [errorKamera, setErrorKamera] = useState<string | null>(null);
    const [daftarKamera, setDaftarKamera] = useState<MediaDeviceInfo[]>([]);
    const [indeksKamera, setIndeksKamera] = useState(0);
    const [ketikan, setKetikan] = useState('');

    dijedaRef.current = dijeda;
    onPindaiRef.current = onPindai;

    // getUserMedia hanya tersedia di HTTPS atau localhost.
    const kameraDidukung = typeof navigator !== 'undefined' && !!navigator.mediaDevices?.getUserMedia;

    const matikanKamera = useCallback(() => {
        percobaanRef.current++;

        if (frameRef.current !== null) {
            cancelAnimationFrame(frameRef.current);
            frameRef.current = null;
        }

        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;

        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }

        setKameraAktif(false);
    }, []);

    const pindaiFrame = useCallback(() => {
        let terakhirDipindai = 0;

        const langkah = (waktu: number) => {
            frameRef.current = requestAnimationFrame(langkah);

            const video = videoRef.current;

            if (!video || video.readyState < video.HAVE_ENOUGH_DATA || dijedaRef.current || waktu - terakhirDipindai < JEDA_FRAME_MS) {
                return;
            }

            terakhirDipindai = waktu;

            const skala = Math.min(1, SISI_MAKS / Math.max(video.videoWidth, video.videoHeight));
            const lebar = Math.round(video.videoWidth * skala);
            const tinggi = Math.round(video.videoHeight * skala);

            canvasRef.current ??= document.createElement('canvas');
            const canvas = canvasRef.current;
            canvas.width = lebar;
            canvas.height = tinggi;

            const ctx = canvas.getContext('2d', { willReadFrequently: true });

            if (!ctx) {
                return;
            }

            ctx.drawImage(video, 0, 0, lebar, tinggi);
            const kode = jsQR(ctx.getImageData(0, 0, lebar, tinggi).data, lebar, tinggi, { inversionAttempts: 'dontInvert' });

            if (!kode?.data) {
                return;
            }

            const sekarang = Date.now();

            if (kode.data === terakhirRef.current.teks && sekarang - terakhirRef.current.waktu < JEDA_QR_SAMA_MS) {
                return;
            }

            terakhirRef.current = { teks: kode.data, waktu: sekarang };
            navigator.vibrate?.(80);
            onPindaiRef.current(kode.data);
        };

        frameRef.current = requestAnimationFrame(langkah);
    }, []);

    const nyalakanKamera = useCallback(
        async (indeks: number, kamera: MediaDeviceInfo[]) => {
            matikanKamera();
            const percobaan = percobaanRef.current;
            const usang = () => percobaan !== percobaanRef.current;
            let stream: MediaStream | null = null;

            setErrorKamera(null);
            setMenyalakan(true);

            try {
                const deviceId = kamera[indeks]?.deviceId;
                stream = await navigator.mediaDevices.getUserMedia({
                    video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } },
                    audio: false,
                });

                // Komponen sudah dilepas atau kamera dimatikan/diganti selama menunggu izin.
                if (usang()) {
                    stream.getTracks().forEach((track) => track.stop());
                    return;
                }

                streamRef.current = stream;

                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                    await videoRef.current.play();
                }

                if (usang()) {
                    return;
                }

                // Label perangkat baru tersedia setelah izin kamera diberikan.
                if (kamera.length === 0) {
                    const perangkat = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput');

                    if (usang()) {
                        return;
                    }

                    const aktif = stream.getVideoTracks()[0]?.getSettings().deviceId;

                    setDaftarKamera(perangkat);
                    setIndeksKamera(
                        Math.max(
                            0,
                            perangkat.findIndex((d) => d.deviceId === aktif),
                        ),
                    );
                }

                setKameraAktif(true);
                setMenyalakan(false);
                pindaiFrame();
            } catch (error) {
                if (usang()) {
                    // matikanKamera() versi terbaru sudah berjalan; stream yang sempat didapat tetap dihentikan.
                    stream?.getTracks().forEach((track) => track.stop());
                    return;
                }

                matikanKamera();
                setErrorKamera(pesanErrorKamera(error));
                setMenyalakan(false);
            }
        },
        [matikanKamera, pindaiFrame],
    );

    useEffect(() => matikanKamera, [matikanKamera]);

    const gantiKamera = () => {
        const berikutnya = (indeksKamera + 1) % daftarKamera.length;
        setIndeksKamera(berikutnya);
        void nyalakanKamera(berikutnya, daftarKamera);
    };

    const kirimKetikan: FormEventHandler = (e) => {
        e.preventDefault();

        if (ketikan.trim() === '' || dijeda) {
            return;
        }

        onPindai(ketikan.trim());
        setKetikan('');
    };

    return (
        <div className="grid gap-4">
            <div className="relative aspect-[4/3] overflow-hidden rounded-lg bg-slate-950">
                <video ref={videoRef} className={cn('size-full object-cover', !kameraAktif && 'hidden')} muted playsInline />

                {kameraAktif && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <div
                            className={cn(
                                'size-3/5 max-h-60 max-w-60 rounded-xl border-4 transition-colors',
                                dijeda ? 'border-white/30' : 'border-emerald-400/90',
                            )}
                        />
                        {!dijeda && <ScanLine className="absolute size-10 animate-pulse text-emerald-300/80" />}
                    </div>
                )}

                {kameraAktif && dijeda && (
                    <div className="absolute inset-x-0 bottom-0 bg-black/60 px-3 py-2 text-center text-xs text-white">
                        {memeriksa ? 'Memeriksa E-ID Card…' : 'Pindaian dijeda sampai hasil di samping diselesaikan.'}
                    </div>
                )}

                {!kameraAktif && (
                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center text-slate-300">
                        <Camera className="size-10 opacity-60" />
                        <p className="max-w-xs text-sm">
                            {kameraDidukung
                                ? 'Nyalakan kamera lalu arahkan ke QR pada E-ID Card peserta (cetak atau di layar ponsel).'
                                : 'Kamera hanya bisa dipakai bila aplikasi dibuka lewat HTTPS. Gunakan pemindai genggam atau ketik nomor E-ID Card.'}
                        </p>
                        {kameraDidukung && (
                            <Button type="button" onClick={() => nyalakanKamera(indeksKamera, daftarKamera)} disabled={menyalakan}>
                                {menyalakan ? <LoaderCircle className="animate-spin" /> : <Camera />}
                                Nyalakan kamera
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {errorKamera && <p className="text-sm text-red-600 dark:text-red-400">{errorKamera}</p>}

            {kameraAktif && (
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" size="sm" onClick={matikanKamera}>
                        <CameraOff />
                        Matikan kamera
                    </Button>
                    {daftarKamera.length > 1 && (
                        <Button type="button" variant="outline" size="sm" onClick={gantiKamera} disabled={menyalakan}>
                            <SwitchCamera />
                            Ganti kamera
                        </Button>
                    )}
                </div>
            )}

            <form onSubmit={kirimKetikan} className="grid gap-1.5">
                <label htmlFor="kode-pindai" className="text-sm font-medium">
                    Pemindai genggam / nomor E-ID Card
                </label>
                <div className="flex gap-2">
                    <Input
                        id="kode-pindai"
                        value={ketikan}
                        onChange={(e) => setKetikan(e.target.value)}
                        placeholder="Mis. EID-2026-00001"
                        autoComplete="off"
                        spellCheck={false}
                        disabled={dijeda}
                    />
                    <Button type="submit" variant="secondary" disabled={dijeda || ketikan.trim() === ''}>
                        {memeriksa && <LoaderCircle className="animate-spin" />}
                        Periksa
                    </Button>
                </div>
                <p className="text-muted-foreground text-xs">Pemindai genggam cukup diarahkan ke QR saat kolom ini aktif.</p>
            </form>
        </div>
    );
}
