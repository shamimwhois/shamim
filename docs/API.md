# DevFolio v3 JSON REST API (`/api/v1`)

> **Status: LIVE & PRODUCTION-READY (v3.1 — PHP 8.5 + Laravel 13 + Sanctum 4).**
> Every view in the React 19 + TypeScript SPA communicates exclusively through this versioned JSON REST API. External CLI tools, CI scripts, and mobile clients can consume the exact same endpoints using **Sanctum Personal Access Tokens** (`Authorization: Bearer <token>`).
> A machine-readable **OpenAPI 3.1.0** specification is maintained at [`docs/openapi.yaml`](openapi.yaml).

---

## Base URL & Authentication

- **Base URL:** `https://<host>/api/v1`
- **SPA Authentication:** Stateful same-origin cookie session via `GET /sanctum/csrf-cookie` + `X-XSRF-TOKEN` header.
- **Headless / CLI Authentication:** `Authorization: Bearer <plain_text_token>` obtained from `POST /api/v1/auth/login` (with `device_name`) or generated inside **Settings → Sanctum Personal Access Tokens** (`POST /api/v1/account/tokens`).
- **Rate Limits:** `throttle:api` (120/min authenticated, 60/min guest), `throttle:auth` (10/min), `throttle:public-writes` (15/min).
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
| `GET` | `/api/v1/posts` | Paginated published articles with `?q=`, `?category=`, `?tag=`, `?sort=` |
| `GET` | `/api/v1/posts/{slug}` | Published article detail with rendered HTML, extracted TOC headings, related posts, and approved comments |
| `GET` | `/api/v1/products` | Published marketplace catalog with `?q=`, `?category=`, `?pricing=`, `?sort=` |
| `GET` | `/api/v1/products/{slug}` | Package detail, capabilities, runtime requirements, ownership status, and live-ready payment gateways |
| `GET` | `/api/v1/gateways` | Currently enabled & readiness-verified real payment gateways for `?currency=USD` |

---

## Authentication, Password Recovery & Account (`auth:sanctum`)

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `POST` | `/api/v1/auth/register` | Public (`throttle:auth`) | Create `user` account (Argon2id hash), optional `device_name` Bearer token |
| `POST` | `/api/v1/auth/login` | Public (`throttle:auth`) | Sign in via SPA cookie and/or issue Bearer token when `device_name` is supplied |
| `POST` | `/api/v1/auth/forgot-password` | Public (`throttle:auth`) | Non-enumerating `200 OK` password reset dispatch sending SPA `/reset-password/{token}?email=...` link |
| `POST` | `/api/v1/auth/reset-password` | Public (`throttle:auth`) | Reset password (Argon2id), rotate `remember_token`, and revoke all Sanctum tokens & DB sessions |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum` | Revoke active Bearer token and invalidate web session |
| `GET` | `/api/v1/auth/me` | `auth:sanctum` | Authenticated account + resolved RBAC permissions |
| `PUT` | `/api/v1/account/profile` | `auth:sanctum` | Update name and email |
| `PUT` | `/api/v1/account/password` | `auth:sanctum` | Rotate password (Argon2id), rotate `remember_token`, and revoke other DB sessions |
| `GET` | `/api/v1/account/tokens` | `auth:sanctum` | List active Sanctum personal access tokens |
| `POST` | `/api/v1/account/tokens` | `auth:sanctum` | Issue a new Bearer token (max 10 active; plaintext revealed once) |
| `DELETE` | `/api/v1/account/tokens/{id}` | `auth:sanctum` | Immediately revoke a personal access token |
| `DELETE` | `/api/v1/account` | `auth:sanctum` | Permanently delete account (blocks last administrator) |

---

## Buyer Commerce & Real Payments (`auth:sanctum`)

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/cart` | Active cart items, saved-for-later items, subtotal/tax/total summary |
| `POST` | `/api/v1/cart` | Add package to cart or toggle `saved_for_later` |
| `DELETE` | `/api/v1/cart/{product_id}` | Remove item from cart or saved list |
| `DELETE` | `/api/v1/cart` | Clear active cart |
| `GET` | `/api/v1/orders` | Authenticated buyer's order history, invoices, and active licenses |
| `POST` | `/api/v1/orders` | Create `free`, `direct`, `cart`, or `pay_later` order with sequential `INV-YYYY-NNNNN` invoice |
| `GET` | `/api/v1/orders/{order_number}` | Order detail, line items, payments, entitlements, and enabled gateways (`OrderPolicy::view`) |
| `POST` | `/api/v1/orders/{order_number}/pay` | Initiate real payment against an enabled & configured gateway (`OrderPolicy::pay`) |
| `POST` | `/api/v1/orders/{order_number}/cancel` | Cancel an unpaid pending order |

