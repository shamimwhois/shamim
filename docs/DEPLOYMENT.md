# CI/CD, Automatic Pull Requests & Hostinger Auto-Deploy Guide

This repository ships a complete end-to-end GitHub Actions delivery system:
- **Automatic Pull Requests (`.github/workflows/auto-pr.yml`)**: Pushing any working branch (`feat/**`, `fix/**`, `chore/**`, `refactor/**`, `perf/**`, `docs/**`, `ci/**`, `hotfix/**`) automatically creates or refreshes a Pull Request into `v3` with a categorized change table, commit log, labels, and quality checklist.
- **Continuous Integration (`.github/workflows/tests.yml`)**: Runs 4 parallel cached jobs on **PHP 8.5** + Node 22 (LF check, Laravel Pint, Larastan Level 7, strict `tsc --noEmit` TypeScript check + React 19 Vite 8 build, production cache verification `config/route/view/event:cache`, full Pest test suite, and Composer/npm security audit).
- **Automatic Hostinger Deployer (`.github/workflows/deploy.yml`)**: Automatically builds an immutable release artifact and deploys to Hostinger whenever **CI** passes on **`v3`**, **`main`**, **`production`**, or any **`v*.*.*`** semantic tag (or manual `workflow_dispatch`).

## Hostinger Automatic Deployer Architecture

```text
Push / Merge PR to `v3` (or `main` / `production` / `v*.*.*` tag)
   │
   ▼
CI (4 parallel jobs on PHP 8.5 + TypeScript + production cache verification)
   │ fails -> stops immediately
   ▼ (only when 100% green)
Deploy Production
   ├─ Build immutable `devfolio-release` (git archive + production vendor/ + public/build/)
   ├─ Transport A (Recommended): Zero-downtime Atomic SSH Deploy
   │    ├─ Upload to `<deploy_path>.incoming` via rsync over SSH
   │    ├─ Write `.env` securely from `HOSTINGER_APP_ENV`
   │    ├─ Link persistent `<deploy_path>.shared/storage` (preserves uploaded CVs, product files, blog media, logs)
   │    ├─ Run `deploy/hostinger-deploy.sh` (PHP extensions check, migrate --force, storage:link, caches)
   │    ├─ Atomically swap `.incoming` -> live (outgoing parked at `.previous`)
   │    └─ Verify `GET ${APP_URL}/up` -> AUTOMATIC ROLLBACK via `deploy/hostinger-rollback.sh` if unhealthy!
   └─ Transport B (Plans without SSH): Automatic FTPS mirror via `lftp` (preserves `.env` and `storage/app/`)
```

## One-Time Hostinger Server Setup (SSH Plans)

1. Enable **SSH Access** in Hostinger hPanel → **Advanced → SSH Access** (port is typically `65002`).
2. **Disable hPanel → Advanced → Git auto-deploy** (Hostinger disables `proc_open`, so server-side Composer fails and overwrites CI builds; `deploy/hostinger-deploy.sh` aborts if `.git` exists).
3. Run the idempotent server bootstrap once over SSH (replace `u123456789` with your Hostinger account username):

```bash
ssh -p 65002 u123456789@<host> 'bash -s' < deploy/hostinger-setup.sh \
  /home/u123456789/domains/shamimstack.com/devfolio \
  /home/u123456789/domains/shamimstack.com/public_html \
  symlink
```

> If your Hostinger plan blocks symlinked `public_html`, replace `symlink` with `bridge` to install an `index.php` front-controller bridge instead.

## Required GitHub Secrets

Configure in **Repository Settings → Secrets and variables → Actions**:

### Option A — Atomic SSH Deploy (Recommended)

| Secret | Description |
| --- | --- |
| `HOSTINGER_HOST` | Hostinger SSH hostname or IP |
| `HOSTINGER_PORT` | SSH port (optional; defaults to `65002`) |
| `HOSTINGER_USER` | Hostinger SSH username (e.g. `u123456789`) |
| `HOSTINGER_SSH_KEY` | Dedicated Ed25519 private key whose public key is in `~/.ssh/authorized_keys` |
| `HOSTINGER_DEPLOY_PATH` | App directory outside `public_html` (e.g. `/home/u123456789/domains/shamimstack.com/devfolio`) |
| `HOSTINGER_APP_ENV` | Full production `.env` derived from `.env.production.example` |
| `HOSTINGER_KNOWN_HOSTS` | *(Optional)* Output of `ssh-keyscan -p 65002 <host>` for strict host-key pinning |

### Option B — FTPS Fallback (Hostinger Plans Without SSH)

| Secret | Description |
| --- | --- |
| `HOSTINGER_FTP_HOST` | Hostinger FTP hostname |
| `HOSTINGER_FTP_USER` | FTP username |
| `HOSTINGER_FTP_PASSWORD` | FTP password |
| `HOSTINGER_FTP_PATH` | *(Optional)* Remote path (defaults to `/`) |

### Optional Repository Variables (Health Check, Auto-Rollback & PHP 8.5 CLI Path)

- `APP_URL` (in **Settings → Secrets and variables → Actions → Variables**): `https://shamimstack.com`. When set, `Deploy Production` checks `GET ${APP_URL}/up` after swapping and automatically rolls back to `.previous` if the check fails.
- `HOSTINGER_PHP_BIN` *(Optional)*: Explicit PHP 8.5 CLI path on Hostinger (auto-detects `/opt/alt/php85/usr/bin/php`, `/usr/local/lsws/lsphp85/bin/php`, `php8.5`, or `php` by default).

## Hostinger Cron Jobs (Queue & Scheduler)

Add in hPanel → **Advanced → Cron Jobs** (use `/opt/alt/php85/usr/bin/php` if default `php` on your Hostinger plan is older than 8.5):

```bash
* * * * * cd /home/u123456789/domains/shamimstack.com/devfolio && /opt/alt/php85/usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/u123456789/domains/shamimstack.com/devfolio && /opt/alt/php85/usr/bin/php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

## Manual Rollback

```bash
ssh -p 65002 u123456789@<host> \
  'bash /home/u123456789/domains/shamimstack.com/devfolio/deploy/hostinger-rollback.sh /home/u123456789/domains/shamimstack.com/devfolio'
```

## Cutting a Tagged Release

```bash
scripts/release.sh 2.1.0
```
