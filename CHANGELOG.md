# Changelog

All notable changes to DevFolio are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [4.5.0] - 2026-12-08

### Added

- **Full-Access Native Android Admin Command Center & Permission-Driven RBAC Workspace**:
  - Upgraded `AccountSidebarDrawer`, `AppViewModel`, and `WorkspaceScreen` from static role checks to live Laravel `PermissionRegistry` (`user.permissions`) gating so Admin, Seller, and User accounts each unlock every capability authorized by their role.
  - **Blog & Articles Publishing Studio (`EditorialStudioSections.kt`)**: Full mobile CRUD for articles (create, edit, search, status filter `All / Published / Draft / Archived / Trash`, Blog Group filter, tags multi-select, Featured toggle, live word/reading-time counter, AI Draft Assist, publish/unpublish/archive/delete/restore).
  - **Blog Groups (Categories), Tags & Store Categories CRUD**: Dedicated taxonomy studio (`POST/PUT/DELETE /dashboard/categories`, `/dashboard/tags`, `/dashboard/product-categories`, `/dashboard/taxonomy/recount`) plus inline **"+ New Group"** and **"+ New Tag"** creation right inside the Article Composer.
  - **Comment Moderation & Public Article Discussion**: Mobile moderation queue (`Approve`, `Reject`, `Delete`) plus upgraded public `BlogScreen` with Blog Group filter chips and live authenticated reader commenting (`POST /posts/{slug}/comments`).
  - **Full Admin Platform Governance (`AdminPlatformSections.kt`)**: Portfolio CMS (edit Owner Profile + add/delete Case Studies & Highlights), AI Brain Knowledge Base CRUD + Telegram Sync/Test, interactive RBAC Roles & Permissions Matrix editor, Site Settings & Announcement Banner editor, Cache Flush, Runtime Diagnostics, Security Audit Logs, Admin Store Package publishing, Order Refund/Cancel, Gateway Enable/Mode toggles, and User Creation/Archiving.
  - **Role-Based Member Security**: Added Change Password (`PUT /account/password`), Personal API Token management (create/copy-once/revoke), Email-change password confirmation, and Connected Device removal for all signed-in accounts.

## [4.4.0] - 2026-12-08

### Added

- **Custom Branded ShamimStack Android App Icon Suite & Dark Launch Theme**:
  - Replaced all stock Android Studio Bugdroid vector and `.webp` launcher icons with the official **ShamimStack (`>_`)** brand emblem across adaptive foreground/background vectors, a dedicated Android 13+ Material You monochrome themed icon (`ic_launcher_monochrome.xml`), all 10 multi-density raster PNGs (`mdpi`–`xxxhdpi`), a 512×512 Google Play Store icon (`mobile/android/playstore/ic_launcher_playstore_512.png`), and a matching dark obsidian launch theme (`themes.xml`).
- **Google Play Protect Hardening, Native Android KeyStore Crypto & Play Store `.aab` Output**:
  - Removed deprecated `androidx.security:security-crypto:1.1.0-alpha06` (Google Tink/protobuf reflection) and migrated `EncryptedTokenVault` (`SecureVault.kt`) to zero-dependency native Android KeyStore AES-256-GCM encryption (`AES/GCM/NoPadding`).
  - Stripped exported `androidx.profileinstaller.ProfileInstallReceiver` (`tools:node="remove"`) so the release APK has **zero exported broadcast receivers**, strictly 3 benign permissions (`INTERNET`, `ACCESS_NETWORK_STATE`, `POST_NOTIFICATIONS`), explicit `android:usesCleartextTraffic="false"` (`src/release/AndroidManifest.xml`), transparent `-dontobfuscate` R8 shrinking, and builds both signed `.apk` and Google Play `.aab` bundles.
- **Public Privacy Policy (`/privacy`) & Google Play Protect Appeal Kit**:
  - Added `/privacy` (`PrivacyPolicyPage.tsx` + Laravel named route + footer & `/download` links + `privacy_policy_url` in `/api/v1/mobile/config`) and a ready-to-submit Google Play Protect appeal guide (`docs/PLAY_PROTECT_APPEAL.md`).

## [4.3.0] - 2026-12-08

### Added

- **Real-Time Push & Popup Notifications Engine (`user_notifications`, `/api/v1/notifications`)**:
  - Added persistent notification center (`NotificationCenterService`, `NotificationController`) notifying active Admins in real time for visitor chat messages, signed-in member chat joins, urgent human handoffs, 6-role hiring inquiries, verified client reviews, and paid orders, and notifying signed-in Clients on Admin replies and verified license unlocks with strict owner-only IDOR isolation.
  - Added global Website real-time floating popup banners, Browser OS Push alerts (`Notification` API), and a shared Notification Bell slide-over drawer across both `PublicLayout` and `WorkspaceLayout` with direct deep-linking (`/admin/automation?tab=inbox&conversation=...`).
  - Upgraded Website Admin Live Support Desk (`AutomationConsolePanel.tsx`) with 5-second silent auto-sync, `Online Now` live presence filter, deep-link thread highlighting, and 1-click `Mark Resolved` / `Resume AI` controls.
