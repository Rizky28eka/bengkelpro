<div align="right">

[English](README.md) · **Bahasa Indonesia**

</div>

# BengkelPro: manajemen bengkel kendaraan

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Vue.js](https://img.shields.io/badge/Vue.js-3-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white)](https://vuejs.org)
[![Inertia.js](https://img.shields.io/badge/Inertia.js-3-9553E9?style=flat-square&logo=inertia&logoColor=white)](https://inertiajs.com)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)

**BengkelPro** membantu bengkel kecil menjalankan harinya: order kerja, kendaraan dan pelanggan, katalog jasa dan suku cadang dengan stok, estimasi yang disetujui pelanggan lewat tautan, nota dan pembayaran, pembelian, inspeksi, pengingat, dan laporan harian. Tiap peran (pemilik, kasir, montir, gudang, pelanggan) hanya melihat yang ia perlukan.

> Bolo Digital · **Demo** publik di [bengkelpro.hellobolo.id](https://bengkelpro.hellobolo.id) dengan data fiktif yang direset tiap hari.

![Halaman depan BengkelPro di laptop](docs/images/mockup.jpg)

## Daftar isi

- [Fitur](#fitur)
- [Peran](#peran)
- [Tangkapan layar](#tangkapan-layar)
- [Teknologi](#teknologi)
- [Menjalankan lokal](#menjalankan-lokal)
- [Pengujian](#pengujian)
- [Penyebaran](#penyebaran)
- [Status dan batasan](#status-dan-batasan)
- [Penulis](#penulis)

## Fitur

- **Order kerja:** status dari menunggu, dikerjakan, selesai, sampai dibatalkan, montir yang ditugaskan, keluhan pelanggan dan angka odometer, beserta baris jasa dan suku cadang.
- **Pelanggan dan kendaraan:** riwayat kendaraan per pelanggan.
- **Katalog dan stok:** suku cadang dan jasa dengan harga, stok, dan titik pesan ulang, plus penanda stok menipis di beranda.
- **Estimasi:** pelanggan menyetujui atau menolak estimasi dari tautan publik tanpa akun.
- **Nota dan pembayaran:** nota yang bisa dicetak, uang muka, sisa tagihan, dan pembayaran yang dicatat dengan kunci idempotensi sehingga percobaan ulang tidak tercatat dua kali.
- **Garansi** untuk pekerjaan dan suku cadang.
- **Pembelian:** pemasok dan pesanan pembelian.
- **Inspeksi kendaraan:** daftar periksa per order kerja dengan hasil yang bisa dicetak.
- **Pengingat:** pengingat servis dan jatuh tempo beserta status pengirimannya.
- **Notifikasi dan pesan:** notifikasi dalam aplikasi dengan preferensi per pengguna, dan pesan antara bengkel dan pelanggan.
- **Laporan harian** dengan ekspor CSV, **log audit**, dan pencarian global (Ctrl K).
- **Mode demo:** masuk demo satu klik per peran dan reset harian terjadwal, hanya aktif bila `DEMO_MODE=true`.
- **API:** API token (Sanctum) yang diuraikan di [`api/openapi.json`](api/openapi.json), dibuat untuk melayani aplikasi mobile.

## Peran

| Peran | Bisa |
|---|---|
| **Pemilik** | Semuanya, termasuk staf, laporan, dan log audit |
| **Kasir** | Pelanggan, order kerja, nota, dan pembayaran |
| **Montir** | Order kerja dan inspeksi miliknya |
| **Gudang** | Katalog, stok, dan pembelian |
| **Pelanggan** | Kendaraan, order kerja, estimasi, dan pesan miliknya sendiri |

Peran ditegakkan di server. Menyembunyikan menu bukan kontrolnya.

## Tangkapan layar

Diambil dari aplikasi sungguhan dengan database lokal berisi data demo fiktif (*Bengkel Contoh Maju*).

| Beranda | Masuk | Dasbor |
|---|---|---|
| ![Beranda](docs/screenshots/00-beranda.jpg) | ![Masuk](docs/screenshots/01-masuk.jpg) | ![Dasbor](docs/screenshots/02-dasbor.jpg) |

| Order kerja | Satu order beserta nota | Pelanggan |
|---|---|---|
| ![Order kerja](docs/screenshots/03-order.jpg) | ![Satu order kerja](docs/screenshots/04-detail-order.jpg) | ![Pelanggan](docs/screenshots/05-pelanggan.jpg) |

| Katalog dan stok | Pembelian | Pengingat |
|---|---|---|
| ![Katalog](docs/screenshots/06-katalog.jpg) | ![Pembelian](docs/screenshots/07-pembelian.jpg) | ![Pengingat](docs/screenshots/08-pengingat.jpg) |

| Laporan harian | Pesan | |
|---|---|---|
| ![Laporan harian](docs/screenshots/09-laporan.jpg) | ![Pesan](docs/screenshots/10-pesan.jpg) | |

## Teknologi

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 12 di PHP 8.4, token Sanctum, Reverb (WebSocket), antrean database |
| Web | Inertia 3, Vue 3, TypeScript, Tailwind CSS 4, Vite |
| Database | MySQL 8.4 (produksi); SQLite di memori untuk uji bawaan |
| Mutu | Pint, PHPStan, tes fitur bergaya PHPUnit, ESLint, Vitest, Playwright |
| Penyebaran | Docker Compose (web FrankenPHP, antrean, penjadwal, Reverb, MySQL) di belakang nginx |

## Menjalankan lokal

Butuh PHP 8.4, Composer, Node.js, dan pnpm.

```bash
cd api
composer install
cp .env.example .env && php artisan key:generate
# isi DB_* di .env (MySQL 8) atau DB_CONNECTION=sqlite dengan berkas DB_DATABASE, lalu:
php artisan migrate
php artisan db:seed --class=DemoSeeder   # data demo fiktif, hanya lokal
pnpm install && pnpm dev                 # di terminal lain: php artisan serve
```

Akun demo dan kata sandi lokalnya didefinisikan di [`api/database/seeders/DemoSeeder.php`](api/database/seeders/DemoSeeder.php). Seeder menolak berjalan di produksi kecuali `DEMO_MODE=true`.

## Pengujian

```bash
cd api
php artisan test            # tes fitur dan unit (SQLite di memori)
./vendor/bin/pint --test && ./vendor/bin/phpstan analyse --memory-limit=1G
pnpm lint && pnpm typecheck && pnpm test
```

Hasil terakhir `php artisan test` di sini: 443 lulus, 55 dilewati, 1 gagal. Tes yang gagal (`PermissionMatrixTest`, "dokumen peran sinkron dengan kode") membandingkan matriks peran dengan dokumen di `docs/` yang tidak ada dalam cuplikan ini (lihat di bawah). Tes yang dilewati tidak dijalankan pada konfigurasi SQLite bawaan.

## Penyebaran

Seluruh aplikasi berjalan di Docker pada satu server, dengan hanya nginx dan certbot di host. Lihat [`deploy/README.md`](deploy/README.md). Alamat server dan rahasia tidak disimpan di repositori; `deploy/setup-env.sh` membuatnya di server.

## Status dan batasan

- Repositori ini adalah **cuplikan rilis yang terpasang** (`api/` dan `deploy/`), dipulihkan dari server pada 10 Desember 2026. Isinya satu commit, jadi riwayat aslinya tidak ada di sini.
- Monorepo aslinya juga punya aplikasi mobile Flutter dan dokumen rancangan; keduanya **tidak** ada dalam cuplikan ini.
- Demo publik adalah peragaan dengan data fiktif, bukan bengkel produksi.
- Tes belum dijalankan terhadap MySQL pada cuplikan ini.

## Penulis

**Rizky Eka Haryadi**: [GitHub](https://github.com/Rizky28eka) · [heyeka.io](https://heyeka.io)
