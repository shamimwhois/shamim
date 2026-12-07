import { useEffect, useMemo, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  ArrowLeft,
  Bot,
  Command,
  CreditCard,
  FileText,
  FolderTree,
  Inbox,
  KeyRound,
  Layers,
  LayoutDashboard,
  LogOut,
  Menu,
  MessageSquare,
  Moon,
  Package,
  Receipt,
  Settings,
  ShieldCheck,
  ShoppingBag,
  Sun,
  Terminal,
  X,
} from 'lucide-react';
import { api } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Breadcrumbs, CommandPalette } from '@/design-system';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';
import type { WorkspaceBadges, WorkspaceOverviewPayload } from '@/types/api';

interface NavGroup {
  heading: string;
  items: Array<{
    to: string;
    label: string;
    icon: React.ComponentType<{ className?: string }>;
    end?: boolean;
    badgeCount?: number;
  }>;
}

const ROUTE_LABELS: Record<string, string> = {
  '/dashboard': 'Workspace Hub',
  '/dashboard/posts': 'Articles',
  '/dashboard/posts/new': 'New Article',
  '/dashboard/comments': 'Comment Moderation',
  '/dashboard/taxonomy': 'Categories & Tags',
  '/dashboard/orders': 'My Orders & Licenses',
  '/seller': 'Workspace Hub',
  '/seller/products': 'Packages & Review Queue',
  '/seller/products/new': 'Create Package',
  '/admin': 'Workspace Hub',
  '/admin/portfolio': 'Portfolio & SEO CMS',
  '/admin/automation': 'AI Concierge, Telegram & MCP',
  '/admin/users': 'Users, RBAC & Audit Logs',
  '/admin/orders': 'Orders & Refunds',
  '/admin/payments': 'Payment Gateways',
  '/admin/inquiries': 'Hire Inquiries',
  '/admin/settings': 'Site & CV Manager',
  '/settings': 'Profile, Sessions & API Tokens',
};