- **Native Android Heads-Up Push, Floating Popups, Admin Live Support Desk & Anti-Warning Hardening**:
  - Fixed live Website <-> Android login redirect failures by standardizing on canonical `https://www.shamimstack.com/api/v1` with legacy URL auto-migration and same-apex `POST`/`Bearer` redirect preservation in `DevFolioClient`.
  - Added `IMPORTANCE_HIGH` heads-up push notifications, foreground floating popup banners (`Open & Reply`), Top Bar Notification Bell, and full native Admin Live Support Desk (`WorkspaceScreen.kt`).
  - Replaced `WorkManager` with zero-permission native Android `JobScheduler` (`NotificationSyncJobService`), eliminating `RECEIVE_BOOT_COMPLETED`, `FOREGROUND_SERVICE`, `WAKE_LOCK`, `VIBRATE`, and 8 background receivers so the release APK uses only 3 minimal permissions (`INTERNET`, `ACCESS_NETWORK_STATE`, `POST_NOTIFICATIONS`), R8 shrinking with `-dontobfuscate`, APK Signature Scheme v2/v3, app label `ShamimStack`, verified HTTPS App Links, and `/.well-known/assetlinks.json`.
- **Real-Time `shamimstack.com` Live API Telemetry & Endpoints**:
  - Exposed live `/api/v1/health` latency (`ms`), PHP/Laravel runtime telemetry, and canonical `https://www.shamimstack.com/api/v1/*` endpoints inside the Website `/download` center, Android Account Sidebar, and Android Profile & Devices screen.

## [4.2.0] - 2026-12-08

### Added

- **Direct-Chat Telegram Bot Auto-Reply (Zero `/reply` Needed)**:
  - Upgraded `HandleTelegramWebhook`, `TelegramBotService`, and `AutomationSettings` with persistent active-thread focus tracking (`telegramActiveConversationId`), allowing the owner to type directly in the Telegram bot chat to reply live to the active visitor without typing `/reply CONV-XXXXXX` or swipe-replying.
  - Added 1-tap `💬 Reply Here` (`tg:focus:CONV-XXXXXX`) inline thread-switch buttons on handoff alerts, forwarded messages, and `/status` cards, `/focus CONV-XXXXXX` command support, auto-join for signed-in member chat alerts (`notifyMemberChatActivity`), unknown slash-command safety guard, and automated Pest regression coverage (`204/204` tests, `1,875` assertions).
- **Production `shamimstack.com` Domain, Parameters & Endpoints Standardization**:
  - Updated production environment template (`.env.production.example`), `.env.example`, `config/app.php`, `config/cors.php`, `config/mail.php`, `config/sanctum.php`, `SiteSettings`, `PortfolioSeeder`, `docs/openapi.yaml` (`v4.2.0`), `docs/API.md`, `docs/DEPLOYMENT.md`, `deploy/hostinger-*.sh`, `.github/workflows/deploy.yml`, `README.md`, and SPA placeholders to canonical `https://shamimstack.com` endpoints and real parameters.

## [4.0.0] - 2026-12-08

### Added

- **Native Android 3-Role Mobile App (`mobile/android/`, Kotlin 2.3.20 + Jetpack Compose + Material 3)**:
  - Built full production Android client (`com.shamimstack.devfolio`, AGP 9.0.1, Gradle 9.1.0, OkHttp 4.12, Kotlinx Serialization, Chrome Custom Tabs, Android Keystore AES-256 `EncryptedSharedPreferences`, strict HTTPS release security config + debug-only LAN/emulator auto-discovery).
  - **Role-Adaptive 3-Role Architecture** with top header role badges and dynamic 5th bottom tab:
    - **Customer / Client (`user`)**: Client Hub KPIs (`Active Licenses`, `My Orders`, `My Drafts`, `Connected Devices`), Orders & License Key management (1-tap copy, Invoice viewer, 7-gateway `Pay Now`, `Cancel Order`, `Rate Purchase` verified review), Personal Writing Drafts, and Profile/Devices.
    - **Seller (`seller`)**: Seller Studio KPIs (`Net Payout`, `Gross Sales`, `Published Pkgs`, `Pending Review`, `Platform Fee`, `Published Posts`), full Package Manager (`+ New Package` sheet with Free/Commercial pricing, license type, category, Draft or Submit for Admin Review, Delete), and Engineering Article publishing (`post:publish`).
    - **Admin (`admin`)**: Platform Command Center (`Admin KPIs` with `Admin · Seller · Client` breakdown + 1-tap AI Brain Self-Training), **Seller Package Review Queue** (`Approve`, `Request Edit` with notes, `Archive`), **Users & Role Governance** (`Promote to Seller` / `Set as Client`, `Suspend` / `Reactivate`), **Verified Reviews & Signed Client Invite Link Generator** (Android Share Sheet), **Hire Inquiries CRM**, **Live AI & Telegram Inbox**, **7 Payment Gateways Monitor**, and **All Platform Orders** (with manual transfer verification).
  - **Full Public & AI Experience**: Portfolio & Verified Client Reviews (`4.8 / 5.0` CSAT scoreboard, Helpful voting, Write Review & Hire sheets), Digital Marketplace with 7-gateway checkout, Bilingual Self-Learning AI Brain (`EN` / `বাংলা`, live USD/BDT dynamic pricing banner, SAF private document uploader, 👍/👎 reinforcement, Telegram handoff + polling, post-chat CSAT), and Engineering Writing reader.
  - Added offline MockWebServer unit tests (`DevFolioClientAndViewModelTest`), exhaustive 3-role live wire contract test (`LiveBackendContractTest`), and Compose instrumented UI test (`DevFolioAppInstrumentedTest`).
