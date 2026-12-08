import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Bell, BellRing, CheckCheck, X } from 'lucide-react';
import { api } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge } from '@/design-system';
import type { UserNotificationItem, UserNotificationsResponse } from '@/types/api';

export interface PendingQueueItem {
  label: string;
  count: number;
  to: string;
}

export function resolveNotificationDestination(item: UserNotificationItem, isAdmin: boolean): string | null {
  const payload = item.action_payload ?? {};
  const convId = typeof payload.conversation_public_id === 'string' ? payload.conversation_public_id.trim() : '';
  const section = typeof payload.workspace_section === 'string' ? payload.workspace_section.trim() : '';

  if (isAdmin && (convId !== '' || section === 'inbox' || item.action_route === '/admin/automation')) {
    const params = new URLSearchParams({ tab: 'inbox' });
    if (convId !== '') params.set('conversation', convId);
    return `/admin/automation?${params.toString()}`;
  }

  return item.action_route || null;
}

export function useLiveNotifications() {
  const { user, openAiBrain } = useApp();
  const navigate = useNavigate();
  const [liveNotifications, setLiveNotifications] = useState<UserNotificationItem[]>([]);
  const [unreadNotificationsCount, setUnreadNotificationsCount] = useState(0);
  const [popupQueue, setPopupQueue] = useState<UserNotificationItem[]>([]);
  const [browserPerm, setBrowserPerm] = useState<NotificationPermission>(
    typeof window !== 'undefined' && 'Notification' in window ? window.Notification.permission : 'denied',
  );
  const lastSeenNotifIdRef = useRef<number>(0);
  const notifBootstrappedRef = useRef<boolean>(false);

  const isAdmin = Boolean(user && (user.role === 'admin' || user.permissions?.includes('admin:access')));

  const openNotification = useCallback(
    async (item: UserNotificationItem, onAfterOpen?: () => void) => {
      setPopupQueue((prev) => prev.filter((p) => p.id !== item.id));
      onAfterOpen?.();

      if (!item.is_read) {
        setLiveNotifications((prev) => prev.map((n) => (n.id === item.id ? { ...n, is_read: true } : n)));
        setUnreadNotificationsCount((c) => Math.max(0, c - 1));
        api.post(`/notifications/${item.id}/read`).catch(() => undefined);
      }

      if (item.type === 'admin_reply' && !isAdmin) {
        openAiBrain({ mode: 'support' });
        return;
      }

      const dest = resolveNotificationDestination(item, isAdmin);
      if (dest) {
        navigate(dest);
      }
    },
    [isAdmin, navigate, openAiBrain],
  );

  useEffect(() => {
    if (!user) {
      setLiveNotifications([]);
      setUnreadNotificationsCount(0);
      setPopupQueue([]);
      lastSeenNotifIdRef.current = 0;
      notifBootstrappedRef.current = false;
      return;
    }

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

          if (typeof window !== 'undefined' && 'Notification' in window && window.Notification.permission === 'granted') {
            newest.forEach((n) => {
              try {
                const osNotif = new window.Notification(n.title, {
                  body: n.body,
                  tag: `shamim-notif-${n.id}`,
                });
                osNotif.onclick = () => {
                  window.focus();
                  void openNotification(n);
                  osNotif.close();
                };
              } catch {
                // Ignore restricted contexts
              }
            });
          }
        }
      } catch {
        // Non-blocking background poll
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
  }, [user, openNotification]);

  useEffect(() => {
    if (popupQueue.length === 0) return;
    const t = window.setTimeout(() => {
      setPopupQueue((prev) => prev.slice(0, -1));
    }, 9000);
    return () => window.clearTimeout(t);
  }, [popupQueue]);

  const requestBrowserNotifications = useCallback(async () => {
    if (typeof window === 'undefined' || !('Notification' in window)) return;
    try {
      const perm = await window.Notification.requestPermission();
      setBrowserPerm(perm);
    } catch {
      // Ignored
    }
  }, []);

  const markAllNotificationsRead = useCallback(async () => {
    setLiveNotifications((prev) => prev.map((n) => ({ ...n, is_read: true })));
    setUnreadNotificationsCount(0);
    try {
      await api.post('/notifications/read-all');
    } catch {
      // Non-blocking
    }
  }, []);

  const dismissPopup = useCallback((id: number) => {
    setPopupQueue((prev) => prev.filter((p) => p.id !== id));
  }, []);

  return {
    liveNotifications,
    unreadNotificationsCount,
    popupQueue,
    browserPerm,
    openNotification,
    requestBrowserNotifications,
    markAllNotificationsRead,
    dismissPopup,
  };
}

