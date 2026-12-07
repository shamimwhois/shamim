import { Rss, Share2 } from 'lucide-react';
import { CopyButton } from '@/design-system';
import { BrandIcon } from '@/components/icon/Icons';

export function SocialShareBar({ title, url }: { title: string; url: string }) {
  const encodedUrl = encodeURIComponent(url);
  const encodedTitle = encodeURIComponent(title);

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/55 px-4 py-3">
      <div className="flex items-center gap-2 text-xs font-medium text-[var(--text-secondary)]">
        <Share2 className="h-3.5 w-3.5 text-[var(--accent)]" />
        <span>Share this technical note</span>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <CopyButton text={url} label="Copy Link" />
        <a
          href={`https://twitter.com/intent/tweet?text=${encodedTitle}&url=${encodedUrl}`}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
        >
          <BrandIcon name="x" className="h-3 w-3" /> X / Twitter
        </a>
        <a
          href={`https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}`}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
        >
          <BrandIcon name="linkedin" className="h-3.5 w-3.5" /> LinkedIn
        </a>
        <a
          href="/feed.xml"
          className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 font-mono text-xs text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--accent)]"
        >
          <Rss className="h-3 w-3" /> RSS
        </a>
      </div>
    </div>
  );
}