export function WorkspaceLayout() {
  const { user, site, theme, toggleTheme, hasPermission, hasAnyPermission, logout } = useApp();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [badges, setBadges] = useState<WorkspaceBadges>({});
  const navigate = useNavigate();
  const location = useLocation();

  useKeyboardShortcut('k', () => setPaletteOpen((v) => !v), { metaOrCtrl: true });

  useEffect(() => {
    if (!user) return;
    let active = true;
    api
      .get<WorkspaceOverviewPayload>('/workspace/overview')
      .then((res) => {
        if (active && res.badges) setBadges(res.badges);
      })
      .catch(() => {
        // Non-blocking badge telemetry
      });
    return () => {
      active = false;
    };
  }, [user, location.pathname]);

  useEffect(() => {
    if (!sidebarOpen) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setSidebarOpen(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [sidebarOpen]);

  const breadcrumbs = useMemo(() => {
    const exact = ROUTE_LABELS[location.pathname];
    if (location.pathname === '/dashboard' || location.pathname === '/admin' || location.pathname === '/seller') {
      return [{ label: 'Workspace Hub' }];
    }
    if (exact) {
      return [{ label: 'Workspace', to: '/dashboard' }, { label: exact }];
    }
    if (location.pathname.includes('/dashboard/posts/') && location.pathname.endsWith('/edit')) {
      return [
        { label: 'Workspace', to: '/dashboard' },
        { label: 'Articles', to: '/dashboard/posts' },
        { label: 'Edit Article' },
      ];
    }
    if (location.pathname.includes('/seller/products/') && location.pathname.endsWith('/edit')) {
      return [
        { label: 'Workspace', to: '/dashboard' },
        { label: 'Packages', to: '/seller/products' },
        { label: 'Edit Package' },
      ];
    }
    return [{ label: 'Workspace', to: '/dashboard' }];
  }, [location.pathname]);

  if (!user) return null;

  const groups: NavGroup[] = [
    {
      heading: 'Workspace',
      items: [
        { to: '/dashboard', label: 'Unified Hub', icon: LayoutDashboard, end: true },
        { to: '/dashboard/orders', label: 'My Orders & Licenses', icon: ShoppingBag },
      ],
    },
  ];

  const publishingItems: NavGroup['items'] = [];
  if (hasAnyPermission('post:create', 'post:update-own', 'post:update-any')) {
    publishingItems.push({ to: '/dashboard/posts', label: 'Articles', icon: FileText });
  }
  if (hasPermission('comment:moderate')) {
    publishingItems.push({
      to: '/dashboard/comments',
      label: 'Moderation',
      icon: MessageSquare,
      badgeCount: badges.pending_comments,
    });
  }
  if (hasPermission('taxonomy:manage')) {
    publishingItems.push({ to: '/dashboard/taxonomy', label: 'Taxonomy', icon: FolderTree });
  }
  if (publishingItems.length > 0) {
    groups.push({ heading: 'Publishing', items: publishingItems });
  }

  const commerceItems: NavGroup['items'] = [];
  if (hasAnyPermission('product:create', 'product:manage-any', 'product:review')) {
    commerceItems.push({
      to: '/seller/products',
      label: hasAnyPermission('product:manage-any', 'product:review') ? 'Packages & Review' : 'My Packages',
      icon: Package,
      badgeCount: badges.pending_review_products,
    });
  }
  if (hasPermission('sale:view-any')) {
    commerceItems.push({
      to: '/admin/orders',
      label: 'Orders & Refunds',
      icon: Receipt,
      badgeCount: badges.pending_manual_orders,
    });
  }
  if (hasPermission('payment:configure')) {
    commerceItems.push({ to: '/admin/payments', label: 'Payment Gateways', icon: CreditCard });
  }
  if (commerceItems.length > 0) {
    groups.push({ heading: 'Store & Operations', items: commerceItems });
  }

  const governanceItems: NavGroup['items'] = [];
  if (hasPermission('settings:manage')) {
    governanceItems.push({ to: '/admin/portfolio', label: 'Portfolio & SEO CMS', icon: Layers });
    governanceItems.push({
      to: '/admin/automation',
      label: 'AI & Telegram',
      icon: Bot,
      badgeCount: badges.active_handoffs,
    });
  }
  if (hasAnyPermission('user:manage', 'role:manage')) {
    governanceItems.push({ to: '/admin/users', label: 'Users & Permissions', icon: ShieldCheck });
  }
  if (hasPermission('inquiry:manage')) {
    governanceItems.push({
      to: '/admin/inquiries',
      label: 'Hire Inquiries',
      icon: Inbox,
      badgeCount: badges.unread_inquiries,
    });
  }
  if (hasPermission('settings:manage')) {
    governanceItems.push({ to: '/admin/settings', label: 'Site & CV Manager', icon: Settings });
  }
  if (governanceItems.length > 0) {
    groups.push({ heading: 'Governance & Automation', items: governanceItems });
  }

  groups.push({
    heading: 'Account & API',
    items: [{ to: '/settings', label: 'Profile & API Tokens', icon: KeyRound }],
  });

  const handleLogout = async () => {
    await logout();
    navigate('/');
  };

  const sidebarContent = (
    <div className="flex h-full flex-col">
      <div className="flex h-16 items-center justify-between border-b border-[var(--border-hairline)] px-4">
        <Link to="/" className="flex items-center gap-2 font-mono text-sm font-semibold text-[var(--text-primary)]">
          <span className="flex h-7 w-7 items-center justify-center rounded-md bg-[var(--accent)] text-white dark:text-slate-950">
            <Terminal className="h-4 w-4" />
          </span>
          <span>{site?.brand_mark ?? 'shamim'}</span>
        </Link>
        <button
          type="button"
          onClick={() => setSidebarOpen(false)}
          aria-label="Close navigation menu"
          className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] lg:hidden"
        >
          <X className="h-4 w-4" />
        </button>
      </div>

      <div className="flex-1 space-y-5 overflow-y-auto px-3 py-5">
        {groups.map((group) => (
          <div key={group.heading}>
            <p className="mb-2 px-2.5 font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
              {group.heading}
            </p>
            <nav className="space-y-0.5" aria-label={group.heading}>
              {group.items.map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    onClick={() => setSidebarOpen(false)}
                    className={({ isActive }) =>
                      `flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors ${
                        isActive
                          ? 'bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                          : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                      }`
                    }
                  >
                    <span className="flex items-center gap-2.5 min-w-0">
                      <Icon className="h-4 w-4 shrink-0" />
                      <span className="truncate">{item.label}</span>
                    </span>
                    {typeof item.badgeCount === 'number' && item.badgeCount > 0 && (
                      <span className="rounded-full bg-[var(--amber-soft)] px-1.5 py-0.5 font-mono text-[10px] font-bold text-[var(--amber-ink)]">
                        {item.badgeCount}
                      </span>
                    )}
                  </NavLink>
                );
              })}
            </nav>
          </div>
        ))}
      </div>

      <div className="border-t border-[var(--border-hairline)] p-3">
        <div className="mb-3 flex items-center gap-2.5 rounded-lg bg-[var(--bg-subtle)] p-2.5">
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[var(--accent)] font-mono text-xs font-bold text-white dark:text-slate-950">
            {user.initials}
          </div>
          <div className="min-w-0 flex-1">
            <p className="truncate text-xs font-semibold text-[var(--text-primary)]">{user.name}</p>
            <div className="mt-0.5 flex items-center gap-1.5">
              <Badge tone={user.role === 'admin' ? 'emerald' : user.role === 'seller' ? 'amber' : 'neutral'}>
                {user.role_label}
              </Badge>
              <span className="font-mono text-[10px] text-[var(--text-muted)]">
                {user.permissions?.length ?? 0} perms
              </span>
            </div>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <Link
            to="/"
            className="flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-[var(--border-hairline)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]"
          >
            <ArrowLeft className="h-3.5 w-3.5" /> Public Site
          </Link>
          <button
            type="button"
            onClick={toggleTheme}
            aria-label="Toggle theme"
            className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]"
          >
            {theme === 'dark' ? <Sun className="h-3.5 w-3.5" /> : <Moon className="h-3.5 w-3.5" />}
          </button>
          <button
            type="button"
            onClick={() => void handleLogout()}
            aria-label="Sign out"
            className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:border-red-500/40 hover:text-[var(--danger-ink)]"
          >
            <LogOut className="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div className="flex min-h-screen bg-[var(--bg-canvas)]">
      {/* Desktop Sidebar */}
      <aside className="hidden w-64 shrink-0 border-r border-[var(--border-hairline)] bg-[var(--bg-surface)] lg:block">
        <div className="sticky top-0 h-screen">{sidebarContent}</div>
      </aside>

      {/* Mobile Drawer */}
      {sidebarOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden" role="dialog" aria-modal="true" aria-label="Workspace navigation">
          <div className="fixed inset-0 bg-black/50" onClick={() => setSidebarOpen(false)} />
          <aside className="relative z-10 w-68 max-w-[82vw] bg-[var(--bg-surface)] shadow-xl">
            {sidebarContent}
          </aside>
        </div>
      )}

      {/* Workspace Main */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-[var(--border-hairline)] bg-[var(--bg-canvas)]/90 px-4 backdrop-blur-md sm:px-6">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              onClick={() => setSidebarOpen(true)}
              aria-label="Open workspace menu"
              aria-expanded={sidebarOpen}
              className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-primary)] lg:hidden"
            >
              <Menu className="h-4 w-4" /> Menu
            </button>
            <Breadcrumbs items={breadcrumbs} className="truncate" />
          </div>

          <button
            type="button"
            onClick={() => setPaletteOpen(true)}
            aria-label="Open quick navigation (Ctrl+K)"
            className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 font-mono text-[11px] text-[var(--text-muted)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
          >
            <Command className="h-3.5 w-3.5" />
            <span className="hidden sm:inline">Quick Jump</span>
            <kbd className="rounded bg-[var(--bg-subtle)] px-1 text-[10px]">K</kbd>
          </button>
        </header>

        <main id="main-content" className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
          <Outlet />
        </main>
      </div>

      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} />
    </div>
  );
}
