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
        $this->seedExperiences();
        $this->seedProjects();
        $this->seedCapabilities();
        $this->seedSeoPages();
    }

    private function seedProfile(): void
    {
        if (PortfolioProfile::query()->exists()) {
            return;
        }

        PortfolioProfile::query()->create([
            'name' => (string) config('portfolio.author.name', 'Shamim Hossain'),
            'short_name' => (string) config('portfolio.author.short_name', 'shamim'),
            'role' => 'Principal Laravel Architect & Systems Engineer',
            'tagline' => '15+ years architecting high-throughput Laravel platforms, resilient relational data models, and bank-grade payment & queue pipelines — building production systems engineering teams trust in year five.',
            'location' => (string) config('portfolio.author.location', 'Dhaka, Bangladesh'),
            'years_of_experience' => 15,
            'bio' => 'Principal-level Laravel & PHP 8.5 systems architect with 15+ years of production engineering across distributed REST APIs, double-entry payment ledgers, PostgreSQL/MySQL query performance, and React/TypeScript interfaces. I specialize in the architectural backbone that keeps businesses fast and calm under load: explicit domain boundaries, reversible migrations, bounded queries, idempotent queues, and live RBAC security.',
            'long_bio' => "Over the past 15+ years, I have architected, scaled, and rescued mission-critical web platforms across fintech ledgers, multi-tenant SaaS, digital marketplaces, and developer tooling — primarily across Laravel, PHP 8.5, PostgreSQL, MySQL, Redis, React, TypeScript, and containerized cloud infrastructure.\n\nMost of my leverage lives in the high-stakes layer between business velocity and system reliability: designing schemas that survive five years of product evolution, turning multi-hour batch jobs into sub-minute event-driven projections, eliminating recurring N+1 and queue-stall incidents before merge, and empowering teams with clear ADRs, PHPStan Level 7–9 pipelines, and zero-downtime deployments.\n\nI write technical architecture notes and build open-source packages because shipping real, verifiable engineering artifacts is the clearest proof of craft.",
            'work_preference' => 'Remote Worldwide / Advisory',
            'timezone' => 'UTC+6 (EU/UK & US East Overlap)',
            'response_sla' => 'Within 1 business day',
            'availability_status' => 'open',
            'availability_text' => 'Open to Principal / Staff Laravel Roles & Architecture Consulting',
            'email' => str_replace('mailto:', '', (string) config('portfolio.author.links.email.url', 'hello@shamimwhois.dev')),
            'github_url' => (string) config('portfolio.author.links.github.url', 'https://github.com/shamimwhois'),
            'github_handle' => (string) config('portfolio.author.links.github.handle', 'shamimwhois'),
            'linkedin_url' => (string) config('portfolio.author.links.linkedin.url', 'https://linkedin.com/in/shamimwhois'),
            'x_url' => (string) config('portfolio.author.links.x.url', 'https://x.com/shamimwhois'),
            'x_handle' => (string) config('portfolio.author.links.x.handle', '@shamimwhois'),
            'default_seo_title' => 'Shamim Hossain — Principal Laravel Architect & Systems Engineer (15+ Years)',
            'default_seo_description' => 'Principal Laravel & PHP 8.5 systems architect with 15+ years designing high-throughput APIs, MySQL/PostgreSQL data models, real multi-gateway payment engines, and React/TypeScript platforms.',
            'default_seo_keywords' => 'Principal Laravel Architect, Senior Laravel Developer, PHP 8.5, Laravel 13, Systems Architecture, Payment Gateway Engineering, PostgreSQL Performance, MySQL Optimization, React TypeScript, Staff Backend Engineer',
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
        if (PortfolioProject::query()->exists()) {
            return;
        }

        $projects = [
            [
                'name' => 'Atlas Ledger',
                'slug' => 'atlas-ledger',
                'role' => 'Principal Laravel Architect',
                'metric' => '6h → 11m recon',
                'scale' => 'Multi-currency settlement core',
                'summary' => 'Double-entry accounting and multi-currency settlement engine powering high-volume marketplace payouts.',
                'outcome' => 'Cut month-end financial reconciliation from 6 hours to 11 minutes by replacing fragile cron batches with an event-sourced, row-locked projection pipeline.',
                'architecture_notes' => 'Append-only balanced journal tables in PostgreSQL, integer minor-unit arithmetic, serializable row-level locking via lockForUpdate(), cryptographic webhook idempotency keys, and deterministic projection replay commands.',
                'stack' => ['Laravel 13', 'PHP 8.5', 'PostgreSQL', 'Redis', 'Horizon'],
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Meridian API Platform',
                'slug' => 'meridian-api-platform',
                'role' => 'Backend Systems Architect',
                'metric' => '840ms → 190ms p95',
                'scale' => '60M+ requests / month',
                'summary' => 'Versioned JSON REST API platform serving web, mobile, and partner integrations across three product teams.',
                'outcome' => 'Slashed p95 latency by 77% and permanently eliminated timeout cascades by introducing CI query-budget enforcement and covering composite indexes.',
                'architecture_notes' => 'Strict Eloquent eager-loading assertions in CI, composite covering indexes verified via EXPLAIN ANALYZE, OpenTelemetry distributed trace correlation, and dedicated webhook fan-out queues.',
                'stack' => ['Laravel', 'MySQL 8', 'Sanctum', 'OpenTelemetry', 'Kubernetes'],
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'DevFolio v3 Commerce & AI Core',
                'slug' => 'devfolio-v3-commerce-ai',
                'role' => 'Creator & Lead Architect',
                'metric' => '0 Sim · 5 Real Gateways',
                'scale' => 'Decoupled PHP 8.5 + React 19 + MCP',
                'summary' => 'Production-grade decoupled Laravel 13 API, live DB-backed RBAC rules engine, zero-simulation real payment platform, and tool-calling Laravel AI SDK + Telegram concierge.',
                'outcome' => 'Demonstrates live verifiable engineering craft: Larastan Level 7 (0 errors), strict TypeScript, AES-256 secret vaults, MCP JSON-RPC server, and atomic zero-downtime CI/CD.',
                'architecture_notes' => '100% database-driven content models, Sanctum SPA + PAT auth, HMAC/RSA-2048 payment verification, Laravel AI SDK tool-calling agent with explicit Telegram handoff webhooks, and immutable governance audit logging.',
                'stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'Laravel AI SDK', 'MCP'],
                'repo_url' => 'https://github.com/shamimwhois/shamim',
                'is_featured' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'QueueLens & Forge CLI',
                'slug' => 'queuelens-forge-cli',
                'role' => 'Author & Maintainer',
                'metric' => '2 wks → <1 hr setup',
                'scale' => 'Adopted across 12+ internal services',
                'summary' => 'Developer platform CLI and Horizon queue observability exporter turning queue wait-time telemetry into Prometheus burn-rate SLO alerts.',
                'outcome' => 'Compressed new-service scaffolding from two weeks of manual copy-paste to under an hour while achieving zero silent queue stalls across four product teams.',
                'architecture_notes' => 'Symfony Console service generator shipping pre-wired PHPStan, Pint, Pest, Docker multi-stage builds, health checks, and bounded-cardinality Prometheus queue metrics.',
                'stack' => ['PHP 8.5', 'Symfony Console', 'Prometheus', 'Redis Streams', 'GitHub Actions'],
                'is_featured' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($projects as $project) {
            PortfolioProject::query()->create(array_merge(['is_published' => true], $project));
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
        ];

        foreach ($pages as $page) {
            SeoPage::query()->firstOrCreate(
                ['route_key' => $page['route_key']],
                $page,
            );
        }
    }
}
