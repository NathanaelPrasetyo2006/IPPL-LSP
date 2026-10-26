# Laravel + React Starter Kit

## Introduction

Our React starter kit provides a robust, modern starting point for building Laravel applications with a React frontend using [Inertia](https://inertiajs.com).

Inertia allows you to build modern, single-page React applications using classic server-side routing and controllers. This lets you enjoy the frontend power of React combined with the incredible backend productivity of Laravel and lightning-fast Vite compilation.

This React starter kit utilizes React 19, TypeScript, Tailwind, and the [shadcn/ui](https://ui.shadcn.com) component library.

## Menjalankan dengan Docker

Service yang dijalankan: `web` (nginx, port 8000), `app` (PHP-FPM 8.5), `queue` (queue worker), dan `db` (PostgreSQL 16, port host 5433).
Kedua port hanya terbuka di `127.0.0.1`. Di server, pasang reverse proxy HTTPS (mis. Caddy) ke `127.0.0.1:8000`; set `APP_BIND=0.0.0.0` hanya bila web perlu dibuka langsung tanpa proxy.

1. Siapkan `.env` (salin dari `.env.example`), isi `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan pengaturan mail.
   `DB_HOST`/`DB_PORT` tidak perlu diubah, compose otomatis mengarahkannya ke container `db`.
   Belum punya `APP_KEY`? Jalankan `docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show`.
2. Build dan jalankan: `docker compose up -d --build` (migrasi berjalan otomatis saat container `app` start).
3. Isi data awal (sekali saja): `docker compose exec app php artisan db:seed --force`.
4. Buka http://localhost:8000.

Perintah lain:

- Log: `docker compose logs -f app queue`
- Artisan: `docker compose exec app php artisan <perintah>`
- Stop: `docker compose down` (data database dan file unggahan tetap tersimpan di volume `pgdata` dan `storage`; tambahkan `-v` untuk ikut menghapusnya)

Setelah mengubah kode, jalankan ulang `docker compose up -d --build` karena kode dan aset dibekukan di dalam image.
Untuk production, set `COMPOSER_NO_DEV=1`, `APP_ENV=production`, dan `APP_DEBUG=false` di `.env`.
Jangan jalankan `db:seed` di production karena membuat admin `admin@example.com` berpassword `password`; cukup `db:seed --class=NegaraSeeder --force` lalu buat akun admin sendiri.

## Official Documentation

Documentation for all Laravel starter kits can be found on the [Laravel website](https://laravel.com/docs/starter-kits).

## Contributing

Thank you for considering contributing to our starter kit! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## License

The Laravel + React starter kit is open-sourced software licensed under the MIT license.
