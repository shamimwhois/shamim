# ShamimStack (DevFolio) JSON REST API (`/api/v1`)

> **Status: LIVE & PRODUCTION-READY (v4.5.0 — PHP 8.5 + Laravel 13 + Sanctum 4 + Laravel AI SDK + Direct-Chat Telegram Bot + Real-Time Push & Popup Notifications + Full-Access Native Android Admin Command Center, Blog Groups & Articles Studio + Play Protect Hardened APK/AAB + JSON-RPC 2.0 MCP Server).**
> Every view in the React 19 + TypeScript SPA and native Android Compose app communicates exclusively through this versioned JSON REST API. External CLI tools, CI scripts, and mobile clients can consume the exact same endpoints using **Sanctum Personal Access Tokens** (`Authorization: Bearer <token>`).
> A complete machine-readable **OpenAPI 3.1.0** specification covering every route is maintained at [`docs/openapi.yaml`](openapi.yaml).

---

## Canonical Production Endpoints & Authentication

- **API Base URL:** `https://www.shamimstack.com/api/v1` (apex `shamimstack.com` redirects canonically; local dev: `http://localhost:8000/api/v1`)
- **Health Check:** `https://www.shamimstack.com/api/v1/health` & `https://www.shamimstack.com/up`
- **Telegram Bot Webhook:** `https://www.shamimstack.com/webhooks/telegram` (direct-chat auto-reply — no `/reply` needed!)
- **Telegram Admin Mini App:** `https://www.shamimstack.com/tg-admin`
- **JSON-RPC 2.0 MCP Server:** `https://www.shamimstack.com/api/v1/mcp`
- **Android APK Download Redirect:** `https://www.shamimstack.com/download/android` (feed: `GET https://www.shamimstack.com/api/v1/mobile/release`)
- **SPA Authentication:** Stateful same-origin cookie session via `GET /sanctum/csrf-cookie` + `X-XSRF-TOKEN` header.
- **Headless / CLI Authentication:** `Authorization: Bearer <plain_text_token>` obtained from `POST /api/v1/auth/login` (with `device_name`) or generated inside **Settings → Sanctum Personal Access Tokens** (`POST /api/v1/account/tokens`). Tokens enforce a finite TTL (`SANCTUM_TOKEN_EXPIRATION`, default 30 days) and a hard 10-token cap per user.
- **Rate Limits:**
  - `throttle:api`: 120/min authenticated, 60/min guest
  - `throttle:auth`: dual limiter — 10/min per `(email|IP)` and 25/min per IP
  - `throttle:public-writes`: 12/min per IP/user
  - `throttle:editor-ai`: 10/min per user (`editor-ai-image`: 3/min per user)
- **Caching & Headers:** Authenticated `/api/v1/*` responses carry `Cache-Control: no-store, no-cache, must-revalidate, private`, `X-Frame-Options: DENY`, `Cross-Origin-Opener-Policy: same-origin`, and strict CSP.

---

