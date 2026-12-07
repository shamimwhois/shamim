import { useState } from 'react';
import { Monitor, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useResource } from '@/shared/hooks/useAsync';
import { Alert, Badge, Button, formatDate } from '@/design-system';
import type { ActiveSessionItem } from '@/types/api';

export function ActiveSessionsPanel() {
  const { notify } = useApp();
  const { data, loading, reload } = useResource<{
    supported: boolean;
    driver: string;
    sessions: ActiveSessionItem[];
  }>('/account/sessions');
  const [revokingId, setRevokingId] = useState<string | null>(null);

  const revoke = async (sessionId: string) => {
    setRevokingId(sessionId);
    try {
      const res = await api.delete<{ message: string }>(`/account/sessions/${encodeURIComponent(sessionId)}`);
      notify(res.message, 'info');
      reload();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not revoke session.', 'error');
    } finally {
      setRevokingId(null);
    }
  };

  return (
    <div className="df-card space-y-4 p-6">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Monitor className="h-4 w-4 text-[var(--accent)]" /> Active Browser Sessions
          </h2>
          <p className="mt-1 text-xs text-[var(--text-secondary)]">
            Inspect active browser devices authenticated to your account and revoke unfamiliar sessions immediately.
          </p>
        </div>
        {data && <Badge>{data.driver} driver</Badge>}
      </div>

      {loading ? (
        <p className="font-mono text-xs text-[var(--text-muted)]">Loading active sessions...</p>
      ) : !data?.supported ? (
        <Alert tone="info">
          Session device tracking requires the <code className="font-mono">database</code> session driver (current:{' '}
          <code className="font-mono">{data?.driver ?? 'unknown'}</code>).
        </Alert>
      ) : data.sessions.length === 0 ? (
        <p className="text-xs text-[var(--text-muted)]">No active browser sessions found.</p>
      ) : (
        <div className="divide-y divide-[var(--border-hairline)]">
          {data.sessions.map((sess) => (
            <div key={sess.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <span className="truncate text-xs font-semibold text-[var(--text-primary)]">{sess.user_agent}</span>
                  {sess.is_current && <Badge tone="emerald">Current device</Badge>}
                </div>
                <p className="mt-0.5 font-mono text-[11px] text-[var(--text-muted)]">
                  IP: {sess.ip_address ?? 'n/a'} · Last active {formatDate(sess.last_active_at)}
                </p>
              </div>
              {!sess.is_current && (
                <Button
                  type="button"
                  size="sm"
                  variant="danger"
                  loading={revokingId === sess.id}
                  onClick={() => void revoke(sess.id)}
                >
                  <Trash2 className="h-3.5 w-3.5" /> Revoke
                </Button>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