export function FloatingNotificationPopups({
  items,
  onOpen,
  onDismiss,
}: {
  items: UserNotificationItem[];
  onOpen: (item: UserNotificationItem) => void;
  onDismiss: (id: number) => void;
}) {
  if (items.length === 0) return null;

  return (
    <div
      className="fixed top-16 right-4 z-50 flex w-full max-w-sm flex-col gap-2.5"
      aria-live="polite"
      aria-label="Live notification popups"
    >
      {items.map((item) => (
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
              onClick={() => onDismiss(item.id)}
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
              onClick={() => onDismiss(item.id)}
              className="cursor-pointer rounded-md px-2 py-1 text-[11px] font-medium text-[var(--text-muted)] hover:text-[var(--text-primary)]"
            >
              Dismiss
            </button>
            <button
              type="button"
              onClick={() => onOpen(item)}
              className="cursor-pointer rounded-md bg-[var(--accent)] px-2.5 py-1 text-[11px] font-semibold text-[var(--accent-fg)] hover:opacity-90"
            >
              Open &amp; Reply
            </button>
          </div>
        </div>
      ))}
    </div>
  );
}

export function LiveNotificationDrawer({
  open,
  onClose,
  liveNotifications,
  unreadCount,
  browserPerm,
  pendingQueues = [],
  onOpenItem,
  onMarkAllRead,
  onEnableBrowserAlerts,
}: {
  open: boolean;
  onClose: () => void;
  liveNotifications: UserNotificationItem[];
  unreadCount: number;
  browserPerm: NotificationPermission;
  pendingQueues?: PendingQueueItem[];
  onOpenItem: (item: UserNotificationItem) => void;
  onMarkAllRead: () => void;
  onEnableBrowserAlerts: () => void;
}) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <div
        className="fixed inset-0 bg-black/55 backdrop-blur-xs"
        onClick={onClose}
        aria-hidden="true"
      />
      <aside
        role="dialog"
        aria-modal="true"
        aria-label="Notifications"
        className="relative z-10 flex h-full w-full max-w-sm flex-col border-l border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl"
      >
        <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] px-5 py-4">
          <div className="flex items-center gap-2">
            <Bell className="h-4 w-4 text-[var(--accent)]" />
            <h2 className="text-sm font-bold text-[var(--text-primary)]">Notifications</h2>
            {unreadCount > 0 && <Badge tone="emerald">{unreadCount} new</Badge>}
          </div>
          <div className="flex items-center gap-1.5">
            {unreadCount > 0 && (
              <button
                type="button"
                onClick={onMarkAllRead}
                className="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-[var(--border-hairline)] px-2 py-1 text-[11px] font-medium text-[var(--text-secondary)] hover:border-[var(--accent)] hover:text-[var(--accent)]"
              >
                <CheckCheck className="h-3.5 w-3.5" /> Read all
              </button>
            )}
            <button
              type="button"
              onClick={onClose}
              aria-label="Close notifications"
              className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]"
            >
              <X className="h-4 w-4" />
            </button>
          </div>
        </div>

        <div className="flex-1 space-y-4 overflow-y-auto p-4">
          {browserPerm === 'default' && (
            <div className="flex items-center justify-between gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] px-3.5 py-2.5 text-xs">
              <div className="min-w-0">
                <p className="font-semibold text-[var(--accent-ink)]">Browser Push Alerts</p>
                <p className="text-[11px] text-[var(--text-secondary)]">
                  Get instant desktop popups for live chat &amp; orders.
                </p>
              </div>
              <button
                type="button"
                onClick={onEnableBrowserAlerts}
                className="shrink-0 cursor-pointer rounded-lg bg-[var(--accent)] px-2.5 py-1.5 text-[11px] font-semibold text-[var(--accent-fg)]"
              >
                Enable
              </button>
            </div>
          )}

          {liveNotifications.length > 0 && (
            <div className="space-y-2">
              <p className="font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
                Real-Time Feed
              </p>
              {liveNotifications.map((item) => (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => onOpenItem(item)}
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

          {pendingQueues.length > 0 && (
            <div className="space-y-2">
              <p className="font-mono text-[10px] font-semibold tracking-wider uppercase text-[var(--text-muted)]">
                Pending Action Queues
              </p>
              {pendingQueues.map((item) => (
                <Link
                  key={item.to}
                  to={item.to}
                  onClick={onClose}
                  className="flex items-center justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-4 py-3 text-xs transition-colors hover:border-[var(--accent)]"
                >
                  <span className="font-medium text-[var(--text-primary)]">{item.label}</span>
                  <Badge tone="amber" className="shrink-0">
                    {item.count}
                  </Badge>
                </Link>
              ))}
            </div>
          )}

          {liveNotifications.length === 0 && pendingQueues.length === 0 && (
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
  );
}