- **Laravel 13 Mobile Readiness APIs & Safe Role Registration**:
  - Added `mobile_devices` schema (`2026_12_08_000003_create_mobile_devices_table.php`), encrypted `MobileDevice` model, and `MobileAppController` (`GET /api/v1/mobile/config`, `GET/POST/DELETE /api/v1/account/devices` with owner-only IDOR isolation).
  - Enabled safe `account_type` selection (`user` Customer/Client vs `seller`) in `POST /api/v1/auth/register` while strictly rejecting `admin` self-registration (`HTTP 422`).
- **Zero-Simulation Binance Pay & Crypto Payments (Multi-Chain) Gateways**:
  - Added `BinancePayDriver` (`binance` — Binance Pay Merchant API v3 with HMAC-SHA512 request signing, RSA-SHA256 webhook verification, and refund API) and `CryptoGatewayDriver` (`crypto` — NOWPayments Multi-Chain Invoice API supporting BTC, ETH, USDT TRC20/ERC20/BEP20, USDC, SOL, TON, LTC with sorted-JSON HMAC-SHA512 IPN verification), expanding the real payment engine to **7 gateways** across API, Admin Payment Settings, Checkout UI, and AI Concierge grounding.
  - Added `tests/Feature/Commerce/BinanceAndCryptoGatewaysTest.php` and `tests/Feature/Mobile/MobileAppApiIntegrationTest.php` bringing the verified suite to **191 passed / 1,659 assertions** (`PHPStan Level 7: 250/250 files, 0 errors`).

### Fixed

- Resolved mobile Sanctum Bearer session restoration on public `/api/v1/bootstrap` and `/api/v1/products` endpoints (`$request->user('sanctum') ?? $request->user()`), preventing logged-in mobile users from dropping sessions on cold restart or refresh.
- Fixed `AiMessageDto` field mapping to Laravel's `sender_type` (`visitor`, `ai_agent`, `human_admin`, `system`) and `sender_name`, ensuring right-aligned visitor bubbles, live Telegram admin badges, and AI feedback controls render accurately.

## [3.9.0] - 2026-12-08

### Added

- **Customer Satisfaction (CSAT) & Verified Client Reviews Platform (`/reviews` & `/admin/reviews`)**:
  - Added normalized schema (`2026_12_08_000002_create_customer_reviews_tables.php`) and Eloquent models (`CustomerReview`, `ReviewInvite`, `CustomerReviewVote`) with strict `$fillable` mass-assignment exclusion of privileged governance columns, plus idempotent `CustomerReviewSeeder` seeding 6 verified client engagements.
  - Built `CustomerReviewService` with cached CSAT summary metrics (average rating, `% Would Recommend`, 5★–1★ distribution, 3-axis Quality / Communication / On-Time Delivery ratings), privacy-safe public serialization (never exposing emails, IP hashes, or internal moderation notes), idempotent "Helpful" upvote toggling, and `AiPromptSafetyGuard` XSS/prompt-injection screening.
  - Added 4 verified review submission channels via `POST /api/v1/reviews`:
    1. Public review modal with honeypot, IP cooldown, and Admin moderation queue.
    2. Cryptographically signed one-time Client Review Invite Links (`GET /api/v1/reviews/invite/{token}`, `/reviews?invite=<token>`) with pre-filled client/project details and automatic **`Verified Client`** badge.
    3. Authenticated **Verified Purchase** reviews launched from `/dashboard/orders` paid orders (with cross-user IDOR and duplicate order guards) and package reviews on `/marketplace/:slug`.
    4. Post-chat CSAT 1–5 star bar inside `<AiAssistantWidget />` verified via `X-Assistant-Token`.
  - Built high-conversion Homepage **Verified Client Satisfaction Showcase** (`ClientReviewsSection.tsx`, toggleable via `appearance.sections.show_reviews` in Website Builder across all 4 presets) and dedicated filterable `/reviews` directory (`ReviewsPage.tsx`).
  - Built enterprise **Admin Reviews & CSAT Governance Studio** (`/admin/reviews`, `AdminReviewsPage.tsx` + `Admin\ReviewController`) using the Two-Column Categorized Sub-Sidebar layout: moderation queue & bulk actions, official **Founder Public Reply** editor, signed Client Invite Link generator with 1-click Copy Link / Outreach Message, offline verified testimonial import, CSAT analytics & maintenance SOP, immutable `AuditLogger` entries, live sidebar badge counts (`badges.pending_customer_reviews`), and instant Telegram new-review alerts (`TelegramBotService::notifyNewReview()`).
  - Integrated verified reviews into **Schema.org SEO** (`AggregateRating` + `Review` JSON-LD on `/`, `/reviews`, and `/marketplace/{slug}` + `/reviews` in `/sitemap.xml`), **AI Brain Concierge** grounding (`ClientConciergeAgent`), and **MCP Server** (`client_reviews` tool + `devfolio://portfolio/reviews` resource).
  - Added `tests/Feature/Reviews/CustomerReviewsAndCsatTest.php` bringing the verified suite to **185 passed / 1,543 assertions** (`PHPStan Level 7: 245/245 files, 0 errors`).