## Public Endpoints

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/health` | Runtime health check (`status`, `api_version`, `php_version`, `laravel_version`, `timestamp`) |
| `GET` | `/api/v1/bootstrap` | Initial SPA hydration (`site`, `user`, `cart_count`, `enabled_gateways_count`) |
| `GET` | `/api/v1/portfolio` | Author profile, engineering standards, case studies, career timeline, featured posts & products |
| `GET` | `/api/v1/social` | Verified social channels, published dispatches, and recent marketplace releases |
| `POST` | `/api/v1/inquiries` | Submit a hiring, architecture consulting, or general inquiry (`throttle:public-writes`) |
| `GET` | `/api/v1/posts` | Paginated published articles with `?q=`, `?category=`, `?tag=`, `?sort=` plus category & tag facets |
| `GET` | `/api/v1/posts/{slug}` | Published article detail with rendered HTML, extracted TOC headings, related posts, and approved comments |
| `GET` | `/api/v1/products` | Published marketplace catalog with `?q=`, `?category=`, `?pricing=`, `?sort=` |
| `GET` | `/api/v1/products/{slug}` | Package detail, capabilities, runtime requirements, changelog, ownership status, and live-ready payment gateways |
| `GET` | `/api/v1/gateways` | Currently enabled & readiness-verified real payment gateways for `?currency=USD` |

---

## Authentication, Password Recovery & Account (`auth:sanctum`)

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `POST` | `/api/v1/auth/register` | Public (`throttle:auth`) | Create `user` account (Argon2id hash, lowercase normalized email), optional `device_name` Bearer token |
| `POST` | `/api/v1/auth/login` | Public (`throttle:auth`) | Sign in via SPA cookie and/or issue finite-TTL Bearer token (constant-time unknown-email Argon2id check; 10-token cap) |
| `POST` | `/api/v1/auth/forgot-password` | Public (`throttle:auth`) | Non-enumerating `200 OK` password reset dispatch sending SPA `/reset-password/{token}?email=...` link |
| `POST` | `/api/v1/auth/reset-password` | Public (`throttle:auth`) | Reset password (Argon2id), rotate `remember_token`, revoke all Sanctum tokens & DB sessions, generic failure message |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum` | Revoke active Bearer token and invalidate web session |
| `GET` | `/api/v1/auth/me` | `auth:sanctum` | Authenticated account + dynamically resolved RBAC permissions (`PermissionRegistry`) |
| `GET` | `/api/v1/workspace/overview` | `auth:sanctum` | Unified capability-driven workspace telemetry returning `personal`, `commerce`, and `platform` slices per active permissions |
| `GET` | `/api/v1/notifications` | `auth:sanctum` | Real-time notifications feed (`?after_id=`, `?unread_only=1`, `?limit=25`) with `unread_count` & `latest_id` powering Web popups and Android heads-up push alerts |
| `POST` | `/api/v1/notifications/{notification}/read` | `auth:sanctum` | Mark a single notification as read (strict owner-only isolation) |
| `POST` | `/api/v1/notifications/read-all` | `auth:sanctum` | Mark all unread notifications for the authenticated user as read |
| `PUT` | `/api/v1/account/profile` | `auth:sanctum` | Update name and email (requires `current_password` whenever email changes) |
| `PUT` | `/api/v1/account/password` | `auth:sanctum` | Rotate password (Argon2id), rotate `remember_token`, and revoke all Sanctum PATs & other DB sessions |
| `GET` | `/api/v1/account/tokens` | `auth:sanctum` | List active Sanctum personal access tokens |
| `POST` | `/api/v1/account/tokens` | `auth:sanctum` | Issue a new Bearer token (max 10 active; plaintext revealed once) |
| `DELETE` | `/api/v1/account/tokens/{id}` | `auth:sanctum` | Immediately revoke a personal access token |
| `DELETE` | `/api/v1/account` | `auth:sanctum` | Permanently delete account (requires password; blocks last administrator) |

---

