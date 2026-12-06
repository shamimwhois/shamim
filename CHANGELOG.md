# Changelog

All notable changes to DevFolio are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.0.0] - 2026-12-06

### Added

- **Complete API-First Architecture (`/api/v1/*`) on PHP 8.5**:
  - Upgraded runtime floor to **PHP 8.5** (`"php": "^8.5"`) across `composer.json`, local runtime verification, and GitHub Actions CI/CD.
  - Added **Laravel Sanctum 4** supporting both stateful SPA cookie sessions (`X-XSRF-TOKEN`) and stateless **Personal Access Tokens** (`Authorization: Bearer <token>`) with self-service token issuance and revocation in Account Settings.
  - Implemented 9 strongly typed REST API controllers (`BootstrapController`, `PortfolioController`, `AuthController`, `BlogController`, `MarketplaceController`, `CommerceController`, `DashboardController`, `SellerController`, `AdminController`) backed by `ApiPresenter` and `AuthenticateWebSession` (Sanctum/Octane-safe session guard).
- **React 19 + TypeScript (Strict) Frontend SPA**:
  - Replaced server-rendered Livewire/Flux views with a handcrafted **React 19 + TypeScript + React Router v7 + Tailwind CSS v4** single-page application bundled with **Vite 8 (Rolldown)** and route-level `React.lazy` code splitting.
  - Built all public surfaces (Portfolio with 3D Systems Blueprint, About, ATS Resume, Blog + TOC + Comments, Unified Social Hub, Marketplace, Cart, Checkout) and role-gated workspaces (Author Studio + Live Markdown Preview, Seller Studio + Artifact Upload, Admin Console + Zero-Simulation Encrypted Payment Gateways + 3-Mode CV Manager, Account Settings + Sanctum API Tokens).
  - Warm paper-ivory light mode and obsidian-slate dark mode with emerald/amber accents and strict CSP without `'unsafe-eval'`.
- **Automatic Pull Requests & Upgraded Hostinger Auto-Deployer**:
  - Added `.github/workflows/auto-pr.yml` targeting the active `v3` branch, `deploy/hostinger-setup.sh`, `orders:expire-stale` scheduler, persistent `.shared/storage`, SSH atomic + FTPS fallback, and automatic `/up` rollback.

### Changed

- Upgraded `.github/workflows/tests.yml` and `.github/workflows/deploy.yml` to **PHP 8.5**, `v3` branch triggers, and strict TypeScript typechecking (`npm run typecheck`).
- Rewrote `docs/API.md` from a proposal into live documentation for `/api/v1/*`.

### Removed

- Removed `livewire/livewire`, `livewire/flux`, `livewire/blaze`, `laravel/fortify`, `laravel/chisel`, `laravel/boost`, `laravel/pao`, and all legacy Livewire/Blade dashboard views.

## [2.0.0] - 2026-12-06

### Added

- **Enterprise CI/CD & Release Pipeline**:
  - Upgraded `.github/workflows/tests.yml` (`CI`) with 4 parallel cached PHP 8.4 / Node 22 jobs: LF line-ending check, Laravel Pint + explicit `⚡` Livewire SFC formatting gate, Larastan/PHPStan Level 7 (`--memory-limit=1G`), Vite 8 production build verification, full Pest test suite, and Composer/npm security audit summary.
  - Added `.github/workflows/deploy.yml` (`Deploy Production`) gated on CI success (`production` branch), semantic version tags (`v*.*.*`) with `CHANGELOG.md` validation, immutable `git archive` artifact packaging, and atomic SSH deployment to Hostinger (`deploy/hostinger-deploy.sh` & `deploy/hostinger-rollback.sh`).
  - Added `scripts/release.sh`, `.env.production.example`, `docs/DEPLOYMENT.md`, `.github/PULL_REQUEST_TEMPLATE.md`, and expanded `.github/dependabot.yml` across `github-actions`, `composer`, and `npm`.
- **Digital Commerce & Zero-Simulation Payment Architecture**:
  - Full digital storefront (`/marketplace`), persistent cart, Buy Now / Pay Later / Direct Buy flows, invoice generation, license entitlements, and entitled artifact downloads.
  - Five real payment gateway drivers (`Stripe`, `SSLCommerz`, `bKash`, `Nagad`, `Manual Bank Transfer`) with encrypted database credentials, webhook signature verification, and strict default-disabled live posture (`is_enabled = false`, `mode = live`, zero mock/simulated payment fallbacks).
- **Senior Laravel Portfolio & Unified Social Hub**:
  - Upgraded landing, about, and ATS-friendly `/resume` views with pure-CSS 3D system architecture blueprint, engineering metrics, case studies, 3-mode CV Manager, and Admin Inquiry management (`/admin/inquiries`).
  - Added unified `/social` hub (with `/feed` → `/social` 301 permanent redirect).
- **Security Hardening & Database Optimization**:
  - Argon2id password hashing, encrypted database sessions, CSP/HSTS `SecurityHeaders` middleware, SSRF-safe URL validation, strict Markdown sanitization, IDOR/RBAC defenses, and `PenetrationHardeningTest`.
  - Composite database indexes, counter caches, and versioned `ContentCache` invalidation.

### Changed

- Patched all Composer (`laravel/framework`, `livewire/livewire`, `symfony/*`, `web-auth/webauthn-lib`) and npm (`vite-plus` 1.9, `@voidzero-dev/vite-plus-core` 8.4, `ws`) security advisories to zero known vulnerabilities.
- Split TipTap rich-text editor into standalone `resources/js/editor.js`, reducing the public `app.js` payload by 72.6% (`4.56 kB`).
- Standardized admin and dashboard form controls onto `.sui-control` and formatted all 33 `⚡` Livewire single-file components cleanly with Laravel Pint.
- Updated `composer.json` metadata, SQLite setup step, PHPStan 1G memory limit, and `platform-check: false` for shared-host PHP compatibility.

### Removed

- Incomplete placeholder modules (`Developer Lab`, `AI Knowledge Hub`, `Ideas & Roadmap`), legacy unused Blade components, dead CSS rules, and unused starter-kit stubs.

## [1.0.0] - 2026-10-17

### Added

- Role-scoped dashboards (`user`, `seller`, `admin`) with additive enum-derived permissions (`AccountRole`, `AccountPermission`) and `DashboardNavigation`.
- Public portfolio, technical blog, RSS feed, XML sitemap, and Fortify authentication (2FA, passkeys, email verification).
- Soft UI dashboard shell, theme system (light/dark), and Larastan Level 7 + Pest test foundation.
