# CI/CD & Production Deployment Guide

This repository uses GitHub Actions for continuous integration (`.github/workflows/tests.yml`) and gated atomic releases to Hostinger shared hosting or any SSH-accessible PHP 8.3+/8.4 host (`.github/workflows/deploy.yml`).

## Branch & Release Workflow

| Branch / Tag | Role | Automation |
| --- | --- | --- |
| `main` | Default integration branch (PR target) | Runs full **CI** suite (LF check, Pint + Livewire SFCs, PHPStan Level 7, Vite 8 build, Pest suite, security audit) |
| `production` | Production release branch | Runs **CI** → triggers **Deploy Production** only when CI is green |
| `v*.*.*` tags | Versioned semantic releases (`scripts/release.sh`) | Runs **CI** + verifies `CHANGELOG.md` entry → builds & deploys immutable artifact |

## Pipeline Architecture

1. **CI (`.github/workflows/tests.yml`)** runs 4 parallel jobs on PHP 8.4 + Node 22 with Composer & npm caching:
   - `quality`: LF line-ending verification, Laravel Pint (`--parallel --test`), explicit Pint verification on all `⚡` Livewire single-file components, and Larastan/PHPStan Level 7 (`--memory-limit=1G`).
   - `frontend`: `npm ci && npm run build` (Vite 8) with bundle manifest verification.
   - `tests`: Full Pest feature & unit suite (`php artisan test --compact`) covering security penetration defenses, digital commerce & zero-simulation payment gateways, database/cache optimization, portfolio, and social hub.
   - `security`: Advisory lockfile scan (`composer audit --locked` & `npm audit --omit=dev`) summarized in the GitHub Actions job summary.

2. **CD (`.github/workflows/deploy.yml`)** builds an immutable release artifact in CI (never running Composer or Node on shared hosting):
   - Exports tracked files via `git archive` (`.gitattributes` `export-ignore` strips `tests/`, `docs/`, `.github/`, and dev tooling).
   - Bundles production `vendor/` (`composer install --no-dev --optimize-autoloader --classmap-authoritative`) and compiled `public/build/` assets.
   - Uploads atomically to `${HOSTINGER_DEPLOY_PATH}.incoming`, writes `.env` from `HOSTINGER_APP_ENV`, runs `deploy/hostinger-deploy.sh` (extension checks, `migrate --force`, `storage:link`, route/config/view/event caches), and atomically swaps `.incoming` → live while keeping `.previous` for instant rollback.

## Required GitHub Secrets (for Automatic Hostinger Deploys)

Configure in **Repository Settings → Secrets and variables → Actions**:

| Secret | Example / Description |
| --- | --- |
| `HOSTINGER_HOST` | Hostinger SSH hostname or IP |
| `HOSTINGER_PORT` | `65002` (or `22` on VPS) |
| `HOSTINGER_USER` | `u123456789` |
| `HOSTINGER_SSH_KEY` | Dedicated Ed25519 private key added to `~/.ssh/authorized_keys` on the host |
| `HOSTINGER_KNOWN_HOSTS` | Output of `ssh-keyscan -p 65002 <host>` |
| `HOSTINGER_DEPLOY_PATH` | `/home/u123456789/domains/example.com/devfolio` (outside `public_html`) |
| `HOSTINGER_APP_ENV` | Full production `.env` derived from `.env.production.example` |

Optional repository variable:
- `APP_URL`: When set (e.g., `https://shamim.dev`), the workflow verifies `GET ${APP_URL}/up` after swapping the release.

> Until these secrets are configured, `Deploy Production` builds and verifies the `devfolio-release` artifact and safely skips SSH upload instead of failing.

## Important Hostinger Guardrails

- **Disable hPanel → Advanced → Git auto-deploy** for the deploy path. Hostinger disables `proc_open`, so server-side Composer fails and overwrites CI-built releases. `deploy/hostinger-deploy.sh` explicitly aborts if `.git` is detected.
- **Payment Gateways**: All 5 providers (Stripe, SSLCommerz, bKash, Nagad, Manual Bank Transfer) ship disabled in `live` mode with zero simulation paths. Configure real credentials encrypted in **Admin → Payment Gateways** after deployment.

## Instant Rollback

```bash
ssh -p 65002 u123456789@<host> \
  'bash /home/u123456789/domains/example.com/devfolio/deploy/hostinger-rollback.sh /home/u123456789/domains/example.com/devfolio'
```

## Cutting a Tagged Release

```bash
scripts/release.sh 2.0.0
```
