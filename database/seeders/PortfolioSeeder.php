<?php

namespace Database\Seeders;

use App\Models\PortfolioCapability;
use App\Models\PortfolioExperience;
use App\Models\PortfolioHighlight;
use App\Models\PortfolioProfile;
use App\Models\PortfolioProject;
use App\Models\SeoPage;
use Illuminate\Database\Seeder;

class PortfolioSeeder extends Seeder
{
    /**
     * Seed 100% of dynamic portfolio profile, 15+ year career timeline,
     * architectural case studies, capabilities, Why Hire Me ROI pillars,
     * 30/60/90-day impact blueprint, hiring FAQs, and per-route SEO defaults.
     *
     * Strictly idempotent so production admins can customize records without
     * subsequent runs overwriting their live edits.
     */
    public function run(): void
    {
        $this->seedProfile();
        $this->seedHighlights();
        $this->seedEcosystem();
        $this->seedExperiences();
        $this->seedProjects();
        $this->seedCapabilities();
        $this->seedSeoPages();
    }

    private function seedProfile(): void
    {
        $existing = PortfolioProfile::query()->first();

        if ($existing !== null) {
            if ($existing->email === 'hello@shamimwhois.dev') {
                $existing->forceFill([
                    'email' => 'shamimstack@gmail.com',
                    'linkedin_url' => 'https://www.linkedin.com/in/shamimwhois',
                ])->save();
            }
            if ($existing->availability_text === 'Open to Principal / Staff Laravel Roles & Architecture Consulting') {
                $existing->forceFill([
                    'availability_text' => 'Open to Junior, Mid-Level, Senior, Backend, Frontend & System Design Roles',
                ])->save();
            }

            return;
        }

        PortfolioProfile::query()->create([
            'name' => (string) config('portfolio.author.name', 'Shamim Hossain'),
            'short_name' => (string) config('portfolio.author.short_name', 'shamim'),
            'role' => 'Principal Laravel Architect & Full-Stack Systems Engineer',
            'tagline' => '15+ years shipping Laravel, PHP 8.5, React/TypeScript & scalable System Design — available to join your team across Junior, Mid-Level, Senior, Backend, Frontend, or Architecture engagements.',
            'location' => (string) config('portfolio.author.location', 'Dhaka, Bangladesh'),
            'years_of_experience' => 15,
            'bio' => 'Full-stack Laravel, PHP 8.5 & React/TypeScript engineer and systems architect with 15+ years of production delivery across distributed REST APIs, multi-gateway payment engines, security platforms, MySQL/PostgreSQL tuning, and System Design. Available flexibly for Junior, Mid-Level, Senior, Backend, Frontend, and Architecture roles.',
            'long_bio' => "Over the past 15+ years, I have architected, scaled, and rescued mission-critical web platforms across fintech ledgers, multi-tenant SaaS, digital marketplaces, authentication & security libraries, and AI developer tooling — primarily across Laravel, PHP 8.5, PostgreSQL, MySQL, Redis, React, TypeScript, and containerized cloud infrastructure.\n\nAcross my public GitHub ecosystem (@shamimwhois, @shamimlaravel, @pkgmcp, @laravelgpt, @ZenithFramework, and @gsmui), I design and ship complete, test-verified open-source packages including Storix (unified resilient storage), ShamimStack Auth (enterprise identity), BreachPHP (HIBP k-Anonymity guard), AssetShield (signed Vite asset protection), Laravel Local LLM SDK (PHPStan Level 9 private AI), WwwPay/Hadi Payment, and the universal Laravel 13 multi-IDE agent skills suite.\n\nI write technical architecture notes and publish verifiable repositories because shipping real, tested engineering artifacts is the clearest proof of craft.",
            'work_preference' => 'Remote Worldwide · Full-Time / Contract / Advisory',
            'timezone' => 'UTC+6 (EU/UK & US East Overlap)',
            'response_sla' => 'Within 1 business day',
            'availability_status' => 'open',
            'availability_text' => 'Open to Junior, Mid-Level, Senior, Backend, Frontend & System Design Roles',
            'email' => str_replace('mailto:', '', (string) config('portfolio.author.links.email.url', 'shamimstack@gmail.com')),
            'github_url' => (string) config('portfolio.author.links.github.url', 'https://github.com/shamimwhois'),
            'github_handle' => (string) config('portfolio.author.links.github.handle', 'shamimwhois'),
            'linkedin_url' => (string) config('portfolio.author.links.linkedin.url', 'https://www.linkedin.com/in/shamimwhois'),
            'x_url' => (string) config('portfolio.author.links.x.url', 'https://x.com/shamimwhois'),
            'x_handle' => (string) config('portfolio.author.links.x.handle', '@shamimwhois'),
            'default_seo_title' => 'Shamim Hossain — Principal Laravel Architect & Systems Engineer (15+ Years)',
            'default_seo_description' => 'Principal Laravel & PHP 8.5 systems architect with 15+ years designing high-throughput APIs, MySQL/PostgreSQL data models, real multi-gateway payment engines, security packages, and AI/MCP automation.',
            'default_seo_keywords' => 'Principal Laravel Architect, Senior Laravel Developer, PHP 8.5, Laravel 13, Systems Architecture, Payment Gateway Engineering, Storix, BreachPHP, AssetShield, React TypeScript, MCP',
        ]);
    }

