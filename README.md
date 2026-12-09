<div align="right">

**English** · [Bahasa Indonesia](README.id.md)

</div>

# BengkelPro: workshop management for a vehicle repair shop

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Vue.js](https://img.shields.io/badge/Vue.js-3-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white)](https://vuejs.org)
[![Inertia.js](https://img.shields.io/badge/Inertia.js-3-9553E9?style=flat-square&logo=inertia&logoColor=white)](https://inertiajs.com)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)

**BengkelPro** helps a small repair shop run its day: work orders, vehicles and customers, a parts and services catalogue with stock, estimates the customer approves from a link, invoices and payments, purchasing, inspections, reminders and a daily report. Each role (owner, cashier, mechanic, warehouse, customer) sees only what it needs.

> Bolo Digital · Public **demo** at [bengkelpro.hellobolo.id](https://bengkelpro.hellobolo.id) with fictional data that resets every day.

![BengkelPro landing page on a laptop](docs/images/mockup.jpg)

## Table of contents

- [Features](#features)
- [Roles](#roles)
- [Screenshots](#screenshots)
- [Tech stack](#tech-stack)
- [Run locally](#run-locally)
- [Testing](#testing)
- [Deployment](#deployment)
- [Status and limits](#status-and-limits)
- [Author](#author)

## Features

- **Work orders:** statuses from waiting to in progress, done and cancelled, an assigned mechanic, the customer's complaint and the odometer reading, with the lines of services and parts.
- **Customers and vehicles:** a vehicle history per customer.
- **Catalogue and stock:** parts and services with price, stock and a reorder point, plus a low-stock signal on the home screen.
- **Estimates:** the customer approves or rejects an estimate from a public link without an account.
- **Invoices and payments:** printable invoice, down payment, balance due and payments recorded with an idempotency key so a retry never records twice.
- **Warranties** on work and parts.
- **Purchasing:** suppliers and purchase orders.
- **Vehicle inspection:** a checklist per work order with a printable result.
- **Reminders:** service and due-date reminders with a delivery status.
- **Notifications and messages:** in-app notifications with per-user preferences, and messages between the shop and the customer.
- **Daily report** with CSV export, an **audit log** and global search (Ctrl K).
- **Demo mode:** one-click demo sign-in per role and a scheduled daily reset, active only when `DEMO_MODE=true`.
- **API:** a token API (Sanctum) described in [`api/openapi.json`](api/openapi.json), built to serve a mobile client.

## Roles

| Role | Can |
|---|---|
| **Owner** | Everything, including staff, reports and the audit log |
| **Cashier** | Customers, work orders, invoices and payments |
| **Mechanic** | Their work orders and inspections |
| **Warehouse** | Catalogue, stock and purchasing |
| **Customer** | Their own vehicles, work orders, estimates and messages |

Roles are enforced on the server. Hiding a menu item is never the control.

## Screenshots

Captured from the real app against a locally seeded database, using fictional demo data (*Bengkel Contoh Maju*).

| Welcome | Sign in | Home |
|---|---|---|
| ![Welcome](docs/screenshots/00-beranda.jpg) | ![Sign in](docs/screenshots/01-masuk.jpg) | ![Home](docs/screenshots/02-dasbor.jpg) |

| Work orders | A work order with its invoice | Customers |
|---|---|---|
| ![Work orders](docs/screenshots/03-order.jpg) | ![A work order](docs/screenshots/04-detail-order.jpg) | ![Customers](docs/screenshots/05-pelanggan.jpg) |

| Catalogue and stock | Purchasing | Reminders |
|---|---|---|
| ![Catalogue](docs/screenshots/06-katalog.jpg) | ![Purchasing](docs/screenshots/07-pembelian.jpg) | ![Reminders](docs/screenshots/08-pengingat.jpg) |

| Daily report | Messages | |
|---|---|---|
| ![Daily report](docs/screenshots/09-laporan.jpg) | ![Messages](docs/screenshots/10-pesan.jpg) | |

## Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel 12 on PHP 8.4, Sanctum tokens, Reverb (WebSockets), database queue |
| Web | Inertia 3, Vue 3, TypeScript, Tailwind CSS 4, Vite |
| Database | MySQL 8.4 (production); SQLite in memory for the default test run |
| Quality | Pint, PHPStan, PHPUnit-style feature tests, ESLint, Vitest, Playwright |
| Deployment | Docker Compose (FrankenPHP web, queue, scheduler, Reverb, MySQL) behind nginx |

## Run locally

Requires PHP 8.4, Composer, Node.js and pnpm.

```bash
cd api
composer install
cp .env.example .env && php artisan key:generate
# set DB_* in .env (MySQL 8) or DB_CONNECTION=sqlite with a DB_DATABASE file, then:
php artisan migrate
php artisan db:seed --class=DemoSeeder   # fictional demo data, local only
pnpm install && pnpm dev                 # in another terminal: php artisan serve
```

The demo accounts and their local-only password are defined in [`api/database/seeders/DemoSeeder.php`](api/database/seeders/DemoSeeder.php). The seeder refuses to run in production unless `DEMO_MODE=true`.

## Testing

```bash
cd api
php artisan test            # feature and unit tests (SQLite in memory)
./vendor/bin/pint --test && ./vendor/bin/phpstan analyse --memory-limit=1G
pnpm lint && pnpm typecheck && pnpm test
```

The last run of `php artisan test` here: 443 passed, 55 skipped, 1 failed. The failing test (`PermissionMatrixTest`, "dokumen peran sinkron dengan kode") compares the role matrix with a document under `docs/` that is not part of this snapshot (see below). The skipped tests are not run in the default SQLite configuration.

## Deployment

The whole app runs in Docker on one server, with only nginx and certbot on the host. See [`deploy/README.md`](deploy/README.md). Server addresses and secrets are not kept in the repository; `deploy/setup-env.sh` creates them on the server.

## Status and limits

- This repository is a **snapshot of the deployed release** (`api/` and `deploy/`), recovered from the server on 10 December 2026. It has a single commit, so the original history is not here.
- The original monorepo also had a Flutter mobile app and design documents; they are **not** in this snapshot.
- The public demo is a demonstration with fictional data, not a production shop.
- Tests were not run against MySQL in this snapshot.

## Author

**Rizky Eka Haryadi**: [GitHub](https://github.com/Rizky28eka) · [heyeka.io](https://heyeka.io)
