# ShamimStack (DevFolio) v4.5

[![CI (PHP 8.5 + TypeScript)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml/badge.svg?branch=v3)](https://github.com/shamimwhois/shamim/actions/workflows/tests.yml)
[![Deploy Production](https://github.com/shamimwhois/shamim/actions/workflows/deploy.yml/badge.svg?branch=v3)](https://github.com/shamimwhois/shamim/actions/workflows/deploy.yml)
![Version: v4.5.0](https://img.shields.io/badge/Version-v4.5.0-10B981)
![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![React 19 + TypeScript](https://img.shields.io/badge/React_19-TypeScript_Strict-3178C6?logo=react&logoColor=white)
![Android Kotlin + Compose](https://img.shields.io/badge/Android-Kotlin_Compose_M3-3DDC84?logo=android&logoColor=white)
![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?logo=tailwindcss&logoColor=white)
![License: MIT](https://img.shields.io/badge/License-MIT-10B981)

**ShamimStack v4.5.0** (`https://www.shamimstack.com`) is a production-grade **Principal Laravel Architect (15+ years) dynamic portfolio CMS, 6-Role Hiring System, Full-Access Permission-Driven Native Android App (`mobile/android/` — Kotlin + Jetpack Compose + Material 3 with full Admin Command Center, Blog Groups & Articles Publishing Studio, Comment Moderation, Portfolio CMS, AI Brain & Telegram Console, RBAC Matrix, Site Settings/Diagnostics/Audit, custom branded `>_` adaptive/monochrome icons, heads-up push notifications, floating popups, native Android KeyStore AES-256-GCM encryption, zero exported receivers, and hardened 3-permission APK + Play Store `.aab` verified via `/.well-known/assetlinks.json` & `/privacy`), real-time Web Workspace & Public Notification Center, 7-gateway zero-simulation commerce engine (Stripe, Binance Pay, Crypto Multi-Chain via NOWPayments, SSLCommerz, bKash, Nagad & Manual), Verified Client Satisfaction (CSAT) & Reviews Platform (`/reviews` & `/admin/reviews`), interactive Eurorack Patch-Bay Showcase, Website & Theme Builder Studio, OWASP ASI06-hardened Auth-Aware Self-Learning AI Brain with private client document uploads and dynamic USD/BDT pricing, direct-chat two-way Telegram Bot (zero `/reply` needed) + standalone HMAC-SHA256 Telegram Admin Mini App (`/tg-admin`), Model Context Protocol (MCP) server, and technical publishing studio**. It is architected as a strictly decoupled **PHP 8.5 + Laravel 13 JSON REST API** (`/api/v1/*`, Laravel Sanctum 4, OpenAPI 3.1) paired with a layered modular **React 19 + TypeScript (strict) + Tailwind CSS v4** single-page application bundled with **Vite 8 (Rolldown)** and a native **Android Kotlin/Compose** client.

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

Every user interface surface—dynamic DB-backed portfolio, ATS resume, technical blog, social hub, marketplace, buyer portal, floating **AI Project Concierge + Telegram Handoff Widget**, and the **Unified Adaptive Workspace** (merging user, author, seller, portfolio CMS, automation console, and admin capabilities behind live RBAC permission rules)—operates exclusively over versioned `/api/v1/*` JSON endpoints and JSON-RPC 2.0 MCP (`/api/v1/mcp`).

```mermaid
flowchart LR
  subgraph Client["React 19 + TypeScript (Strict) SPA — Vite 8"]
    UI["Design System\n(Primitives, ButtonLink, Focus-Trapped Modal,\nFormControls, Tabs, Skeletons, Cmd+K)"]
    Features["Layered Public & Workspace Views\n(PortfolioSections, Blog + SocialShareBar,\nAiAssistantWidget, PortfolioCMS, AutomationConsole,\nUnified Hub, RBAC Matrix, AuditLog, OrderDrawer)"]
    HttpClient["Typed HTTP Client\n(X-XSRF-TOKEN + X-Assistant-Token\n+ AbortController + ApiError Mapping)"]
    UI --> Features --> HttpClient
  end

  subgraph Edge["HTTP Security, SEO & Auth Layer (Laravel 13 / PHP 8.5)"]
    SEO["Enterprise SEO Engine\n(SeoResolver, JSON-LD @graph, True 404s,\n/og/{type}/{slug}.png, Sitemap, RSS)"]
    SecHeaders["SecurityHeaders + EnsureNotSuspended\n(Strict CSP, HSTS, COOP, CORP, no-store)"]
    Sanctum["Sanctum 4 + Live RBAC Engine\n(SPA Cookie, Expiring PAT, PermissionRegistry)"]
    SecHeaders --> Sanctum
  end

  subgraph Api["Thin Logic-Only API v1 & MCP Controllers"]
    PubCtrl["Public, Assistant & MCP\n(Bootstrap, Portfolio, Assistant, Mcp,\nBlog, Marketplace, WorkspaceOverview)"]
    ComCtrl["Commerce & Unified Packages\n(Commerce, Seller + Review Notes)"]
    DashCtrl["Dashboard/*\n(Post + Trash/Restore + AI, Bulk Comments, Taxonomy)"]
    AdmCtrl["Admin/*\n(PortfolioCms, Automation, AuditLog, User + Suspend,\nRbac, Order + CSV, PaymentGateway, Inquiry, Settings)"]
  end

  subgraph AI["Autonomous AI SDK, Telegram & Persistence"]
    Agent["ClientConciergeAgent (laravel/ai ^1.2)\n+ 5 Shared DB-Backed Tools + McpServer"]
    Telegram["Two-Way TelegramBotService\n(Explicit Consent Handoff + Secret-Verified Webhook)"]
    DB[("SQLite / MySQL 8\n(Dynamic Portfolio CMS, Audit Logs,\nRBAC Rules & AES-256 Encrypted Secrets)")]
    Gateways["Real Payment Providers\n(Stripe · SSLCommerz · bKash · Nagad · Manual)"]
    Agent --> DB
    Telegram --> DB
  end

  HttpClient -->|"/api/v1/* & /api/v1/mcp"| SecHeaders
  Sanctum --> Api --> Agent
  Api --> Telegram
  Api --> DB
  Api --> Gateways
```

---

## Feature Matrix

| Domain | Key Capabilities |
| --- | --- |
| **100% DB-Driven Principal Portfolio & CMS** | Zero static copy in controllers — all 15+ year Principal Laravel Architect content (`PortfolioSeeder`), Why Hire Me ROI pillars, First 30/60/90 Days Impact Blueprint, Production Standards, Case Studies, Career Timeline, Capabilities Matrix, Engineering Principles, Hiring FAQs, and per-route SEO metadata live in normalized DB tables managed live via **Admin → Portfolio & SEO CMS** (`/admin/portfolio`). Includes 4-mode CV Manager with admin `?preview=1` counter bypass. |
| **Customer Satisfaction (CSAT) & Verified Reviews** | High-conversion Homepage showcase (`#client-reviews`, toggleable in Website Builder) & dedicated `/reviews` wall displaying aggregate rating, `% Would Recommend`, star distribution bars, 3-axis quality/communication/delivery pillars, verified badges, measurable outcomes, Founder public replies, and idempotent Helpful votes. Captures reviews via public modal, signed one-time **Client Invite Links** (`/reviews?invite=...`), **Verified Purchase** buttons on paid orders (`/dashboard/orders` & `/marketplace/:slug`), and post-chat AI CSAT. Governed in `/admin/reviews` with moderation queue, Telegram alerts, Schema.org `AggregateRating`, AI Brain grounding, and MCP `client_reviews`. |
| **Self-Learning AI Brain, Private Docs & Dynamic Pricing** | Floating `<AiAssistantWidget />` powered by **`laravel/ai ^1.2`** (`ClientConciergeAgent` + Multi-LLM Provider Registry supporting Google Gemini, OpenAI, Anthropic, River AI, Ollama & custom OpenAI-compatible endpoints) + adaptive consultative scoping + live itemized **USD & BDT requirement pricing** (`AiBrainPricingEngine`). Clients can attach up to 5 project documents (`PDF`, `DOCX`, `TXT`, `MD`, images) scanned by `SecureFileUploadGuard`, stored privately on the `local` disk, and parsed in pure PHP. **Self-Learning & Tuning Studio** (`/admin/automation` + daily `php artisan ai:self-train`) distills verified Admin replies and visitor 👍/👎 feedback under strict **OWASP ASI06** anti-poisoning quarantine. |
| **Two-Way Telegram Bot & Admin Mini App (`/tg-admin`)** | Explicit-consent human handoff to Telegram (`TelegramBotService`) with interactive inline buttons (`✅ Resolve`, `🤖 Resume AI`, `📋 Brief`, `📱 Open Admin Mini App`), dual-transport inbound delivery (signed HTTPS `POST /webhooks/telegram` + automatic localhost `getUpdates` polling & `php artisan telegram:poll`), bidirectional reply echo, and a dedicated mobile-first **Telegram Admin Mini App** (`/tg-admin`) verified via official Telegram WebApp **HMAC-SHA256 `initData`** + owner Chat ID lock. Dual-transport JSON-RPC 2.0 **MCP Server** (`POST /api/v1/mcp` + `php artisan mcp:serve`). |
| **Interactive Eurorack Patch-Bay & Website Builder** | Hardware-synth **Interactive Signal Patch-Bay** (`ArchitecturePatchBay.tsx`) with drag-a-jack rubber-band wiring, click-a-cable pull/reconnect, zoom/minimap HUD, and split dual-pane `OUT · MONITOR` live preview. Admin **Website & Theme Builder Studio** (`/admin/settings`) ships 4 switchable landing presets and 6 dual-axis WCAG AA Light/Dark color themes with zero-FOUC hydration. |
| **Enterprise Technical SEO & Social Graph** | DB-backed `SeoResolver`, canonicals, `robots` directives (`noindex, follow` on filtered queries; `noindex, nofollow` on private workspaces), true HTTP `404` on invalid slugs/routes, Schema.org JSON-LD `@graph` (`Person`, `WebSite`, `ProfilePage`, `BlogPosting`, `SoftwareApplication`, `FAQPage`, `BreadcrumbList`), dynamic 1200×630 PNG OG cards (`/og/{type}/{slug}.png`), `<noscript>` semantic HTML, and dynamic `usePageMeta`. |
| **Technical Publishing Studio** | Searchable `/blog` with topic + `#tag` chips, `<SocialShareBar />`, copyable code blocks, active TOC scroll-spy, reading progress bar, RSS (`/feed.xml`), XML sitemap (`/sitemap.xml`), **AI Co-Author Drawer** (`EditorAiController`), **Post SEO + Live SERP + Scheduled Publishing**, Trash & Restore, **Bulk Comment Moderation** + search, and **Inline Taxonomy Edit + Atomic Recount**. |
| **Unified Adaptive Workspace, RBAC & Audit Trail** | Single capability-driven hub (`/dashboard`) with live sidebar badges, **Live RBAC Permission Rules Matrix**, **Immutable Governance Audit Log** (`AuditLogPanel`), **Admin User Provisioning & Immediate Suspension** (`EnsureNotSuspended`), **Active Browser Sessions** viewer/revoker, and expiring Sanctum Personal Access Tokens. |
| **Zero-Simulation Digital Commerce & Storefront** | Unified Seller + Admin review queue (`/seller/products`) with Markdown live preview, `review_notes`, SEO fields, and artifact removal; B2B invoice billing fields; `<OrderDetailDrawer />` + formula-safe CSV export + refund/cancel reasons; 5 real AES-256 encrypted gateways (`Stripe`, `SSLCommerz`, `bKash`, `Nagad`, `Manual`) with copyable webhook/callback URLs and secret clearing. |
| **Executive UX & WCAG AA Accessibility** | Uncluttered 5-link executive navbar (`Portfolio`, `About`, `Writing`, `Marketplace`, `Resume`), zero nested `<a><button>` tags (`<ButtonLink />`), valid `<h1>` hierarchy on every route, focus-trapped `<Modal />` & `<ConfirmDialog />`, `Cmd+K` Command Palette, dismissible toasts, and warm paper-ivory / obsidian-slate themes. |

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
| `APP_URL` | `https://www.shamimstack.com` | Canonical base URL for Sanctum stateful domains, CORS, Telegram webhook/Mini App, password reset links, Digital Asset Links, and SEO feeds |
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
TOKEN=$(curl -sS -X POST https://www.shamimstack.com/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"hello@shamimstack.com","password":"your-password","device_name":"cli"}' \
  | jq -r '.token')

# Query authenticated profile & RBAC permissions
curl -sS https://www.shamimstack.com/api/v1/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${TOKEN}" | jq .

# Poll real-time notifications (Web & Android push feed)
curl -sS https://www.shamimstack.com/api/v1/notifications \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${TOKEN}" | jq .

# Trigger a non-enumerating password reset email
curl -sS -X POST https://www.shamimstack.com/api/v1/auth/forgot-password \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"hello@shamimstack.com"}'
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
| **Input, Upload, SSRF & AI Safety Guards** | Multi-layer `SecureFileUploadGuard` (`finfo` magic bytes, double-extension/null-byte blocking, PHP/HTML/SVG polyglot scan, PDF `/JavaScript` blocking, ZIP/DOCX Zip-Slip/Zip-Bomb & XXE blocking), DNS-resolving `SafeOutboundUrlValidator` SSRF guard (blocks metadata, IPv6-mapped IPv4, hex/decimal IPs, RFC1918 & DB ports), `AiPromptSafetyGuard` (delimiter neutralization, injection/pricing-poisoning quarantine, PII/secret scrubbing), and Telegram Mini App HMAC-SHA256 `initData` verification. |
| **Penetration & Security Test Suites** | **`185` Pest tests (`1,543` assertions)** including `CustomerReviewsAndCsatTest`, `BugBountyHardeningTest`, `TelegramTwoWayAndMiniAppTest`, `SelfLearningAndDocumentUploadTest`, `RbacAndSecurityHardeningTest`, `PenetrationHardeningTest`, `RealPaymentGatewaysTest`, and `AuthAndSanctumTest` run on every commit alongside **PHPStan Level 7 (`245` files, `0` errors)** and strict TypeScript. |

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
| [`CHANGELOG.md`](CHANGELOG.md) | Detailed semantic version history (`v4.0.0`, `v3.9.0`, `v3.8.0`, `v3.3.2`, `v3.3.1`, `v3.3.0`, `v3.2.0`, `v3.1.0`, `v3.0.0`, `v2.0.0`) |

---

## License

Released under the [MIT License](LICENSE).