    private function seedHighlights(): void
    {
        if (PortfolioHighlight::query()->exists()) {
            return;
        }

        $items = [
            // Headline KPI Stats
            [
                'kind' => PortfolioHighlight::KIND_STAT,
                'badge' => 'Experience',
                'title' => 'Years Engineering',
                'metric' => '15+',
                'summary' => 'Production PHP, Laravel & distributed backend systems',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STAT,
                'badge' => 'Delivery',
                'title' => 'Systems Shipped',
                'metric' => '45+',
                'summary' => 'Multi-tenant SaaS, ledgers, APIs & commerce engines',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STAT,
                'badge' => 'Scale',
                'title' => 'Monthly Requests',
                'metric' => '60M+',
                'summary' => 'Sub-200ms p95 API traffic under strict SLO budgets',
                'sort_order' => 3,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STAT,
                'badge' => 'Leadership',
                'title' => 'Engineers Mentored',
                'metric' => '25+',
                'summary' => 'Design reviews, ADRs, pairing & hiring loops',
                'sort_order' => 4,
            ],

            // Why Hire Me — Executive Business ROI Pillars
            [
                'kind' => PortfolioHighlight::KIND_WHY_HIRE,
                'badge' => '01 · Architecture ROI',
                'title' => 'Systems That Outlive Year-Three Rewrites',
                'subtitle' => 'Modular Monoliths & Strict Domain Boundaries',
                'metric' => 'Zero Rewrites',
                'summary' => 'Most startups stall at month 18 because tangled controllers and leaky schemas slow every sprint. I design explicit domain boundaries, Action-based workflows, and reversible migrations so your team ships faster in year three than month three.',
                'details' => 'Business outcome: predictable feature velocity, faster onboarding for new hires, and dramatically lower maintenance cost.',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_WHY_HIRE,
                'badge' => '02 · Performance & Cloud Economics',
                'title' => 'Sub-200ms APIs Without Over-Provisioned Servers',
                'subtitle' => 'EXPLAIN Profiling, Composite Indexes & Queue Budgets',
                'metric' => '77% Faster p95',
                'summary' => 'Throwing bigger RDS instances at N+1 queries and unindexed scans burns runway. I profile real execution plans, build covering composite indexes, enforce CI query budgets, and isolate slow work onto bounded Redis/Horizon queues.',
                'details' => 'Business outcome: higher checkout conversion, zero peak-traffic brownouts, and 30–50% lower database compute spend.',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_WHY_HIRE,
                'badge' => '03 · Zero-Trust Security & Real Payments',
                'title' => 'Audit-Ready Payments, Ledgers & Live RBAC',
                'subtitle' => 'HMAC-SHA256, RSA-2048, Idempotent Settlements & OWASP',
                'metric' => '0 Double-Charges',
                'summary' => 'Payment bugs destroy customer trust overnight. I engineer zero-simulation multi-gateway pipelines (Stripe, SSLCommerz, bKash, Nagad, Bank), row-locked settlements, AES-256 secret vaults, Argon2id auth, and dynamic RBAC with immutable audit trails.',
                'details' => 'Business outcome: enterprise security compliance out of the box, verifiable accounting ledgers, and effortless vendor audits.',
                'sort_order' => 3,
            ],
            [
                'kind' => PortfolioHighlight::KIND_WHY_HIRE,
                'badge' => '04 · Force-Multiplier Leadership',
                'title' => 'Elevating Whole Teams, Not Just Solo Commits',
                'subtitle' => 'ADRs, PHPStan Level 7–9 Gates & Blameless Reliability',
                'metric' => 'Friday Deploys',
                'summary' => 'A 15+ year Principal engineer multiplies every developer around them. I establish high-signal Pest suites, static analysis gates, atomic zero-downtime CI/CD releases, and pragmatic code reviews that turn mid-level engineers into senior owners.',
                'details' => 'Business outcome: calm on-call rotations, confident continuous delivery, and institutional knowledge captured in living ADRs.',
                'sort_order' => 4,
            ],

            // 30 / 60 / 90-Day Executive Impact Blueprint
            [
                'kind' => PortfolioHighlight::KIND_IMPACT_STEP,
                'badge' => 'Days 1–30',
                'title' => 'Audit, Observability & Safety Net',
                'subtitle' => 'Zero-Disruption Diagnostics',
                'metric' => 'Full Visibility',
                'summary' => 'Map critical revenue paths, run MySQL/PostgreSQL EXPLAIN audits on top-20 endpoints, review payment/auth security boundaries, and establish automated CI quality & query-budget guardrails.',
                'details' => 'Deliverables: Architecture Health Brief, prioritized bottleneck roadmap, and baseline p95/error-rate dashboards.',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_IMPACT_STEP,
                'badge' => 'Days 31–60',
                'title' => 'Eliminate P1 Bottlenecks & Harden Core Paths',
                'subtitle' => 'Measurable Latency & Reliability Wins',
                'metric' => 'p95 & Queue SLA',
                'summary' => 'Ship composite indexes and eager-loading fixes on slow endpoints, decouple webhook/email/billing workloads behind idempotent queues with backoff policies, and close high-severity security findings.',
                'details' => 'Deliverables: Verified latency drops, zero-downtime migration playbook, and documented incident runbooks.',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_IMPACT_STEP,
                'badge' => 'Days 61–90',
                'title' => 'Ship Strategic Architecture & Multiply Team Velocity',
                'subtitle' => 'Compound Engineering Leverage',
                'metric' => 'Team Autonomy',
                'summary' => 'Deliver major roadmap initiatives (multi-tenant isolation, billing engines, API v2, or AI automation), codify reusable service patterns and ADRs, and mentor teammates to own domains independently.',
                'details' => 'Deliverables: Production architectural release, repeatable scaffolding standards, and raised team review bar.',
                'sort_order' => 3,
            ],

            // Verifiable Live Engineering Standards
            [
                'kind' => PortfolioHighlight::KIND_STANDARD,
                'badge' => '01',
                'title' => 'Runtime & Strictness',
                'metric' => 'Laravel 13 · PHP 8.5',
                'summary' => 'Eloquent strict mode, typed readonly DTOs, Action classes, Sanctum API & immutable timestamps.',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STANDARD,
                'badge' => '02',
                'title' => 'Automated Verification',
                'metric' => 'Pest · PHPStan Lv 7 · TS Strict',
                'summary' => 'Zero-error static analysis, strict TypeScript typechecking, Pint style enforcement, and real crypto tests.',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STANDARD,
                'badge' => '03',
                'title' => 'Security & Real Payments',
                'metric' => 'OWASP · HMAC & RSA-2048',
                'summary' => 'Argon2id, live DB-backed RBAC, AES-256 encrypted vaults, immutable audit logs & zero-simulation gateways.',
                'sort_order' => 3,
            ],
            [
                'kind' => PortfolioHighlight::KIND_STANDARD,
                'badge' => '04',
                'title' => 'Data & AI Automation',
                'metric' => 'Zero-N+1 · Laravel AI SDK & MCP',
                'summary' => 'Composite SQL indexes, atomic counter caches, tool-calling AI agents, MCP JSON-RPC & Telegram handoffs.',
                'sort_order' => 4,
            ],

            // Engineering Principles (displayed on /about)
            [
                'kind' => PortfolioHighlight::KIND_PRINCIPLE,
                'badge' => 'Principle 01',
                'title' => 'Boring Technology in the Critical Path',
                'summary' => 'Use proven primitives—PostgreSQL, MySQL, Redis, relational constraints, and explicit queues—where money and customer trust live. Save novelty for isolated edges.',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_PRINCIPLE,
                'badge' => 'Principle 02',
                'title' => 'Fail Builds, Never Production Requests',
                'summary' => 'Static analysis, N+1 assertions, strict schema validation, and cryptographic webhook tests belong in CI where failures cost seconds instead of customer churn.',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_PRINCIPLE,
                'badge' => 'Principle 03',
                'title' => 'Idempotency Is Non-Negotiable',
                'summary' => 'Networks retry, webhooks duplicate, and users double-click. Every payment settlement, ledger entry, and queue job must produce the exact same state when executed twice.',
                'sort_order' => 3,
            ],
            [
                'kind' => PortfolioHighlight::KIND_PRINCIPLE,
                'badge' => 'Principle 04',
                'title' => 'Write Architecture Decisions for Future Teammates',
                'summary' => 'Code tells you what a system does today; concise ADRs and clean domain boundaries explain why trade-offs were chosen so teams evolve fearlessly years later.',
                'sort_order' => 4,
            ],

            // Hiring & Engagement FAQ
            [
                'kind' => PortfolioHighlight::KIND_FAQ,
                'badge' => 'Role Fit',
                'title' => 'What roles and engagements are the strongest fit?',
                'summary' => 'Principal / Staff Laravel Engineer, Backend Systems Architect, Technical Lead for SaaS/Fintech platforms, or focused 4–12 week Architecture Audits, Payment/API Modernization, and AI Automation engagements.',
                'sort_order' => 1,
            ],
            [
                'kind' => PortfolioHighlight::KIND_FAQ,
                'badge' => 'Timezone & Remote',
                'title' => 'How do you collaborate with distributed EU, UK, and US engineering teams?',
                'summary' => 'Based in UTC+6 with full working-day overlap across European/UK teams and generous morning overlap with US East Coast teams. Experienced with async-first RFCs, crisp Loom/ADR handoffs, and global EOR/direct contracts.',
                'sort_order' => 2,
            ],
            [
                'kind' => PortfolioHighlight::KIND_FAQ,
                'badge' => 'Technical Depth',
                'title' => 'Are you hands-on in code or strictly high-level architecture?',
                'summary' => 'Deeply hands-on every day. I write production PHP 8.5/Laravel 13 code, inspect SQL EXPLAIN plans, build TypeScript/React interfaces, debug live production incidents, and pair directly with engineers on hard refactors.',
                'sort_order' => 3,
            ],
            [
                'kind' => PortfolioHighlight::KIND_FAQ,
                'badge' => 'Legacy Rescue',
                'title' => 'Can you modernize an aging monolithic Laravel codebase without halting feature delivery?',
                'summary' => 'Yes — that is one of my core specialties. Using strangler boundaries, characterization tests, incremental PHPStan baselines, and zero-downtime expand-contract migrations, we stabilize and upgrade live systems while product teams keep shipping.',
                'sort_order' => 4,
            ],
            [
                'kind' => PortfolioHighlight::KIND_FAQ,
                'badge' => 'Process',
                'title' => 'How quickly can we start an interview loop or project discovery?',
                'summary' => 'I reply within 1 business day. You can also chat right now with the live AI Project Concierge in the bottom-right corner — it can capture your project scope or notify me directly on Telegram with your permission.',
                'sort_order' => 5,
            ],
        ];

        foreach ($items as $item) {
            PortfolioHighlight::query()->create(array_merge(['is_published' => true], $item));
        }
    }

