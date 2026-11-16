import { HTMLAttributes } from 'react';

/**
 * Penanda error sebuah isian. Pesannya tidak ditampilkan di bawah isian, melainkan sebagai toast
 * (lib/toast) untuk kesalahan paling atas di form. Penanda ini tetap dirender (tersembunyi secara
 * visual, tetap terbaca pembaca layar) karena dipakai untuk:
 * - lib/arahkan-ke-error: menentukan isian salah paling atas, lalu menggulir & memfokuskannya;
 * - CSS (app.css): memerahkan bingkai setiap isian yang salah.
 */
export default function InputError({ message, ...props }: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        // className pemanggil (jarak/perataan teks) diabaikan karena penanda ini tidak tampil.
        <p {...props} data-input-error="" className="sr-only">
            {message}
        </p>
    ) : null;
}