## [3.8.0] - 2026-12-07

### Added

- **Zero-Trust Standalone Telegram Admin Mini App (`/tg-admin`) & Dual-Transport Two-Way Bot Sync**:
  - Built `App\Services\Telegram\TelegramMiniAppAuth` implementing Telegram's official WebApp `initData` HMAC-SHA256 signature verification (`WebAppData`, `hash_equals()`, `auth_date` 1-hour replay protection, and strict `user.id === telegram_admin_chat_id` owner identity lock) plus `AuthenticateTelegramMiniApp` middleware supporting Admin Sanctum session preview.
  - Added mobile-first **Telegram Admin Mini App** (`resources/ts/pages/telegram/TelegramMiniAppPage.tsx` + `TelegramMiniAppController` under `/api/v1/telegram-mini-app/*`) with Telegram WebApp SDK hooks (`expand`, `BackButton`, `HapticFeedback`), 3-tab mobile navigation (`Inbox`, `AI Brain`, `Bot Status`), live reply composer + 1-tap quick replies, USD/BDT pricing cards, private client doc downloads, AI Brain Approve/Quarantine moderation, and 1-tap self-training.
  - Added dual-transport Telegram update receiver: HTTPS signed push webhooks (`POST /webhooks/telegram`) in production + automatic 3-second lock-throttled `getUpdates` polling (`TelegramBotService::syncUpdatesIfPollingMode()`), on-demand `POST /api/v1/admin/automation/telegram/sync`, `POST /api/v1/admin/automation/telegram/setup-mini-app`, and CLI command `php artisan telegram:poll [--once]`.
  - Added interactive Telegram inline keyboard buttons (`✅ Resolve`, `🤖 Resume AI`, `📋 Brief`, and `📱 Open Admin Mini App` on HTTPS) handled via `callback_query`, plus `/ai`, `/brief`, `/status`, `/help`, `/start` bot commands.
- **Self-Learning & Data-Tuning AI Brain (`OWASP ASI06` Hardened), Private Client Document Upload & Dynamic USD/BDT Pricing**:
  - Added schema (`2026_12_08_000001_create_ai_learning_and_attachment_tables.php`) and models (`AiKnowledgeEntry`, `AiLearningRun`, `AiAttachment`, plus `ai_messages.feedback`).
  - Built `AiBrainSelfLearningService`, daily scheduled `php artisan ai:self-train` (`04:15`), `AiBrainPricingEngine` (itemized USD + BDT estimates, module/integration/platform/urgency multipliers, bounded `0.85x–1.35x` Admin calibration, immutable `$800` floor), `AiBrainAdaptiveConsultant`, and pure-PHP `AiDocumentParser` (`PDF`, `DOCX`, `TXT`, `MD`, images — zero `exec()`).
  - Built Admin **Self-Learning & Tuning Studio** (`BrainLearningStudioTab.tsx`) with 5 KPI cards, manual tuning CRUD, Approve/Quarantine moderation, one-click `Train AI Brain Now`, and autonomous run audit history.
  - Upgraded `<AiAssistantWidget />` with private document attachments (`POST /api/v1/assistant/conversations/{publicId}/attachments`, 5 docs max, stored on private `local` disk), live itemized USD/BDT pricing breakdown, 👍/👎 reinforcement voting, and proactive `3s`/`7s` live polling.
- **Interactive Eurorack Signal Patch-Bay Studio & Website/Theme Builder Presets**:
  - Built interactive hardware-synth Patch-Bay Showcase (`ArchitecturePatchBay.tsx`) featuring dot-matrix Dark/Light canvas, animated `SRC 00 · ALWAYS ON` oscilloscope, glowing multi-strand SVG cables with traveling signal beads, drag-a-jack rubber-band patching, click-a-cable pull/reconnect, `Ctrl/⌘ + wheel` zoom, bottom-left `MAP` minimap, single-line HUD with `? for keys`, and split dual-pane `OUT · MONITOR` with `FRAME IT` prompt bar, clickable device mockup, and live AST spec console.
  - Shipped **Website & Theme Builder Studio** (`WebsiteBuilderPanel.tsx`) with 4 landing layout presets (`Patch-Bay Studio`, `Visual Portrait Hero`, `3D Blueprint Architect`, `Bento Command Matrix`) and 6 WCAG AA dual-axis color themes.
