<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Enums\LicenseType;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Support\MarkdownRenderer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class CommerceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PaymentGatewaySeeder::class);

        if (! app()->isProduction()) {
            $this->seedCategoriesAndProducts();
        }
    }

    private function seedCategoriesAndProducts(): void
    {
        $categories = [
            ['name' => 'Laravel Packages', 'slug' => 'laravel-packages', 'description' => 'Drop-in Composer packages built for modern Laravel 12 & 13 applications.', 'sort_order' => 1],
            ['name' => 'SaaS Starter Kits', 'slug' => 'saas-starter-kits', 'description' => 'Production-hardened full-stack architectures with billing, RBAC, and CI.', 'sort_order' => 2],
            ['name' => 'Observability & Queues', 'slug' => 'observability-queues', 'description' => 'Telemetry exporters, queue-depth monitors, and database query guards.', 'sort_order' => 3],
            ['name' => 'Developer Tooling', 'slug' => 'developer-tooling', 'description' => 'CLI generators, migration checkers, and engineering playbooks.', 'sort_order' => 4],
        ];

        $categoryMap = [];

        foreach ($categories as $cat) {
            $model = ProductCategory::query()->updateOrCreate(
                ['slug' => $cat['slug']],
                [...$cat, 'is_active' => true],
            );
            $categoryMap[$cat['slug']] = $model->id;
        }

        $admin = User::query()->where('role', AccountRole::Admin->value)->first()
            ?? User::query()->first()
            ?? User::factory()->admin()->create();
        $seller = User::query()->where('role', AccountRole::Seller->value)->first() ?? $admin;

        $renderer = app(MarkdownRenderer::class);

        $products = [
            [
                'seller' => $admin,
                'category' => 'observability-queues',
                'name' => 'QueueLens Pro — Horizon Telemetry & SLO Pack',
                'slug' => 'queuelens-pro-horizon-slo',
                'tagline' => 'Turn Laravel Horizon queue metrics into Prometheus alerts, Grafana SLO dashboards, and backpressure runbooks.',
                'pricing_model' => PricingModel::OneTime,
                'price_cents' => 4900,
                'currency' => 'USD',
                'license_type' => LicenseType::Commercial,
                'version' => '2.4.0',
                'composer_package' => 'shamimwhois/queuelens-pro',
                'demo_url' => null,
                'docs_url' => 'https://github.com/shamimwhois',
                'repo_url' => null,
                'is_featured' => true,
                'requirements' => ['PHP 8.4+', 'Laravel 12 or 13', 'Redis & Horizon', 'Prometheus / Grafana'],
                'features' => [
                    'Drop-in Prometheus exporter for Horizon wait time, failed jobs, and worker saturation',
                    'Pre-built Grafana JSON dashboards with burn-rate SLO alerting rules',
                    'Per-queue backpressure middleware with automatic graceful shedding',
                    'Full Pest test suite & production incident runbook included',
                ],
                'description' => <<<'MD'
## Why QueueLens Pro exists

Most teams find out a queue backed up when a customer opens a support ticket twenty minutes later. QueueLens Pro instruments your Laravel Horizon workers with bounded-cardinality Prometheus metrics and ships ready-to-import Grafana SLO panels.

### What is inside the release archive

- `src/` — Composer-installable Laravel package with zero runtime overhead
- `dashboards/horizon-slo.json` — Production Grafana dashboard covering wait p95, throughput, and retry storms
- `alerts/prometheus-rules.yml` — Multi-window burn-rate alerts tuned to eliminate false pages
- `docs/RUNBOOK.md` — Step-by-step recovery guide for stalled workers and poison pills
MD,
                'changelog' => "v2.4.0 — Added Laravel 13 support, Redis Streams depth probes, and multi-window burn-rate alert rules.\nv2.3.0 — Reduced metric scrape latency under 50+ queues.",
                'artifact_file' => "QueueLens Pro v2.4.0 — Release Package\n======================================\nLicense: Commercial License\nInstall: Extract into packages/queuelens-pro and register path repository in composer.json.\nIncludes Grafana dashboards, Prometheus SLO rules, and Horizon telemetry probes.\n",
            ],
            [
                'seller' => $admin,
                'category' => 'saas-starter-kits',
                'name' => 'Atlas Ledger Blueprint — Double-Entry Accounting Core',
                'slug' => 'atlas-ledger-blueprint',
                'tagline' => 'Immutable double-entry ledger migrations, idempotent posting engine, and reconciliation test harness for Laravel & PostgreSQL.',
                'pricing_model' => PricingModel::OneTime,
                'price_cents' => 12900,
                'currency' => 'USD',
                'license_type' => LicenseType::Extended,
                'version' => '1.8.0',
                'composer_package' => null,
                'demo_url' => null,
                'docs_url' => null,
                'repo_url' => null,
                'is_featured' => true,
                'requirements' => ['PHP 8.4+', 'Laravel 12 or 13', 'PostgreSQL 15+ or MySQL 8.4'],
                'features' => [
                    'Strict balanced journal posting enforced inside serializable DB transactions',
                    'Integer minor-unit accounting with multi-currency FX snapshot tables',
                    'Idempotency key middleware preventing duplicate debit/credit writes',
                    'Reconciliation command and concurrency stress test suite',
                ],
                'description' => <<<'MD'
## Built for money that has to balance to the cent

Floating-point balances and ad-hoc `UPDATE balances SET amount = amount - ?` queries eventually drift under concurrent retries. Atlas Ledger Blueprint gives your engineering team a clean, battle-tested double-entry core in pure Laravel and SQL.

### Architecture highlights

1. **Append-only journal entries** — balances are projected deterministically and auditable to every transaction.
2. **Row-level locking & idempotency** — safe under webhook retries and concurrent checkout bursts.
3. **Zero opaque magic** — plain Eloquent models, Actions, migrations, and Pest tests you own completely.
MD,
                'changelog' => "v1.8.0 — Added multi-currency settlement projection and PostgreSQL advisory lock helper.\nv1.7.0 — Added nightly balance invariant checker command.",
                'artifact_file' => "Atlas Ledger Blueprint v1.8.0\n=============================\nLicense: Extended Team License\nContains database migrations, PostingEngine action, idempotency guard, and Pest concurrency suite.\n",
            ],
            [
                'seller' => $seller,
                'category' => 'developer-tooling',
                'name' => 'QueryBudget — CI Query Regression Guard for Laravel',
                'slug' => 'querybudget-ci-guard',
                'tagline' => 'Fail pull requests when an endpoint introduces N+1 queries or crosses its SQL latency budget — before it hits production.',
                'pricing_model' => PricingModel::OneTime,
                'price_cents' => 2900,
                'currency' => 'USD',
                'license_type' => LicenseType::Commercial,
                'version' => '1.3.2',
                'composer_package' => 'shamimwhois/querybudget',
                'demo_url' => null,
                'docs_url' => null,
                'repo_url' => null,
                'is_featured' => false,
                'requirements' => ['PHP 8.4+', 'Laravel 12 or 13', 'Pest 4 or 5'],
                'features' => [
                    'Declarative query count assertions per route or Livewire component',
                    'Duplicate query detector highlighting the exact file and line number',
                    'GitHub Actions summary reporter with before/after SQL diffs',
                ],
                'description' => <<<'MD'
## Catch N+1 regressions in CI, not at 3am

QueryBudget attaches cleanly to your existing Pest feature suite so critical endpoints assert strict SQL query ceilings (`assertQueryBudget(max: 6)`). When a PR adds a hidden lazy load, CI prints the exact stack frame and SQL statement.
MD,
                'changelog' => 'v1.3.2 — Added Livewire 4 component budget helper and SQLite EXPLAIN plan dumper.',
                'artifact_file' => "QueryBudget v1.3.2 — Laravel CI Query Guard\n===========================================\nInstall via Composer path repo and call \$this->assertQueryBudget(max: 8) in Pest tests.\n",
            ],
            [
                'seller' => $seller,
                'category' => 'developer-tooling',
                'name' => 'Production Readiness & ADR Playbook (Free)',
                'slug' => 'production-readiness-adr-playbook',
                'tagline' => 'Free engineering checklist, Architecture Decision Record templates, and zero-downtime migration review sheet.',
                'pricing_model' => PricingModel::Free,
                'price_cents' => 0,
                'currency' => 'USD',
                'license_type' => LicenseType::Mit,
                'version' => '1.2.0',
                'composer_package' => null,
                'demo_url' => null,
                'docs_url' => null,
                'repo_url' => 'https://github.com/shamimwhois',
                'is_featured' => false,
                'requirements' => ['Markdown viewer or Git repository'],
                'features' => [
                    '12-section Production Launch Readiness checklist',
                    'Copy-ready ADR template & incident post-mortem template',
                    'Expand-and-contract database migration safety guide',
                ],
                'description' => <<<'MD'
## The checklists behind calm deploys

A free, MIT-licensed pack of the exact Markdown templates used across backend platform teams: Architecture Decision Records, pre-deploy safety checks, incident review guides, and reversible migration patterns.
MD,
                'changelog' => 'v1.2.0 — Added PostgreSQL lock-timeout migration guard checklist.',
                'artifact_file' => "Production Readiness & ADR Playbook v1.2.0 (MIT)\n================================================\n1. Architecture Decision Record (ADR) Template\n2. Expand-and-Contract Migration Checklist\n3. Blameless Incident Post-Mortem Template\n4. Pre-Release Security & Cache Invalidation Audit\n",
            ],
            [
                'seller' => $admin,
                'category' => 'laravel-packages',
                'name' => 'Media Library for Laravel',
                'slug' => 'media-library-for-laravel',
                'tagline' => 'A native media library for Eloquent models and ownerless assets, built on Laravel storage (Roundly Consulting reference).',
                'pricing_model' => PricingModel::Free,
                'price_cents' => 0,
                'currency' => 'USD',
                'license_type' => LicenseType::Mit,
                'version' => '1.0.0',
                'composer_package' => 'roundly-consulting/media-library-for-laravel',
                'demo_url' => null,
                'docs_url' => 'https://roundly-consulting.com/open-source/docs/media-library-for-laravel',
                'repo_url' => 'https://roundly-consulting.com/open-source/docs/media-library-for-laravel',
                'is_featured' => false,
                'requirements' => ['PHP 8.4+', 'Laravel 12 or 13', 'ext-fileinfo', 'Composer'],
                'features' => [
                    'Named buckets for model-owned uploads or ownerless shared assets',
                    'Laravel filesystem disk support with image variants and responsive srcset helpers',
                    'Signed streaming routes and content-addressed file deduplication',
                ],
                'description' => <<<'MD'
## Overview

Attributed open-source reference package by **Roundly Consulting**. Attach files to named buckets on any Eloquent model or keep shared assets ownerless, storing files on Laravel's configured disks with optional image variants and private streaming.

```bash
composer require roundly-consulting/media-library-for-laravel
php artisan vendor:publish --tag="media-migrations"
php artisan migrate
```
MD,
                'changelog' => 'v1.0.0 — Initial Laravel 12/13 compatible release by Roundly Consulting.',
                'artifact_file' => "Media Library for Laravel — Quick Reference\nMaintained externally by Roundly Consulting.\nInstall: composer require roundly-consulting/media-library-for-laravel\nDocs: https://roundly-consulting.com/open-source/docs/media-library-for-laravel\n",
            ],
        ];

        foreach ($products as $item) {
            $artifactPath = 'products/'.$item['slug'].'-v'.$item['version'].'.txt';
            Storage::disk('local')->put($artifactPath, $item['artifact_file']);

            $product = Product::query()->firstOrNew(['slug' => $item['slug']]);
            $product->forceFill([
                'user_id' => $item['seller']->id,
                'product_category_id' => $categoryMap[$item['category']],
                'name' => $item['name'],
                'slug' => $item['slug'],
                'tagline' => $item['tagline'],
                'description' => $item['description'],
                'description_html' => $renderer->render($item['description']),
                'pricing_model' => $item['pricing_model'],
                'price_cents' => $item['price_cents'],
                'currency' => $item['currency'],
                'license_type' => $item['license_type'],
                'version' => $item['version'],
                'changelog' => $item['changelog'],
                'demo_url' => $item['demo_url'],
                'docs_url' => $item['docs_url'],
                'repo_url' => $item['repo_url'],
                'composer_package' => $item['composer_package'],
                'requirements_json' => $item['requirements'],
                'features_json' => $item['features'],
                'artifact_disk' => 'local',
                'artifact_path' => $artifactPath,
                'artifact_name' => $item['slug'].'-v'.$item['version'].'.txt',
                'artifact_size' => strlen($item['artifact_file']),
                'status' => ProductStatus::Published,
                'is_featured' => $item['is_featured'],
                'published_at' => $product->published_at ?? now()->subDays(rand(2, 20)),
            ])->save();
        }

        Product::recountCategories(array_values($categoryMap));
    }
}
