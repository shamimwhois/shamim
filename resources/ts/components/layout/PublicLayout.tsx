import { useEffect, useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import {
  Bell,
  Command,
  FileDown,
  LayoutDashboard,
  Megaphone,
  Menu,
  Moon,
  Rss,
  ShoppingCart,
  Smartphone,
  Sun,
  X,
} from 'lucide-react';
import { BrandMarkIcon } from '@/components/icon/Icons';
import { useApp } from '@/context/AppContext';
import { ButtonLink, CommandPalette } from '@/design-system';
import { AiAssistantWidget } from '@/components/assistant/AiAssistantWidget';
import {
  FloatingNotificationPopups,
  LiveNotificationDrawer,
  useLiveNotifications,
} from '@/components/notifications/LiveNotificationCenter';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';

/**
 * Executive 5-link public navigation — uncluttered, balanced, and WCAG AA accessible.
 */
const navLinks = [
  { to: '/', label: 'Portfolio', end: true },
  { to: '/about', label: 'About' },
  { to: '/blog', label: 'Writing' },
  { to: '/marketplace', label: 'Marketplace' },
  { to: '/resume', label: 'Resume' },
];

export function PublicLayout() {
  const { site, user, cartCount, theme, toggleTheme } = useApp();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [notificationsOpen, setNotificationsOpen] = useState(false);
  const [bannerDismissed, setBannerDismissed] = useState(false);
  const {
    liveNotifications,
    unreadNotificationsCount,
    popupQueue,
    browserPerm,
    openNotification,
    requestBrowserNotifications,
    markAllNotificationsRead,
    dismissPopup,
  } = useLiveNotifications();

  useKeyboardShortcut('k', () => setPaletteOpen((open) => !open), { metaOrCtrl: true });

  useEffect(() => {
    if (!mobileOpen) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setMobileOpen(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [mobileOpen]);

  const brandMark = site?.brand_mark ?? 'shamim';
  const brandName = site?.brand_name ?? 'Md. Shamim Hossain';
  const cv = site?.cv_action;
  const announcement = site?.announcement;
  const showAnnouncement = Boolean(announcement?.enabled && announcement.text && !bannerDismissed);
  const showCart = Boolean(user) || cartCount > 0;

  const announcementToneClass =
    announcement?.tone === 'amber'
      ? 'border-amber-500/30 bg-[var(--amber-soft)] text-[var(--amber-ink)]'
      : announcement?.tone === 'neutral'
        ? 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-primary)]'
        : 'border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]';

  return (
    <div className="flex min-h-screen flex-col">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-[var(--accent)] focus:px-3 focus:py-2 focus:text-xs focus:font-semibold focus:text-white"
      >
        Skip to content
      </a>

      {showAnnouncement && announcement && (
        <div className={`no-print border-b px-4 py-2 text-xs font-medium ${announcementToneClass}`}>
          <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 sm:px-2">
            <div className="flex min-w-0 flex-1 flex-wrap items-center justify-center gap-x-2.5 gap-y-1 text-center">
              <Megaphone className="h-3.5 w-3.5 shrink-0" />
              <span>{announcement.text}</span>
              {announcement.cta_label && announcement.cta_url && (
                announcement.cta_url.startsWith('/') ? (
                  <Link to={announcement.cta_url} className="font-semibold underline underline-offset-2 hover:opacity-80">
                    {announcement.cta_label} →
                  </Link>
                ) : (
                  <a
                    href={announcement.cta_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="font-semibold underline underline-offset-2 hover:opacity-80"
                  >
                    {announcement.cta_label} →
                  </a>
                )
              )}
            </div>
            <button
              type="button"
              onClick={() => setBannerDismissed(true)}
              aria-label="Dismiss announcement"
              className="shrink-0 cursor-pointer rounded p-1 opacity-75 transition-opacity hover:opacity-100"
            >
              <X className="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      )}

      <header className="no-print sticky top-0 z-40 border-b border-[var(--border-hairline)] bg-[var(--bg-canvas)]/84 backdrop-blur-xl">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
          <div className="flex items-center gap-8">
            <Link to="/" className="flex items-center gap-2 font-mono text-sm font-semibold tracking-tight text-[var(--text-primary)]">
              <BrandMarkIcon className="h-7 w-7 shrink-0 rounded-md" />
              <span>{brandMark}</span>
            </Link>

            <nav className="hidden items-center gap-1 md:flex" aria-label="Main navigation">
              {navLinks.map((item) => (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  className={({ isActive }) =>
                    `rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                      isActive
                        ? 'bg-[var(--bg-subtle)] text-[var(--text-primary)]'
                        : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]/70 hover:text-[var(--text-primary)]'
                    }`
                  }
                >
                  {item.label}
                </NavLink>
              ))}
            </nav>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setPaletteOpen(true)}
              aria-label="Open quick navigation (Ctrl+K)"
              className="hidden h-9 cursor-pointer items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 font-mono text-[11px] text-[var(--text-muted)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)] xl:inline-flex"
            >
              <Command className="h-3.5 w-3.5" />K
            </button>

            {showCart && (
              <Link
                to="/cart"
                aria-label={`Shopping cart${cartCount > 0 ? ` (${cartCount} items)` : ''}`}
                className="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
              >
                <ShoppingCart className="h-4 w-4" />
                {cartCount > 0 && (
                  <span className="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--accent)] px-1 font-mono text-[10px] font-bold text-[var(--accent-fg)]">
                    {cartCount}
                  </span>
                )}
              </Link>
            )}

            <button
              type="button"
              onClick={toggleTheme}
              aria-label={theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'}
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
            >
              {theme === 'dark' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
            </button>

            <Link
              to="/download"
              aria-label="Download Android App (APK)"
              title="Download ShamimStack Android App (APK)"
              className="hidden h-9 w-9 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--accent)] hover:border-[var(--accent-border)] hover:bg-[var(--accent-soft)] md:inline-flex"
            >
              <Smartphone className="h-4 w-4" />
            </Link>

            {user && (
              <button
                type="button"
                onClick={() => setNotificationsOpen(true)}
                aria-label={`Open notifications (${unreadNotificationsCount} unread)`}
                className="relative inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
              >
                <Bell className="h-4 w-4" />
                {unreadNotificationsCount > 0 && (
                  <span className="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--accent)] px-1 font-mono text-[9.5px] font-bold tabular-nums text-[var(--accent-fg)]">
                    {unreadNotificationsCount > 99 ? '99+' : unreadNotificationsCount}
                  </span>
                )}
              </button>
            )}

            {cv?.visible && !user && (
              cv.mode === 'resume' ? (
                <ButtonLink to="/resume" size="sm" variant="primary" className="hidden lg:inline-flex">
                  <FileDown className="h-3.5 w-3.5" /> {cv.label}
                </ButtonLink>
              ) : (
                <ButtonLink href={cv.url} external={cv.external} size="sm" variant="primary" className="hidden lg:inline-flex">
                  <FileDown className="h-3.5 w-3.5" /> {cv.label}
                </ButtonLink>
              )
            )}

            {user ? (
              <ButtonLink to={user.dashboard_path ?? '/dashboard'} size="sm" variant="primary">
                <LayoutDashboard className="h-3.5 w-3.5" />
                <span className="hidden sm:inline">Workspace</span>
              </ButtonLink>
            ) : (
              <ButtonLink to="/login" size="sm" variant="ghost" className="hidden sm:inline-flex">
                Sign in
              </ButtonLink>
            )}

            <button
              type="button"
              onClick={() => setMobileOpen((v) => !v)}
              aria-label={mobileOpen ? 'Close menu' : 'Open menu'}
              aria-expanded={mobileOpen}
              aria-controls="mobile-public-nav"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-primary)] md:hidden"
            >
              {mobileOpen ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}
            </button>
          </div>
        </div>

        {mobileOpen && (
          <div id="mobile-public-nav" className="border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-3 md:hidden">
            <div className="flex flex-col gap-1">
              {navLinks.map((item) => (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  onClick={() => setMobileOpen(false)}
                  className={({ isActive }) =>
                    `rounded-md px-3 py-2 text-sm font-medium ${
                      isActive ? 'bg-[var(--bg-subtle)] text-[var(--text-primary)]' : 'text-[var(--text-secondary)]'
                    }`
                  }
                >
                  {item.label}
                </NavLink>
              ))}
              <NavLink
                to="/download"
                onClick={() => setMobileOpen(false)}
                className={({ isActive }) =>
                  `inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium ${
                    isActive ? 'bg-[var(--bg-subtle)] text-[var(--text-primary)]' : 'text-[var(--accent)]'
                  }`
                }
              >
                <Smartphone className="h-4 w-4" />
                Android App (APK)
              </NavLink>
              {cv?.visible && (
                cv.mode === 'resume' ? (
                  <Link
                    to="/resume"
                    onClick={() => setMobileOpen(false)}
                    className="inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-[var(--accent)]"
                  >
                    <FileDown className="h-4 w-4" />
                    {cv.label}
                  </Link>
                ) : (
                  <a
                    href={cv.url}
                    target={cv.external ? '_blank' : undefined}
                    rel={cv.external ? 'noopener noreferrer' : undefined}
                    onClick={() => setMobileOpen(false)}
                    className="inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-[var(--accent)]"
                  >
                    <FileDown className="h-4 w-4" />
                    {cv.label}
                  </a>
                )
              )}
              {!user && (
                <div className="mt-2 flex gap-2 border-t border-[var(--border-hairline)] pt-3">
                  <ButtonLink to="/login" onClick={() => setMobileOpen(false)} variant="secondary" className="flex-1">
                    Sign in
                  </ButtonLink>
                  <ButtonLink to="/register" onClick={() => setMobileOpen(false)} variant="primary" className="flex-1">
                    Register
                  </ButtonLink>
                </div>
              )}
            </div>
          </div>
        )}
      </header>

      <main id="main-content" className="flex-1">
        <Outlet />
      </main>

      <AiAssistantWidget />
      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} />

      {user && (
        <>
          <LiveNotificationDrawer
            open={notificationsOpen}
            onClose={() => setNotificationsOpen(false)}
            liveNotifications={liveNotifications}
            unreadCount={unreadNotificationsCount}
            browserPerm={browserPerm}
            onOpenItem={(item) => void openNotification(item, () => setNotificationsOpen(false))}
            onMarkAllRead={() => void markAllNotificationsRead()}
            onEnableBrowserAlerts={() => void requestBrowserNotifications()}
          />
          <FloatingNotificationPopups
            items={popupQueue}
            onOpen={(item) => void openNotification(item)}
            onDismiss={dismissPopup}
          />
        </>
      )}

      <footer className="no-print mt-20 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)]/80">
        <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 pt-10 pb-24 sm:flex-row sm:items-center sm:px-6 md:pb-10">
          <div>
            <p className="font-mono text-sm font-semibold text-[var(--text-primary)]">{brandName}</p>
            <p className="mt-1 text-xs text-[var(--text-muted)]">
              shamimstack.com · Laravel 13 JSON REST API &amp; MCP · PHP {site?.php_version ?? '8.5'} · React 19 + TypeScript
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-4 text-xs font-medium text-[var(--text-secondary)]">
            <Link to="/resume" className="hover:text-[var(--text-primary)]">Resume</Link>
            {cv?.visible && cv.mode !== 'resume' && (
              <a
                href={cv.url}
                target={cv.external ? '_blank' : undefined}
                rel={cv.external ? 'noopener noreferrer' : undefined}
                className="inline-flex items-center gap-1 text-[var(--accent)] hover:underline"
              >
                <FileDown className="h-3.5 w-3.5" /> {cv.label}
              </a>
            )}
            <Link to="/blog" className="hover:text-[var(--text-primary)]">Writing</Link>
            <Link to="/reviews" className="hover:text-[var(--text-primary)]">Client Reviews</Link>
            <Link to="/social" className="hover:text-[var(--text-primary)]">Social Hub</Link>
            <Link to="/marketplace" className="hover:text-[var(--text-primary)]">Marketplace</Link>
            <Link to="/download" className="inline-flex items-center gap-1 text-[var(--accent)] hover:underline">
              <Smartphone className="h-3.5 w-3.5" /> Android App
            </Link>
            <Link to="/privacy" className="hover:text-[var(--text-primary)]">Privacy</Link>
            <a href="/api/v1/health" target="_blank" rel="noopener noreferrer" className="font-mono hover:text-[var(--accent)]">
              /api/v1/health
            </a>
            <a href="/feed.xml" className="inline-flex items-center gap-1 hover:text-[var(--accent)]">
              <Rss className="h-3.5 w-3.5" /> RSS
            </a>
          </div>
        </div>
      </footer>
    </div>
  );
}
