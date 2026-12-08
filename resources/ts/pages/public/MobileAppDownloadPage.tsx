import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowLeft,
  ArrowUpRight,
  Check,
  CheckCircle2,
  Copy,
  Download,
  ExternalLink,
  FileCheck2,
  History,
  RefreshCcw,
  ShieldCheck,
  Smartphone,
  Sparkles,
} from 'lucide-react';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import { Alert, Badge, Button, CardGridSkeleton, Skeleton, formatDate } from '@/design-system';
import type { MobileReleaseCatalog } from '@/types/api';

export function MobileAppDownloadPage() {
  useDocumentTitle('Download Android App (APK)');
  const { data, loading, error, reload } = useResource<MobileReleaseCatalog>('/mobile/release');
  const [copiedSha, setCopiedSha] = useState(false);

  const copyChecksum = async (hash: string) => {
    try {
      await navigator.clipboard.writeText(hash);
      setCopiedSha(true);
      window.setTimeout(() => setCopiedSha(false), 2000);
    } catch {
      // Clipboard blocked on insecure context
    }
  };

  if (loading) {
    return (
      <div className="mx-auto max-w-6xl space-y-8 px-4 py-14 sm:px-6">
        <Skeleton className="h-44 w-full" />
        <CardGridSkeleton count={2} />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-20 sm:px-6">
        <Alert tone="danger" title="Could not load Android release catalog">
          <p>{error ?? 'Release metadata is temporarily unavailable.'}</p>
          <div className="mt-4 flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" onClick={reload}>
              <RefreshCcw className="h-3.5 w-3.5" /> Retry
            </Button>
            <a
              href="/download/android"
              className="inline-flex min-h-9 items-center gap-1.5 rounded-[var(--radius-control)] bg-[var(--accent)] px-3.5 py-1.5 text-xs font-semibold text-[var(--accent-fg)]"
            >
              <Download className="h-3.5 w-3.5" /> Direct GitHub Releases
            </a>
          </div>
        </Alert>
      </div>
    );
  }

  const latest = data.latest;
  const totalDownloads = data.site_download_count + (latest.github_download_count ?? 0);

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
      <div className="mb-6">
        <Link
          to="/"
          className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-secondary)] transition-colors hover:text-[var(--accent)]"
        >
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Portfolio
        </Link>
      </div>

      {/* Top Summary Banner */}
      <section className="df-card overflow-hidden p-6 sm:p-8">
        <div className="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2.5">
              <span className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
                <Smartphone className="h-5 w-5" />
              </span>
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <Badge tone="emerald">Latest · {latest.tag}</Badge>
                  <Badge>{latest.min_android}</Badge>
                  <Badge>{latest.size_label}</Badge>
                </div>
                <h1 className="mt-1.5 text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">
                  Shamim Mobile for Android
                </h1>
              </div>
            </div>
            <p className="mt-4 max-w-2xl text-sm leading-relaxed text-[var(--text-secondary)] sm:text-base">
              Native Kotlin &amp; Jetpack Compose mobile companion for the portfolio, 6-role hiring desk, digital
              marketplace, verified orders, and auth-aware AI Concierge chat. Signed release builds are published
              automatically to GitHub Releases.
            </p>
            <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 font-mono text-xs text-[var(--text-muted)]">
              <span>File: {latest.apk_name}</span>
              {latest.published_at && <span>Released: {formatDate(latest.published_at)}</span>}
              <span className="tabular-nums">Downloads: {totalDownloads.toLocaleString()}</span>
            </div>
          </div>

          <div className="flex shrink-0 flex-col gap-2.5 sm:flex-row lg:flex-col">
            <a
              href={latest.direct_download_url || '/download/android'}
              className="inline-flex min-h-11 items-center justify-center gap-2 rounded-[var(--radius-control)] bg-[var(--accent)] px-5 py-3 text-sm font-semibold text-[var(--accent-fg)] transition-opacity hover:opacity-90"
            >
              <Download className="h-4 w-4" />
              Download APK ({latest.tag})
            </a>
            <a
              href={latest.github_release_url || data.github_releases_url}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex min-h-10 items-center justify-center gap-2 rounded-[var(--radius-control)] border border-[var(--border-strong)] bg-[var(--bg-surface)] px-4 py-2 text-xs font-semibold text-[var(--text-primary)] transition-colors hover:bg-[var(--bg-subtle)]"
            >
              <ExternalLink className="h-3.5 w-3.5 text-[var(--accent)]" />
              View on GitHub Releases
              <ArrowUpRight className="h-3.5 w-3.5 opacity-70" />
            </a>
          </div>
        </div>
      </section>

      {/* Main Two-Column Details */}
      <div className="mt-8 grid gap-8 lg:grid-cols-12">
        <div className="space-y-6 lg:col-span-7">
          {/* Release Highlights & Checksum */}
          <section className="df-card p-6">
            <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-4">
              <div className="flex items-center gap-2">
                <Sparkles className="h-4 w-4 text-[var(--accent)]" />
                <h2 className="text-base font-bold text-[var(--text-primary)]">
                  Release Notes — {latest.title || latest.tag}
                </h2>
              </div>
              <Badge tone="emerald">v{latest.version}</Badge>
            </div>

            <div className="mt-4 whitespace-pre-line text-sm leading-relaxed text-[var(--text-secondary)]">
              {latest.release_notes ||
                'Includes auth-aware AI Concierge chat, 6-role hiring desk, account sidebar navigation, and verified production builds.'}
            </div>

            {latest.sha256 && (
              <div className="mt-5 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3.5">
                <div className="flex items-center justify-between gap-2">
                  <span className="inline-flex items-center gap-1.5 font-mono text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                    <FileCheck2 className="h-3.5 w-3.5 text-[var(--accent)]" />
                    SHA-256 Checksum
                  </span>
                  <button
                    type="button"
                    onClick={() => void copyChecksum(latest.sha256!)}
                    className="inline-flex cursor-pointer items-center gap-1 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2 py-1 font-mono text-[11px] text-[var(--text-primary)] transition-colors hover:border-[var(--border-strong)]"
                  >
                    {copiedSha ? (
                      <>
                        <Check className="h-3 w-3 text-[var(--accent)]" /> Copied
                      </>
                    ) : (
                      <>
                        <Copy className="h-3 w-3" /> Copy
                      </>
                    )}
                  </button>
                </div>
                <p className="mt-2 break-all font-mono text-xs text-[var(--text-primary)]">{latest.sha256}</p>
              </div>
            )}
          </section>

          {/* Version History Archive */}
          <section className="df-card p-6">
            <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-4">
              <div className="flex items-center gap-2">
                <History className="h-4 w-4 text-[var(--accent)]" />
                <h2 className="text-base font-bold text-[var(--text-primary)]">Version History</h2>
              </div>
              <span className="font-mono text-xs text-[var(--text-muted)]">
                {data.versions.length} {data.versions.length === 1 ? 'release' : 'releases'}
              </span>
            </div>

            <div className="mt-4 divide-y divide-[var(--border-hairline)]">
              {data.versions.map((rel, idx) => (
                <div
                  key={rel.tag}
                  className="flex flex-col justify-between gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center"
                >
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-mono text-sm font-bold text-[var(--text-primary)]">{rel.tag}</span>
                      {idx === 0 && <Badge tone="emerald">Latest</Badge>}
                      <span className="font-mono text-xs text-[var(--text-muted)]">{rel.size_label}</span>
                      {rel.published_at && (
                        <span className="font-mono text-xs text-[var(--text-muted)]">
                          · {formatDate(rel.published_at)}
                        </span>
                      )}
                    </div>
                    <p className="mt-1 truncate text-xs text-[var(--text-secondary)]">
                      {rel.apk_name}
                      {rel.github_download_count > 0 ? ` · ${rel.github_download_count.toLocaleString()} GitHub downloads` : ''}
                    </p>
                  </div>
                  <div className="flex shrink-0 flex-wrap items-center gap-2">
                    <a
                      href={rel.direct_download_url}
                      className="inline-flex min-h-9 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--accent-border)] bg-[var(--accent-soft)] px-3 py-1.5 text-xs font-semibold text-[var(--accent-ink)] transition-colors hover:bg-[var(--accent)] hover:text-[var(--accent-fg)]"
                    >
                      <Download className="h-3.5 w-3.5" /> APK
                    </a>
                    <a
                      href={rel.github_release_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex min-h-9 items-center gap-1 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1.5 text-xs font-medium text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
                    >
                      GitHub <ArrowUpRight className="h-3 w-3" />
                    </a>
                  </div>
                </div>
              ))}
            </div>
          </section>
        </div>

        {/* Right Column: Install Steps + Security Assurance */}
        <div className="space-y-6 lg:col-span-5">
          <section className="df-card p-6">
            <h2 className="text-base font-bold text-[var(--text-primary)]">How to Install on Android</h2>
            <p className="mt-1 text-xs text-[var(--text-muted)]">Takes under 30 seconds on Android 8.0 or newer.</p>

            <ol className="mt-5 space-y-4">
              {[
                {
                  step: '01',
                  title: 'Download the signed APK',
                  desc: `Tap "Download APK (${latest.tag})" above to fetch ${latest.apk_name} directly from the official GitHub Release.`,
                },
                {
                  step: '02',
                  title: 'Allow install from browser or files',
                  desc: 'When Android prompts, enable "Allow from this source" for your browser or Files app, then tap Install.',
                },
                {
                  step: '03',
                  title: 'Sign in for instant AI Chat & Workspace',
                  desc: 'Open the Account sidebar drawer to sign in. Logged-in members skip chatbot onboarding automatically and sync orders across devices.',
                },
              ].map((item) => (
                <li key={item.step} className="flex items-start gap-3">
                  <span className="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[var(--accent)] font-mono text-[11px] font-bold text-[var(--accent-fg)]">
                    {item.step}
                  </span>
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-[var(--text-primary)]">{item.title}</p>
                    <p className="mt-0.5 text-xs leading-relaxed text-[var(--text-secondary)]">{item.desc}</p>
                  </div>
                </li>
              ))}
            </ol>
          </section>

          <section className="df-card p-6">
            <div className="flex items-center gap-2">
              <ShieldCheck className="h-4 w-4 text-[var(--accent)]" />
              <h2 className="text-base font-bold text-[var(--text-primary)]">Release Security &amp; Integrity</h2>
            </div>
            <ul className="mt-4 space-y-2.5 text-xs leading-relaxed text-[var(--text-secondary)]">
              <li className="flex items-start gap-2">
                <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
                <span>
                  Hosted exclusively on <code className="font-mono text-[var(--text-primary)]">github.com/{data.repo}</code>{' '}
                  — the website redirect strictly validates the official GitHub Release URL prefix.
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
                <span>
                  Cryptographically signed with release keys and hardened with R8 code shrinking and resource optimization.
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
                <span>
                  Zero ad trackers or bloat — communicates exclusively with this Laravel API over HTTPS/Sanctum bearer tokens.
                </span>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </div>
  );
}
