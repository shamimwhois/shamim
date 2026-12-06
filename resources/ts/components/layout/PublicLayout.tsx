import { useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import {
  Command,
  FileDown,
  LayoutDashboard,
  Menu,
  Moon,
  Rss,
  ShoppingCart,
  Sun,
  Terminal,
  X,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { Button, CommandPalette } from '@/design-system';
import { useKeyboardShortcut } from '@/shared/hooks/useAsync';

const navLinks = [
  { to: '/', label: 'Portfolio', end: true },
  { to: '/about', label: 'About' },
  { to: '/resume', label: 'Resume' },
  { to: '/blog', label: 'Blog' },
  { to: '/social', label: 'Social' },
  { to: '/marketplace', label: 'Marketplace' },
];

export function PublicLayout() {
  const { site, user, cartCount, theme, toggleTheme } = useApp();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);

  useKeyboardShortcut('k', () => setPaletteOpen((open) => !open), { metaOrCtrl: true });

  const brandMark = site?.brand_mark ?? 'shamim';
  const brandName = site?.brand_name ?? 'DevFolio';
  const cv = site?.cv_action;

  return (
    <div className="flex min-h-screen flex-col">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-[var(--accent)] focus:px-3 focus:py-2 focus:text-xs focus:font-semibold focus:text-white"
      >
        Skip to content
      </a>

      <header className="no-print sticky top-0 z-40 border-b border-[var(--border-hairline)] bg-[var(--bg-canvas)]/90 backdrop-blur-md">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
          <div className="flex items-center gap-8">
            <Link to="/" className="flex items-center gap-2 font-mono text-sm font-semibold tracking-tight text-[var(--text-primary)]">
              <span className="flex h-7 w-7 items-center justify-center rounded-md bg-[var(--accent)] text-white dark:text-slate-950">
                <Terminal className="h-4 w-4" />
              </span>
              <span>{brandMark}</span>
              <span className="hidden rounded border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-1.5 py-0.5 text-[10px] font-medium text-[var(--text-muted)] sm:inline">
                v3 · PHP {site?.php_version ?? '8.5'}
              </span>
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

            {cv?.visible && (
              cv.mode === 'resume' ? (
                <Link
                  to="/resume"
                  className="hidden items-center gap-1.5 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-primary)] hover:border-[var(--border-strong)] lg:inline-flex"
                >
                  <FileDown className="h-3.5 w-3.5 text-[var(--accent)]" />
                  {cv.label}
                </Link>
              ) : (
                <a
                  href={cv.url}
                  target={cv.external ? '_blank' : undefined}
                  rel={cv.external ? 'noopener noreferrer' : undefined}
                  className="hidden items-center gap-1.5 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-xs font-medium text-[var(--text-primary)] hover:border-[var(--border-strong)] lg:inline-flex"
                >
                  <FileDown className="h-3.5 w-3.5 text-[var(--accent)]" />
                  {cv.label}
                </a>
              )
            )}

            <Link
              to="/cart"
              aria-label="Shopping cart"
              className="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
            >
              <ShoppingCart className="h-4 w-4" />
              {cartCount > 0 && (
                <span className="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--accent)] px-1 font-mono text-[10px] font-bold text-white dark:text-slate-950">
                  {cartCount}
                </span>
              )}
            </Link>

            <button
              type="button"
              onClick={toggleTheme}
              aria-label="Toggle color theme"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]"
            >
              {theme === 'dark' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
            </button>

            {user ? (
              <Link to={user.dashboard_path ?? '/dashboard'}>
                <Button size="sm" variant="primary">
                  <LayoutDashboard className="h-3.5 w-3.5" />
                  <span className="hidden sm:inline">Workspace</span>
                </Button>
              </Link>
            ) : (
              <div className="hidden items-center gap-2 sm:flex">
                <Link to="/login">
                  <Button size="sm" variant="ghost">Sign in</Button>
                </Link>
                <Link to="/register">
                  <Button size="sm" variant="primary">Get started</Button>
                </Link>
              </div>
            )}

            <button
              type="button"
              onClick={() => setMobileOpen((v) => !v)}
              aria-label="Toggle menu"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-primary)] md:hidden"
            >
              {mobileOpen ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}
            </button>
          </div>
        </div>

        {mobileOpen && (
          <div className="border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-3 md:hidden">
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
                  <Link to="/login" onClick={() => setMobileOpen(false)} className="flex-1">
                    <Button variant="secondary" className="w-full">Sign in</Button>
                  </Link>
                  <Link to="/register" onClick={() => setMobileOpen(false)} className="flex-1">
                    <Button variant="primary" className="w-full">Register</Button>
                  </Link>
                </div>
              )}
            </div>
          </div>
        )}
      </header>

      <main id="main-content" className="flex-1">
        <Outlet />
      </main>

      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} />

      <footer className="no-print mt-20 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)]">
        <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 py-10 sm:flex-row sm:items-center sm:px-6">
          <div>
            <p className="font-mono text-sm font-semibold text-[var(--text-primary)]">{brandName}</p>
            <p className="mt-1 text-xs text-[var(--text-muted)]">
              Laravel 13 JSON REST API · PHP {site?.php_version ?? '8.5'} · React 19 + TypeScript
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
            <Link to="/social" className="hover:text-[var(--text-primary)]">Social Hub</Link>
            <Link to="/marketplace" className="hover:text-[var(--text-primary)]">Marketplace</Link>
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
