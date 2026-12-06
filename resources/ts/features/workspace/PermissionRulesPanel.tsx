import { useEffect, useState } from 'react';
import { Lock, RotateCcw, Save, ShieldCheck } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button, ConfirmDialog, TableSkeleton } from '@/design-system';
import type { AccountRole, RbacMatrixPayload } from '@/types/api';

export function PermissionRulesPanel() {
  const { notify, refreshBootstrap } = useApp();
  const [matrix, setMatrix] = useState<RbacMatrixPayload | null>(null);
  const [drafts, setDrafts] = useState<Record<string, string[]>>({});
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [savingRole, setSavingRole] = useState<string | null>(null);
  const [confirmReset, setConfirmReset] = useState(false);
  const [resetting, setResetting] = useState(false);

  const hydrate = (payload: RbacMatrixPayload) => {
    setMatrix(payload);
    const nextDrafts: Record<string, string[]> = {};
    for (const role of payload.roles) {
      nextDrafts[role.value] = [...role.permissions];
    }
    setDrafts(nextDrafts);
  };

  const loadMatrix = async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<RbacMatrixPayload>('/admin/rbac');
      hydrate(res);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load RBAC permission matrix.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void loadMatrix();
  }, []);

  const togglePermission = (role: AccountRole, permission: string, locked: boolean) => {
    if (locked) return;
    setDrafts((prev) => {
      const list = prev[role] ?? [];
      const next = list.includes(permission) ? list.filter((p) => p !== permission) : [...list, permission];
      return { ...prev, [role]: next };
    });
  };

  const saveRole = async (role: AccountRole) => {
    setSavingRole(role);
    try {
      const res = await api.put<RbacMatrixPayload & { message: string }>(`/admin/rbac/roles/${role}`, {
        permissions: drafts[role] ?? [],
      });
      hydrate(res);
      await refreshBootstrap();
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save permission rules.', 'error');
    } finally {
      setSavingRole(null);
    }
  };

  const handleReset = async () => {
    setResetting(true);
    try {
      const res = await api.post<RbacMatrixPayload & { message: string }>('/admin/rbac/reset');
      hydrate(res);
      await refreshBootstrap();
      setConfirmReset(false);
      notify(res.message, 'info');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not reset rules.', 'error');
    } finally {
      setResetting(false);
    }
  };

  if (loading) return <TableSkeleton rows={6} />;
  if (error || !matrix) {
    return (
      <Alert tone="danger" title="Could not load RBAC Matrix">
        {error ?? 'Failed to fetch permission rules.'}
      </Alert>
    );
  }

  return (
    <div className="space-y-6">
      <div className="df-card flex flex-wrap items-center justify-between gap-4 p-5">
        <div className="flex items-start gap-3">
          <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0 text-[var(--accent)]" />
          <div>
            <p className="text-sm font-bold text-[var(--text-primary)]">
              Live RBAC Permission Rules Engine
            </p>
            <p className="mt-0.5 text-xs text-[var(--text-secondary)]">
              Toggle granular capabilities across User, Seller, and Admin roles. Core Admin governance permissions are locked to prevent accidental lockout.
            </p>
          </div>
        </div>
        {matrix.has_custom_rules && (
          <Button variant="secondary" size="sm" onClick={() => setConfirmReset(true)}>
            <RotateCcw className="h-3.5 w-3.5" /> Restore Defaults
          </Button>
        )}
      </div>

      {/* Role Summary Strip + Save Controls */}
      <div className="grid gap-4 md:grid-cols-3">
        {matrix.roles.map((role) => {
          const current = drafts[role.value] ?? [];
          const dirty =
            current.length !== role.permissions.length ||
            current.some((p) => !role.permissions.includes(p));

          return (
            <div key={role.value} className="df-card flex flex-col justify-between p-5">
              <div>
                <div className="flex items-center justify-between gap-2">
                  <span className="text-base font-bold text-[var(--text-primary)]">{role.label}</span>
                  <div className="flex items-center gap-1.5">
                    {role.is_customized && <Badge tone="amber">Custom</Badge>}
                    <Badge tone="neutral">{role.users_count} acct(s)</Badge>
                  </div>
                </div>
                <p className="mt-1.5 text-xs text-[var(--text-secondary)]">{role.description}</p>
                <p className="mt-2 font-mono text-xs text-[var(--text-muted)]">
                  {current.length} active permissions
                </p>
              </div>
              <div className="mt-4 pt-3 border-t border-[var(--border-hairline)]">
                <Button
                  size="sm"
                  variant={dirty ? 'primary' : 'secondary'}
                  disabled={!dirty}
                  loading={savingRole === role.value}
                  onClick={() => void saveRole(role.value)}
                  className="w-full"
                >
                  <Save className="h-3.5 w-3.5" /> Save {role.label} Rules
                </Button>
              </div>
            </div>
          );
        })}
      </div>

      {/* Grouped Matrix Table */}
      <div className="df-card overflow-x-auto">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-xs uppercase text-[var(--text-muted)]">
              <th className="px-5 py-3">Permission Capability</th>
              {matrix.roles.map((r) => (
                <th key={r.value} className="px-4 py-3 text-center">
                  {r.label}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--border-hairline)]">
            {matrix.groups.map((group) => (
              <GroupRows
                key={group.key}
                group={group}
                roles={matrix.roles}
                drafts={drafts}
                onToggle={togglePermission}
              />
            ))}
          </tbody>
        </table>
      </div>

      <ConfirmDialog
        open={confirmReset}
        title="Restore default RBAC rules?"
        description="This reverts all customized role permission rules back to the fail-closed enum defaults."
        confirmLabel="Restore Defaults"
        tone="primary"
        loading={resetting}
        onConfirm={handleReset}
        onClose={() => !resetting && setConfirmReset(false)}
      />
    </div>
  );
}

function GroupRows({
  group,
  roles,
  drafts,
  onToggle,
}: {
  group: RbacMatrixPayload['groups'][number];
  roles: RbacMatrixPayload['roles'];
  drafts: Record<string, string[]>;
  onToggle: (role: AccountRole, perm: string, locked: boolean) => void;
}) {
  return (
    <>
      <tr className="bg-[var(--bg-subtle)]/55">
        <td colSpan={roles.length + 1} className="px-5 py-2 font-mono text-[11px] font-semibold uppercase tracking-wider text-[var(--accent)]">
          {group.label}
        </td>
      </tr>
      {group.permissions.map((perm) => (
        <tr key={perm.value} className="hover:bg-[var(--bg-subtle)]/35">
          <td className="px-5 py-3">
            <p className="text-sm font-medium text-[var(--text-primary)]">{perm.label}</p>
            <p className="font-mono text-[11px] text-[var(--text-muted)]">{perm.value}</p>
          </td>
          {roles.map((role) => {
            const checked = (drafts[role.value] ?? []).includes(perm.value);
            const locked = role.locked_permissions.includes(perm.value);
            return (
              <td key={`${role.value}-${perm.value}`} className="px-4 py-3 text-center">
                <label className={`inline-flex items-center justify-center gap-1 ${locked ? 'cursor-not-allowed opacity-65' : 'cursor-pointer'}`}>
                  <input
                    type="checkbox"
                    checked={checked}
                    disabled={locked}
                    aria-label={`${role.label} — ${perm.value}`}
                    onChange={() => onToggle(role.value, perm.value, locked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  {locked && <Lock className="h-3 w-3 text-[var(--text-muted)]" />}
                </label>
              </td>
            );
          })}
        </tr>
      ))}
    </>
  );
}