    private function seedEcosystem(): void
    {
        $entries = [
            [
                'badge' => 'GitHub · Primary',
                'title' => '@shamimwhois',
                'subtitle' => 'https://github.com/shamimwhois',
                'metric' => '51 Public Repos',
                'summary' => 'Main engineering identity hosting DevFolio v3, Storix, ShamimStack Auth, Laravel 13 Plugin (v5.0), Laravel Security Guard, StyleX Modern Auth, and GWT ADB/Fastboot.',
                'details' => 'Verified primary GitHub profile with automated GitHub Actions profile CI and live API telemetry.',
                'sort_order' => 1,
            ],
            [
                'badge' => 'GitHub · Packages',
                'title' => '@shamimlaravel',
                'subtitle' => 'https://github.com/shamimlaravel',
                'metric' => '38 Public Repos',
                'summary' => 'Dedicated Laravel ecosystem organization for AssetShield, Laravel Local LLM SDK (PHPStan Lv 9), WwwPay (33+ gateways), TGSDK Telegram Storage, ServerTheme, and Laravel CMS Installer.',
                'details' => 'Focused on reusable Composer packages, AI SDKs, and production Laravel middleware.',
                'sort_order' => 2,
            ],
            [
                'badge' => 'GitHub · Security & MCP',
                'title' => '@pkgmcp',
                'subtitle' => 'https://github.com/pkgmcp',
                'metric' => '13 Public Repos',
                'summary' => 'Home of BreachPHP (HIBP k-Anonymity guard), Hadi Payment (multi-gateway architecture), Android PHP SDK (pure-PHP ADB/Fastboot), and HADI-AGENT MCP orchestration.',
                'details' => 'Security-first PHP 8.4+ libraries, protocol SDKs, and Model Context Protocol tooling.',
                'sort_order' => 3,
            ],
            [
                'badge' => 'GitHub · AI & Auth',
                'title' => '@laravelgpt',
                'subtitle' => 'https://github.com/laravelgpt',
                'metric' => '144 Public Repos',
                'summary' => 'AI automation, GhostAuth v2 (PSR-compliant PHP authentication), BD Payments, DhruFusion API integrations, multi-vendor auth kits, and developer labs.',
                'details' => 'Cross-stack R&D hub covering Laravel, TypeScript, Python automation, and agent tooling.',
                'sort_order' => 4,
            ],
            [
                'badge' => 'PHP 8.5 Framework',
                'title' => '@ZenithFramework',
                'subtitle' => 'https://github.com/zenithframework/zenithframework',
                'metric' => 'v3.0 Enterprise',
                'summary' => 'Backend-first PHP 8.5+ web framework built from scratch featuring PHP 8.5 attribute routing, native Server-Sent Events (SSE), dynamic UI system, and enterprise security primitives.',
                'details' => 'Web property: zenithframework.com · Open-source PHP framework & compiler exploration.',
                'sort_order' => 5,
            ],
            [
                'badge' => 'GitHub · SaaS & Licensing',
                'title' => '@gsmui',
                'subtitle' => 'https://github.com/gsmui',
                'metric' => 'Quad-Lock SaaS',
                'summary' => 'Maintains GSMSERVER Enterprise License Manager (Quad-Lock AES-256 Domain/IP/Bearer guard), Laravel 13 Fullstack MCP Server, and UI component systems.',
                'details' => 'Software distribution, cryptographic license enforcement, and seller SaaS architecture.',
                'sort_order' => 6,
            ],
            [
                'badge' => 'Web Brand & Identity',
                'title' => 'shamimstack.com & LinkedIn',
                'subtitle' => 'https://www.shamimstack.com',
                'metric' => 'Verified Brand',
                'summary' => 'Official developer brand and production showcase (shamimstack.com / shamimhossain.dev) paired with verified professional profile at linkedin.com/in/shamimwhois and shamimstack@gmail.com.',
                'details' => 'Canonical identity links across technical writing, open-source releases, and consulting.',
                'sort_order' => 7,
            ],
            [
                'badge' => 'OSS Security Contributions',
                'title' => 'Heyosseus/sloppy PR #51 & dev-null.sh Audit',
                'subtitle' => 'https://github.com/Heyosseus/sloppy/pull/51',
                'metric' => 'Merged PR · White-Box Audit',
                'summary' => 'Merged security hardening PR #51 into Heyosseus/sloppy (escaping generated config paths, directory hardening, git guards) and authored a full CVSS-scored white-box security remediation plan for dev-null.sh (#1197).',
                'details' => 'Verified public upstream contributions to the wider Laravel and PHP security community.',
                'sort_order' => 8,
            ],
        ];

        foreach ($entries as $entry) {
            PortfolioHighlight::query()->firstOrCreate(
                [
                    'kind' => PortfolioHighlight::KIND_ECOSYSTEM,
                    'title' => $entry['title'],
                ],
                array_merge(['is_published' => true], $entry),
            );
        }
    }