- **Enterprise Admin Analytics, 12-Month Revenue Reports, Media Gallery & System Diagnostics**:
  - Added 30-day interactive animated spline charts (`AdminCharts.tsx`), 4 order status pipeline tiles, multi-currency financial summaries, **12-Month Revenue Reports** (`AdminReportsPage.tsx`), **Media Gallery** (`AdminMediaPage.tsx`), **System Diagnostics & Cron Console**, and live **Announcement Banner** manager.
  - Added **River AI** (`https://api.river.ai/v1`) OpenAI-compatible 9-model preset in `LlmProviderRegistryCard.tsx` and grounded `ClientConciergeAgent` with live DB packages, active gateways, and approved AI Brain memory.
- **Automated Regression & Bug-Bounty Test Suites (`179 passed / 1,485 assertions`)**:
  - Added `BugBountyHardeningTest`, `SelfLearningAndDocumentUploadTest`, `TelegramTwoWayAndMiniAppTest`, `AiBrainIntakeAndSupportTest`, `WebsiteBuilderPresetsTest`, and `EnterpriseAdminModulesTest`.

### Security

- **Zero-Trust File Upload Anti-Tampering (`SecureFileUploadGuard`)**: Enforced `finfo` magic-byte inspection, double-extension & null-byte blocking, pre-storage `getimagesize()` (`6000×6000` cap), PHP/HTML/SVG polyglot scanning, PDF active-script (`/JavaScript`, `/JS`, `/OpenAction`, `/Launch`, `/XFA`, `/EmbeddedFile`) blocking, ZIP/DOCX Zip-Slip (`..`, absolute paths) & Zip-Bomb blocking, and DOCX XXE (`<!DOCTYPE`/`<!ENTITY`) rejection across Assistant Docs, Seller Artifacts, Admin Media, and CV uploads.
- **DNS-Resolving SSRF Guard (`SafeOutboundUrlValidator`)**: Blocks cloud metadata (`169.254.169.254`, `100.100.100.200`, `fd00:ec2::254`, `metadata.google.internal`), IPv6-mapped IPv4 (`::ffff:169.254.169.254`), decimal/hex/octal IPs, RFC1918, and DB/cache ports while explicitly allowing local Ollama/LM Studio/vLLM ports (`>= 1024`) on local inference drivers.
- **OWASP LLM01 / ASI06 Prompt & Memory Poisoning Defense (`AiPromptSafetyGuard`)**: Strips zero-width/bidi obfuscation, neutralizes delimiter spoofing tags, quarantines high-risk prompt/pricing-poisoning docs and conversations, and scrubs PII & API keys before memory persistence.
- **Scoped Mini App CSP & SEO Isolation**: `SecurityHeaders` permits Telegram WebApp iframe `frame-ancestors` and `telegram-web-app.js` strictly on `/tg-admin` (`noindex, nofollow` via `SeoResolver`), keeping strict `X-Frame-Options: DENY` and `frame-ancestors 'none'` on every other route.

### Fixed

- Fixed swipe-reply routing on Telegram follow-up visitor messages by saving `telegram_message_id` on forwarded visitor messages and Admin web/Mini-App echoes, plus triple-redundant `HandleTelegramWebhook::resolveTargetConversation()` matching.
- Fixed Admin private attachment downloads returning `401` on new-tab `noreferrer` navigation by switching to authenticated Sanctum/TMA blob downloads (`X-Content-Type-Options: nosniff`, `Content-Security-Policy: sandbox`).
- Fixed `/dashboard` `SectionHeader` heading squishing and right-edge button clipping on narrow laptop/tablet viewports (`Primitives.tsx`, `UnifiedWorkspaceHub.tsx`, `WorkspaceLayout.tsx`) and mobile `390px` card alignment in `ArchitecturePatchBay.tsx`.
- Polished Dark Mode studio portrait backdrop honoring native WebP alpha transparency (`HeroPortraitShowcase.tsx`).

## [3.3.2] - 2026-12-07

### Added

