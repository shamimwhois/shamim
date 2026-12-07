import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { X } from 'lucide-react';
import { api } from '@/shared/api/client';
import type {
  AssistantCapabilities,
  AuthUser,
  BootstrapPayload,
  SiteAppearanceConfig,
  SiteConfig,
} from '@/types/api';

type ThemeMode = 'light' | 'dark';

export const DEFAULT_SITE_APPEARANCE: SiteAppearanceConfig = {
  layout_preset: 'patch-bay-studio',
  theme_preset: 'autonomous-emerald',
  radius: 'balanced',
  background_grid: 'on',
  hero_image_url: '/images/darkmode.webp',
  sections: {
    show_patch_bay: true,
    show_ai_brain_explainer: true,
    show_why_hire: true,
    show_impact_blueprint: true,
    show_standards: true,
    show_projects: true,
    show_ecosystem: true,
    show_capabilities: true,
    show_packages: true,
    show_articles: true,
    show_reviews: true,
    show_faq: true,
    show_hire_form: true,
  },
};

interface Toast {
  id: number;
  kind: 'success' | 'error' | 'info';
  text: string;
}

export interface AiBrainLaunchOptions {
  mode?: 'general' | 'discovery' | 'intake' | 'support' | 'hiring';
  locale?: 'en' | 'bn';
  prompt?: string;
  nonce: number;
}

interface AppContextValue {
  loading: boolean;
  site: SiteConfig | null;
  appearance: SiteAppearanceConfig;
  isPreviewingAppearance: boolean;
  setPreviewAppearance: (next: SiteAppearanceConfig | null) => void;
  user: AuthUser | null;
  assistant: AssistantCapabilities | null;
  assistantLaunch: AiBrainLaunchOptions | null;
  openAiBrain: (options?: Omit<AiBrainLaunchOptions, 'nonce'>) => void;
  cartCount: number;
  enabledGatewaysCount: number;
  theme: ThemeMode;
  toggleTheme: () => void;
  setTheme: (mode: ThemeMode) => void;
  refreshBootstrap: () => Promise<void>;
  setUser: React.Dispatch<React.SetStateAction<AuthUser | null>>;
  setCartCount: React.Dispatch<React.SetStateAction<number>>;
  hasPermission: (permission: string) => boolean;
  hasAnyPermission: (...permissions: string[]) => boolean;
  clearSession: () => void;
  logout: () => Promise<void>;
  notify: (text: string, kind?: Toast['kind']) => void;
}

const AppContext = createContext<AppContextValue | null>(null);

