import { useCallback, useEffect, useState } from 'react';
import { api, ApiError } from '@/shared/api/client';

/**
 * AbortController-safe JSON resource loader that prevents race conditions on rapid filter/route changes.
 */
export function useResource<T>(path: string | null) {
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState(Boolean(path));
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);

  const reload = useCallback(() => setTick((n) => n + 1), []);

  useEffect(() => {
    if (!path) {
      setLoading(false);
      return;
    }

    const controller = new AbortController();
    setLoading(true);
    setError(null);

    api
      .get<T>(path, controller.signal)
      .then((res) => setData(res))
      .catch((err: unknown) => {
        if (err instanceof DOMException && err.name === 'AbortError') return;
        setError(err instanceof ApiError ? err.firstError() : 'Failed to load data.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    return () => controller.abort();
  }, [path, tick]);

  return { data, setData, loading, error, reload };
}

export function useDebouncedValue<T>(value: T, delayMs = 250): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const id = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(id);
  }, [value, delayMs]);

  return debounced;
}

export function usePageMeta(title: string, description?: string, brand = 'Md. Shamim Hossain') {
  useEffect(() => {
    const previousTitle = document.title;
    const resolvedBrand = document.documentElement.dataset.brandName || brand;
    document.title = title ? `${title} · ${resolvedBrand}` : resolvedBrand;

    if (description) {
      let meta = document.querySelector<HTMLMetaElement>('meta[name="description"]');
      if (!meta) {
        meta = document.createElement('meta');
        meta.name = 'description';
        document.head.appendChild(meta);
      }
      meta.content = description;
    }

    const canonical = document.querySelector<HTMLLinkElement>('link[rel="canonical"]');
    if (canonical && typeof window !== 'undefined') {
      canonical.href = `${window.location.origin}${window.location.pathname}`;
    }

    return () => {
      document.title = previousTitle;
    };
  }, [title, description, brand]);
}

export function useDocumentTitle(title: string, description?: string) {
  usePageMeta(title, description);
}

export function useKeyboardShortcut(key: string, onTrigger: () => void, opts: { metaOrCtrl?: boolean } = {}) {
  useEffect(() => {
    const handler = (event: KeyboardEvent) => {
      const mod = opts.metaOrCtrl ? event.metaKey || event.ctrlKey : true;
      if (mod && event.key.toLowerCase() === key.toLowerCase()) {
        event.preventDefault();
        onTrigger();
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [key, onTrigger, opts.metaOrCtrl]);
}
