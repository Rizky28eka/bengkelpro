# api

Laravel 12 (PHP 8.4): API, web (Inertia + Vue 3 + TypeScript + Tailwind), dan antrean.

```bash
composer install
cp .env.example .env && php artisan key:generate
# isi DB_DATABASE dan DB_USERNAME (MySQL 8) di .env, lalu:
php artisan migrate
pnpm install && pnpm dev   # terminal lain: php artisan serve
```

Pemeriksaan: `./vendor/bin/pint --test`, `./vendor/bin/phpstan analyse --memory-limit=1G`, `php artisan test`, `pnpm lint`, `pnpm typecheck`, `pnpm test`. Dari akar repositori: `scripts/check.sh`.

Tes PHP memakai SQLite dalam memori; belum dijalankan terhadap MySQL (lihat status di README akar).