export function AppProvider({ children }: { children: React.ReactNode }) {
  const [loading, setLoading] = useState(true);
  const [site, setSite] = useState<SiteConfig | null>(null);
  const [previewAppearance, setPreviewAppearanceState] = useState<SiteAppearanceConfig | null>(null);
  const [user, setUser] = useState<AuthUser | null>(null);
  const [assistant, setAssistant] = useState<AssistantCapabilities | null>(null);
  const [assistantLaunch, setAssistantLaunch] = useState<AiBrainLaunchOptions | null>(null);
  const [cartCount, setCartCount] = useState(0);
  const [enabledGatewaysCount, setEnabledGatewaysCount] = useState(0);
  const [toasts, setToasts] = useState<Toast[]>([]);
  const [theme, setThemeState] = useState<ThemeMode>(() => {
    const stored = localStorage.getItem('devfolio_theme');
    if (stored === 'light' || stored === 'dark') return stored;
    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
  });

  const appearance = useMemo<SiteAppearanceConfig>(
    () => previewAppearance ?? site?.appearance ?? DEFAULT_SITE_APPEARANCE,
    [previewAppearance, site?.appearance],
  );

  // Synchronize orthogonal dual-axis visual tokens on <html> without flash
  useEffect(() => {
    const root = document.documentElement;
    root.classList.add('theme-switching');
    root.dataset.theme = appearance.theme_preset;
    root.dataset.radius = appearance.radius;
    root.dataset.grid = appearance.background_grid;
    const raf1 = window.requestAnimationFrame(() => {
      window.requestAnimationFrame(() => {
        root.classList.remove('theme-switching');
      });
    });
    return () => window.cancelAnimationFrame(raf1);
  }, [appearance.theme_preset, appearance.radius, appearance.background_grid]);

  const setPreviewAppearance = useCallback((next: SiteAppearanceConfig | null) => {
    setPreviewAppearanceState(next);
  }, []);

  const openAiBrain = useCallback((options?: Omit<AiBrainLaunchOptions, 'nonce'>) => {
    setAssistantLaunch({
      mode: options?.mode,
      locale: options?.locale,
      prompt: options?.prompt,
      nonce: Date.now() + Math.floor(Math.random() * 1000),
    });
  }, []);

  const applyTheme = useCallback((mode: ThemeMode) => {
    const root = document.documentElement;
    root.classList.add('theme-switching');
    setThemeState(mode);
    localStorage.setItem('devfolio_theme', mode);
    root.classList.toggle('dark', mode === 'dark');
    root.setAttribute('theme-mode', mode);
    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(() => {
        root.classList.remove('theme-switching');
      });
    });
  }, []);

  const toggleTheme = useCallback(() => {
    applyTheme(theme === 'dark' ? 'light' : 'dark');
  }, [applyTheme, theme]);

  const dismissToast = useCallback((id: number) => {
    setToasts((prev) => prev.filter((item) => item.id !== id));
  }, []);

  const notify = useCallback((text: string, kind: Toast['kind'] = 'success') => {
    const id = Date.now() + Math.floor(Math.random() * 1000);
    setToasts((prev) => [...prev, { id, kind, text }]);
    window.setTimeout(() => {
      setToasts((prev) => prev.filter((item) => item.id !== id));
    }, 4500);
  }, []);

  const refreshBootstrap = useCallback(async () => {
    try {
      const data = await api.get<BootstrapPayload>('/bootstrap');
      setSite(data.site);
      setUser(data.user);
      setCartCount(data.cart_count);
      setEnabledGatewaysCount(data.enabled_gateways_count);
      setAssistant(data.assistant ?? null);
      if (data.site?.brand_name) {
        document.documentElement.dataset.brandName = data.site.brand_name;
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refreshBootstrap();
  }, [refreshBootstrap]);

  const hasPermission = useCallback(
    (permission: string): boolean => {
      if (!user) return false;
      return user.permissions?.includes(permission) ?? false;
    },
    [user],
  );

  const hasAnyPermission = useCallback(
    (...permissions: string[]): boolean => permissions.some((perm) => hasPermission(perm)),
    [hasPermission],
  );

  const clearSession = useCallback(() => {
    setUser(null);
    setCartCount(0);
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // Session may already be expired server-side; still clear client state cleanly.
    } finally {
      clearSession();
      notify('Signed out.', 'info');
    }
  }, [clearSession, notify]);

  return (
    <AppContext.Provider
      value={{
        loading,
        site,
        appearance,
        isPreviewingAppearance: previewAppearance !== null,
        setPreviewAppearance,
        user,
        assistant,
        assistantLaunch,
        openAiBrain,
        cartCount,
        enabledGatewaysCount,
        theme,
        toggleTheme,
        setTheme: applyTheme,
        refreshBootstrap,
        setUser,
        setCartCount,
        hasPermission,
        hasAnyPermission,
        clearSession,
        logout,
        notify,
      }}
    >
      {children}
      <div className="no-print fixed right-4 bottom-4 z-50 flex max-w-sm flex-col gap-2" aria-live="polite">
        {toasts.map((toast) => (
          <div
            key={toast.id}
            role="status"
            className="df-card df-toast-in flex items-center justify-between gap-2.5 px-4 py-3 text-sm font-medium shadow-lg"
            style={{
              borderColor:
                toast.kind === 'error'
                  ? 'var(--danger-ink)'
                  : toast.kind === 'success'
                    ? 'var(--accent)'
                    : 'var(--border-strong)',
            }}
          >
            <div className="flex items-center gap-2.5">
              <span
                className="h-2 w-2 shrink-0 rounded-full"
                style={{
                  backgroundColor:
                    toast.kind === 'error'
                      ? 'var(--danger-ink)'
                      : toast.kind === 'success'
                        ? 'var(--accent)'
                        : 'var(--text-muted)',
                }}
              />
              <span>{toast.text}</span>
            </div>
            <button
              type="button"
              onClick={() => dismissToast(toast.id)}
              aria-label="Dismiss notification"
              className="cursor-pointer rounded p-0.5 text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]"
            >
              <X className="h-3.5 w-3.5" />
            </button>
          </div>
        ))}
      </div>
    </AppContext.Provider>
  );
}

export function useApp(): AppContextValue {
  const ctx = useContext(AppContext);
  if (!ctx) throw new Error('useApp must be used inside AppProvider');
  return ctx;
}
