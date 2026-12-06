import { useState } from 'react';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import {
  ArrowLeft,
  CreditCard,
  FileText,
  FolderTree,
  Inbox,
  KeyRound,
  LayoutDashboard,
  LogOut,
  Menu,
  MessageSquare,
  Moon,
  Package,
  Receipt,
  Settings,
  Shield,
  ShoppingBag,
  Store,
  Sun,
  Terminal,
  Users,
  X,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { Badge, CommandPalette } from '@/design-system';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';

interface NavGroup {
  heading: string;
  items: Array<{ to: string; label: string; icon: React.ComponentType<{ className?: string }>; end?: boolean }>;
}

export function WorkspaceLayout() {
  const { user, site, theme, toggleTheme, hasPermission, logout } = useApp();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const navigate = useNavigate();

  useKeyboardShortcut('k', () => setPaletteOpen((v) => !v), { metaOrCtrl: true });

  if (!user) return null;

  const groups: NavGroup[] = [
    {
      heading: 'Author & Buyer',
      items: [
        { to: '/dashboard', label: 'Overview', icon: LayoutDashboard, end: true },
        { to: '/dashboard/posts', label: 'Articles', icon: FileText },
        ...(hasPermission('comment:moderate') ? [{ to: '/dashboard/comments', label: 'Moderation', icon: MessageSquare }] : []),
        ...(hasPermission('taxonomy:manage') ? [{ to: '/dashboard/taxonomy', label: 'Taxonomy', icon: FolderTree }] : []),
        { to: '/dashboard/orders', label: 'My Orders & Licenses', icon: ShoppingBag },
      ],
    },
  ];

  if (hasPermission('product:create')) {
    groups.push({
      heading: 'Seller Studio',
      items: [
        { to: '/seller', label: 'Seller Overview', icon: Store, end: true },
        { to: '/seller/products', label: 'My Packages', icon: Package },
      ],
    });
  }

  if (hasPermission('admin:access')) {
    groups.push({
      heading: 'Admin Console',
      items: [
        { to: '/admin', label: 'Platform Overview', icon: Shield, end: true },
        { to: '/admin/users', label: 'Users & Roles', icon: Users },
        { to: '/admin/orders', label: 'Orders & Payouts', icon: Receipt },
        { to: '/admin/payments', label: 'Payment Gateways', icon: CreditCard },
        { to: '/admin/inquiries', label: 'Hire Inquiries', icon: Inbox },
        { to: '/admin/settings', label: 'Site & CV Manager', icon: Settings },
      ],
    });
  }

  groups.push({
    heading: 'Account & API',
    items: [
      { to: '/settings', label: 'Profile & API Tokens', icon: KeyRound },
    ],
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
          className="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] lg:hidden"
        >
          <X className="h-4 w-4" />
        </button>
      </div>

      <div className="flex-1 space-y-6 overflow-y-auto px-3 py-5">
        {groups.map((group) => (
          <div key={group.heading}>
            <p className="mb-2 px-2.5 font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
              {group.heading}
            </p>
            <nav className="space-y-0.5">
              {group.items.map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    onClick={() => setSidebarOpen(false)}
                    className={({ isActive }) =>
                      `flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors ${
                        isActive
                          ? 'bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                          : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                      }`
                    }
                  >
                    <Icon className="h-4 w-4 shrink-0" />
                    <span className="truncate">{item.label}</span>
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
            <div className="mt-0.5">
              <Badge tone={user.role === 'admin' ? 'emerald' : user.role === 'seller' ? 'amber' : 'neutral'}>
                {user.role_label}
              </Badge>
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
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <div className="fixed inset-0 bg-black/50" onClick={() => setSidebarOpen(false)} />
          <aside className="relative z-10 w-68 max-w-[82vw] bg-[var(--bg-surface)] shadow-xl">
            {sidebarContent}
          </aside>
        </div>
      )}

      {/* Workspace Main */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between border-b border-[var(--border-hairline)] bg-[var(--bg-canvas)]/90 px-4 backdrop-blur-md lg:hidden">
          <button
            type="button"
            onClick={() => setSidebarOpen(true)}
            className="inline-flex items-center gap-2 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-primary)]"
          >
            <Menu className="h-4 w-4" /> Menu
          </button>
          <span className="font-mono text-xs text-[var(--text-muted)]">{user.role_label} Workspace</span>
        </header>

        <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
          <Outlet />
        </main>
      </div>

      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} />
    </div>
  );
}
