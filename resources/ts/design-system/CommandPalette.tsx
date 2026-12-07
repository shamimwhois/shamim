import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowRight, Search } from 'lucide-react';
import { useApp } from '@/context/AppContext';

interface PaletteItem {
  label: string;
  group: string;
  to: string;
  keywords?: string;
}

export function CommandPalette({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { user, hasPermission, hasAnyPermission } = useApp();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');
  const [activeIndex, setActiveIndex] = useState(0);

  const items = useMemo<PaletteItem[]>(() => {
    const list: PaletteItem[] = [
      { label: 'Portfolio Home', group: 'Public', to: '/', keywords: 'hero blueprint projects' },
      { label: 'About & Experience', group: 'Public', to: '/about', keywords: 'career philosophy' },
      { label: 'ATS Resume / CV', group: 'Public', to: '/resume', keywords: 'cv pdf print' },
      { label: 'Engineering Blog', group: 'Public', to: '/blog', keywords: 'articles writing' },
      { label: 'Verified Client Reviews', group: 'Public', to: '/reviews', keywords: 'testimonials ratings satisfaction csat' },
      { label: 'Social Hub', group: 'Public', to: '/social', keywords: 'github linkedin rss' },
      { label: 'Package Marketplace', group: 'Public', to: '/marketplace', keywords: 'products buy store' },
    ];

    if (!user) {
      list.push(
        { label: 'Sign In', group: 'Account', to: '/login' },
        { label: 'Create Account', group: 'Account', to: '/register' },
        { label: 'Reset Forgotten Password', group: 'Account', to: '/forgot-password' },
      );
      return list;
    }

    list.push(
      { label: 'Unified Workspace Hub', group: 'Workspace', to: '/dashboard', keywords: 'overview home metrics' },
      { label: 'My Orders & Licenses', group: 'Workspace', to: '/dashboard/orders', keywords: 'downloads invoices' },
      { label: 'Shopping Cart', group: 'Workspace', to: '/cart' },
    );

    if (hasPermission('post:create')) {
      list.push(
        { label: 'Articles & Drafts', group: 'Publishing', to: '/dashboard/posts', keywords: 'blog posts' },
        { label: 'Write New Article', group: 'Publishing', to: '/dashboard/posts/new', keywords: 'markdown editor' },
      );
    }
    if (hasPermission('comment:moderate')) {
      list.push({ label: 'Comment Moderation', group: 'Publishing', to: '/dashboard/comments', keywords: 'approve reject' });
    }
    if (hasPermission('taxonomy:manage')) {
      list.push({ label: 'Categories & Tags Taxonomy', group: 'Publishing', to: '/dashboard/taxonomy' });
    }

    if (hasAnyPermission('product:create', 'product:manage-any', 'product:review')) {
      list.push(
        { label: 'Packages & Review Queue', group: 'Store & Ops', to: '/seller/products', keywords: 'seller catalog review' },
        { label: 'Create New Package', group: 'Store & Ops', to: '/seller/products/new', keywords: 'upload artifact' },
      );
    }
    if (hasPermission('sale:view-any')) {
      list.push({ label: 'Orders, Transfers & Refunds', group: 'Store & Ops', to: '/admin/orders', keywords: 'verify manual' });
    }
    if (hasPermission('payment:configure')) {
      list.push({
        label: 'Payment Gateways (Encrypted)',
        group: 'Store & Ops',
        to: '/admin/payments',
        keywords: 'stripe binance crypto bitcoin usdt sslcommerz bkash nagad',
      });
    }

    if (hasAnyPermission('user:manage', 'role:manage')) {
      list.push({ label: 'Users & RBAC Permission Rules', group: 'Governance', to: '/admin/users', keywords: 'roles permissions matrix' });
    }
    if (hasPermission('inquiry:manage')) {
      list.push(
        { label: 'Hire & Consulting Inquiries', group: 'Governance', to: '/admin/inquiries', keywords: 'recruiter inbox' },
        { label: 'Client Reviews & CSAT Governance', group: 'Governance', to: '/admin/reviews', keywords: 'testimonials ratings invites moderation' },
      );
    }
    if (hasPermission('settings:manage')) {
      list.push(
        { label: 'Portfolio & SEO CMS', group: 'Governance', to: '/admin/portfolio', keywords: 'profile projects experience faq seo' },
        { label: 'AI Concierge, Telegram & MCP', group: 'Governance', to: '/admin/automation', keywords: 'ai bot telegram mcp handoff' },
        { label: 'Site Settings & CV Manager', group: 'Governance', to: '/admin/settings', keywords: 'pdf branding cache' },
      );
    }

    list.push({ label: 'Profile & Sanctum API Tokens', group: 'Account', to: '/settings', keywords: 'bearer password security' });

    return list;
  }, [user, hasPermission, hasAnyPermission]);

  const filtered = useMemo(() => {
    const needle = query.trim().toLowerCase();
    if (!needle) return items;
    return items.filter(
      (it) =>
        it.label.toLowerCase().includes(needle) ||
        it.group.toLowerCase().includes(needle) ||
        (it.keywords?.includes(needle) ?? false),
    );
  }, [items, query]);

  useEffect(() => {
    setActiveIndex(0);
  }, [query, open]);

  useEffect(() => {
    if (!open) return;

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        onClose();
      } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        setActiveIndex((idx) => (filtered.length === 0 ? 0 : (idx + 1) % filtered.length));
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        setActiveIndex((idx) => (filtered.length === 0 ? 0 : (idx - 1 + filtered.length) % filtered.length));
      } else if (event.key === 'Enter' && filtered[activeIndex]) {
        event.preventDefault();
        const target = filtered[activeIndex];
        setQuery('');
        onClose();
        navigate(target.to);
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [open, filtered, activeIndex, onClose, navigate]);

  if (!open) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center p-4 pt-[14vh]" role="dialog" aria-modal="true" aria-label="Quick navigation">
      <div className="fixed inset-0 bg-black/55 backdrop-blur-[2px]" onClick={onClose} />
      <div className="df-card relative z-10 w-full max-w-lg overflow-hidden shadow-2xl">
        <div className="flex items-center gap-2.5 border-b border-[var(--border-hairline)] px-4 py-3">
          <Search className="h-4 w-4 text-[var(--text-muted)]" />
          <input
            autoFocus
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Jump to any page, workspace, or permission rule..."
            className="flex-1 bg-transparent text-sm text-[var(--text-primary)] outline-none placeholder:text-[var(--text-muted)]"
          />
          <kbd className="rounded border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--text-muted)]">
            ESC
          </kbd>
        </div>

        <div className="max-h-80 overflow-y-auto p-2">
          {filtered.length === 0 ? (
            <p className="px-3 py-6 text-center text-xs text-[var(--text-muted)]">No matching routes.</p>
          ) : (
            filtered.map((item, idx) => (
              <button
                key={item.to}
                type="button"
                onMouseEnter={() => setActiveIndex(idx)}
                onClick={() => {
                  setQuery('');
                  onClose();
                  navigate(item.to);
                }}
                className={`flex w-full cursor-pointer items-center justify-between rounded-lg px-3 py-2.5 text-left text-sm text-[var(--text-primary)] transition-colors ${
                  idx === activeIndex ? 'bg-[var(--bg-subtle)]' : 'hover:bg-[var(--bg-subtle)]/70'
                }`}
              >
                <span className="font-medium">{item.label}</span>
                <span className="inline-flex items-center gap-2 font-mono text-[11px] text-[var(--text-muted)]">
                  {item.group}
                  <ArrowRight className="h-3.5 w-3.5 text-[var(--accent)]" />
                </span>
              </button>
            ))
          )}
        </div>
      </div>
    </div>
  );
}