> **Zero-Simulation Policy:** Payment gateways (`stripe`, `sslcommerz`, `bkash`, `nagad`, `manual`) ship disabled (`is_enabled = false`, `mode = live`). Unconfigured gateways cannot be enabled or charged.

---

## Author Workspace (`/api/v1/dashboard/*`)

| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/dashboard/overview` | `auth:sanctum` | Aggregate post metrics, recent articles, pending comments |
| `GET` | `/api/v1/dashboard/posts` | `auth:sanctum` | Searchable, filterable article list (author-scoped; admin sees all) |
| `POST` | `/api/v1/dashboard/posts` | `post:create` | Create draft or published article (`post:publish` enforced for publishing) |
| `GET` / `PUT` / `DELETE` | `/api/v1/dashboard/posts/{id}` | `PostPolicy` | Inspect, edit, or soft-delete article |
| `POST` | `/api/v1/dashboard/posts/{id}/publish` | `post:publish` | Publish article |
| `POST` | `/api/v1/dashboard/posts/{id}/unpublish` | `post:publish` | Revert article to draft |
| `POST` | `/api/v1/dashboard/posts/{id}/archive` | `PostPolicy` | Archive article (`post:publish` required for published articles) |
| `POST` | `/api/v1/dashboard/editor/preview` | `auth:sanctum` | Server-sanitized Markdown preview + word/reading-time count |
| `POST` | `/api/v1/posts/{slug}/comments` | `auth:sanctum` | Submit reader comment (always enters `pending` moderation) |
| `GET` / `POST` / `DELETE` | `/api/v1/dashboard/comments/*` | `comment:moderate` | List, approve, reject, or delete comments |
| `GET` / `POST` / `DELETE` | `/api/v1/dashboard/taxonomy` & `/categories` & `/tags` | `taxonomy:manage` | Manage blog categories and tags |

---

## Seller Studio (`/api/v1/seller/*`)

Requires `permission:product:create` (`seller` or `admin`).

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/seller/overview` | Published packages, completed sales, gross/commission/net revenue |
| `GET` | `/api/v1/seller/products` | Seller's packages + product categories |
| `POST` | `/api/v1/seller/products` | Create package (`multipart/form-data` supports private `artifact` upload up to 50 MB) |
| `GET` / `POST` / `PUT` / `DELETE` | `/api/v1/seller/products/{id}` | Inspect, update (with optional artifact replacement), or delete package |

---

## Admin Console (`/api/v1/admin/*`)

Requires `permission:admin:access` (`admin` role) plus fine-grained sub-permissions.

| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/admin/overview` | `admin:access` | Platform telemetry (revenue, gateways, users, CV downloads, PHP 8.5 version) |
| `GET` / `PATCH` / `DELETE` | `/api/v1/admin/users/*` | `user:manage`, `role:manage` | Manage accounts & roles (protects self & last administrator) |
| `GET` / `POST` | `/api/v1/admin/orders/*` | `sale:view-any`, `refund:process` | Inspect orders, verify manual transfers (`verify-manual`), process refunds (auto-revokes licenses), cancel |
| `GET` / `PUT` | `/api/v1/admin/payments` & `/payments/{driver}` | `payment:configure` | Configure AES-256 encrypted credentials for Stripe, SSLCommerz, bKash, Nagad, Manual |
| `GET` / `PATCH` / `DELETE` | `/api/v1/admin/inquiries/*` | `admin:access` | Triage recruiter & consulting inquiries |
| `GET` / `PUT` | `/api/v1/admin/settings` | `admin:access` | Manage branding, availability, CV mode (`uploaded`, `external`, `resume`, `hidden`), commerce billing |
| `POST` / `DELETE` | `/api/v1/admin/settings/cv` | `admin:access` | Upload genuine `%PDF-` resume to private storage or revert to web Resume mode |

---

## Non-API Server Endpoints

- `GET /feed.xml`, `GET /sitemap.xml`, `GET /robots.txt` — SEO & syndication feeds
- `GET /cv/download` — Tracked private PDF download (CSP `sandbox`) or external redirect
- `GET /orders/{order}/invoice` & `/download` — Printable/downloadable HTML invoice
- `GET /downloads/{entitlement}` — Entitled private artifact download
- `POST /webhooks/payments/{driver}` & `GET|POST /payments/callback/{driver}` — Cryptographically verified payment provider webhooks & callbacks
