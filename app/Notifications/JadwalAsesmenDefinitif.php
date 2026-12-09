<?php

namespace App\Notifications;

use App\Models\PesertaJadwal;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Jadwal definitif uji kompetensi untuk peserta: tanggal, waktu, TUK/ruang, dan asesornya.
 */
class JadwalAsesmenDefinitif extends NotifikasiAplikasi
{
    public function __construct(private readonly PesertaJadwal $peserta) {}

    public function toMail(object $notifiable): MailMessage
    {
        $j = $this->peserta->jadwal;
        $p = $this->peserta->permohonan;
        $asesor = $this->peserta->penugasan->asesor;

        $mail = (new MailMessage)
            ->subject("Jadwal Uji Kompetensi {$p->skema->judul}")
            ->greeting("Halo, {$p->dataDiri->nama_lengkap}")
            ->line('Jadwal uji kompetensi Anda sudah ditetapkan. Mohon hadir sesuai jadwal berikut:')
            ->line("**Skema:** {$p->skema->judul} ({$p->skema->nomor})")
            ->line("**Hari/tanggal:** {$j->tanggalLengkap()}")
            ->line("**Waktu:** {$j->waktu()}")
            ->line("**TUK:** {$j->tuk->nama}, {$j->tuk->alamatLengkap()}");

        if ($ruang = $this->peserta->penugasan->ruang()) {
            $mail->line("**Ruang:** {$ruang}");
        }

        if ($kelompok = $this->kelompok()) {
            $mail->line("**Kelompok:** {$kelompok}");
        }

        $mail->line("**Asesor:** {$asesor->nama} (No. Reg. {$asesor->no_reg})");

        if ($j->keterangan) {
            $mail->line("**Catatan:** {$j->keterangan}");
        }

        return $mail
            ->line('Bawa E-ID Card peserta (cetak atau di ponsel) dan kartu identitas asli. QR pada E-ID Card dipindai petugas sebagai presensi. Datang paling lambat 30 menit sebelum asesmen dimulai.')
            ->action('Lihat Jadwal', route('sertifikasi.show', $p))
            ->salutation('Salam, Admin LSP');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $j = $this->peserta->jadwal;
        $p = $this->peserta->permohonan;
        $ruang = ($r = $this->peserta->penugasan->ruang()) ? ", ruang {$r}" : '';
        $kelompok = ($k = $this->kelompok()) ? " ({$k})" : '';

        return [
            'judul' => 'Jadwal uji kompetensi ditetapkan',
            'pesan' => "Uji kompetensi skema {$p->skema->judul}: {$j->tanggalLengkap()}, {$j->waktu()} di {$j->tuk->nama}{$ruang}. Asesor: {$this->peserta->penugasan->asesor->nama}{$kelompok}.",
            'url' => route('sertifikasi.show', $p, absolute: false),
            'tipe' => 'sukses',
        ];
    }

    /**
     * Mis. "Kelompok 2, nomor peserta 03".
     */
    private function kelompok(): ?string
    {
        $nama = $this->peserta->penugasan->namaKelompok();

        if ($nama === null) {
            return null;
        }

        return $this->peserta->nomor_urut ? sprintf('%s, nomor peserta %02d', $nama, $this->peserta->nomor_urut) : $nama;
    }
}
