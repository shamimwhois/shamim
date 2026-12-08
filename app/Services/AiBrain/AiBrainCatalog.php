<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;

/**
 * Structured catalog of production project blueprints, recommended stacks,
 * phased delivery templates, indicative ranges, and bilingual quick options.
 */
final readonly class AiBrainCatalog
{
    /**
     * @return array<string, array{
     *     key: string,
     *     title_en: string,
     *     title_bn: string,
     *     ideal_for_en: string,
     *     ideal_for_bn: string,
     *     default_platform: string,
     *     default_stack: list<string>,
     *     core_modules: list<string>,
     *     typical_timeline: string,
     *     indicative_budget: string,
     *     phases: list<array{phase: string, duration: string, deliverable: string}>
     * }>
     */
    public function blueprints(): array
    {
        return [
            'ecommerce' => [
                'key' => 'ecommerce',
                'title_en' => 'E-Commerce & Multi-Gateway Storefront',
                'title_bn' => 'ই-কমার্স ও পেমেন্ট গেটওয়ে প্ল্যাটফর্ম',
                'ideal_for_en' => 'Online stores, multi-vendor marketplaces, digital storefronts, and automated billing with bKash, Nagad, SSLCommerz, or Stripe.',
                'ideal_for_bn' => 'অনলাইন শপ, মাল্টি-ভেন্ডর মার্কেটপ্লেস এবং bKash, Nagad, SSLCommerz বা Stripe পেমেন্টসহ সম্পূর্ণ অটোমেটেড সেলস সিস্টেম।',
                'default_platform' => 'Laravel 13 API + React 19 TypeScript Storefront & Admin',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'MySQL 8.4', 'Redis', 'Stripe / SSLCommerz / bKash'],
                'core_modules' => [
                    'Product Catalog, Variants & Inventory',
                    'Cart, Coupons & Idempotent Checkout',
                    'Multi-Gateway Payments (Stripe, SSLCommerz, bKash, Nagad)',
                    'Automated PDF Invoices & Order Tracking',
                    'Role-Based Admin Dashboard & Analytics',
                ],
                'typical_timeline' => '4–8 weeks',
                'indicative_budget' => '$2,500 – $7,500 (approx. ৳2.5L – ৳8L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Architecture & Catalog Schema', 'duration' => 'Weeks 1–2', 'deliverable' => 'Relational schema, auth/RBAC, catalog & admin CRUD'],
                    ['phase' => 'Phase 2 · Checkout & Real Payment Gateways', 'duration' => 'Weeks 3–5', 'deliverable' => 'Cart, idempotent checkout, signed webhooks, invoices'],
                    ['phase' => 'Phase 3 · Performance, Security & Launch', 'duration' => 'Weeks 6–8', 'deliverable' => 'Load & security audit, SEO, atomic CI/CD deployment'],
                ],
            ],
            'saas' => [
                'key' => 'saas',
                'title_en' => 'Multi-Tenant SaaS Web Application',
                'title_bn' => 'মাল্টি-টেন্যান্ট SaaS ওয়েব অ্যাপ্লিকেশন',
                'ideal_for_en' => 'Subscription software, B2B workspaces, team portals, usage-based billing, and tenant-isolated dashboards.',
                'ideal_for_bn' => 'সাবস্ক্রিপশন-ভিত্তিক সফটওয়্যার, B2B টিম ড্যাশবোর্ড, এবং নিরাপদ মাল্টি-টেন্যান্ট ক্লাউড অ্যাপ্লিকেশন।',
                'default_platform' => 'Multi-Tenant Laravel 13 + React 19 SaaS Platform',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'PostgreSQL / MySQL 8.4', 'Redis Horizon', 'Sanctum'],
                'core_modules' => [
                    'Workspace / Tenant Isolation & Live RBAC',
                    'Subscription Plans, Metering & Invoicing',
                    'Audit Logs, API Keys & Webhook Events',
                    'Real-Time Analytics & Admin Governance',
                    'Automated Email / Notification Pipelines',
                ],
                'typical_timeline' => '6–10 weeks',
                'indicative_budget' => '$4,000 – $12,000 (approx. ৳4L – ৳12L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Tenant Core, Auth & RBAC', 'duration' => 'Weeks 1–2', 'deliverable' => 'Multi-tenant schema, role policies, onboarding flows'],
                    ['phase' => 'Phase 2 · Core Product Workflows & Billing', 'duration' => 'Weeks 3–7', 'deliverable' => 'Primary SaaS modules, Stripe/local subscriptions, queues'],
                    ['phase' => 'Phase 3 · Hardening, Testing & Rollout', 'duration' => 'Weeks 8–10', 'deliverable' => 'Pest/PHPStan CI gates, observability, production launch'],
                ],
            ],
            'erp_portal' => [
                'key' => 'erp_portal',
                'title_en' => 'Custom Business ERP, CRM or Operations Portal',
                'title_bn' => 'কাস্টম বিজনেস ERP, CRM বা ম্যানেজমেন্ট পোর্টাল',
                'ideal_for_en' => 'Inventory, POS, HRM, school/clinic/agency management, double-entry accounting, and internal ops dashboards.',
                'ideal_for_bn' => 'ইনভেন্টরি, POS, HRM, স্কুল/হাসপাতাল/এজেন্সি ম্যানেজমেন্ট, অ্যাকাউন্টিং এবং রোল-ভিত্তিক অফিস পোর্টাল।',
                'default_platform' => 'Laravel 13 + React 19 Operational Workspace',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'MySQL 8.4 / PostgreSQL', 'Redis', 'PDF/Excel Exports'],
                'core_modules' => [
                    'Role-Based Permissions & Staff Audit Trail',
                    'Operations / Inventory / Client CRM Workflows',
                    'Automated Billing, Ledger & Financial Reports',
                    'CSV / PDF Export & Scheduled Digests',
                    'Multi-Branch / Department Scoping',
                ],
                'typical_timeline' => '5–10 weeks',
                'indicative_budget' => '$3,000 – $9,500 (approx. ৳3L – ৳10L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Domain & Data Modeling', 'duration' => 'Weeks 1–2', 'deliverable' => 'Normalized ERD, RBAC matrix, core master records'],
                    ['phase' => 'Phase 2 · Operational Modules & Reporting', 'duration' => 'Weeks 3–7', 'deliverable' => 'Daily workflows, approvals, ledgers, exports'],
                    ['phase' => 'Phase 3 · UAT, Data Migration & Handover', 'duration' => 'Weeks 8–10', 'deliverable' => 'Legacy import, staff onboarding docs, live launch'],
                ],
            ],
            'api_backend' => [
                'key' => 'api_backend',
                'title_en' => 'High-Throughput REST API & Mobile Backend',
                'title_bn' => 'হাই-পারফরম্যান্স REST API এবং মোবাইল অ্যাপ ব্যাকএন্ড',
                'ideal_for_en' => 'Flutter / React Native / iOS / Android backends, partner APIs, fintech ledgers, and third-party integrations.',
                'ideal_for_bn' => 'Flutter, React Native বা মোবাইল অ্যাপের জন্য ফাস্ট ও সিকিউর API ব্যাকএন্ড এবং থার্ড-পার্টি ইন্টিগ্রেশন।',
                'default_platform' => 'Versioned Laravel 13 JSON REST API + OpenAPI 3.1',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'Sanctum Token Auth', 'PostgreSQL / MySQL 8.4', 'Redis Queues', 'OpenAPI 3.1'],
                'core_modules' => [
                    'Versioned `/api/v1/*` Endpoints & OpenAPI Spec',
                    'Sanctum Auth, Token Scopes & Rate Limiting',
                    'Idempotent Webhooks & Async Queue Workers',
                    'Composite Indexing & Sub-200ms Query Budgets',
                    'Admin Operations & Telemetry Console',
                ],
                'typical_timeline' => '3–6 weeks',
                'indicative_budget' => '$2,000 – $6,500 (approx. ৳2L – ৳6.5L)',
                'phases' => [
                    ['phase' => 'Phase 1 · API Contract & Auth Core', 'duration' => 'Weeks 1–2', 'deliverable' => 'OpenAPI schema, Sanctum auth, rate-limit policies'],
                    ['phase' => 'Phase 2 · Domain Endpoints & Queues', 'duration' => 'Weeks 3–4', 'deliverable' => 'Core business APIs, webhooks, background workers'],
                    ['phase' => 'Phase 3 · Benchmarking & Deployment', 'duration' => 'Weeks 5–6', 'deliverable' => 'EXPLAIN tuning, Pest API suite, staging/prod release'],
                ],
            ],
            'ai_automation' => [
                'key' => 'ai_automation',
                'title_en' => 'AI Agent, Chatbot & Workflow Automation',
                'title_bn' => 'AI এজেন্ট, অটোমেটেড চ্যাটবট এবং ওয়ার্কফ্লো অটোমেশন',
                'ideal_for_en' => 'Automated customer support agents, lead qualification bots, RAG knowledge assistants, MCP servers, and Telegram/WhatsApp workflows.',
                'ideal_for_bn' => '২৪/৭ অটোমেটেড কাস্টমার সাপোর্ট, ক্লায়েন্ট রিকোয়ারমেন্ট ইনটেক, RAG নলেজ বট এবং টেলিগ্রাম/হোয়াটসঅ্যাপ অটোমেশন।',
                'default_platform' => 'Laravel 13 AI SDK + Multi-LLM + Telegram / Web Widget',
                'default_stack' => ['Laravel 13', 'Laravel AI SDK', 'Gemini / OpenAI / Ollama', 'MCP JSON-RPC', 'Telegram Bot API', 'React 19'],
                'core_modules' => [
                    'Multi-LLM Routing (Gemini, OpenAI, Claude, Local Ollama)',
                    'Structured Tool Calling & Live DB Grounding',
                    'Automated Client Intake & CRM Ticket Sync',
                    'Human-in-the-Loop Telegram / Admin Inbox Handoff',
                    'Prompt-Injection Guardrails & Audit Telemetry',
                ],
                'typical_timeline' => '2–5 weeks',
                'indicative_budget' => '$1,800 – $5,500 (approx. ৳1.8L – ৳5.5L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Agent Design & Knowledge Tools', 'duration' => 'Week 1', 'deliverable' => 'Tool contracts, DB grounding, safety guardrails'],
                    ['phase' => 'Phase 2 · Autonomous Workflows & Channels', 'duration' => 'Weeks 2–3', 'deliverable' => 'Web widget, CRM sync, Telegram/WhatsApp bridge'],
                    ['phase' => 'Phase 3 · Evaluation, Tuning & Launch', 'duration' => 'Weeks 4–5', 'deliverable' => 'Automated eval tests, latency/cost tuning, rollout'],
                ],
            ],
            'rescue_audit' => [
                'key' => 'rescue_audit',
                'title_en' => 'Legacy Laravel Rescue, Speed & Security Audit',
                'title_bn' => 'পুরোনো প্রজেক্ট আপগ্রেড, স্পিড অপটিমাইজেশন ও সিকিউরিটি অডিট',
                'ideal_for_en' => 'Slow Laravel/MySQL apps, Laravel version upgrades, payment bug fixes, OWASP security audits, and zero-downtime refactors.',
                'ideal_for_bn' => 'স্লো লারাভেল সাইট ফাস্ট করা, নতুন ভার্সনে আপগ্রেড, বাগ ফিক্স, পেমেন্ট বা সিকিউরিটি সমস্যার সমাধান।',
                'default_platform' => 'Existing Laravel / PHP Production Codebase',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'EXPLAIN Profiling', 'PHPStan Lv 7–9', 'Pest Security Suite', 'Redis'],
                'core_modules' => [
                    'Full OWASP & Access-Control Security Audit',
                    'SQL EXPLAIN Profiling & Composite Indexing',
                    'N+1 Elimination & Queue/Cache Stabilization',
                    'Incremental Upgrade to Modern Laravel & PHP',
                    'Automated Pest & Static Analysis Safety Net',
                ],
                'typical_timeline' => '1–4 weeks',
                'indicative_budget' => '$1,200 – $4,500 (approx. ৳1.2L – ৳4.5L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Diagnostics & Risk Brief', 'duration' => 'Days 1–5', 'deliverable' => 'EXPLAIN audit, security report, prioritized fix plan'],
                    ['phase' => 'Phase 2 · Core Fixes & Optimization', 'duration' => 'Weeks 2–3', 'deliverable' => 'Indexed queries, security patches, refactor commits'],
                    ['phase' => 'Phase 3 · Verification & Handover', 'duration' => 'Week 4', 'deliverable' => 'CI regression suite, benchmarks, engineering runbook'],
                ],
            ],
            'portfolio_cms' => [
                'key' => 'portfolio_cms',
                'title_en' => 'Company Website, Editorial CMS & Lead Platform',
                'title_bn' => 'কোম্পানি ওয়েবসাইট, ডাইনামিক CMS এবং লিড প্ল্যাটফর্ম',
                'ideal_for_en' => 'High-converting agency/corporate websites, SEO-optimized editorial blogs, booking portals, and admin-managed CMS sites.',
                'ideal_for_bn' => 'এজেন্সি বা কোম্পানি ওয়েবসাইট, SEO-ফ্রেন্ডলি ব্লগ, ডাইনামিক অ্যাডমিন CMS এবং অটোমেটেড লিড ক্যাপচার সিস্টেম।',
                'default_platform' => 'Laravel 13 CMS API + React 19 Fast SEO Frontend',
                'default_stack' => ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'Tailwind CSS v4', 'Dynamic SEO + RSS'],
                'core_modules' => [
                    '100% Admin-Managed CMS & Route SEO Controls',
                    'Editorial Blog, Categories & Media Workflow',
                    'AI Lead Capture & Instant Notification Pipelines',
                    'Dark/Light Theme & Mobile-First Accessibility',
                    'Automated Sitemap, OG Images & Caching',
                ],
                'typical_timeline' => '2–4 weeks',
                'indicative_budget' => '$1,200 – $3,500 (approx. ৳1.2L – ৳3.5L)',
                'phases' => [
                    ['phase' => 'Phase 1 · Brand UI & CMS Schema', 'duration' => 'Week 1', 'deliverable' => 'Design tokens, dynamic CMS tables, admin panel'],
                    ['phase' => 'Phase 2 · Public Pages, SEO & Lead Flows', 'duration' => 'Weeks 2–3', 'deliverable' => 'Responsive pages, forms, AI concierge integration'],
                    ['phase' => 'Phase 3 · QA & Production Deploy', 'duration' => 'Week 4', 'deliverable' => 'Core Web Vitals pass, SSL/headers, live launch'],
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     key: string,
     *     title_en: string,
     *     title_bn: string,
     *     ideal_for_en: string,
     *     ideal_for_bn: string,
     *     default_platform: string,
     *     default_stack: list<string>,
     *     core_modules: list<string>,
     *     typical_timeline: string,
     *     indicative_budget: string,
     *     phases: list<array{phase: string, duration: string, deliverable: string}>
     * }
     */
    public function blueprint(string $category): array
    {
        $all = $this->blueprints();

        return $all[$category] ?? $all['saas'];
    }

    /**
     * @return list<string>
     */
    public function discoveryQuickActions(string $locale): array
    {
        if ($locale === AiConversation::LOCALE_BN) {
            return [
                'আমার ই-কমার্স ও পেমেন্ট ওয়েবসাইট লাগবে',
                'আমি মাল্টি-টেন্যান্ট SaaS অ্যাপ বানাতে চাই',
                'আমার বিজনেস ERP / ম্যানেজমেন্ট পোর্টাল লাগবে',
                'আমি AI চ্যাটবট ও অটোমেশন করতে চাই',
            ];
        }

        if ($locale === AiConversation::LOCALE_BANGLISH) {
            return [
                'Amar ekta E-Commerce + bKash/SSLCommerz site lagbe',
                'Ami ekta SaaS Web Application banate chai',
                'Amar Business ERP / CRM Portal dorkar',
                'Ami AI Chatbot & Automation korte chai',
            ];
        }

        return [
            'I need an E-Commerce store with payments',
            'I want to build a Multi-Tenant SaaS App',
            'I need a Business ERP / CRM Portal',
            'I want an AI Agent & Workflow Automation',
        ];
    }

    /**
     * @return list<string>
     */
    public function featureQuickActions(string $category, string $locale): array
    {
        $isBn = $locale === AiConversation::LOCALE_BN;

        return match ($category) {
            'ecommerce' => $isBn
                ? [
                    'আমার bKash/Nagad + SSLCommerz + অ্যাডমিন প্যানেল লাগবে',
                    'আমি মাল্টি-ভেন্ডর মার্কেটপ্লেস + অটো ইনভয়েস চাই',
                    'আমার Stripe + ডিজিটাল প্রোডাক্ট ডাউনলোড লাগবে',
                ]
                : [
                    'I need bKash, Nagad, SSLCommerz + Admin Dashboard',
                    'I want Multi-vendor + Inventory + PDF Invoices',
                    'I need Stripe Checkout + Digital License Delivery',
                ],
            'saas' => $isBn
                ? [
                    'আমার সাবস্ক্রিপশন বিলিং + রোল পারমিশন (RBAC) লাগবে',
                    'আমি মাল্টি-টেন্যান্ট ওয়ার্কস্পেস + API চাই',
                    'আমার অ্যানালিটিক্স ড্যাশবোর্ড + টিম ইনভাইট লাগবে',
                ]
                : [
                    'I need Subscriptions + Role Permissions (RBAC)',
                    'I want Multi-tenant Workspaces + REST API',
                    'I need an Analytics Dashboard + Team Invites',
                ],
            'ai_automation' => $isBn
                ? [
                    'আমি ২৪/৭ অটো কাস্টমার সাপোর্ট + ক্লায়েন্ট ইনটেক চাই',
                    'আমার টেলিগ্রাম বট + CRM লিড অটোমেশন লাগবে',
                    'আমি নিজস্ব ডাটাবেস/ডকুমেন্ট RAG অ্যাসিস্ট্যান্ট চাই',
                ]
                : [
                    'I want 24/7 Customer Support + Auto Project Intake',
                    'I need Telegram / WhatsApp Handoff + CRM Sync',
                    'I want a Custom Knowledge Base / RAG Assistant',
                ],
            'rescue_audit' => $isBn
                ? [
                    'আমার স্লো সাইট ও ডাটাবেস স্পিড অপটিমাইজেশন দরকার',
                    'আমার সিকিউরিটি অডিট ও পেমেন্ট বাগ ফিক্স লাগবে',
                    'আমি পুরোনো লারাভেল থেকে Laravel 13 আপগ্রেড করতে চাই',
                ]
                : [
                    'I need Slow Database / API Speed Optimization',
                    'I need a Security Audit & Payment Bug Fixes',
                    'I want to upgrade my Legacy App to Laravel 13',
                ],
            default => $isBn
                ? [
                    'আমার ইউজার অথ + অ্যাডমিন ড্যাশবোর্ড + রিপোর্ট লাগবে',
                    'আমার পেমেন্ট গেটওয়ে + ইনভয়েস + নোটিফিকেশন লাগবে',
                    'আমার রেস্ট API + মোবাইল অ্যাপ ইন্টিগ্রেশন লাগবে',
                ]
                : [
                    'I need User Auth, RBAC Admin Dashboard & Reports',
                    'I need Payment Gateways + Automated Invoicing',
                    'I need a REST API + Mobile App Integration',
                ],
        };
    }

    /**
     * @return list<string>
     */
    public function platformQuickActions(string $locale): array
    {
        if ($locale === AiConversation::LOCALE_BN) {
            return [
                'আমার ওয়েব অ্যাপ (Laravel + React) লাগবে',
                'আমার ওয়েব + মোবাইল অ্যাপ API দুটোই লাগবে',
                'আমার শুধু ব্যাকএন্ড API ও অ্যাডমিন প্যানেল লাগবে',
            ];
        }

        return [
            'I need a Full-Stack Web App (Laravel + React)',
            'I want both Web App + Mobile REST API',
            'I only need a Backend API & Admin Panel',
        ];
    }

    /**
     * @return list<string>
     */
    public function timelineBudgetQuickActions(string $locale): array
    {
        if ($locale === AiConversation::LOCALE_BN) {
            return [
                'আমার ১ মাসের মধ্যে দরকার · বাজেট নিয়ে কথা বলতে চাই',
                'আমার ৪–৮ সপ্তাহ সময় আছে · মিড-রেঞ্জ বাজেট ($2k–$5k)',
                'আমার ২–৩ সপ্তাহে জরুরি লঞ্চ দরকার · একটু গাইড করুন',
            ];
        }

        return [
            'I have 4–6 weeks · $2,500–$5,000 budget',
            'I have 6–10 weeks · $5,000–$10,000 budget',
            'My timeline is flexible · please suggest a lean MVP budget',
        ];
    }
}
