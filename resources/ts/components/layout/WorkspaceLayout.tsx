import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  ArrowLeft,
  BarChart3,
  Bell,
  BellRing,
  BrainCircuit,
  CheckCheck,
  Command,
  CreditCard,
  FileText,
  FolderTree,
  Image as ImageIcon,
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
  Star,
  Sun,
  X,
} from 'lucide-react';
import { BrandMarkIcon } from '@/components/icon/Icons';
import { api } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Breadcrumbs, CommandPalette } from '@/design-system';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';
import type {
  UserNotificationItem,
  UserNotificationsResponse,
  WorkspaceBadges,
  WorkspaceOverviewPayload,
} from '@/types/api';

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
  '/admin/automation': 'AI Brain, Telegram & MCP',
  '/admin/users': 'Users, RBAC & Audit Logs',
  '/admin/orders': 'Orders & Refunds',
  '/admin/reports': 'Revenue Reports',
  '/admin/media': 'Media Gallery',
  '/admin/payments': 'Payment Gateways',
  '/admin/inquiries': 'Hire Inquiries',
  '/admin/reviews': 'Client Reviews & CSAT',
  '/admin/settings': 'Website Builder & Settings',
  '/settings': 'Profile, Sessions & API Tokens',
};

export function WorkspaceLayout() {
  const { user, site, theme, toggleTheme, hasPermission, hasAnyPermission, logout } = useApp();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [notificationsOpen, setNotificationsOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [badges, setBadges] = useState<WorkspaceBadges>({});
  const [liveNotifications, setLiveNotifications] = useState<UserNotificationItem[]>([]);
  const [unreadNotificationsCount, setUnreadNotificationsCount] = useState(0);
  const [popupQueue, setPopupQueue] = useState<UserNotificationItem[]>([]);
  const [browserPerm, setBrowserPerm] = useState<NotificationPermission>(
    typeof window !== 'undefined' && 'Notification' in window ? window.Notification.permission : 'denied',
  );
  const lastSeenNotifIdRef = useRef<number>(0);
  const notifBootstrappedRef = useRef<boolean>(false);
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

  // Real-time 5-second live notifications poll (feeds bell drawer, floating popups & browser OS alerts)
  useEffect(() => {
    if (!user) return;
    let active = true;

    const syncNotifications = async () => {
      try {
        const after = notifBootstrappedRef.current ? lastSeenNotifIdRef.current : 0;
        const query = after > 0 ? `/notifications?after_id=${after}&limit=25` : '/notifications?limit=25';
        const res = await api.get<UserNotificationsResponse>(query);
        if (!active) return;

        setUnreadNotificationsCount(res.unread_count);
        if (res.latest_id > lastSeenNotifIdRef.current) {
          lastSeenNotifIdRef.current = res.latest_id;
        }

        if (!notifBootstrappedRef.current) {
          notifBootstrappedRef.current = true;
          setLiveNotifications(res.data);
          return;
        }

        if (res.data.length > 0) {
          setLiveNotifications((prev) => {
            const seen = new Set(prev.map((p) => p.id));
            const fresh = res.data.filter((item) => !seen.has(item.id));
            return [...fresh, ...prev].slice(0, 40);
          });

          const newest = res.data.slice(0, 3);
          setPopupQueue((prev) => {
            const seen = new Set(prev.map((p) => p.id));
            return [...newest.filter((n) => !seen.has(n.id)), ...prev].slice(0, 3);
          });

          // Trigger native browser push popup when permitted
          if (typeof window !== 'undefined' && 'Notification' in window && window.Notification.permission === 'granted') {
            newest.forEach((n) => {
              try {
                const osNotif = new window.Notification(n.title, {
                  body: n.body,
                  tag: `shamim-notif-${n.id}`,
                });
                osNotif.onclick = () => {
                  window.focus();
                  if (n.action_route) navigate(n.action_route);
                  osNotif.close();
                };
              } catch {
                // Ignore restricted contexts
              }
            });
          }
        }
      } catch {
        // Non-blocking polling
      }
    };

    void syncNotifications();
    const timer = window.setInterval(() => {
      if (document.visibilityState !== 'hidden') {
        void syncNotifications();
      }
    }, 5000);

    return () => {
      active = false;
      window.clearInterval(timer);
    };
  }, [user, navigate]);

  // Auto-dismiss oldest floating popup every 9 seconds
  useEffect(() => {
    if (popupQueue.length === 0) return;
    const t = window.setTimeout(() => {
      setPopupQueue((prev) => prev.slice(0, -1));
    }, 9000);
    return () => window.clearTimeout(t);
  }, [popupQueue]);

  const requestBrowserNotifications = async () => {
    if (typeof window === 'undefined' || !('Notification' in window)) return;
    try {
      const perm = await window.Notification.requestPermission();
      setBrowserPerm(perm);
    } catch {
      // Ignored
    }
  };

  const openNotification = async (item: UserNotificationItem) => {
    setPopupQueue((prev) => prev.filter((p) => p.id !== item.id));
    setNotificationsOpen(false);
    if (!item.is_read) {
      setLiveNotifications((prev) => prev.map((n) => (n.id === item.id ? { ...n, is_read: true } : n)));
      setUnreadNotificationsCount((c) => Math.max(0, c - 1));
      api.post(`/notifications/${item.id}/read`).catch(() => undefined);
    }
    if (item.action_route) {
      navigate(item.action_route);
    }
  };

  const markAllNotificationsRead = async () => {
    setLiveNotifications((prev) => prev.map((n) => ({ ...n, is_read: true })));
    setUnreadNotificationsCount(0);
    try {
      await api.post('/notifications/read-all');
    } catch {
      // Non-blocking
    }
  };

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
      badgeCount: badges.pending_review_products ?? badges.pending_reviews,
    });
  }
  if (hasPermission('sale:view-any')) {
    commerceItems.push({
      to: '/admin/orders',
      label: 'Orders & Refunds',
      icon: Receipt,
      badgeCount: badges.pending_manual_orders,
    });
    commerceItems.push({
      to: '/admin/reports',
      label: 'Revenue Reports',
      icon: BarChart3,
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
    governanceItems.push({ to: '/admin/media', label: 'Media Gallery', icon: ImageIcon });
    governanceItems.push({
      to: '/admin/automation',
      label: 'AI Brain & Telegram',
      icon: BrainCircuit,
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
    governanceItems.push({
      to: '/admin/reviews',
      label: 'Client Reviews',
      icon: Star,
      badgeCount: badges.pending_customer_reviews,
    });
  }
  if (hasPermission('settings:manage')) {
    governanceItems.push({ to: '/admin/settings', label: 'Website Builder & Site', icon: Settings });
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
          <BrandMarkIcon className="h-7 w-7 shrink-0 rounded-md" />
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
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[var(--accent)] font-mono text-xs font-bold text-[var(--accent-fg)]">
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

  const notificationItems = [
    {
      label: 'Manual transfers awaiting verification',
      count: badges.pending_manual_orders ?? 0,
      to: '/admin/orders?status=processing',
      visible: hasPermission('sale:view-any'),
    },
    {
      label: 'Active AI Brain / Telegram handoffs',
      count: badges.active_handoffs ?? 0,
      to: '/admin/automation',
      visible: hasPermission('settings:manage'),
    },
    {
      label: 'Unread hiring & project inquiries',
      count: badges.unread_inquiries ?? 0,
      to: '/admin/inquiries',
      visible: hasPermission('inquiry:manage'),
    },
    {
      label: 'Packages awaiting publication review',
      count: badges.pending_review_products ?? badges.pending_reviews ?? 0,
      to: '/seller/products?scope=review',
      visible: hasAnyPermission('product:manage-any', 'product:review'),
    },
    {
      label: 'Reader comments pending moderation',
      count: badges.pending_comments ?? 0,
      to: '/dashboard/comments',
      visible: hasPermission('comment:moderate'),
    },
  ].filter((n) => n.visible && n.count > 0);

  const totalNotifications = unreadNotificationsCount + notificationItems.reduce((sum, item) => sum + item.count, 0);

  return (
    <div className="flex min-h-screen bg-[var(--bg-canvas)]">
      {/* Desktop Sidebar */}
      <aside className="hidden w-64 shrink-0 border-r border-[var(--border-hairline)] bg-[var(--bg-surface)] lg:block">
        <div className="sticky top-0 h-screen">{sidebarContent}</div>
      </aside>

      {/* Mobile Drawer */}
      {sidebarOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden" role="dialog" aria-modal="true" aria-label="Workspace navigation">
          <div className="df-backdrop-in fixed inset-0 bg-black/50" onClick={() => setSidebarOpen(false)} />
          <aside className="relative z-10 w-68 max-w-[82vw] bg-[var(--bg-surface)] shadow-xl">
            {sidebarContent}
          </aside>
        </div>
      )}

      {/* Slide-Over Notification & Action Queue Drawer */}
      {notificationsOpen && (
        <div
          className="fixed inset-0 z-50 flex justify-end"
          role="dialog"
          aria-modal="true"
          aria-label="Action notifications"
        >
          <div className="df-backdrop-in fixed inset-0 bg-black/45 backdrop-blur-[1px]" onClick={() => setNotificationsOpen(false)} />
          <aside className="df-drawer-in relative z-10 flex h-full w-full max-w-sm flex-col border-l border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl">
            <div className="flex items-center justify-between border-b border-[var(--border-hairline)] px-5 py-4">
              <div className="flex items-center gap-2">
                <Bell className="h-4 w-4 text-[var(--accent)]" />
                <h2 className="text-sm font-bold text-[var(--text-primary)]">Live Notifications &amp; Alerts</h2>
              </div>
              <div className="flex items-center gap-1">
                {unreadNotificationsCount > 0 && (
                  <button
                    type="button"
                    onClick={() => void markAllNotificationsRead()}
                    className="inline-flex cursor-pointer items-center gap-1 rounded-md px-2 py-1 text-[11px] font-medium text-[var(--accent-ink)] hover:bg-[var(--accent-soft)]"
                  >
                    <CheckCheck className="h-3.5 w-3.5" /> Read all
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setNotificationsOpen(false)}
                  aria-label="Close notifications"
                  className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]"
                >
                  <X className="h-4 w-4" />
                </button>
              </div>
            </div>
            <div className="flex-1 space-y-4 overflow-y-auto p-5">
              {typeof window !== 'undefined' && 'Notification' in window && browserPerm === 'default' && (
                <button
                  type="button"
                  onClick={() => void requestBrowserNotifications()}
                  className="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] px-3.5 py-2.5 text-left text-xs font-semibold text-[var(--accent-ink)] transition-opacity hover:opacity-90"
                >
                  <span className="inline-flex items-center gap-2">
                    <BellRing className="h-4 w-4 shrink-0" />
                    Enable Desktop / Mobile Browser Push Popups
                  </span>
                  <span className="font-mono text-[10px]">ALLOW</span>
                </button>
              )}

              {liveNotifications.length > 0 && (
                <div className="space-y-2">
                  <p className="font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
                    Real-Time Feed ({unreadNotificationsCount} unread)
                  </p>
                  {liveNotifications.slice(0, 20).map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      onClick={() => void openNotification(item)}
                      className={`flex w-full cursor-pointer flex-col gap-1 rounded-xl border px-3.5 py-3 text-left transition-colors ${
                        item.is_read
                          ? 'border-[var(--border-hairline)] bg-[var(--bg-canvas)] hover:border-[var(--border-strong)]'
                          : 'border-[var(--accent-border)] bg-[var(--accent-soft)]/50 hover:border-[var(--accent)]'
                      }`}
                    >
                      <div className="flex items-start justify-between gap-2">
                        <span className="text-xs font-semibold text-[var(--text-primary)]">{item.title}</span>
                        {!item.is_read && <span className="mt-1 h-2 w-2 shrink-0 rounded-full bg-[var(--accent)]" />}
                      </div>
                      <p className="line-clamp-2 text-[11px] leading-relaxed text-[var(--text-secondary)]">{item.body}</p>
                      {item.created_at && (
                        <span className="font-mono text-[10px] text-[var(--text-muted)]">
                          {new Date(item.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                        </span>
                      )}
                    </button>
                  ))}
                </div>
              )}

              {notificationItems.length > 0 && (
                <div className="space-y-2">
                  <p className="font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
                    Pending Action Queues
                  </p>
                  {notificationItems.map((item) => (
                    <Link
                      key={item.to}
                      to={item.to}
                      onClick={() => setNotificationsOpen(false)}
                      className="flex items-center justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-4 py-3 text-xs transition-colors hover:border-[var(--accent)]"
                    >
                      <span className="font-medium text-[var(--text-primary)]">{item.label}</span>
                      <Badge tone="amber" className="shrink-0">{item.count}</Badge>
                    </Link>
                  ))}
                </div>
              )}

              {liveNotifications.length === 0 && notificationItems.length === 0 && (
                <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-6 text-center">
                  <p className="text-sm font-semibold text-[var(--text-primary)]">All caught up</p>
                  <p className="mt-1 text-xs text-[var(--text-muted)]">
                    Live chat alerts, hiring inquiries, orders, and reviews will appear here in real time.
                  </p>
                </div>
              )}
            </div>
          </aside>
        </div>
      )}

      {/* Workspace Main */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-2 border-b border-[var(--border-hairline)] bg-[var(--bg-canvas)]/92 px-3.5 backdrop-blur-md sm:px-6 lg:px-8">
          <div className="flex min-w-0 flex-1 items-center gap-2.5">
            <button
              type="button"
              onClick={() => setSidebarOpen(true)}
              aria-label="Open workspace menu"
              aria-expanded={sidebarOpen}
              className="inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--border-strong)] lg:hidden"
            >
              <Menu className="h-4 w-4" />
              <span className="hidden xs:inline sm:inline">Menu</span>
            </button>
            <Breadcrumbs items={breadcrumbs} className="min-w-0 flex-1 truncate whitespace-nowrap" />
          </div>

          <div className="flex shrink-0 items-center gap-1.5 sm:gap-2">
            <button
              type="button"
              onClick={toggleTheme}
              aria-label="Toggle theme"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)] lg:hidden"
            >
              {theme === 'dark' ? <Sun className="h-3.5 w-3.5" /> : <Moon className="h-3.5 w-3.5" />}
            </button>
            <button
              type="button"
              onClick={() => setNotificationsOpen(true)}
              aria-label={`Open notifications (${totalNotifications} pending)`}
              className="relative inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
            >
              <Bell className="h-3.5 w-3.5" />
              {totalNotifications > 0 && (
                <span className="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--accent)] px-1 font-mono text-[9.5px] font-bold tabular-nums text-[var(--accent-fg)]">
                  {totalNotifications > 99 ? '99+' : totalNotifications}
                </span>
              )}
            </button>
            <button
              type="button"
              onClick={() => setPaletteOpen(true)}
              aria-label="Open quick navigation (Ctrl+K)"
              className="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 font-mono text-[11px] text-[var(--text-muted)] transition-colors hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
            >
              <Command className="h-3.5 w-3.5" />
              <span className="hidden sm:inline">Quick Jump</span>
              <kbd className="rounded bg-[var(--bg-subtle)] px-1 text-[10px]">K</kbd>
            </button>
          </div>
        </header>

        <main id="main-content" className="mx-auto w-full min-w-0 max-w-[1440px] flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
          <Outlet />
        </main>
      </div>

      {/* Live Floating Real-Time Popup Notifications */}
      {popupQueue.length > 0 && (
        <div
          className="fixed top-16 right-4 z-50 flex w-full max-w-sm flex-col gap-2.5"
          aria-live="polite"
          aria-label="Live notification popups"
        >
          {popupQueue.map((item) => (
            <div
              key={item.id}
              className={`df-fade-slide rounded-xl border bg-[var(--bg-surface)] p-3.5 shadow-2xl ${
                item.severity === 'urgent'
                  ? 'border-red-500/60'
                  : item.severity === 'warning'
                    ? 'border-amber-500/50'
                    : 'border-[var(--accent-border)]'
              }`}
            >
              <div className="flex items-start justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2">
                  <BellRing className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                  <p className="truncate text-xs font-bold text-[var(--text-primary)]">{item.title}</p>
                </div>
                <button
                  type="button"
                  onClick={() => setPopupQueue((prev) => prev.filter((p) => p.id !== item.id))}
                  aria-label="Dismiss popup"
                  className="cursor-pointer rounded p-0.5 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                >
                  <X className="h-3.5 w-3.5" />
                </button>
              </div>
              <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-[var(--text-secondary)]">{item.body}</p>
              <div className="mt-2.5 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setPopupQueue((prev) => prev.filter((p) => p.id !== item.id))}
                  className="cursor-pointer rounded-md px-2 py-1 text-[11px] font-medium text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                >
                  Dismiss
                </button>
                <button
                  type="button"
                  onClick={() => void openNotification(item)}
                  className="cursor-pointer rounded-md bg-[var(--accent)] px-2.5 py-1 text-[11px] font-semibold text-[var(--accent-fg)] hover:opacity-90"
                >
                  Open &amp; Reply
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} />
    </div>
  );
}
