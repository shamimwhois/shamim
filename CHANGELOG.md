# Changelog

All notable changes to DevFolio are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.1.0] - 2026-12-06

### Added

- **End-to-End Password Recovery Flow (Backend API + React SPA)**:
  - Added `POST /api/v1/auth/forgot-password` (`throttle:auth`) with strictly non-enumerating `200 OK` responses and custom `ResetPassword::createUrlUsing(...)` generating SPA `/reset-password/{token}?email={email}` links.
  - Added `POST /api/v1/auth/reset-password` (`throttle:auth`) performing Argon2id password reset, `remember_token` rotation, `PasswordReset` event dispatch, and immediate revocation of **all** Sanctum personal access tokens and active database sessions.
  - Built `/forgot-password` and `/reset-password/:token` views in `resources/ts/features/auth/AuthFeature.tsx` with `<PasswordInput />` (show/hide toggle + 4-level real-time strength meter) and inline `<Field />` validation error mapping.
  - Added Pest feature tests in `tests/Feature/Api/V1/AuthAndSanctumTest.php` asserting anti-enumeration responses, SPA reset URL generation, Argon2id hashing, token/session revocation, and invalid token rejection (`422`).
- **Modular Frontend Design System & Shared Infrastructure**:
  - Created `resources/ts/design-system/` (`Primitives.tsx`, `FormControls.tsx`, `Overlay.tsx`, `CommandPalette.tsx`, `index.ts`) providing `<Field />`, `<PasswordInput />`, `<Modal />`, `<ConfirmDialog />`, `<Skeleton />`, `<CardGridSkeleton />`, `<Pagination />`, `<CopyButton />`, `<ErrorBoundary />`, and `<CommandPalette />`.
  - Created `resources/ts/shared/api/client.ts` (typed `AbortSignal` support + `ApiError.fieldMap()`) and `resources/ts/shared/hooks/useAsync.ts` (`useResource<T>`, `useDebouncedValue`, `useDocumentTitle`, `useKeyboardShortcut`).
  - Added global `Cmd+K` / `Ctrl+K` RBAC-aware Command Palette across both `PublicLayout` and `WorkspaceLayout`.
  - Added fixed scroll **Reading Progress Bar** (`role="progressbar"`) to `BlogShowPage`.
  - Added accessible skip-to-content link (`#main-content`) and `prefers-reduced-motion` safeguards in `resources/css/app.css`.
- **OpenAPI 3.1.0 Contract**:
  - Published machine-readable API specification at `docs/openapi.yaml` covering all `/api/v1/*` endpoints and Sanctum auth schemes.

### Changed

- **Single-Responsibility Backend API Refactor**:
  - Decomposed monolithic `DashboardController` (423 lines) into 3 cohesive controllers under `app/Http/Controllers/Api/V1/Dashboard/`: `PostController`, `CommentModerationController`, and `TaxonomyController`.
  - Decomposed monolithic `AdminController` (563 lines) into 6 single-responsibility controllers under `app/Http/Controllers/Api/V1/Admin/`: `OverviewController`, `UserController`, `OrderController`, `PaymentGatewayController`, `InquiryController`, and `SettingsController`.
- **Feature-Driven Frontend Refactor & Zero Native Confirms**:
  - Refactored Auth, Marketplace, and Commerce surfaces into clean feature modules (`resources/ts/features/auth/AuthFeature.tsx`, `marketplace/MarketplaceFeature.tsx`, `commerce/CommerceFeature.tsx`) wrapped in top-level `<ErrorBoundary />`.
  - Replaced **all** native `window.confirm()` calls across Account Settings, Checkout, Author Posts, Seller Products, and Admin Users with accessible `<ConfirmDialog />` modals.
  - Upgraded Account Settings with `<PasswordInput />` strength meter, one-click `<CopyButton />` for newly minted Sanctum Bearer tokens, and inline `<Field />` validation.
- **Documentation Upgrade**:
  - Rewrote `README.md` with Mermaid system architecture diagram, complete feature matrix, exact backend/frontend modular trees, environment reference, zero-simulation payment matrix, defense-in-depth security table, quality gates, and Hostinger deployment + cron guide.
  - Updated `docs/API.md` with Password Recovery endpoints and OpenAPI 3.1.0 reference.

### Fixed

- Fixed stale `flux.appearance` localStorage key in `resources/views/errors/layout.blade.php` to use the canonical `devfolio_theme` key so error pages match the active SPA light/dark theme.

### Removed

- Deleted retired monolithic controllers `app/Http/Controllers/Api/V1/AdminController.php` and `app/Http/Controllers/Api/V1/DashboardController.php`.
- Deleted retired duplicate frontend pages (`resources/ts/pages/auth/AuthPages.tsx`, `resources/ts/pages/commerce/MarketplacePages.tsx`) and redundant re-export shims (`resources/ts/components/ui/Primitives.tsx`, `resources/ts/lib/api.ts`).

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
