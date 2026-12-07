<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Author Profile
    |--------------------------------------------------------------------------
    |
    | The site owner's professional profile. This is configuration rather than
    | content: it describes the person, not the writing, and changes rarely.
    |
    */

    'author' => [

        'name' => env('PORTFOLIO_AUTHOR_NAME', 'Shamim Hossain'),

        /*
        | Short form used in the header wordmark and page titles.
        */
        'short_name' => env('PORTFOLIO_AUTHOR_SHORT_NAME', 'shamim'),

        'role' => env('PORTFOLIO_AUTHOR_ROLE', 'Senior Laravel & Backend Engineer'),

        'tagline' => 'I architect high-throughput Laravel platforms, PostgreSQL data models, and fault-tolerant payment & queue pipelines — building systems engineering teams love maintaining in year three.',

        'location' => env('PORTFOLIO_AUTHOR_LOCATION', 'Dhaka, Bangladesh'),

        'availability' => env('PORTFOLIO_AUTHOR_AVAILABILITY', 'Open to Senior / Staff Laravel roles'),

        'years_of_experience' => (int) env('PORTFOLIO_AUTHOR_YEARS', 9),

        'bio' => 'Senior Laravel engineer specialising in distributed PHP 8.5 JSON APIs, relational database performance, secure multi-gateway payments, and React/TypeScript interfaces. I care about the boring parts that keep production calm: reversible migrations, bounded queries, idempotent queues, and architectures a new teammate can navigate on day one.',

        'long_bio' => 'I have spent the last nine years building and scaling production web platforms across the Laravel and PHP ecosystem, with hands-on depth in PostgreSQL, Redis, React, TypeScript, Go, and containerised cloud infrastructure. Most of my impact lives in the unglamorous middle layer — the boundary between a product requirement and a database that has to hold up under peak load for the next three years.

I write here because writing is how I test whether I actually understand a system. The articles on this site are the distilled versions of architecture reviews, EXPLAIN plans, queue incidents, and security audits from real production systems.',

        /*
        |----------------------------------------------------------------------
        | Verifiable Live Platform Standards (Proof running in this codebase)
        |----------------------------------------------------------------------
        */

        'engineering_standards' => [
            [
                'label' => 'Runtime & Strictness',
                'value' => 'Laravel 13 · PHP 8.5',
                'detail' => 'Eloquent strict mode, typed readonly DTOs, Action classes, Sanctum API & immutable timestamps.',
            ],
            [
                'label' => 'Automated Verification',
                'value' => 'Pest 5 · PHPStan Lv 7 · TS Strict',
                'detail' => 'Zero-error PHPStan Level 7, strict TypeScript typechecking, Pint, and real Http::fake() crypto tests.',
            ],
            [
                'label' => 'Security & Payments',
                'value' => 'OWASP · HMAC & RSA-2048',
                'detail' => 'Argon2id, Sanctum SPA/Token auth, AES-256 encrypted secrets, zero-simulation real gateway drivers.',
            ],
            [
                'label' => 'Data & Caching',
                'value' => 'Zero-N+1 · Versioned Cache',
                'detail' => 'Composite SQL indexes, atomic counter caches, row-level lockForUpdate() settlements.',
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Expertise
        |----------------------------------------------------------------------
        |
        | Each entry is a capability, not a technology logo.
        |
        */

        'expertise' => [
            [
                'title' => 'Laravel 13 & PHP 8.5 API Architecture',
                'domain' => 'laravel',
                'description' => 'Versioned JSON REST APIs, Action-driven domain modelling, strict Eloquent contracts, and modular monoliths that stay fast to change in year three.',
                'icon' => 'cube-transparent',
                'tags' => ['Laravel 13', 'PHP 8.5', 'Sanctum', 'Action Pattern', 'REST APIs'],
            ],
            [
                'title' => 'Database Performance & SQL',
                'domain' => 'data',
                'description' => 'Composite & covering indexes, EXPLAIN (ANALYZE, BUFFERS) diagnostics, reversible zero-downtime migrations, and eliminating N+1 regressions before merge.',
                'icon' => 'circle-stack',
                'tags' => ['PostgreSQL', 'MySQL 8.4', 'Redis', 'EXPLAIN', 'Read Models'],
            ],
            [
                'title' => 'Payments, Security & RBAC',
                'domain' => 'security',
                'description' => 'Cryptographically verified webhooks (HMAC-SHA256 & OpenSSL RSA-2048), idempotent double-entry ledgers, Argon2id, RBAC policies, and OWASP ASVS hardening.',
                'icon' => 'shield-check',
                'tags' => ['Stripe', 'SSLCommerz', 'bKash / Nagad', 'OWASP', 'Argon2id'],
            ],
            [
                'title' => 'Queues, Caching & Observability',
                'domain' => 'data',
                'description' => 'Laravel Horizon backpressure budgets, Redis Streams, versioned cache invalidation, OpenTelemetry tracing, and burn-rate SLO alerts.',
                'icon' => 'signal',
                'tags' => ['Laravel Horizon', 'Redis Streams', 'OpenTelemetry', 'Prometheus', 'Sentry'],
            ],
            [
                'title' => 'React & TypeScript Interfaces',
                'domain' => 'frontend',
                'description' => 'Strictly-typed React 19 SPAs backed by versioned Laravel APIs, Vite 8 code-splitting, Tailwind CSS v4 design tokens, and accessible WCAG AA workflows.',
                'icon' => 'bolt',
                'tags' => ['React 19', 'TypeScript', 'Vite 8', 'Tailwind CSS 4', 'WCAG AA'],
            ],
            [
                'title' => 'Testing, CI & Technical Leadership',
                'domain' => 'devops',
                'description' => 'High-signal Pest test suites, PHPStan Level 7 CI gates, zero-downtime Hostinger atomic releases, Architecture Decision Records (ADRs), and mentorship.',
                'icon' => 'beaker',
                'tags' => ['Pest 5', 'PHPStan Lv 7', 'GitHub Actions', 'Docker', 'ADRs'],
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Selected work — Production Case Studies
        |----------------------------------------------------------------------
        |
        | Outcome first, mechanism second. Stack chips are supporting detail.
        */

        'projects' => [
            [
                'name' => 'Atlas Ledger',
                'role' => 'Lead Laravel Engineer',
                'metric' => '6h → 11m recon',
                'scale' => 'Multi-currency settlement core',
                'summary' => 'Double-entry accounting engine handling multi-currency settlement for a payments platform.',
                'outcome' => 'Cut month-end reconciliation from 6 hours to 11 minutes by replacing a cron-driven batch with an event-sourced projection built on database-backed queues.',
                'architecture_notes' => 'Append-only balanced journal tables in PostgreSQL with integer minor-unit arithmetic, serializable row-level locking via lockForUpdate(), unique webhook idempotency keys, and deterministic projection replay commands.',
                'stack' => ['Laravel', 'PostgreSQL', 'Redis', 'Horizon'],
                'url' => null,
            ],
            [
                'name' => 'Meridian API',
                'role' => 'Backend Architect',
                'metric' => '840ms → 190ms p95',
                'scale' => '40M requests / month',
                'summary' => 'Public REST API serving 40M requests a month across three product teams.',
                'outcome' => 'Reduced p95 latency from 840ms to 190ms and eliminated a recurring incident class by introducing a query-budget layer that fails builds, not requests.',
                'architecture_notes' => 'Enforced strict Eloquent eager-loading ceilings in CI, rebuilt hot endpoints around composite covering indexes, added OpenTelemetry span correlation, and decoupled webhook fan-out onto dedicated Horizon queues.',
                'stack' => ['Laravel', 'MySQL', 'OpenTelemetry', 'Kubernetes'],
                'url' => null,
            ],
            [
                'name' => 'Forge CLI',
                'role' => 'Author & Maintainer',
                'metric' => '2 wks → <1 hr setup',
                'scale' => 'Used across 12+ internal services',
                'summary' => 'Internal developer CLI that scaffolds services with migrations, CI, and observability pre-wired.',
                'outcome' => 'Brought new-service bootstrap time from two weeks of copy-paste to under an hour, and made the platform team\'s conventions the path of least resistance.',
                'architecture_notes' => 'Built on Symfony Console and PHP 8.4 generating opinionated Laravel service skeletons pre-configured with PHPStan, Pint, Pest, Docker multi-stage builds, health checks, and GitHub Actions pipelines.',
                'stack' => ['PHP', 'Symfony Console', 'Docker', 'GitHub Actions'],
                'url' => null,
            ],
            [
                'name' => 'QueueLens',
                'role' => 'Maintainer',
                'metric' => '0 silent queue stalls',
                'scale' => 'Adopted by 4 product teams',
                'summary' => 'Open-source metrics exporter that turns Horizon queue telemetry into Prometheus dashboards.',
                'outcome' => 'Gave platform teams a queue-depth SLO out of the box; adopted by four internal teams in its first quarter and now shipped with the default platform image.',
                'architecture_notes' => 'Bounded-cardinality Prometheus exporter instrumenting Laravel Horizon wait times, retry rates, and worker saturation, paired with multi-window burn-rate Grafana alerting rules and graceful backpressure middleware.',
                'stack' => ['PHP', 'Prometheus', 'Redis Streams', 'Grafana'],
                'url' => null,
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Experience
        |----------------------------------------------------------------------
        */

        'experience' => [
            [
                'company' => 'Lattice Systems',
                'period' => 'Jun 2025 – Present',
                'roles' => [
                    [
                        'title' => 'Senior Software Engineer',
                        'period' => 'Jun 2025 – Present',
                        'highlights' => [
                            [
                                'text' => 'Settlement platform — own the event-sourced accounting core behind multi-currency settlement, having replaced a nightly reconciliation batch with a database-backed projection.',
                                'stack' => ['Laravel', 'PostgreSQL', 'Redis', 'Horizon'],
                            ],
                            [
                                'text' => 'Public API platform — designed the query-budget layer that retired a recurring timeout incident class by failing builds, not customer requests.',
                                'stack' => ['MySQL', 'OpenTelemetry', 'Kubernetes'],
                            ],
                            [
                                'text' => 'Developer tooling — author the internal service-scaffolding CLI that makes the platform conventions the path of least resistance for every new service.',
                                'stack' => ['PHP', 'Symfony Console', 'GitHub Actions'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'company' => 'Northbrim Digital',
                'period' => 'Jun 2021 – Jun 2025',
                'roles' => [
                    [
                        'title' => 'Senior Backend Engineer',
                        'period' => 'Jun 2023 – Jun 2025',
                        'highlights' => [
                            [
                                'text' => 'Multi-tenant platform — owned queue design and backpressure for ingestion workloads, moving slow-path jobs behind explicit budgets instead of retries all the way down.',
                                'stack' => ['Laravel', 'Redis', 'Horizon', 'Redis Streams'],
                            ],
                            [
                                'text' => 'Led the observability rollout: structured logs, traces, and the dashboards that answer what is slow without a debugging session.',
                                'stack' => ['OpenTelemetry', 'Sentry', 'Grafana'],
                            ],
                            [
                                'text' => 'Mentored engineers across three product teams — design reviews, decision records, and the query-plan sessions that settled most performance debates.',
                                'stack' => ['PostgreSQL', 'EXPLAIN'],
                            ],
                        ],
                    ],
                    [
                        'title' => 'Backend Engineer',
                        'period' => 'Jun 2021 – Jun 2023',
                        'highlights' => [
                            [
                                'text' => 'Rebuilt the reporting layer around indexed read models, cutting the heaviest monthly report from minutes to seconds without touching the transactional schema.',
                                'stack' => ['PostgreSQL', 'MySQL', 'Redis'],
                            ],
                            [
                                'text' => 'Extracted the first service boundaries out of a growing monolith — REST contracts with versioning discipline the frontend teams could build against.',
                                'stack' => ['Laravel', 'REST', 'PHPUnit'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'company' => 'Ravenport Labs',
                'period' => 'Jul 2017 – Jun 2021',
                'roles' => [
                    [
                        'title' => 'Software Engineer',
                        'period' => 'Jul 2017 – Jun 2021',
                        'highlights' => [
                            [
                                'text' => 'Built and ran the catalogue and checkout services of an e-commerce platform through two Black-Friday-scale peaks.',
                                'stack' => ['PHP', 'MySQL', 'Elasticsearch', 'Varnish'],
                            ],
                            [
                                'text' => 'Introduced automated testing to a codebase that had none — the suite that eventually let deploys happen on a Friday.',
                                'stack' => ['PHPUnit', 'GitHub Actions'],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Stats band
        |----------------------------------------------------------------------
        */

        'stats' => [
            ['label' => 'Years engineering', 'value' => '9'],
            ['label' => 'Systems shipped', 'value' => '30+'],
            ['label' => 'Requests served monthly', 'value' => '40M'],
            ['label' => 'Engineers mentored', 'value' => '12'],
        ],

        /*
        |----------------------------------------------------------------------
        | Links
        |----------------------------------------------------------------------
        */

        'links' => [
            'email' => [
                'label' => 'Email',
                'url' => env('PORTFOLIO_AUTHOR_EMAIL', 'mailto:shamimstack@gmail.com'),
                'handle' => null,
            ],
            'github' => [
                'label' => 'GitHub',
                'url' => env('PORTFOLIO_AUTHOR_GITHUB', 'https://github.com/shamimwhois'),
                'handle' => env('PORTFOLIO_AUTHOR_GITHUB_HANDLE', 'shamimwhois'),
            ],
            'linkedin' => [
                'label' => 'LinkedIn',
                'url' => env('PORTFOLIO_AUTHOR_LINKEDIN', 'https://www.linkedin.com/in/shamimwhois'),
                'handle' => null,
            ],
            'x' => [
                'label' => 'X',
                'url' => env('PORTFOLIO_AUTHOR_X', 'https://x.com/shamimwhois'),
                'handle' => env('PORTFOLIO_AUTHOR_X_HANDLE', '@shamimwhois'),
            ],
            'rss' => [
                'label' => 'RSS',
                'url' => '/feed.xml',
                'handle' => null,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default CV / Resume Link
    |--------------------------------------------------------------------------
    |
    | Fallback CV CTA used until customized via Admin -> Site Settings.
    | All clicks route through /cv/download for download telemetry and safe
    | HTTPS redirection.
    |
    */

    'cv' => [
        'mode' => env('PORTFOLIO_CV_MODE', 'external'),
        'external_url' => env(
            'PORTFOLIO_CV_URL',
            'https://drive.google.com/file/d/1d-CBn1Sqfenqogdgtt04g2eps9hMY0JL/view?usp=drivesdk',
        ),
        'file_name' => 'Md_Shamim_Hossain_Senior_Laravel_Architect_CV.pdf',
    ],

    /*
    |--------------------------------------------------------------------------
    | Social Sharing
    |--------------------------------------------------------------------------
    |
    | The share targets rendered in the post share bar. Order here is the order
    | on screen. Each target declares its own intent URL template; `{url}` and
    | `{title}` are substituted client-side so the canonical URL is always the
    | one currently being viewed.
    |
    | Targets are grouped so the UI can show the two or three that matter most
    | and tuck the rest behind a "more" toggle.
    |
    */

    'sharing' => [

        /*
        | Rendered inline. These are the channels this audience actually uses.
        */
        'primary' => [
            [
                'key' => 'x',
                'label' => 'X',
                'icon' => 'x',
                'intent' => 'https://x.com/intent/post?url={url}&text={title}{via}',
            ],
            [
                'key' => 'linkedin',
                'label' => 'LinkedIn',
                'icon' => 'linkedin',
                'intent' => 'https://www.linkedin.com/sharing/share-offsite/?url={url}',
            ],
            [
                'key' => 'hackernews',
                'label' => 'Hacker News',
                'icon' => 'hackernews',
                'intent' => 'https://news.ycombinator.com/submitlink?u={url}&t={title}',
            ],
        ],

        /*
        | Behind the "more" disclosure.
        */
        'secondary' => [
            [
                'key' => 'reddit',
                'label' => 'Reddit',
                'icon' => 'reddit',
                'intent' => 'https://www.reddit.com/submit?url={url}&title={title}',
            ],
            [
                'key' => 'facebook',
                'label' => 'Facebook',
                'icon' => 'facebook',
                'intent' => 'https://www.facebook.com/sharer/sharer.php?u={url}',
            ],
            [
                'key' => 'email',
                'label' => 'Email',
                'icon' => 'envelope',
                'intent' => 'mailto:?subject={title}&body={url}',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Blog
    |--------------------------------------------------------------------------
    */

    'blog' => [

        /*
        | Posts per page on the public index.
        */
        'per_page' => 9,

        /*
        | Posts per page in the author dashboard.
        */
        'dashboard_per_page' => 15,

        /*
        | Comments per page in the moderation queue.
        */
        'comments_per_page' => 20,

        /*
        | Number of related posts appended to a post.
        */
        'related_limit' => 3,

        /*
        | Posts shown in the "latest" strip on the landing page.
        */
        'latest_limit' => 6,

        /*
        | Minimum and maximum comment body length, in characters.
        */
        'comment_min_length' => 3,
        'comment_max_length' => 2000,

        /*
        | Average adult reading speed, in words per minute.
        */
        'words_per_minute' => 200,
    ],

];
