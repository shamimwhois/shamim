import { useCallback, useEffect, useState } from 'react';
import { History, RefreshCcw } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useDebouncedValue } from '@/shared/hooks/useAsync';
import { Alert, Badge, Button, EmptyState, Pagination, TableSkeleton, formatDate } from '@/design-system';
import type { AuditLogItem, PaginationMeta } from '@/types/api';

export function AuditLogPanel() {
  const [logs, setLogs] = useState<AuditLogItem[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [actionFilter, setActionFilter] = useState('');
  const debouncedAction = useDebouncedValue(actionFilter, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (debouncedAction.trim()) params.set('action', debouncedAction.trim());
    if (page > 1) params.set('page', String(page));

    try {
      const res = await api.get<{ data: AuditLogItem[]; meta: PaginationMeta }>(`/admin/audit-logs?${params.toString()}`);
      setLogs(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load audit trail.');
    } finally {
      setLoading(false);
    }
  }, [debouncedAction, page]);

  useEffect(() => {
    void load();
  }, [load]);

  return (
    <div className="space-y-4">
      <div className="df-card flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
        <input
          type="search"
          value={actionFilter}
          onChange={(e) => {
            setActionFilter(e.target.value);
            setPage(1);
          }}
          placeholder="Filter by action (e.g. user., order., portfolio., automation.)..."
          aria-label="Filter audit actions"
          className="df-input flex-1"
        />
        <Button type="button" variant="secondary" size="sm" onClick={() => void load()}>
          <RefreshCcw className="h-3.5 w-3.5" /> Refresh
        </Button>
      </div>

      {error ? (
        <Alert tone="danger" title="Audit trail unavailable">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={6} />
      ) : logs.length === 0 ? (
        <EmptyState
          title="No governance events recorded yet"
          description="Sensitive actions across users, RBAC, orders, payment gateways, portfolio CMS, and AI automation are logged here."
        />
      ) : (
        <>
          <div className="df-card overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono uppercase text-[var(--text-muted)]">
                  <th className="px-4 py-3">Action</th>
                  <th className="px-4 py-3">Actor</th>
                  <th className="px-4 py-3">Target</th>
                  <th className="px-4 py-3">Details</th>
                  <th className="px-4 py-3 text-right">Time</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-hairline)]">
                {logs.map((log) => (
                  <tr key={log.id}>
                    <td className="px-4 py-3">
                      <Badge tone="emerald">
                        <History className="h-3 w-3" /> {log.action}
                      </Badge>
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-semibold text-[var(--text-primary)]">{log.actor?.name ?? 'System'}</p>
                      {log.actor?.email && <p className="font-mono text-[10px] text-[var(--text-muted)]">{log.actor.email}</p>}
                    </td>
                    <td className="px-4 py-3 font-mono text-[var(--text-secondary)]">
                      {log.auditable_type ?? '—'} {log.auditable_id ? `#${log.auditable_id}` : ''}
                    </td>
                    <td className="max-w-xs truncate px-4 py-3 font-mono text-[11px] text-[var(--text-muted)]">
                      {log.new_values ? JSON.stringify(log.new_values) : '—'}
                    </td>
                    <td className="px-4 py-3 text-right font-mono text-[var(--text-muted)]">{formatDate(log.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={meta} onPageChange={setPage} />
        </>
      )}
    </div>
  );
}
