# DevFolio v3

[![CI](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml/badge.svg?branch=v3)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml)

**DevFolio v3** is a production-grade Senior Laravel Engineer portfolio, technical publishing studio, unified Social Hub, and digital commerce platform rebuilt with a **completely API-driven Laravel 13 backend on PHP 8.5** (`/api/v1/*` + Sanctum 4) and a **React 19 + TypeScript (strict) + Tailwind CSS v4 SPA** bundled by **Vite 8**.

---

## Core Architecture (v3)

- **PHP 8.5 + Laravel 13 JSON REST API (`/api/v1/*`)** — Every frontend surface and workspace operates over versioned JSON endpoints protected by **Laravel Sanctum 4** (stateful SPA cookie + stateless Bearer Personal Access Tokens) and additive enum-derived RBAC (`AccountRole`, `AccountPermission`).
- **React 19 + TypeScript Strict SPA** — Code-split with `React.lazy` and React Router v7 across Public Portfolio, ATS Resume, Technical Blog, Social Hub, Marketplace, Buyer Portal, Author Markdown Studio, Seller Studio, Admin Console, and Account Settings.
- **Senior Laravel Portfolio & HR Pipeline** — Pure-CSS 3D system architecture blueprint, engineering metrics, case studies, ATS-friendly `/resume`, 3-mode CV Manager (uploaded private `%PDF-`, external HTTPS URL, or web resume), and recruiter inquiry triage (`/admin/inquiries`).
- **Zero-Simulation Digital Commerce & Real Payments** — Storefront (`/marketplace`), cart + save-for-later, Buy Now / Pay Later invoicing, license entitlements, private artifact downloads, and **5 real payment drivers** (`Stripe`, `SSLCommerz`, `bKash`, `Nagad`, `Manual Bank/MFS`). Every gateway ships strictly disabled (`is_enabled = false`, `mode = live`) with AES-256 encrypted secrets and zero mock/simulated payment fallbacks.
- **Hardened Security Posture** — Argon2id password hashing, password-change session invalidation, `AuthenticateWebSession` Sanctum-safe guard, strict CSP (no `'unsafe-eval'` outside HMR), HSTS, `no-store` authenticated API caching, SSRF/path-traversal guards, and full penetration-hardening tests.
- **Automated CI/CD & Hostinger Zero-Downtime Deployer** — Automatic Pull Requests targeting `v3`, 4-job PHP 8.5 + TypeScript CI pipeline, and automatic Hostinger SSH atomic + FTPS fallback deployment with persistent `.shared/storage` and automatic `/up` rollback.

---

## Requirements

| Tool | Version | Notes |
| --- | --- | --- |
| PHP | **8.5+** | `pdo_sqlite`/`pdo_mysql`, `mbstring`, `openssl`, `dom`, `zip`, `bcmath`, `intl`, `sodium` |
| Composer | 2.x | |
| Node.js | 22+ | React 19, TypeScript 5.8, Tailwind CSS v4, Vite 8 |
| SQLite / MySQL | SQLite 3 / MySQL 8 | SQLite locally & in CI; MySQL in production |

---

## Quick Start

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Visit `http://localhost:8000` (API health check: `GET /api/v1/health`).

### Local Development Accounts (`UserSeeder` — Dev Only)

| Email | Role | Password | Workspace |
| --- | --- | --- | --- |
| `test@example.com` | `admin` | `password` | `/admin` |
| `seller@example.com` | `seller` | `password` | `/seller` |
| `user@example.com` | `user` | `password` | `/dashboard` |

> Never run `--seed` in production. Production deploys execute `php artisan migrate --force` only.

---

## Quality Gates & CI/CD

Every push to `v3`, `main`, or `production` and every pull request runs `.github/workflows/tests.yml` across 4 parallel jobs on **PHP 8.5 + Node 22**:

| Gate | Command | Standard |
| --- | --- | --- |
| Code Style & Static Analysis | `vendor/bin/pint --parallel --test` & `vendor/bin/phpstan analyse --memory-limit=1G` | Larastan Level 7 — 0 errors |
| Frontend Build & Types | `npm run typecheck && npm run build` | Strict TypeScript + Vite 8 split chunks |
| Pest Test Suite & Caches | `config/route/view/event:cache` + `php artisan test --compact` | 100% passing on PHP 8.5 |
| Dependency Security Audit | `composer audit --locked` & `npm audit --omit=dev` | 0 advisories |

---

## Documentation

| Document | Topic |
| --- | --- |
| [`docs/API.md`](docs/API.md) | Live `/api/v1/*` JSON REST API reference & Sanctum authentication |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | PHP 8.5 CI/CD, Auto-PR workflow, Hostinger zero-downtime deploy & rollback |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Domain boundaries & architectural decisions |
| [`docs/SCHEMA.md`](docs/SCHEMA.md) & [`docs/ERD.md`](docs/ERD.md) | Database tables, indexes, relationships |
| [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md) | Additive enum-derived RBAC model |
| [`CHANGELOG.md`](CHANGELOG.md) | Release history (`v3.0.0`, `v2.0.0`, `v1.0.0`) |

---

## License

Released under the MIT License.
