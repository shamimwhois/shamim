# Changelog

All notable changes to DevFolio are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **Automatic Pull Request Workflow** (`.github/workflows/auto-pr.yml`): automatically opens or updates Pull Requests into `main` on working branch pushes (`feat/**`, `fix/**`, `chore/**`, `refactor/**`, `perf/**`, `docs/**`, `ci/**`, `hotfix/**`) with categorized file summaries, commit logs, labels, and quality checklists.
- **Hostinger Server Bootstrap Script** (`deploy/hostinger-setup.sh`): one-command idempotent setup for directory layout, persistent shared storage, `public_html` symlink/bridge, and PHP extension verification.
- **Stale Order Expiration Scheduler** (`orders:expire-stale` in `routes/console.php`): runs hourly to cancel past-due unpaid pending orders and mark orphaned initiated payments as failed, backed by `ExpireStaleOrdersTest`.
- **Production Cache CI Gate**: `.github/workflows/tests.yml` now verifies `config:cache`, `route:cache`, `view:cache`, and `event:cache` on every run so uncacheable routes fail fast before deploy.

### Fixed

- **Hostinger Persistent Shared Storage**: `deploy/hostinger-deploy.sh` now migrates and symlinks `storage/app` (uploaded CVs, paid product artifacts, blog media) and `storage/logs` to `<deploy_path>.shared/storage`, preventing file loss across atomic release swaps.
- **Automatic Hostinger Deployer & Rollback**: `.github/workflows/deploy.yml` now triggers automatically on green `main`, `production`, and `v*.*.*` builds, supports both Atomic SSH (with optional `HOSTINGER_KNOWN_HOSTS` and automatic `/up` health-check rollback) and FTPS fallback.
- **Hostinger Web Root Hardening**: `public/.htaccess` now blocks hidden dotfiles (preserving `/.well-known`), sensitive config/db extensions, and sets 1-year immutable caching strictly on content-hashed `/build/` assets.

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