## Buyer Commerce & Real Payments (`auth:sanctum`)

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/cart` | Active cart items, saved-for-later items, subtotal/tax/total summary |
| `POST` | `/api/v1/cart` | Add package to cart or toggle `saved_for_later` |
| `DELETE` | `/api/v1/cart/{product_id}` | Remove item from cart or saved list |
| `DELETE` | `/api/v1/cart` | Clear active cart |
| `GET` | `/api/v1/orders` | Paginated buyer order history, line items, invoices, and active licenses |
| `POST` | `/api/v1/orders` | Create `free`, `direct`, `cart`, or `pay_later` order with sequential `INV-YYYY-NNNNN` invoice |
| `GET` | `/api/v1/orders/{order_number}` | Order detail, line items, payments, entitlements, and enabled gateways (`OrderPolicy::view`) |
| `POST` | `/api/v1/orders/{order_number}/pay` | Initiate real payment against an enabled & readiness-verified gateway (`OrderPolicy::pay`) |
| `POST` | `/api/v1/orders/{order_number}/cancel` | Cancel an unpaid pending order (returns `422` if not cancellable) |

> **Zero-Simulation Policy:** Payment gateways (`stripe`, `sslcommerz`, `bkash`, `nagad`, `binance_pay`, `crypto`, `manual`) ship disabled (`is_enabled = false`, `mode = live`). Unconfigured gateways cannot be enabled or charged.

---

## Publishing & Editorial Workspace (`/api/v1/dashboard/*`)

| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/dashboard/overview` | `auth:sanctum` | Aggregate post metrics, recent articles, pending comments |
| `GET` | `/api/v1/dashboard/posts` | `auth:sanctum` | Searchable, filterable article list (author-scoped; `post:update-any` sees all) |
| `POST` | `/api/v1/dashboard/posts` | `post:create` | Create draft or published article (`post:publish` enforced for publishing; `post:feature` enforced for `is_featured`) |
| `GET` / `PUT` / `DELETE` | `/api/v1/dashboard/posts/{id}` | `PostPolicy` | Inspect, edit, or soft-delete article |
| `POST` | `/api/v1/dashboard/posts/{id}/publish` | `post:publish` | Publish article |
| `POST` | `/api/v1/dashboard/posts/{id}/unpublish` | `post:publish` | Revert article to draft |
| `POST` | `/api/v1/dashboard/posts/{id}/archive` | `PostPolicy` | Archive article (`post:publish` required for published articles) |
| `POST` | `/api/v1/dashboard/editor/preview` | `auth:sanctum` | Server-sanitized Markdown preview + word/reading-time count |
| `GET` / `POST` | `/api/v1/dashboard/editor/ai/*` | `post:create` / `post:publish` | Optional AI writing assistance (`capabilities`, `preview`, `generate`, `correct`, `image-prompt`, `image`) |
| `POST` | `/api/v1/posts/{slug}/comments` | `auth:sanctum` | Submit reader comment (auto-approved if caller holds `comment:moderate`; otherwise enters `pending` moderation) |
| `GET` / `POST` / `DELETE` | `/api/v1/dashboard/comments/*` | `comment:moderate` | Paginated comment queue: approve, reject, or delete comments |
| `GET` / `POST` / `DELETE` | `/api/v1/dashboard/taxonomy`, `/categories`, `/tags`, `/product-categories` | `taxonomy:manage` | Manage blog categories, tags, and marketplace product categories |

---

## Unified Storefront Packages & Review Queue (`/api/v1/seller/*`)

Requires `permission:product:create` (`seller` or `admin`). Reviewers holding `product:review` or `product:manage-any` can inspect all catalog items and approve/reject submissions in the same unified interface.

| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/seller/overview` | `product:create` | Published packages, completed sales, gross/commission/net revenue |
| `GET` | `/api/v1/seller/products` | `product:create` | Paginated packages supporting `?scope=mine\|all\|review`, `?q=`, `?status=`, and `pending_review_count` |
| `POST` | `/api/v1/seller/products` | `product:create` | Create package (`multipart/form-data` private `artifact` up to 50 MB; sellers submitting `published` enter `submitted` review queue) |
| `GET` / `POST` / `PUT` / `DELETE` | `/api/v1/seller/products/{id}` | `ProductPolicy` | Inspect, update (with optional artifact replacement), or delete package |
| `POST` | `/api/v1/seller/products/{id}/review` | `product:review` | Approve (`publish`) or reject (`draft`) a submitted seller package |

---

## Platform Governance & Live RBAC Rules (`/api/v1/admin/*`)

Requires `permission:admin:access` plus fine-grained capability permissions configurable live via the RBAC Rules Matrix.

| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/admin/overview` | `admin:access` | Platform telemetry (revenue, gateways, users, CV downloads, active handoffs, PHP 8.5 version) |
| `GET` | `/api/v1/admin/audit-logs` | `user:manage`, `role:manage`, `settings:manage` | Paginated immutable governance audit trail (`?action=`) |
| `GET` / `POST` / `PATCH` / `DELETE` | `/api/v1/admin/users/*` | `user:manage`, `role:manage` | Searchable user directory, account creation (`POST`), suspension (`POST /{user}/suspend`), role assignment, soft-delete |
| `GET` / `PUT` / `POST` | `/api/v1/admin/rbac`, `/rbac/roles/{role}`, `/rbac/reset` | `role:manage` | Inspect & edit live DB-backed RBAC permission rules per role (protects locked admin core keys) or restore enum defaults |
| `GET` / `POST` | `/api/v1/admin/orders/*` | `sale:view-any`, `order:manage`, `refund:process` | Inspect orders, formula-safe CSV export (`/export`), verify manual transfers, process refunds with reason, cancel orders |
| `GET` / `PUT` | `/api/v1/admin/payments` & `/payments/{driver}` | `payment:configure` | Configure AES-256 encrypted credentials, copy webhook/callback URLs, and clear stored secrets (`clear_secrets`) |
| `GET` / `PATCH` / `DELETE` | `/api/v1/admin/inquiries/*` | `inquiry:manage` | Searchable CRM inbox (`?q=`, `?type=`, `?status=`) with private `admin_notes` |
| `GET` / `PUT` / `POST` / `DELETE` | `/api/v1/admin/settings`, `/settings/cv`, `/cache/flush` | `settings:manage` | Manage branding, availability, 4-mode CV manager, commerce billing, and public content/SEO/OG cache flush |
| `GET` / `POST` / `PUT` / `DELETE` | `/api/v1/admin/portfolio/*` | `settings:manage` | 100% DB-backed Dynamic Portfolio CMS (`profile`, `highlights`, `projects`, `experiences`, `capabilities`, `seo/{routeKey}`) |
| `GET` / `PUT` / `POST` / `PATCH` | `/api/v1/admin/automation/*` | `settings:manage` | Configure Multi-LLM Registry + Laravel AI SDK + Two-Way Telegram Bot + MCP, register/test webhook, inspect live handoff inbox, reply live |
| `POST` / `PUT` / `DELETE` | `/api/v1/admin/automation/providers`, `/{provider}`, `/{provider}/default`, `/{provider}/test` | `settings:manage` | Manage built-in default LLMs (**Google DeepMind Gemini** #1, **OpenAI** #2, Anthropic Claude, local Ollama) and unlimited custom LLM endpoints (AES-256 encrypted keys & headers, temperature/max_tokens/timeout, one-click default switch, real live connectivity probe) |

---

## AI Project Concierge & Two-Way Telegram Handoff (`/api/v1/assistant/*`)

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/assistant/status` | Public | Public AI & Telegram capability readiness and engineer SLA |
| `POST` | `/api/v1/assistant/conversations` | Public (`throttle:public-writes`) | Start a session and receive a one-time `X-Assistant-Token` |
| `GET` | `/api/v1/assistant/conversations/{publicId}` | `X-Assistant-Token` | Fetch transcript or incrementally poll (`?after_id=`) live Telegram/Admin human replies |
| `POST` | `/api/v1/assistant/conversations/{publicId}/messages` | `X-Assistant-Token` | Send visitor message to `ClientConciergeAgent` (with 5 DB-backed Laravel AI SDK Tools) or forward directly to Telegram |
| `POST` | `/api/v1/assistant/conversations/{publicId}/handoff` | `X-Assistant-Token` | Explicit-consent (`consent: true`) escalation to Shamim's Telegram Bot + CRM `ContactInquiry` persistence |

---

## Model Context Protocol (MCP) Server (`/api/v1/mcp` & `php artisan mcp:serve`)

- **HTTP JSON-RPC 2.0:** `POST /api/v1/mcp` (`initialize`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/read`)
- **CLI Stdio Transport:** `php artisan mcp:serve` (supports `--as=<email>` for local operator RBAC tools)
- **Public Tools:** `list_portfolio_profile`, `search_packages`, `search_articles`, `capture_project_brief`
- **Admin RBAC Tools (Sanctum Bearer Required):** `admin_platform_metrics`, `admin_list_inquiries`

---

## Additional Workspace & Account Endpoints (v3.3.0)

- `GET /api/v1/account/sessions` & `DELETE /api/v1/account/sessions/{sessionId}` — Inspect active database browser sessions and revoke other devices
- `POST /api/v1/account/tokens` — Now accepts optional `expires_in_days` (`7`, `30`, `90`, `365`)
- `POST /api/v1/dashboard/posts/{postId}/restore` — Restore soft-deleted article from Trash (`?status=trashed`)
- `POST /api/v1/dashboard/comments/bulk` — Bulk `approve`, `reject`, or `delete` moderated comments
- `PUT /api/v1/dashboard/{categories,tags,product-categories}/{id}` & `POST /api/v1/dashboard/taxonomy/recount` — Inline taxonomy editing and atomic count recalculation

---

## Non-API Server Endpoints

- `GET /feed.xml`, `GET /sitemap.xml`, `GET /robots.txt` — Enterprise SEO & syndication feeds
- `GET /og/{type}/{slug}.png` — Cached 1200×630 PNG OpenGraph social preview cards (`Cross-Origin-Resource-Policy: cross-origin`)
- `GET /cv/download` — Tracked private PDF download (CSP `sandbox`) or verified HTTPS external redirect (`?preview=1` bypasses counter for authenticated Admin previews)
- `GET /orders` — Redirects `302` to `/dashboard/orders`
- `GET /orders/{order}/invoice` & `/download` — Printable/downloadable HTML invoice (v3 editorial design)
- `GET /downloads/{entitlement}` — Entitled private artifact download
- `POST /webhooks/payments/{driver}` & `GET|POST /payments/callback/{driver}` — Cryptographically verified payment provider webhooks & callbacks
- `POST /webhooks/telegram` — Secret-verified (`X-Telegram-Bot-Api-Secret-Token` + `admin_chat_id`) two-way Telegram Bot inbound webhook
