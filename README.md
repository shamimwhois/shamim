# DevFolio

[![CI](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml/badge.svg)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml)

**DevFolio** is a production-grade Senior Laravel Engineer portfolio, technical publishing platform, unified Social Hub, and digital commerce storefront built with **Laravel 13**, **Livewire 4 single-file components**, **Flux UI**, and **Vite 8**.

---

## Core Capabilities

- **Senior Laravel Portfolio & HR Pipeline** — Landing page with interactive pure-CSS 3D system architecture blueprint, engineering metrics, case studies, stack proficiency matrix, ATS-friendly `/resume` view, 3-mode CV Manager (uploaded PDF, external link, or printable web resume), and direct inquiry/booking workflow (`/admin/inquiries`).
- **Digital Commerce & Zero-Simulation Payments** — Full digital storefront (`/marketplace`), persistent cart, direct buy, Buy Now / Pay Later invoicing, license entitlements, signed/entitled downloads, and **5 real payment drivers** (`Stripe`, `SSLCommerz`, `bKash`, `Nagad`, `Manual Bank Transfer`). Every provider ships strictly disabled (`is_enabled = false`, `mode = live`) with encrypted database credentials and zero mock/simulated payment fallbacks.
- **Technical Publishing & Unified Social Hub** — Long-form Markdown blog with live search, category/tag filters, table of contents, reading progress, RSS (`/feed.xml`), XML sitemap, and unified `/social` hub (with `/feed` → `/social` 301 redirect).
- **Role-Scoped Workspaces** — Three account roles (`user`, `seller`, `admin`) with enum-derived additive permissions (`AccountRole`, `AccountPermission`), `DashboardNavigation` single source of truth, and dedicated workspaces (`/dashboard`, `/seller/dashboard`, `/admin/dashboard`).
- **Hardened Security Posture** — Argon2id password hashing, encrypted database sessions, CSP + HSTS + security headers middleware, SSRF-safe URL validation, strict Markdown sanitization, signed/rate-limited webhooks & callbacks, and dedicated penetration-hardening test coverage.
- **Optimized Performance & Delivery** — Composite database indexes, counter caches, versioned content cache (`ContentCache`), split Vite 8 bundles (TipTap editor isolated into `editor.js` so public pages stay lightweight), and GitHub Actions CI/CD with atomic Hostinger SSH release & rollback scripts.

---

## Requirements

| Tool | Version | Notes |
| --- | --- | --- |
| PHP | 8.3 / 8.4+ | Recommended PHP 8.4 with `pdo_sqlite`/`pdo_mysql`, `mbstring`, `openssl`, `dom`, `zip`, `sodium` |
| Composer | 2.x | |
| Node.js | 22+ | For Vite 8 + Tailwind CSS 4 |
| SQLite / MySQL | SQLite 3 / MySQL 8 | SQLite locally and in tests; MySQL in production |

---

## Quick Start

One-command local setup:

```bash
composer setup
```

Seed local development accounts and sample catalog:

```bash
php artisan migrate:fresh --seed
php artisan serve
```

Visit `http://localhost:8000`.

### Local Development Accounts (`UserSeeder` — Dev Only)

| Email | Role | Password | Workspace |
| --- | --- | --- | --- |
| `test@example.com` | `admin` | `password` | `/admin/dashboard` |
| `seller@example.com` | `seller` | `password` | `/seller/dashboard` |
| `user@example.com` | `user` | `password` | `/dashboard` |

> Never run `--seed` in production. Production deploys execute `php artisan migrate --force` only.

---

## Quality Gates & CI/CD

Every push to `main`, `production`, or `feat/**` and every pull request runs `.github/workflows/tests.yml` across 4 parallel jobs:

| Gate | Command | Status |
| --- | --- | --- |
| Code Style (PHP + Livewire `⚡` SFCs) | `vendor/bin/pint --parallel --test` | Blocking |
| Static Analysis | `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | Level 7 — Zero errors |
| Production Frontend Build | `npm run build` | Vite 8 split bundles |
| Test Suite | `php artisan test --compact` | **352 passing (1,754 assertions)** |
| Dependency Security Audit | `composer audit --locked` & `npm audit --omit=dev` | Advisory summary |

Run all local gates at once:

```bash
composer test
```

### Continuous Deployment

- **Release workflow**: `.github/workflows/deploy.yml` builds an immutable release artifact (`git archive` + CI `composer install --no-dev` + `npm run build`), validates required/forbidden files, and performs an atomic SSH release swap on Hostinger via `deploy/hostinger-deploy.sh` (with instant rollback via `deploy/hostinger-rollback.sh`).
- **Tagged releases**: `scripts/release.sh <semver>` promotes `CHANGELOG.md` entries, commits, tags `v<semver>`, and pushes.
- See [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) for server setup, required GitHub Secrets, cron setup, and rollback steps.

---

## Architecture Highlights

```text
app/
├── Actions/          Domain write actions (Commerce, Comments, Fortify, Posts)
├── Concerns/         Shared model traits (roles, slugs, reading time)
├── Data/             Read-only DTOs (AuthorProfile, PostMetrics)
├── Enums/            AccountRole, AccountPermission, OrderStatus, PaymentStatus, LicenseType…
├── Http/
│   ├── Controllers/  Commerce, Payments (real webhooks/callbacks), Portfolio (CV/RSS/Sitemap)
│   ├── Middleware/   EnsureAccountPermission, SecurityHeaders
│   └── Responses/    Role-aware Fortify redirect responses
├── Models/           User, Post, Category, Tag, Comment, Product, Order, Payment, PaymentGateway…
├── Policies/         PostPolicy, ProductPolicy, OrderPolicy, UserPolicy
├── Services/         Payments (Stripe, SSLCommerz, bKash, Nagad, Manual), SiteSettings
└── Support/          ContentCache, DashboardNavigation, MarkdownRenderer, Money, Seo, SqlLike
```

## Documentation

| Document | Topic |
| --- | --- |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | CI/CD pipeline, Hostinger SSH deploy, rollback |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | System boundaries & architectural decisions |
| [`docs/SCHEMA.md`](docs/SCHEMA.md) & [`docs/ERD.md`](docs/ERD.md) | Database tables, indexes, relationships |
| [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md) | Additive enum-derived RBAC model |
| [`docs/ROUTES.md`](docs/ROUTES.md) | Role-scoped routing table |
| [`CHANGELOG.md`](CHANGELOG.md) | Release history |

---

## License

Released under the MIT License.
