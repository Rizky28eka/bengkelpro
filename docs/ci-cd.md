# CI/CD

## CI
Workflow `.github/workflows/ci.yml` menjalankan dua job pada push ke `main` dan pada pull request.
- `api`: `composer install`, Pint (`--test`), PHPStan/larastan, lalu PHPUnit. Tes memakai SQLite memori (`api/phpunit.xml`), jadi CI tidak memakai layanan MySQL; MySQL 8.4 hanya dipakai di produksi. Satu tes (`test_dokumen_peran_sinkron_dengan_kode`) dikecualikan karena membaca `docs/peran.md` yang tidak ada di repo ini.
- `web`: pnpm, ESLint dan Prettier, `vue-tsc`, Vitest, `vite build`.

## Cabang `release`
Job `release` di workflow CI menjalankan `git push origin HEAD:refs/heads/release`. Job ini hanya jalan pada push ke `main` dan hanya setelah semua job CI hijau, jadi `release` selalu menunjuk commit yang lulus CI. Tidak ada tag, tidak ada kunci SSH, dan GitHub tidak punya akses ke server.

## Sisi server (BELUM dipasang)
Model yang dituju adalah model tarik: server yang menarik cabang `release`, bukan GitHub yang mendorong. **Penarik di VPS untuk project ini belum dipasang oleh pekerjaan ini dan harus disiapkan terpisah.** Sampai itu selesai, tidak ada deploy otomatis; cabang `release` hanya penanda commit yang aman dirilis.

Catatan bengkelpro: rilis berversi lewat `deploy/deploy.sh` (`git archive` HEAD ke `/srv/bengkelpro/releases/<hash>`, lalu build dan `up -d` dari komputer pengembang). Penarik yang memakai cabang `release` perlu dibuat dan memanggil alur yang sama.
