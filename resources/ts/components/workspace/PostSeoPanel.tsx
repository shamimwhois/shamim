import { Globe, Search } from 'lucide-react';

export function PostSeoPanel({
  title,
  slug,
  excerpt,
  metaTitle,
  metaDescription,
  ogImageUrl,
  canonicalUrl,
  publishedAt,
  onChange,
}: {
  title: string;
  slug: string;
  excerpt: string;
  metaTitle: string;
  metaDescription: string;
  ogImageUrl: string;
  canonicalUrl: string;
  publishedAt: string;
  onChange: (patch: {
    metaTitle?: string;
    metaDescription?: string;
    ogImageUrl?: string;
    canonicalUrl?: string;
    publishedAt?: string;
  }) => void;
}) {
  const effectiveTitle = (metaTitle || title || 'Untitled Engineering Article').slice(0, 70);
  const effectiveDesc = (metaDescription || excerpt || 'Add a concise meta description to optimize Google search click-through rate.').slice(0, 165);
  const displayUrl = canonicalUrl || `${window.location.origin}/blog/${slug || 'article-slug'}`;

  return (
    <div className="df-card space-y-4 p-5">
      <div className="flex items-center justify-between gap-2">
        <h3 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
          <Search className="h-4 w-4 text-[var(--accent)]" /> SEO &amp; Publishing Schedule
        </h3>
      </div>

      {/* Live Google SERP Preview */}
      <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3.5">
        <p className="mb-1 flex items-center gap-1 font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">
          <Globe className="h-3 w-3" /> Search Result Preview
        </p>
        <p className="truncate font-mono text-[11px] text-[var(--accent)]">{displayUrl}</p>
        <p className="mt-0.5 line-clamp-1 text-sm font-semibold text-[var(--text-primary)]">{effectiveTitle}</p>
        <p className="mt-0.5 line-clamp-2 text-xs leading-relaxed text-[var(--text-secondary)]">{effectiveDesc}</p>
      </div>

      <div>
        <div className="mb-1 flex items-center justify-between text-xs">
          <label htmlFor="post-meta-title" className="font-medium text-[var(--text-secondary)]">Meta Title</label>
          <span className="font-mono text-[10px] text-[var(--text-muted)]">{metaTitle.length}/60</span>
        </div>
        <input
          id="post-meta-title"
          value={metaTitle}
          onChange={(e) => onChange({ metaTitle: e.target.value })}
          placeholder="Defaults to article title"
          maxLength={180}
          className="df-input text-xs"
        />
      </div>

      <div>
        <div className="mb-1 flex items-center justify-between text-xs">
          <label htmlFor="post-meta-desc" className="font-medium text-[var(--text-secondary)]">Meta Description</label>
          <span className="font-mono text-[10px] text-[var(--text-muted)]">{metaDescription.length}/160</span>
        </div>
        <textarea
          id="post-meta-desc"
          rows={2}
          value={metaDescription}
          onChange={(e) => onChange({ metaDescription: e.target.value })}
          placeholder="Defaults to excerpt"
          maxLength={340}
          className="df-input text-xs"
        />
      </div>

      <div>
        <label htmlFor="post-canonical" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
          Canonical URL (optional cross-post)
        </label>
        <input
          id="post-canonical"
          type="url"
          value={canonicalUrl}
          onChange={(e) => onChange({ canonicalUrl: e.target.value })}
          placeholder="https://..."
          className="df-input font-mono text-xs"
        />
      </div>

      <div>
        <label htmlFor="post-og-image" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
          Custom OG Image URL (optional)
        </label>
        <input
          id="post-og-image"
          type="url"
          value={ogImageUrl}
          onChange={(e) => onChange({ ogImageUrl: e.target.value })}
          placeholder="Auto-generated /og/post/{slug}.png by default"
          className="df-input font-mono text-xs"
        />
      </div>

      <div>
        <label htmlFor="post-published-at" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
          Schedule Publish Timestamp (optional)
        </label>
        <input
          id="post-published-at"
          type="datetime-local"
          value={publishedAt}
          onChange={(e) => onChange({ publishedAt: e.target.value })}
          className="df-input font-mono text-xs"
        />
      </div>
    </div>
  );
}