- **Multi-LLM Provider Registry — Built-In Defaults (Google DeepMind Gemini #1, OpenAI #2) + Unlimited Custom LLM Configuration**:
  - Added `llm_providers` migration (`2026_12_07_000002_create_llm_providers_table.php`), `App\Models\LlmProvider` (AES-256 `encrypted` API keys & `encrypted:array` custom headers, hidden from JSON, pure-array `ContentCache` safe under `serializable_classes => false`), and idempotent `Database\Seeders\LlmProviderSeeder` preloading **Google DeepMind Gemini** (`gemini-2.5-flash` primary default), **OpenAI** (`gpt-4.1-mini` secondary default), **Anthropic Claude**, and **Ollama (Local / Private)** in strict zero-simulation state.
  - Upgraded `AutomationSettings`, `ClientConciergeAgent` (`temperature()`, `maxTokens()`), `ProcessVisitorMessage`, and `EditorAiService` to dynamically resolve the active default built-in or custom LLM (`custom_<slug>` runtime config with `AiManager::forgetInstance()` live hot-swap, custom headers, and `models.text.default` for `openai-compatible` gateways) powering both the Client Concierge Agent and Post AI Co-Author.
  - Added RBAC-protected Admin API endpoints (`POST /api/v1/admin/automation/providers`, `PUT /providers/{provider}`, `POST /providers/{provider}/default`, `POST /providers/{provider}/test`, `DELETE /providers/{provider}`) with SSRF cloud-metadata URL blocking, reserved-header blocking, built-in/active-default delete protection, zero-simulation activation checks, genuine live connectivity probe with latency telemetry, and immutable `AuditLog` entries.
  - Built `resources/ts/components/workspace/LlmProviderRegistryCard.tsx` inside `/admin/automation` featuring built-in & custom provider cards, clickable model presets, one-click **Set Default**, **Test Live**, accessible **Add / Configure Custom LLM** modal with 8 starter templates (OpenAI-Compatible vLLM/LM Studio/LiteLLM, OpenRouter, Groq, DeepSeek, Mistral, xAI Grok, Custom Gemini, Custom OpenAI), and `<ConfirmDialog>` deletion.
  - Added `tests/Feature/Ai/LlmProviderConfigurationTest.php` verifying default seeding, database cache safety, AES-256 encryption at rest, SSRF/header guards, default switching, runtime agent parameters, Editor AI activation, live connectivity probes, and RBAC.

### Fixed

- **Hostinger Two-Phase Auto-Deploy Hardening**: Split `deploy/hostinger-deploy.sh` into `prepare` (pre-swap) and `activate` (post-swap in the final live path) with PHP 8.5 CLI auto-detection and `HOSTINGER_PHP_BIN` support so `config:cache`, `view:cache`, `storage:link`, and idempotent core seeders (`PaymentGatewaySeeder`, `PortfolioSeeder`, `LlmProviderSeeder`) never bake `.incoming` paths.

## [3.3.1] - 2026-12-07

### Added

- **12 Verified Real GitHub Projects & 8 Ecosystem Accounts in `PortfolioSeeder`**:
  - Audited all public repositories across `@shamimwhois`, `@shamimlaravel`, `@pkgmcp`, `@laravelgpt`, `@ZenithFramework`, and `@gsmui` and replaced legacy placeholder case studies with 12 complete, test-verified repositories (`DevFolio v3`, `Storix`, `ShamimStack Auth`, `Laravel 13 Plugin v5.0`, `BreachPHP`, `Laravel Local LLM SDK`, `AssetShield`, `WwwPay`, `TGSDK`, `Zenith Framework v3`, `Android PHP SDK`, and `StyleX + Livewire Modern Auth`).
  - Added `PortfolioHighlight::KIND_ECOSYSTEM` (`ecosystem`) storing 8 verified GitHub accounts, official developer brand (`shamimstack.com`), and upstream open-source security contributions (`Heyosseus/sloppy` PR #51 & `dev-null.sh` white-box security assessment #1197), editable live in `/admin/portfolio` and exposed to both the AI Concierge and JSON-RPC 2.0 MCP Server.
  - Upgraded `CaseStudiesSection` with a **Flagship (6) / All Verified (12)** filter toggle plus clickable **Source Code** and **Live / Docs** links, added `<EcosystemSection />` across `/`, `/about`, and `/social`, updated verified contacts (`shamimstack@gmail.com`, `www.linkedin.com/in/shamimwhois`), and added clickable GitHub repository links to `/resume`.

## [3.3.0] - 2026-12-07

### Added

- **100% Database-Driven Principal Architect Portfolio & Dynamic Admin CMS (`/admin/portfolio`)**:
  - Added normalized migrations & Eloquent models (`portfolio_profiles`, `portfolio_experiences`, `portfolio_projects`, `portfolio_capabilities`, `portfolio_highlights`, `seo_pages`, `ai_conversations`, `ai_messages`, `audit_logs`) with 7 composite query indexes.
  - Authored `database/seeders/PortfolioSeeder.php` seeding authentic 15+ years Principal Laravel Architect content — Why Hire Me ROI pillars, First 30/60/90 Days Impact Blueprint, Production Engineering Standards, Case Studies, Career Timeline, Capabilities Matrix, Engineering Principles, Hiring FAQs, and per-route SEO metadata (zero prose inside controllers).
  - Created `PortfolioContentService`, `Admin\PortfolioCmsController` (`/api/v1/admin/portfolio/*`), and full tabbed Admin CMS (`resources/ts/components/workspace/PortfolioCmsPanel.tsx`).
- **Autonomous Laravel AI SDK (`laravel/ai ^1.2`) Client Concierge + Explicit-Consent Two-Way Telegram Bot Handoff + MCP Server**:
  - Built `ClientConciergeAgent` (`Agent`, `Conversational`, `HasStructuredOutput`, `HasTools`) backed by 5 real `Laravel\Ai\Contracts\Tool` classes (`SearchPortfolioKnowledgeTool`, `SearchMarketplacePackagesTool`, `SearchEngineeringArticlesTool`, `CaptureProjectBriefTool`, `RequestHumanHandoffTool`).
  - Built `AutomationSettings` (AES-256 encrypted AI provider + Telegram Bot credentials with strict zero-simulation readiness validation) and `TelegramBotService` (`sendMessage`, `notifyHandoff`, `forwardVisitorMessage`, `registerWebhook`, `verifyBot`, `verifyWebhookSecret` via `hash_equals`, `isAllowedAdminChat`).
  - Built explicit-consent handoff (`POST /api/v1/assistant/conversations/{publicId}/handoff`), cryptographically secret-verified two-way inbound Telegram webhook (`POST /webhooks/telegram`), floating React `<AiAssistantWidget />` with live reply polling & consent card, and Admin **AI, Telegram & MCP Console** (`/admin/automation`).
  - Built dual-transport JSON-RPC 2.0 **Model Context Protocol (MCP)** server (`POST /api/v1/mcp` + `php artisan mcp:serve`) exposing public portfolio/commerce/brief tools and RBAC-gated admin metrics/inquiry tools.
- **Enterprise Technical SEO & Social Graph**:
  - Built `SeoResolver` + upgraded `app.blade.php` with canonical URLs, `robots` directives (`noindex, follow` on filtered/paginated queries; `noindex, nofollow` on private workspaces), true HTTP `404` on invalid slugs/routes (zero soft-404s), Schema.org JSON-LD `@graph` (`Person`, `WebSite`, `ProfilePage`, `BlogPosting`, `SoftwareApplication`, `FAQPage`, `BreadcrumbList`), dynamic 1200×630 PNG OpenGraph cards (`/og/{type}/{slug}.png`, `CORP: cross-origin`), `<noscript>` semantic body, and dynamic `usePageMeta`.
- **Modular Frontend, Executive 5-Link Navbar & Full Workspace Parity**:
  - Streamlined `PublicLayout` to 5 crisp top-level navigation links (`Portfolio`, `About`, `Writing`, `Marketplace`, `Resume`), conditional Cart badge, accessible mobile menu, and global `<AiAssistantWidget />`.
  - Refactored `HomePage` into isolated modular components (`resources/ts/components/portfolio/PortfolioSections.tsx`) and added `<SocialShareBar />` on blog articles.
  - Added `<ButtonLink />` eliminating 100% of nested `<a><button>` elements across the SPA, WCAG AA focus-trapped `<Modal />`, `<h1>` hierarchy across `/marketplace` and all workspace pages, dismissible toasts, and `/orders` → `/dashboard/orders` redirect.
  - Completed full Workspace/Seller/Admin parity: `<PostAiDrawer />` (wiring all `EditorAiController` endpoints), `<PostSeoPanel />` (live SERP + scheduled publishing), Post Trash/Restore, Bulk Comment Moderation + search, Taxonomy inline edit + Recount, Seller Markdown Preview + `review_notes` + artifact removal, Admin `<OrderDetailDrawer />` + formula-safe CSV export + refund/cancel reasons, Payment Gateway Webhook/Callback URLs + clear secrets, Admin User Provisioning + immediate Suspension (`EnsureNotSuspended` middleware) + `<AuditLogPanel />`, Inquiry CRM search + `admin_notes` + `mailto:` reply, Admin Cache Flush + `?preview=1` CV download counter bypass, `<ActiveSessionsPanel />`, PAT expiration options, and B2B Checkout billing fields.

## [3.2.0] - 2026-12-06

### Added

- **Unified Capability-Driven Workspace & Live RBAC Permission Rules Engine**:
  - Added `app/Services/PermissionRegistry.php` storing live per-role permission overrides in `site_settings` (`rbac.role_rules`) with automatic anti-lockout protection on core admin capabilities (`admin:access`, `user:manage`, `role:manage`).
  - Added 4 granular `AccountPermission` capabilities (`post:feature`, `order:manage`, `inquiry:manage`, `settings:manage`) and wired `HasAccountRole` + `ApiPresenter` + `AppContext` strictly to server-resolved dynamic permissions (zero hardcoded role bypasses).
  - Added `GET /api/v1/admin/rbac`, `PUT /api/v1/admin/rbac/roles/{role}`, and `POST /api/v1/admin/rbac/reset` (`Admin\RbacController`) paired with the interactive **Permission Rules Matrix** tab inside `/admin/users` (`resources/ts/features/workspace/PermissionRulesPanel.tsx`).
  - Added `GET /api/v1/workspace/overview` (`WorkspaceOverviewController`) and `resources/ts/features/workspace/UnifiedWorkspaceHub.tsx`, unifying User, Author, Seller, and Admin dashboards into one adaptive workspace hub (`/dashboard`, with `/seller` and `/admin` routed seamlessly) and unified permission-gated sidebar.
  - Unified Storefront Packages & Review Queue (`/seller/products`): added `POST /api/v1/seller/products/{id}/review`, `?scope=all|review|mine`, `?q=`, `?status=`, `pending_review_count`, and Approve/Reject `<ConfirmDialog />` workflows.
  - Added Marketplace Product Category management (`POST/DELETE /api/v1/dashboard/product-categories`) inside `TaxonomyPage`.
- **Design System & Public Editorial Polish**:
  - Added `<Breadcrumbs />`, `<Tabs />`, `<StatGridSkeleton />`, `<TableSkeleton />`, `<ArticleSkeleton />`, and route-aware `<ErrorBoundary resetKey={location.pathname}>` to `resources/ts/design-system/Overlay.tsx`.
  - Added **Active TOC scroll-spy highlight** (`IntersectionObserver`), **Copyable Markdown Code Blocks** (language bar + one-click Copy button), and clickable `#tag` filter chips on `BlogIndexPage` and `BlogShowPage`.
  - Polished `HomePage` (editorial hero, numbered standards, case study anatomy, domain counts, inline `<Field />` inquiry validation, `/#hire-me` post-hydration smooth scroll), `AboutPage` (hairline career timeline), `ResumePage`, and `SocialHubPage`.
  - Added global `:focus-visible` emerald rings, `useDocumentTitle` on 100% of views, `useDebouncedValue` on live workspace searches, full arrow-key navigation in `<CommandPalette />`, and `<ConfirmDialog />` on all remaining destructive/financial operations (orders, comments, taxonomy, inquiries, cart clear, CV removal, RBAC reset).
  - Expanded `docs/openapi.yaml` to complete **100% coverage** of all live `/api/v1/*` routes.
- **Automated Security & RBAC Regression Suite**:
  - Added `tests/Feature/Api/V1/RbacAndSecurityHardeningTest.php` verifying seller review enforcement (`H1`), PAT revocation on password change (`H2`), `post:feature` gating (`H3`), peer-admin privilege escalation blocking (`H4`), Nagad `merchantId` + premature webhook idempotency (`M1`), `composer_package` command-injection validation (`M2`), email-change `current_password` requirement (`M3`), device token cap (`M5`), payment config allowlists (`M8`), dynamic RBAC rule toggling + anti-lockout, unified workspace overview, and percent-encoded protocol-relative Markdown URL blocking (`L4`).

### Security

- **[H1] Seller Self-Publishing Bypass Fixed:** `SellerController` now requires `product:review` or `product:manage-any` to set `published`; regular sellers submitting `published` are downgraded to `submitted` (`published_at = null`) until reviewed.
- **[H2] Sanctum PAT Persistence Hardened:** `AuthController::updatePassword()` now revokes all active Sanctum Personal Access Tokens alongside other DB sessions, and `config/sanctum.php` configures a finite default expiration (`SANCTUM_TOKEN_EXPIRATION`, 30 days).
- **[H3] Featured Post Privilege Escalation Fixed:** `Dashboard\PostController` now enforces `Gate::allows('feature', Post::class)` (`post:feature`) before setting `is_featured`.
- **[H4] Admin Peer-Account Governance Hardened:** `Admin\UserController` now enforces `UserPolicy` (`viewAny`, `updateRole`, `delete`) and `AccountRole::assignableBy()`, blocking peer-admin role changes or deletions.
- **[M1] Nagad Webhook Integrity & Idempotency Fixed:** `NagadDriver` verifies `merchantId` with `hash_equals()` and namespaces event IDs by status; `ProcessPaymentWebhook` returns early on `action === 'ignore'` so premature callbacks never block subsequent `SUCCESS` settlement.
- **[M2] Composer Package Command Injection Guarded:** Both backend (`SellerController`) and frontend (`MarketplaceFeature`) validate `composer_package` against `/^[a-z0-9]([_.-]?[a-z0-9]+)*\/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$/`.
- **[M3] Email Takeover Guard:** Changing email via `PUT /api/v1/account/profile` now requires `current_password`.
- **[M4] Auth Timing & Enumeration Hardened:** `AuthController` normalizes emails to lowercase before validation, runs a constant-time dummy Argon2id `Hash::check()` on unknown login emails, and returns a generic error message on password reset failures.
- **[M5] Login Device Token Cap:** Issuing Bearer tokens via `/api/v1/auth/login` now enforces a hard 10-token cap per user, rotating matching or oldest tokens.
- **[M6] Dual Auth & AI Rate Limiters:** Added dual IP + `(email|IP)` auth throttling and dedicated `editor-ai` (10/min) and `editor-ai-image` (3/min) limiters.
- **[M7] Payment Redirect Validation:** `CommerceFeature` validates gateway `redirect_url` protocol (`https:` / same-origin) before navigating.
- **[M8] Gateway Config Key Allowlists:** `Admin\PaymentGatewayController` enforces strict per-driver key allowlists and length ceilings on `public_config` and `secret_config`.
- **[L3/L4] Redirect & Protocol-Relative URL Hardening:** Validated relative post-login `from` paths in `AuthFeature`, blocked percent-encoded `/%5C` (`/\`) URLs in `MarkdownRenderer`, and restricted external CV URLs strictly to `https://`.

### Fixed

- Fixed Nagad public key field mismatch (`pg_public_key` → `nagad_public_key`) in `ApiPresenter::adminGateway()`.
- Fixed missing eager load (`entitlements.product`) and modernized legacy v2 utility classes and inline `onclick` in `InvoiceController` and `resources/views/pages/commerce/invoice.blade.php`.
- Fixed stale auth session state after self-account deletion in `AccountSettingsPage` via `clearSession()`.
- Fixed admin cancellation of `processing` manual transfers (`CancelOrder` `allowProcessing: true`) and returned `422` instead of silent `200 OK` for non-cancellable order states.
- Fixed taxonomy and product slug collisions returning `422` / unique slugs instead of database `500` errors.
- Fixed global `Escape` key interception in `CommandPalette` when closed and aligned `Product.status` (`submitted`) across TypeScript and PHP.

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