    private function seedExperiences(): void
    {
        if (PortfolioExperience::query()->exists()) {
            return;
        }

        $experiences = [
            [
                'company' => 'Lattice Systems',
                'role' => 'Principal Laravel Architect',
                'location' => 'Remote',
                'period' => '2022 – Present',
                'summary' => 'Technical owner for multi-currency settlement infrastructure, public API reliability, and engineering platform standards across three product squads.',
                'highlights' => [
                    [
                        'text' => 'Architected the event-sourced double-entry accounting core behind multi-currency settlement, cutting month-end reconciliation from 6 hours to 11 minutes.',
                        'stack' => ['Laravel 13', 'PHP 8.5', 'PostgreSQL', 'Redis', 'Horizon'],
                    ],
                    [
                        'text' => 'Designed a CI query-budget and composite-index governance layer across a 60M+ req/mo REST API, lowering p95 latency from 840ms to 190ms.',
                        'stack' => ['MySQL 8', 'OpenTelemetry', 'Kubernetes', 'PHPStan'],
                    ],
                    [
                        'text' => 'Led zero-simulation payment security audits (HMAC-SHA256 & RSA-2048 webhooks), live RBAC architecture, and AI-assisted internal triage workflows.',
                        'stack' => ['Laravel AI SDK', 'Sanctum', 'OWASP', 'GitHub Actions'],
                    ],
                ],
                'stack' => ['Laravel 13', 'PHP 8.5', 'PostgreSQL', 'Redis', 'React', 'TypeScript'],
                'is_current' => true,
                'sort_order' => 1,
            ],
            [
                'company' => 'Northbrim Digital',
                'role' => 'Staff Backend Engineer',
                'location' => 'Remote / Hybrid',
                'period' => '2018 – 2022',
                'summary' => 'Led multi-tenant SaaS ingestion architecture, observability rollout, and engineering mentorship across backend and full-stack teams.',
                'highlights' => [
                    [
                        'text' => 'Re-architected high-volume ingestion pipelines with explicit Redis/Horizon backpressure budgets, eliminating silent queue stalls during peak campaigns.',
                        'stack' => ['Laravel', 'Redis Streams', 'Horizon', 'Docker'],
                    ],
                    [
                        'text' => 'Rebuilt heavy analytics reporting around indexed read models, shrinking monthly enterprise exports from 14 minutes to under 6 seconds.',
                        'stack' => ['PostgreSQL', 'MySQL', 'EXPLAIN', 'Read Models'],
                    ],
                    [
                        'text' => 'Mentored 15+ engineers via weekly architecture reviews, Architecture Decision Records (ADRs), and automated Pest/PHPStan CI pipelines.',
                        'stack' => ['Pest', 'PHPStan', 'ADRs', 'OpenTelemetry'],
                    ],
                ],
                'stack' => ['Laravel', 'PostgreSQL', 'MySQL', 'Redis', 'Horizon', 'OpenTelemetry'],
                'is_current' => false,
                'sort_order' => 2,
            ],
            [
                'company' => 'Ravenport Commerce Labs',
                'role' => 'Senior Software Engineer',
                'location' => 'Dhaka / Remote',
                'period' => '2014 – 2018',
                'summary' => 'Owned core commerce checkout, multi-gateway payment integrations, and catalog search reliability through peak holiday traffic.',
                'highlights' => [
                    [
                        'text' => 'Standardized regional and global payment gateways behind clean, idempotent service adapters with encrypted vault configuration and replay protection.',
                        'stack' => ['PHP', 'Laravel', 'Stripe', 'Webhooks', 'MySQL'],
                    ],
                    [
                        'text' => 'Engineered catalog and checkout services scaling through multi-million-order Black Friday peaks with automated testing and Friday-safe releases.',
                        'stack' => ['Elasticsearch', 'Redis', 'PHPUnit', 'Linux'],
                    ],
                ],
                'stack' => ['Laravel', 'PHP', 'MySQL', 'Elasticsearch', 'Redis', 'Vue/React'],
                'is_current' => false,
                'sort_order' => 3,
            ],
            [
                'company' => 'CoreStack Web Systems',
                'role' => 'Full-Stack PHP & Database Engineer',
                'location' => 'Dhaka, Bangladesh',
                'period' => '2011 – 2014',
                'summary' => 'Built foundational ERP portals, inventory backends, relational MySQL schemas, and Linux server operations for enterprise clients.',
                'highlights' => [
                    [
                        'text' => 'Delivered custom operational dashboards, role-based inventory systems, and automated scheduled billing workflows on normalized MySQL schemas.',
                        'stack' => ['PHP', 'MySQL', 'JavaScript', 'Linux', 'Nginx'],
                    ],
                    [
                        'text' => 'Owned production Linux deployments, database backup/recovery testing, and root-cause incident triage across 15+ client environments.',
                        'stack' => ['Linux', 'Bash', 'Cron', 'MySQL Replication'],
                    ],
                ],
                'stack' => ['PHP', 'MySQL', 'Linux', 'Nginx', 'JavaScript'],
                'is_current' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($experiences as $experience) {
            PortfolioExperience::query()->create(array_merge(['is_published' => true], $experience));
        }
    }

    private function seedProjects(): void
    {
        // Retire legacy placeholder slugs on upgrades without touching any custom Admin projects.
        PortfolioProject::query()
            ->whereIn('slug', ['atlas-ledger', 'meridian-api-platform', 'queuelens-forge-cli'])
            ->delete();

        $projects = [
            [
                'name' => 'DevFolio v3 — Commerce, CMS & AI Platform',
                'slug' => 'devfolio-v3-commerce-ai',
                'role' => 'Creator & Principal Architect',
                'metric' => 'v3.3 · 148 Tests · 0 Sim',
                'scale' => 'PHP 8.5 · Laravel 13 · React 19 · MCP',
                'summary' => 'Decoupled Laravel 13 JSON REST API + React 19 TypeScript SPA featuring a 100% DB-driven Portfolio CMS, zero-simulation real payment engine (5 gateways), live RBAC rules, and autonomous AI + Telegram concierge.',
                'outcome' => 'Production flagship verified across 148 Pest tests (1,088 assertions), Larastan Level 7 (0 errors), strict TypeScript, OpenAPI 3.1.0 (107 paths), and atomic zero-downtime GitHub Actions deployment.',
                'architecture_notes' => 'Pure-array ContentCache safe for Laravel 13 serializable_classes=false, Sanctum SPA + expiring PAT auth, HMAC/RSA-2048 payment verification, Laravel AI SDK tool-calling agent with explicit-consent Telegram Bot webhooks, and JSON-RPC 2.0 MCP Server.',
                'stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'Laravel AI SDK', 'MCP'],
                'repo_url' => 'https://github.com/shamimwhois/shamim',
                'live_url' => 'https://www.shamimstack.com',
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Storix — Unified Storage & Resilient Transfer Layer',
                'slug' => 'storix-storage-transfer-layer',
                'role' => 'Author & Lead Architect',
                'metric' => '61 Src · 22 Test Suites',
                'scale' => 'shamimstack/storix · Multipart & Recovery',
                'summary' => 'API-first, provider-neutral file storage and resilient transfer engine for Laravel built around capability-aware replaceable drivers, streaming I/O, and large-file chunking.',
                'outcome' => 'Delivers one consistent storage contract across E01–E08 milestones: persistence layer, local/pluggable drivers, verified multipart chunk transfers, idempotent resume, and automated recovery/retry pipelines.',
                'architecture_notes' => 'Strict capability contracts, streaming checksum integrity verification, tenant-aware access boundaries, transfer state persistence, and GitHub Actions CI matrix verification.',
                'stack' => ['PHP 8.4+', 'Laravel', 'Streaming I/O', 'Multipart Chunking', 'PHPUnit', 'GitHub Actions'],
                'repo_url' => 'https://github.com/shamimwhois/storix',
                'live_url' => 'https://shamimwhois.github.io/storix/',
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'ShamimStack Auth — Enterprise Laravel Identity Platform',
                'slug' => 'shamimstack-auth-platform',
                'role' => 'Creator & Security Architect',
                'metric' => '89 Src · 29 Test Suites',
                'scale' => 'shamimstack/auth · OAuth2 · SAML2 · WebAuthn',
                'summary' => 'Modular, driver-based, configuration-first authentication and identity platform for Laravel 13+ unifying Fortify, Sanctum, and Socialite with enterprise MFA and real-time risk scoring.',
                'outcome' => 'Consolidates Database, LDAP, OAuth2, SAML2, and OIDC identity drivers with TOTP/WebAuthn hardware keys, multi-channel OTP (Email, SMS, Telegram, WhatsApp), IP binding, and device fingerprinting.',
                'architecture_notes' => 'Driver-based auth pipeline, configurable brute-force & risk scoring engine, Livewire 4 SFC integration, PHPStan strict static analysis, and automated CI test suite.',
                'stack' => ['Laravel 13', 'PHP 8.4+', 'Sanctum', 'Socialite', 'SAML2 / OIDC', 'WebAuthn'],
                'repo_url' => 'https://github.com/shamimwhois/auth',
                'live_url' => null,
                'is_featured' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'Laravel 13 Plugin — Universal Multi-IDE Agent Skills Suite',
                'slug' => 'laravel-13-plugin-agent-skills',
                'role' => 'Author & Maintainer',
                'metric' => 'v5.0 · 36 Skills · 19 Guards',
                'scale' => 'Cursor · Claude Code · Codex · Antigravity · 79+ Agents',
                'summary' => 'Universal cross-IDE AI engineering skills and polyglot architecture package (npx skills add) standardizing Laravel 13, PHP 8.5/8.6, AI SDK 1.x, Inertia v3, Pest 4, Go, Rust, and Modern TypeScript.',
                'outcome' => 'Ships 36 reusable engineering skills, 36 deep architecture guides, 30 coding rules, and a 19-point Laravel/PHP Security Guard validated across 4 automated GitHub Actions workflows.',
                'architecture_notes' => 'Modular agent skill bundles, PreToolUse security scanner hooks covering OWASP Top 10 + IDOR/SSRF/Mass-Assignment, MySQL 8.4 online DDL patterns, and selective CLI installation.',
                'stack' => ['Laravel 13', 'PHP 8.5/8.6', 'AI Agents', 'Security Guard', 'Pest 4', 'TypeScript'],
                'repo_url' => 'https://github.com/shamimwhois/laravel-13-plugin',
                'live_url' => 'https://github.com/shamimwhois/laravel-13-plugin#readme',
                'is_featured' => true,
                'sort_order' => 4,
            ],
            [
                'name' => 'BreachPHP — HIBP k-Anonymity Password Breach Guard',
                'slug' => 'breach-php-hibp-guard',
                'role' => 'Creator & Security Engineer',
                'metric' => '93 Src · 34 Test Suites',
                'scale' => 'shamimstack/breach-php · Zero Plaintext Leakage',
                'summary' => 'Enterprise PHP 8.4+ and Laravel 13+ password breach detection package leveraging the Have I Been Pwned (HIBP) k-Anonymity SHA-1 prefix protocol so raw passwords never leave the application server.',
                'outcome' => 'Delivers framework-agnostic PSR-18 HTTP and PSR-16 cache integration, native Laravel validation rules, breach telemetry hooks, and 34 automated test suites with PHPStan + Pint gates.',
                'architecture_notes' => '5-character SHA-1 prefix k-Anonymity lookup with constant-time suffix matching, pluggable cache TTLs, graceful network-failure fallbacks, and clean Composer package architecture.',
                'stack' => ['PHP 8.4+', 'Laravel 13', 'PSR-18', 'HIBP k-Anonymity', 'PHPStan', 'PHPUnit'],
                'repo_url' => 'https://github.com/pkgmcp/breach-php',
                'live_url' => 'https://pkgmcp.github.io/breach-php/',
                'is_featured' => true,
                'sort_order' => 5,
            ],
            [
                'name' => 'Laravel Local LLM SDK — Multi-Driver Private AI',
                'slug' => 'laravel-local-llm-sdk',
                'role' => 'Creator & AI Systems Engineer',
                'metric' => 'PHPStan Lv 9 · 61 Src',
                'scale' => 'laravel-local-llm/sdk · Failover-Ready Ollama',
                'summary' => 'Modern, multi-driver, failover-ready local Large Language Model integration SDK for Laravel enabling privacy-preserving on-premise inference via Ollama and compatible local runtimes.',
                'outcome' => 'Enforces PHPStan Level 9 maximum strictness across 61 source files and 13 test suites, giving Laravel teams resilient local AI routing with zero external data exfiltration.',
                'architecture_notes' => 'Driver-based LLM manager with automatic health-checked failover chains, typed response DTOs, streaming support, Laravel Pint style enforcement, and GitHub Actions CI.',
                'stack' => ['PHP 8.4+', 'Laravel 12+', 'Ollama', 'PHPStan Lv 9', 'Local AI', 'Driver Pattern'],
                'repo_url' => 'https://github.com/shamimlaravel/Laravel-Local-LLM-SDK',
                'live_url' => 'https://shamimlaravel.github.io/Laravel-Local-LLM-SDK/',
                'is_featured' => true,
                'sort_order' => 6,
            ],
            [
                'name' => 'AssetShield — Laravel Signed Vite Asset Protection',
                'slug' => 'asset-shield-laravel-vite',
                'role' => 'Author & Security Architect',
                'metric' => '39 Src · 26 Test Suites',
                'scale' => 'shamimstack/asset-shield · Opaque Expiring URLs',
                'summary' => 'Laravel-native asset protection layer for Vite-powered apps that moves compiled frontend bundles outside the public web root and serves them behind opaque, HMAC-signed, expiring URLs.',
                'outcome' => 'Strips production source maps, protects proprietary frontend bundles behind short-lived signed routes, and provides vendor-safe JS obfuscation backed by 26 test suites.',
                'architecture_notes' => 'Custom Vite build pipeline hooks, Laravel signed-route streaming controller with cache-control isolation, manifest remapping, and configurable per-asset TTL policies.',
                'stack' => ['Laravel', 'PHP', 'Vite', 'HMAC Signed URLs', 'Frontend Security', 'PHPUnit'],
                'repo_url' => 'https://github.com/shamimlaravel/AssetShield',
                'live_url' => 'https://shamimlaravel.github.io/AssetShield/',
                'is_featured' => false,
                'sort_order' => 7,
            ],
            [
                'name' => 'WwwPay — All-in-One Multi-Gateway Payment Engine',
                'slug' => 'wwwpay-laravel-payment-engine',
                'role' => 'Creator & Payments Architect',
                'metric' => '33+ Gateways · 89 Tests · 4 CI',
                'scale' => 'shamimstack/wwwpay · Global, Crypto & Regional MFS',
                'summary' => 'Unified Laravel payment gateway package abstracting 33+ international, regional, and crypto payment providers (Stripe, PayPal, bKash, Nagad, SSLCommerz, Binance) behind one fluent contract.',
                'outcome' => 'Verified across 86 source files, 17 test suites (89 passing tests), Dockerized dev environment, Postman collections, and 4 GitHub Actions workflows — complemented by Hadi Payment (139 src files) for 195-country gateway cataloging.',
                'architecture_notes' => 'Unified initialize/process/verify/refund driver architecture, bcmath precision arithmetic, JWT & webhook verification adapters, and clean configuration-driven provider switching.',
                'stack' => ['Laravel', 'PHP', 'Stripe', 'PayPal', 'bKash / Nagad', 'Docker', 'CI/CD'],
                'repo_url' => 'https://github.com/shamimlaravel/wwwpay',
                'live_url' => 'https://shamimlaravel.github.io/wwwpay/',
                'is_featured' => false,
                'sort_order' => 8,
            ],
            [
                'name' => 'TGSDK — Laravel Telegram Hybrid Cloud Storage',
                'slug' => 'tgsdk-telegram-hybrid-storage',
                'role' => 'Creator & Distributed Systems Engineer',
                'metric' => 'Flysystem · Redis · Pyrogram',
                'scale' => 'shamimstack/tgsdk · Chunked Multi-Channel I/O',
                'summary' => 'Custom Laravel Flysystem driver backed by Telegram channels with asynchronous Python (Pyrogram) upload workers over Redis queues, unlimited chunking beyond 2–4 GB limits, and streaming proxy downloads.',
                'outcome' => 'Exposes standard Storage::disk("telegram") operations while supporting round-robin/capacity-aware channel rotation, multi-account session pooling, and optional CDN delivery.',
                'architecture_notes' => 'League Flysystem adapter in PHP paired with an async MTProto Pyrogram worker via Redis queue bridges, ordered multipart chunk reassembly, and CI test suite.',
                'stack' => ['Laravel', 'Flysystem', 'Redis Queue', 'Python', 'Pyrogram MTProto', 'Streaming'],
                'repo_url' => 'https://github.com/shamimlaravel/tgsdk',
                'live_url' => 'https://shamimlaravel.github.io/tgsdk/',
                'is_featured' => false,
                'sort_order' => 9,
            ],
            [
                'name' => 'Zenith Framework v3 — Backend-First PHP 8.5 Framework',
                'slug' => 'zenith-framework-v3-php85',
                'role' => 'Founder & Core Architect',
                'metric' => 'PHP 8.5+ · Native SSE · 15 Tests',
                'scale' => 'zenithframework/framework · Custom Framework Core',
                'summary' => 'Clean, modern, backend-first PHP 8.5+ web framework engineered from first principles with PHP 8.5 attribute routing, native Server-Sent Events (SSE) streaming, dynamic UI rendering, and strict security defaults.',
                'outcome' => 'Demonstrates deep runtime mastery beyond framework consumption: custom HTTP kernel, attribute route compiler, SSE streaming primitives, CLI toolchain, SSR guide, and 15 test suites.',
                'architecture_notes' => 'Zero heavy framework dependencies (ext-pdo, ext-openssl, ext-curl), inline PHP 8.5 attributes, real-time SSE without WebSocket broker overhead, and modular architecture documentation.',
                'stack' => ['PHP 8.5+', 'Custom Framework', 'Native SSE', 'Attributes', 'SSR', 'PDO'],
                'repo_url' => 'https://github.com/zenithframework/zenithframework',
                'live_url' => 'https://zenithframework.com',
                'is_featured' => false,
                'sort_order' => 10,
            ],
            [
                'name' => 'Android PHP SDK — Pure-PHP ADB & Fastboot Protocols',
                'slug' => 'android-php-sdk-adb-fastboot',
                'role' => 'Author & Systems Engineer',
                'metric' => 'v1.0 · 170 Tests · Pure PHP',
                'scale' => 'pkgmcp/android-php-sdk · Zero External Binaries',
                'summary' => 'Complete pure-PHP 8.3+ implementation of Android Debug Bridge (ADB) and Fastboot wire protocols — porting adbkit and fastboot.js into strongly typed PHP packages with 89–95% test coverage.',
                'outcome' => 'Shipped v1.0.0 with 27 test files (170 passing tests), dedicated adb-php and fastboot-php sub-packages, interactive demos, and full GitHub Pages protocol documentation.',
                'architecture_notes' => 'Low-level binary packet framing, RSA device authentication, chunked sparse-image flashing protocol state machines, and pure-PHP stream sockets.',
                'stack' => ['PHP 8.3+', 'ADB Protocol', 'Fastboot', 'Binary Framing', '170 Tests', 'Systems'],
                'repo_url' => 'https://github.com/pkgmcp/android-php-sdk',
                'live_url' => 'https://pkgmcp.github.io/android-php-sdk/',
                'is_featured' => false,
                'sort_order' => 11,
            ],
            [
                'name' => 'StyleX + Livewire Modern Auth Suite',
                'slug' => 'stylex-livewire-modern-auth',
                'role' => 'Creator & Full-Stack Security Engineer',
                'metric' => '84 Src · 32 Test Suites',
                'scale' => 'Laravel 13 · Fortify · WebAuthn · StyleX',
                'summary' => 'Production-grade Laravel 13 authentication showcase pairing Livewire, Laravel Fortify, and Meta StyleX atomic CSS with WebAuthn passkeys, TOTP MFA, OTP/magic links, pwned-password checks, RBAC, and IP whitelisting.',
                'outcome' => 'Verified across 32 automated test suites covering social login (GitHub, Google, Facebook, Apple), per-event authentication audit trails, and role-based admin governance.',
                'architecture_notes' => 'Atomic compile-time StyleX tokens, Fortify security pipeline extensions, WebAuthn ceremony verification, Socialite multi-provider adapters, and structured audit logging.',
                'stack' => ['Laravel 13', 'Livewire', 'Fortify', 'WebAuthn Passkeys', 'StyleX', 'RBAC'],
                'repo_url' => 'https://github.com/shamimwhois/stylexjs-with-livewire-modern-auth',
                'live_url' => null,
                'is_featured' => false,
                'sort_order' => 12,
            ],
        ];

        foreach ($projects as $project) {
            $record = PortfolioProject::query()->firstOrCreate(
                ['slug' => $project['slug']],
                array_merge(['is_published' => true], $project),
            );

            if ($record->slug === 'devfolio-v3-commerce-ai' && $record->live_url === null) {
                $record->forceFill(['live_url' => $project['live_url'], 'sort_order' => 1])->save();
            }
        }
    }

    private function seedCapabilities(): void
    {
        if (PortfolioCapability::query()->exists()) {
            return;
        }

        $capabilities = [
            [
                'title' => 'Laravel 13 & PHP 8.5 Systems Architecture',
                'domain' => 'laravel',
                'description' => 'Versioned JSON REST APIs, Action-driven modular monoliths, strict Eloquent contracts, and clean domain boundaries built to remain fast in year five.',
                'icon' => 'cube-transparent',
                'tags' => ['Laravel 13', 'PHP 8.5', 'Sanctum', 'Modular Monolith', 'REST APIs'],
                'sort_order' => 1,
            ],
            [
                'title' => 'Relational Database Design & SQL Performance',
                'domain' => 'data',
                'description' => 'Normalized schemas, composite & covering indexes, EXPLAIN (ANALYZE, BUFFERS) profiling, reversible zero-downtime migrations, and zero-N+1 enforcement.',
                'icon' => 'circle-stack',
                'tags' => ['PostgreSQL', 'MySQL 8.4', 'Redis', 'EXPLAIN', 'Read Models'],
                'sort_order' => 2,
            ],
            [
                'title' => 'Payments, RBAC & OWASP Security Hardening',
                'domain' => 'security',
                'description' => 'Cryptographically verified webhooks (HMAC-SHA256 & RSA-2048), idempotent ledgers, Argon2id auth, live RBAC permission rules, and immutable audit logs.',
                'icon' => 'shield-check',
                'tags' => ['Stripe', 'SSLCommerz', 'bKash / Nagad', 'Live RBAC', 'OWASP'],
                'sort_order' => 3,
            ],
            [
                'title' => 'AI Agents, MCP Servers & Workflow Automation',
                'domain' => 'ai',
                'description' => 'Production Laravel AI SDK tool-calling agents, JSON-RPC 2.0 MCP servers, privacy-scoped LLM routing, and two-way Telegram human-in-the-loop escalation.',
                'icon' => 'sparkles',
                'tags' => ['Laravel AI SDK', 'MCP', 'Tool Calling', 'Telegram Bot API', 'Ollama'],
                'sort_order' => 4,
            ],
            [
                'title' => 'Queues, Caching & Production Observability',
                'domain' => 'data',
                'description' => 'Laravel Horizon backpressure budgets, Redis Streams, versioned cache invalidation, OpenTelemetry tracing, and multi-window burn-rate SLO alerts.',
                'icon' => 'signal',
                'tags' => ['Laravel Horizon', 'Redis Streams', 'OpenTelemetry', 'Prometheus', 'Sentry'],
                'sort_order' => 5,
            ],
            [
                'title' => 'React 19, TypeScript & CI/CD Leadership',
                'domain' => 'frontend',
                'description' => 'Layered React 19 + strict TypeScript SPAs, Vite 8 splitting, Tailwind CSS v4, WCAG AA accessibility, Pest + PHPStan Lv 7–9 CI, and atomic releases.',
                'icon' => 'bolt',
                'tags' => ['React 19', 'TypeScript', 'Vite 8', 'Pest', 'GitHub Actions'],
                'sort_order' => 6,
            ],
        ];

        foreach ($capabilities as $capability) {
            PortfolioCapability::query()->create(array_merge(['is_published' => true], $capability));
        }
    }

    private function seedSeoPages(): void
    {
        $pages = [
            [
                'route_key' => 'home',
                'title' => 'Shamim Hossain — Principal Laravel Architect & Systems Engineer (15+ Years)',
                'description' => '15+ years architecting high-throughput Laravel 13 & PHP 8.5 platforms, MySQL/PostgreSQL data models, real multi-gateway payments, React/TypeScript interfaces, and AI automation.',
                'keywords' => 'Principal Laravel Architect, Senior Laravel Developer, PHP 8.5, Laravel 13, Systems Architecture, Payment Gateways, MySQL Performance, AI Automation',
                'og_type' => 'website',
            ],
            [
                'route_key' => 'about',
                'title' => 'About & 15+ Year Engineering Career — Shamim Hossain',
                'description' => '15+ years of backend systems architecture, engineering principles, technical leadership, and measurable production outcomes across fintech, SaaS, and digital commerce.',
                'keywords' => 'Senior Laravel Engineer Career, Staff Backend Engineer, Laravel Architecture Principles, Engineering Leadership',
                'og_type' => 'profile',
            ],
            [
                'route_key' => 'resume',
                'title' => 'ATS Resume & Downloadable CV — Shamim Hossain',
                'description' => 'ATS-optimized Principal Laravel Architect resume covering 15+ years of PHP 8.5, Laravel 13, PostgreSQL, MySQL, Redis, Payments, Security, and React/TypeScript leadership.',
                'keywords' => 'Senior Laravel Engineer Resume, Principal PHP Architect CV, ATS Resume Laravel',
                'og_type' => 'profile',
            ],
            [
                'route_key' => 'blog',
                'title' => 'Engineering Writing & Architecture Notes — Shamim Hossain',
                'description' => 'Deep technical articles on Laravel 13 internals, PHP 8.5, MySQL/PostgreSQL indexing and EXPLAIN plans, queue reliability, security hardening, and TypeScript systems.',
                'keywords' => 'Laravel Architecture Blog, PHP 8.5 Articles, MySQL Indexing, Queue Design, Security Engineering',
                'og_type' => 'website',
            ],
            [
                'route_key' => 'marketplace',
                'title' => 'Production Laravel Packages & Architecture Kits — Marketplace',
                'description' => 'Battle-tested Laravel 13 packages, architecture blueprints, and security kits backed by zero-simulation real payment gateways and automatic license delivery.',
                'keywords' => 'Laravel Packages, PHP 8.5 Libraries, Laravel Commerce, Engineering Kits',
                'og_type' => 'website',
            ],
            [
                'route_key' => 'social',
                'title' => 'Social Hub, Releases & Developer Channels — Shamim Hossain',
                'description' => 'Verified GitHub, LinkedIn, X, RSS syndication feed, recent engineering dispatches, and open-source/marketplace releases in one unified hub.',
                'keywords' => 'Shamim Hossain GitHub, Laravel Developer Channels, Engineering RSS Feed',
                'og_type' => 'website',
            ],
            [
                'route_key' => 'reviews',
                'title' => 'Verified Client Reviews & Satisfaction Score — Shamim Hossain',
                'description' => 'Read verified client satisfaction ratings, engineering project outcomes, marketplace package reviews, and submit feedback directly.',
                'keywords' => 'Shamim Hossain Reviews, Laravel Architect Testimonials, Client Satisfaction, Verified Reviews',
                'og_type' => 'website',
            ],
        ];

        foreach ($pages as $page) {
            SeoPage::query()->firstOrCreate(
                ['route_key' => $page['route_key']],
                $page,
            );
        }
    }
}
