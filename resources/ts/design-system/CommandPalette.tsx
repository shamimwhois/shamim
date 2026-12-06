import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowRight, Search } from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';

interface PaletteItem {
  label: string;
  group: string;
  to: string;
  keywords?: string;
}

export function CommandPalette({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { user, hasPermission } = useApp();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');

  useKeyboardShortcut('Escape', () => {
    if (open) onClose();
  });

  const items = useMemo<PaletteItem[]>(() => {
    const list: PaletteItem[] = [
      { label: 'Portfolio Home', group: 'Public', to: '/', keywords: 'hero blueprint projects' },
      { label: 'About & Engineering Philosophy', group: 'Public', to: '/about' },
      { label: 'ATS Resume / CV', group: 'Public', to: '/resume', keywords: 'cv pdf print' },
      { label: 'Engineering Blog', group: 'Public', to: '/blog', keywords: 'articles writing' },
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
      { label: 'Author Dashboard', group: 'Workspace', to: '/dashboard' },
      { label: 'Write New Article', group: 'Workspace', to: '/dashboard/posts/new', keywords: 'markdown editor' },
      { label: 'My Orders & Licenses', group: 'Workspace', to: '/dashboard/orders', keywords: 'downloads invoices' },
      { label: 'Shopping Cart', group: 'Workspace', to: '/cart' },
      { label: 'Profile & Sanctum API Tokens', group: 'Account', to: '/settings', keywords: 'bearer password' },
    );

    if (hasPermission('product:create')) {
      list.push(
        { label: 'Seller Studio Overview', group: 'Seller', to: '/seller' },
        { label: 'My Packages', group: 'Seller', to: '/seller/products' },
      );
    }

    if (hasPermission('admin:access')) {
      list.push(
        { label: 'Admin Platform Overview', group: 'Admin', to: '/admin', keywords: 'php 8.5 metrics' },
        { label: 'Users & RBAC Roles', group: 'Admin', to: '/admin/users' },
        { label: 'Orders & Refunds', group: 'Admin', to: '/admin/orders' },
        { label: 'Payment Gateways (Encrypted)', group: 'Admin', to: '/admin/payments', keywords: 'stripe bkash nagad' },
        { label: 'Hire Inquiries Inbox', group: 'Admin', to: '/admin/inquiries' },
        { label: 'Site Settings & CV Manager', group: 'Admin', to: '/admin/settings' },
      );
    }

    return list;
  }, [user, hasPermission]);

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
            placeholder="Jump to any page, workspace, or setting..."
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
            filtered.map((item) => (
              <button
                key={item.to}
                type="button"
                onClick={() => {
                  setQuery('');
                  onClose();
                  navigate(item.to);
                }}
                className="flex w-full cursor-pointer items-center justify-between rounded-lg px-3 py-2.5 text-left text-sm text-[var(--text-primary)] transition-colors hover:bg-[var(--bg-subtle)]"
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
