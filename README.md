# DevFolio v3

[![CI (PHP 8.5 + TypeScript)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml/badge.svg?branch=v3)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml)
[![Deploy Production](https://github.com/shamimwhois/shamim/actions/workflows/deploy.yml/badge.svg?branch=v3)](https://github.com/shamimwhois/shamim/actions/workflows/deploy.yml)
![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![React 19 + TypeScript](https://img.shields.io/badge/React_19-TypeScript_Strict-3178C6?logo=react&logoColor=white)
![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?logo=tailwindcss&logoColor=white)
![License: MIT](https://img.shields.io/badge/License-MIT-10B981)

**DevFolio v3** is a production-grade **Senior Laravel Engineer portfolio, technical publishing studio, unified Social Hub, and zero-simulation digital commerce platform**. It is architected as a strictly decoupled **PHP 8.5 + Laravel 13 JSON REST API** (`/api/v1/*`, Laravel Sanctum 4, OpenAPI 3.1) paired with a modular **React 19 + TypeScript (strict) + Tailwind CSS v4** single-page application bundled with **Vite 8 (Rolldown)**.

---

## Table of Contents

1. [System Architecture](#system-architecture)
2. [Feature Matrix](#feature-matrix)
3. [Technology Stack](#technology-stack)
4. [Modular Project Structure](#modular-project-structure)
5. [Quick Start & Local Development](#quick-start--local-development)
6. [Environment Variables](#environment-variables)
7. [API Reference & OpenAPI 3.1](#api-reference--openapi-31)
8. [Zero-Simulation Digital Commerce & Real Payments](#zero-simulation-digital-commerce--real-payments)
9. [Security Posture & Defense-in-Depth](#security-posture--defense-in-depth)
10. [Quality Gates & Testing](#quality-gates--testing)
11. [CI/CD & Hostinger Zero-Downtime Deployment](#cicd--hostinger-zero-downtime-deployment)
12. [Documentation Index](#documentation-index)
13. [License](#license)

---

## System Architecture

Every user interface surface—public portfolio, ATS resume, technical blog, social hub, marketplace, buyer portal, and the **Unified Adaptive Workspace** (merging user, author, seller, and admin capabilities behind live RBAC permission rules)—operates exclusively over versioned `/api/v1/*` JSON endpoints. External CLI scripts, CI jobs, and mobile apps consume the exact same contract via Sanctum Bearer Personal Access Tokens.

```mermaid
flowchart LR
  subgraph Client["React 19 + TypeScript (Strict) SPA — Vite 8"]
    UI["Design System\n(Primitives, FormControls, Overlay, Tabs,\nBreadcrumbs, Skeletons, Cmd+K)"]
    Features["Public & Unified Workspace Views\n(Portfolio, Blog + Active TOC + Copyable Code,\nSocial, Marketplace, Commerce, Unified Hub,\nRBAC Rules Matrix, Packages Review Queue)"]
    HttpClient["Typed HTTP Client\n(X-XSRF-TOKEN + AbortController\n+ ApiError Field Mapping)"]
    UI --> Features --> HttpClient
  end

  subgraph Edge["HTTP Security & Auth Layer (Laravel 13 / PHP 8.5)"]
    SecHeaders["SecurityHeaders Middleware\n(Strict CSP, HSTS, COOP, no-store)"]
    Throttle["Rate Limiters\n(api · dual auth · public-writes · editor-ai)"]
    Sanctum["Sanctum 4 + AuthenticateWebSession\n(SPA Cookie or Finite-TTL Bearer PAT)"]
    RBAC["Live DB-Backed RBAC Engine\n(AccountRole · AccountPermission ·\nPermissionRegistry · Model Policies)"]
    SecHeaders --> Throttle --> Sanctum --> RBAC
  end

  subgraph Api["Modular API v1 Controllers"]
    PubCtrl["Public & Auth\n(Bootstrap, Portfolio, Auth,\nBlog, Marketplace, WorkspaceOverview)"]
    ComCtrl["Commerce & Unified Packages\n(Commerce, Seller + Review Queue)"]
    DashCtrl["Dashboard/*\n(Post, CommentModeration, Taxonomy)"]
    AdmCtrl["Admin/*\n(Overview, User, Rbac, Order,\nPaymentGateway, Inquiry, Settings)"]
  end

  subgraph Domain["Domain Services & Persistence"]
    Services["PermissionRegistry, Markdown, ContentCache,\nOrderService, PaymentManager, EntitlementService,\nInvoiceService, CvManager"]
    DB[("SQLite / MySQL 8\n(Encrypted Sessions, RBAC Rules &\nAES-256 Gateway Secrets)")]
    Storage[("Private Storage\n(CV PDFs & Digital Artifacts)")]
    Gateways["Real Payment Providers\n(Stripe · SSLCommerz · bKash · Nagad · Manual)"]
    Services --> DB
    Services --> Storage
    Services --> Gateways
  end

  HttpClient -->|"/api/v1/* (JSON)"| SecHeaders
  RBAC --> Api --> Services
```

---

## Feature Matrix

| Domain | Key Capabilities |
| --- | --- |
| **Senior Portfolio & HR Pipeline** | Editorial landing hero with pure-CSS 3D system architecture blueprint (`SystemsBlueprint3D`), numbered engineering standards, architectural case studies with domain filter counts, hairline career timeline on `/about`, ATS-ready `/resume`, **3-mode CV Manager** (private uploaded `%PDF-` with magic-byte validation, HTTPS-only external URL, or web Resume), tracked CV download counter, and inline-validated recruiter inquiry submission + admin triage (`/admin/inquiries`). |
| **Technical Publishing Studio** | Searchable & filterable `/blog` with topic + `#tag` filter chips, server-sanitized Markdown rendering, **Copyable Code Blocks** with language bar, **Active TOC scroll-spy highlight**, scroll **Reading Progress Bar**, related reading, moderated discussion comments, RSS (`/feed.xml`), XML sitemap (`/sitemap.xml`), live split-pane Markdown preview, draft/publish/archive workflow, and blog + marketplace taxonomy management. |
| **Unified Adaptive Workspace & Live RBAC** | Single capability-driven hub (`/dashboard`, with `/seller` and `/admin` unified seamlessly) presenting Personal Activity, Store & Packages, and Platform Governance slices dynamically based on the user's resolved permissions. Powered by a **DB-backed Live RBAC Permission Rules Matrix** (`/admin/users` → *Permission Rules Matrix* tab, `/api/v1/admin/rbac*`) with anti-lockout admin core key protection and one-click reset to enum defaults. |
| **Unified Storefront Packages & Review Queue** | Filterable storefront (`/marketplace`) with skeletons, breadcrumbs, changelog, and one-click `CopyButton` for `composer require`. Sellers submit packages into a governed `submitted` review queue; reviewers (`product:review`) approve/reject directly inside the unified `/seller/products` workspace (`All Catalog`, `Review Queue`, `My Packages` tabs). Includes persistent Cart, Save-for-Later, sequential `INV-YYYY-NNNNN` printable v3 invoices, automatic license entitlement issuance, and private artifact downloads. |
| **Zero-Simulation Real Payments** | 5 real gateway drivers (`Stripe`, `SSLCommerz`, `bKash`, `Nagad`, `Manual Bank/MFS`), AES-256 encrypted database credentials with strict per-driver key allowlists, cryptographic webhook signature & `merchantId` verification, safe redirect origin checks, and strict default-disabled live posture (`is_enabled = false`, `mode = live`, zero mock/fake payment buttons). |
| **Authentication & Password Recovery** | Argon2id password hashing with constant-time unknown-email login resistance, stateful SPA cookie sessions + finite-TTL Sanctum Bearer PATs (hard 10-token cap), **non-enumerating Forgot Password** (`/forgot-password`), **Password Reset** (`/reset-password/:token`), current-password check on email changes, automatic `remember_token` rotation + full Sanctum PAT & DB session revocation on password change/reset, and 4-level real-time password strength meter. |
| **Modern UX & Accessibility** | Global `Cmd+K` / `Ctrl+K` RBAC-aware Command Palette with full arrow-key navigation, accessible `<ConfirmDialog />` modals on every destructive/financial action (zero native `window.confirm`), `<Breadcrumbs />`, `<Tabs />`, route-aware `<ErrorBoundary />`, `:focus-visible` emerald focus rings, warm paper-ivory light mode & obsidian-slate dark mode, skip-to-content landmark, and `prefers-reduced-motion` support. |

---

## Technology Stack

| Layer | Technology | Version / Notes |
| --- | --- | --- |
| **Backend Runtime** | PHP | **8.5+** (`mbstring`, `openssl`, `dom`, `zip`, `bcmath`, `intl`, `sodium`, `pdo_sqlite`/`pdo_mysql`) |
| **Backend Framework** | Laravel | **13.x** (`laravel/sanctum` 4.x, `laravel/ai`, `league/commonmark`) |
| **Frontend Library** | React + TypeScript | **React 19** + **TypeScript 5.8** (`strict: true`, zero `any`) |
| **Routing & Styling** | React Router + Tailwind CSS | **React Router v7** (`React.lazy` code splitting) + **Tailwind CSS v4** |
| **Bundler** | Vite (Rolldown) | **Vite 8** with manual vendor/icon chunking (`vite.config.js`) |
| **API Specification** | OpenAPI | **OpenAPI 3.1.0** (`docs/openapi.yaml` — 100% route coverage) + `docs/API.md` |
| **Database** | SQLite / MySQL | SQLite 3 locally & in CI; MySQL 8 in production |
| **Quality & Testing** | Pest + Larastan + Pint | **Pest 4**, **Larastan Level 7**, **Laravel Pint**, `tsc --noEmit` |

---

## Modular Project Structure

### Backend (`app/`)

```text
app/
├── Console/Commands/            # orders:expire-stale scheduler command
├── Enums/                       # AccountRole, AccountPermission (20 granular keys), PostStatus, OrderStatus, PaymentGatewayDriver...
├── Http/
│   ├── Controllers/
│   │   ├── Api/V1/
│   │   │   ├── Admin/           # Single-responsibility admin API controllers
│   │   │   │   ├── InquiryController.php
│   │   │   │   ├── OrderController.php
│   │   │   │   ├── OverviewController.php
│   │   │   │   ├── PaymentGatewayController.php
│   │   │   │   ├── RbacController.php
│   │   │   │   ├── SettingsController.php
│   │   │   │   └── UserController.php
│   │   │   ├── Dashboard/       # Single-responsibility publishing controllers
│   │   │   │   ├── CommentModerationController.php
│   │   │   │   ├── PostController.php
│   │   │   │   └── TaxonomyController.php
│   │   │   ├── AuthController.php             # register, login, logout, me, forgot/reset password, profile, PATs
│   │   │   ├── BlogController.php
│   │   │   ├── BootstrapController.php
│   │   │   ├── CommerceController.php
│   │   │   ├── MarketplaceController.php
│   │   │   ├── PortfolioController.php
│   │   │   ├── SellerController.php           # unified package CRUD + reviewer approval workflow
│   │   │   └── WorkspaceOverviewController.php # capability-driven unified hub telemetry
│   │   ├── Commerce/            # Invoice HTML/download, entitled artifact downloads, payment callbacks/webhooks
│   │   └── ...                  # SpaController, CvDownloadController, FeedController, SitemapController
│   └── Middleware/              # SecurityHeaders, AuthenticateWebSession, EnsureUserHasPermission, EnsureUserHasRole
├── Models/                      # User, Post, Category, Tag, Comment, Product, Order, Payment, Entitlement, ContactInquiry...
├── Policies/                    # PostPolicy, CommentPolicy, ProductPolicy, OrderPolicy, UserPolicy
├── Services/                    # PermissionRegistry, PaymentManager + 5 real drivers, OrderService, EntitlementService, ContentCache, CvManager...
└── Support/                     # ApiPresenter, MarkdownRenderer (strict URL & HTML sanitization)
```

### Frontend (`resources/ts/`)

```text
resources/ts/
├── design-system/               # Reusable, accessible UI foundation
│   ├── CommandPalette.tsx       # Cmd+K / Ctrl+K RBAC-aware switcher with arrow-key navigation
│   ├── FormControls.tsx         # Field (inline errors), PasswordInput (show/hide + strength meter)
│   ├── Overlay.tsx              # Modal, ConfirmDialog, Breadcrumbs, Tabs, Skeletons, Pagination, route-aware ErrorBoundary
│   ├── Primitives.tsx           # Button, Badge, StatCard, Alert, CopyButton, SectionHeader, EmptyState, PageLoader
│   └── index.ts                 # Barrel exports
├── shared/
│   ├── api/client.ts            # Typed fetch client (X-XSRF-TOKEN, AbortSignal, ApiError.fieldMap())
│   └── hooks/useAsync.ts        # useResource<T>, useDebouncedValue, useDocumentTitle, useKeyboardShortcut
├── features/                    # Cohesive domain modules
│   ├── auth/AuthFeature.tsx     # Login, Register, Forgot Password, Reset Password (safe relative redirects)
│   ├── commerce/CommerceFeature.tsx       # Cart, Checkout (safe payment redirect), Buyer Orders
│   ├── marketplace/MarketplaceFeature.tsx # Marketplace Catalog & Package Detail
│   └── workspace/
│       ├── UnifiedWorkspaceHub.tsx        # Single capability-driven User + Seller + Admin workspace hub
│       └── PermissionRulesPanel.tsx       # Interactive live RBAC Permission Rules Matrix UI
├── components/
│   ├── layout/                  # PublicLayout (skip-link + Cmd+K), WorkspaceLayout (unified RBAC sidebar + breadcrumbs)
│   └── ui/SystemsBlueprint3D.tsx
├── pages/                       # Public Portfolio/About/Resume/Blog/Social, Dashboard, Seller, Admin, AccountSettings
├── context/AppContext.tsx       # Global auth/site/theme/cart/toast state (strict server-resolved permissions)
├── types/api.ts                 # Strict TypeScript contracts for every /api/v1/* response
├── App.tsx                      # Lazy-loaded routes wrapped in route-aware ErrorBoundary & RBAC guards
└── main.tsx                     # React 19 entry point
```

---

## Quick Start & Local Development

### Prerequisites

- **PHP 8.5+** with required extensions (`pdo_sqlite` or `pdo_mysql`, `mbstring`, `openssl`, `dom`, `zip`, `bcmath`, `intl`, `sodium`)
- **Composer 2.x**
- **Node.js 22+** and **npm 10+**

### Installation

```bash
# 1. Clone the active v3 branch
git clone -b v3 https://github.com/shamimwhois/shamim.git
cd shamim

# 2. Install backend & frontend dependencies
composer install
npm install

# 3. Configure environment and application key
cp .env.example .env
php artisan key:generate

# 4. Initialize SQLite database and seed local demo data
touch database/database.sqlite
php artisan migrate:fresh --seed

# 5. Build production SPA assets (or run `npm run dev` for Vite HMR)
npm run build

# 6. Start the local server
php artisan serve
```

Visit `http://localhost:8000` (health endpoint: `GET http://localhost:8000/api/v1/health`).

### Local Development Accounts (`UserSeeder` — Development Only)

| Email | Role | Password | Primary Workspace |
| --- | --- | --- | --- |
| `test@example.com` | `admin` | `password` | `/admin` (all workspaces) |
| `seller@example.com` | `seller` | `password` | `/seller`, `/dashboard` |
| `user@example.com` | `user` | `password` | `/dashboard`, `/orders` |

> **Production Warning:** Never run `php artisan db:seed` or `--seed` in production. Production deployments run `php artisan migrate --force` only.

---

## Environment Variables

See [`.env.example`](.env.example) and [`.env.production.example`](.env.production.example) for complete templates. Key variables:

| Variable | Default / Example | Purpose |
| --- | --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Must be `production` & `false` live to enforce strict CSP, HSTS, and error masking |
| `APP_URL` | `https://yourdomain.com` | Canonical base URL for Sanctum stateful domains, password reset links, and SEO feeds |
| `HASHING_DRIVER` | `argon2id` | Enforces Argon2id password hashing across registration, password rotation, and reset |
| `DB_CONNECTION` | `sqlite` / `mysql` | SQLite locally/CI; MySQL 8 in production |
| `SESSION_DRIVER` / `SESSION_ENCRYPT` | `database` / `true` | Encrypted database sessions supporting cross-device revocation on password reset |
| `SESSION_SECURE_COOKIE` | `true` (prod) | Restricts session & XSRF cookies to HTTPS in production |
| `MAIL_MAILER` / `MAIL_HOST` | `smtp` (prod) / `log` (dev) | Delivers Password Reset links and transactional notifications |
| `AI_PROVIDER` / `OPENAI_API_KEY` | Optional | Enables optional AI writing assistance in the Author Studio (gracefully disabled when unset) |

---

## API Reference & OpenAPI 3.1

Full endpoint documentation lives in [`docs/API.md`](docs/API.md) and the machine-readable **OpenAPI 3.1.0** contract at [`docs/openapi.yaml`](docs/openapi.yaml).

### Authentication Modes

1. **Stateful SPA Cookie (Browser):** First call `GET /sanctum/csrf-cookie`, then send `X-XSRF-TOKEN` and `credentials: 'include'` on state-changing requests.
2. **Stateless Bearer Token (CLI / CI / Mobile):** Pass `device_name` when signing in, or generate a token inside **Settings → Sanctum Personal Access Tokens**:

```bash
# Authenticate and mint a Sanctum Personal Access Token
TOKEN=$(curl -sS -X POST https://yourdomain.com/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"you@example.com","password":"your-password","device_name":"cli"}' \
  | jq -r '.token')

# Query authenticated profile & RBAC permissions
curl -sS https://yourdomain.com/api/v1/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${TOKEN}" | jq .

# Trigger a non-enumerating password reset email
curl -sS -X POST https://yourdomain.com/api/v1/auth/forgot-password \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"you@example.com"}'
```

---

## Zero-Simulation Digital Commerce & Real Payments

Every payment gateway ships **strictly disabled** (`is_enabled = false`, `mode = live`) with **zero mock, fake, or simulated payment paths**. Administrators must enter real provider credentials before a gateway passes readiness verification and appears at checkout.

| Driver | Provider | Mode Support | Credential Storage | Verification Mechanism |
| --- | --- | --- | --- | --- |
| `stripe` | Stripe Checkout | `live` / `sandbox` | AES-256 encrypted in DB | HMAC-SHA256 `Stripe-Signature` webhook verification |
| `sslcommerz` | SSLCommerz (BD) | `live` / `sandbox` | AES-256 encrypted in DB | Server-to-server Validation API (`val_id`) |
| `bkash` | bKash Tokenized Checkout | `live` / `sandbox` | AES-256 encrypted in DB | Server-side OAuth grant + `executePayment` verification |
| `nagad` | Nagad Merchant API | `live` / `sandbox` | AES-256 encrypted in DB | RSA signature + server-side `payment_ref_id` verification |
| `manual` | Bank / MFS Transfer | `live` | Structured instructions | Manual transfer reference submission + Admin verification (`verify-manual`) |

- **Automatic License & Artifact Fulfillment:** Once a payment is verified, `OrderService` atomically transitions the order to `paid`, generates an entitlement license key (`EntitlementService`), and unlocks private storage downloads (`/downloads/{entitlement}`).
- **Automatic Refund Revocation:** Admin refunds automatically revoke associated entitlements so refunded licenses can no longer download private artifacts.

---

## Security Posture & Defense-in-Depth

| Security Control | Implementation |
| --- | --- |
| **Password Cryptography** | Argon2id (`HASHING_DRIVER=argon2id`), constant-time unknown-email login resistance, current-password verification on email changes, and real-time 4-level client strength feedback. |
| **Anti-Enumeration Password Recovery** | `POST /api/v1/auth/forgot-password` returns an identical `200 OK` message regardless of whether the email exists. Resetting via `POST /api/v1/auth/reset-password` returns generic errors, rotates `remember_token`, and revokes **all** Sanctum tokens and database sessions. |
| **Sanctum & Session Hardening** | Encrypted DB sessions, finite-TTL Sanctum PATs (`SANCTUM_TOKEN_EXPIRATION`, 30-day default, hard 10-token cap), `AuthenticateWebSession` pinned explicitly to `web`, and full PAT + sibling session revocation on password rotation. |
| **Strict HTTP Headers** | `SecurityHeaders` enforces strict CSP (no `'unsafe-eval'` outside local HMR), HSTS (when HTTPS), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Cross-Origin-Opener-Policy: same-origin`, and `Cache-Control: no-store` on authenticated `/api/v1/*` routes. |
| **Live RBAC & IDOR Prevention** | DB-backed dynamic RBAC rules (`PermissionRegistry` over `AccountRole` → 20 granular `AccountPermission` keys) with anti-lockout admin core guards, route middleware (`permission:*`, `role:*`), model policies (`PostPolicy`, `ProductPolicy`, `OrderPolicy`, `CommentPolicy`, `UserPolicy`), seller review gating, and peer/last-administrator protection. |
| **Input, Upload & SSRF Guards** | Strict Markdown HTML & percent-encoded protocol-relative URL (`/%5C`) sanitization, strict Composer package regex validation, per-driver gateway credential allowlists, private `%PDF-` magic-byte validation on CV uploads (served with CSP `sandbox`), HTTPS-only external CV URLs, private disk isolation for digital artifacts, and SSRF-safe URL validation. |
| **Penetration Testing Suite** | Automated `RbacAndSecurityHardeningTest`, `PenetrationHardeningTest`, `ZeroSimulationPaymentTest`, `AuthAndSanctumTest`, and `ApiV1EndToEndTest` run on every commit. |

---

## Quality Gates & Testing

Run the exact same quality gates enforced in GitHub Actions locally:

```bash
# 1. Code style check (Laravel Pint)
vendor/bin/pint --parallel --test

# 2. Static analysis (Larastan Level 7 — 0 errors)
vendor/bin/phpstan analyse --memory-limit=1G --no-progress

# 3. Strict TypeScript typechecking & Vite 8 production build
npm run typecheck
npm run build

# 4. Laravel production cache compatibility check
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan optimize:clear

# 5. Full Pest test suite (unit, feature, API v1, payment, RBAC, penetration tests)
php artisan test --compact

# 6. Dependency security audits
composer audit --locked
npm audit --omit=dev
```

---

## CI/CD & Hostinger Zero-Downtime Deployment

The repository's default protected branch is **`v3`** with 4 required CI checks:

| Workflow | Trigger | Behavior |
| --- | --- | --- |
| **CI** (`.github/workflows/tests.yml`) | Push / PR to `v3`, `main`, `production` | Runs 4 parallel jobs on **PHP 8.5 + Node 22**: (1) LF line-ending + Pint + Larastan Lv 7, (2) TypeScript strict + Vite 8 build, (3) Cache checks + Pest suite, (4) Composer & npm security audits. |
| **Auto Pull Request** (`.github/workflows/auto-pr.yml`) | Push to `feature/*`, `fix/*`, `chore/*`, `release/*` | Automatically opens or updates a Pull Request into `v3` with structured diff metrics and a full verification checklist. |
| **Deploy Production** (`.github/workflows/deploy.yml`) | After `CI` passes on `v3`/`production`, `v*.*.*` tag, or manual dispatch | Builds an immutable release tarball (PHP 8.5 `--no-dev` vendor + Vite 8 assets), deploys atomically over **SSH** (`deploy/hostinger-deploy.sh`) with **FTPS fallback**, links persistent `.shared/storage`, runs `migrate --force`, warms caches, and auto-rolls back if `/up` fails. |

### Hostinger Scheduled Cron Setup

Configure these two cron jobs in Hostinger hPanel (replace `/home/<user>/domains/<domain>/current` with your live release symlink):

```cron
# Laravel task scheduler (includes daily orders:expire-stale)
* * * * * /usr/bin/php8.5 /home/<user>/domains/<domain>/current/artisan schedule:run >> /dev/null 2>&1
```

See [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) for full Hostinger secret setup, initial bootstrapping (`deploy/hostinger-setup.sh`), and manual rollback (`deploy/hostinger-rollback.sh`).

---

## Documentation Index

| Document | Purpose |
| --- | --- |
| [`docs/API.md`](docs/API.md) | Complete `/api/v1/*` JSON REST API reference & authentication guide |
| [`docs/openapi.yaml`](docs/openapi.yaml) | Machine-readable **OpenAPI 3.1.0** specification (100% endpoint coverage) |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | PHP 8.5 CI/CD, Auto-PR workflow, Hostinger zero-downtime deploy & rollback |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Domain boundaries, caching strategy, and architectural decisions |
| [`docs/SCHEMA.md`](docs/SCHEMA.md) & [`docs/ERD.md`](docs/ERD.md) | Database tables, composite indexes, and entity relationships |
| [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md) | Live DB-backed RBAC matrix (`AccountRole`, `AccountPermission`, `PermissionRegistry`) |
| [`CHANGELOG.md`](CHANGELOG.md) | Detailed semantic version history (`v3.2.0`, `v3.1.0`, `v3.0.0`, `v2.0.0`, `v1.0.0`) |

---

## License

Released under the [MIT License](LICENSE).
