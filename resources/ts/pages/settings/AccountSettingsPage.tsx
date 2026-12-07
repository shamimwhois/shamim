import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlertTriangle, KeyRound, Lock, Moon, Plus, Sun, Trash2, User } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ConfirmDialog,
  CopyButton,
  Field,
  PasswordInput,
  SectionHeader,
  formatDate,
} from '@/design-system';
import { ActiveSessionsPanel } from '@/components/workspace/ActiveSessionsPanel';
import type { AuthUser, PersonalToken } from '@/types/api';

export function AccountSettingsPage() {
  useDocumentTitle('Account, Sessions & API Tokens');
  const { user, setUser, theme, setTheme, clearSession, notify } = useApp();
  const navigate = useNavigate();

  const { data: tokenPayload, reload: reloadTokens } = useResource<{ tokens: PersonalToken[] }>('/account/tokens');
  const tokens = tokenPayload?.tokens ?? [];

  const [name, setName] = useState(user?.name ?? '');
  const [email, setEmail] = useState(user?.email ?? '');
  const [profilePassword, setProfilePassword] = useState('');
  const [profileErrors, setProfileErrors] = useState<Record<string, string>>({});
  const [savingProfile, setSavingProfile] = useState(false);

  const emailChanged = email.trim().toLowerCase() !== (user?.email ?? '').toLowerCase();

  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [passwordErrors, setPasswordErrors] = useState<Record<string, string>>({});
  const [savingPassword, setSavingPassword] = useState(false);

  const [tokenName, setTokenName] = useState('');
  const [tokenExpiryDays, setTokenExpiryDays] = useState<string>('');
  const [creatingToken, setCreatingToken] = useState(false);
  const [revealedToken, setRevealedToken] = useState<string | null>(null);
  const [revokeTarget, setRevokeTarget] = useState<PersonalToken | null>(null);

  const [deletePassword, setDeletePassword] = useState('');
  const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
  const [deleting, setDeleting] = useState(false);

  const handleProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingProfile(true);
    setProfileErrors({});
    try {
      const payload: Record<string, string> = { name, email };
      if (emailChanged) {
        payload.current_password = profilePassword;
      }
      const res = await api.put<{ message: string; user: AuthUser }>('/account/profile', payload);
      setUser(res.user);
      setProfilePassword('');
      notify(res.message);
    } catch (err) {
      if (err instanceof ApiError) {
        setProfileErrors(err.fieldMap());
        notify(err.firstError(), 'error');
      }
    } finally {
      setSavingProfile(false);
    }
  };

  const handlePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingPassword(true);
    setPasswordErrors({});
    try {
      const res = await api.put<{ message: string }>('/account/password', {
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      });
      setCurrentPassword('');
      setPassword('');
      setPasswordConfirmation('');
      setRevealedToken(null);
      reloadTokens();
      notify(res.message);
    } catch (err) {
      if (err instanceof ApiError) {
        setPasswordErrors(err.fieldMap());
        notify(err.firstError(), 'error');
      }
    } finally {
      setSavingPassword(false);
    }
  };

  const handleCreateToken = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!tokenName.trim()) return;
    setCreatingToken(true);
    try {
      const res = await api.post<{ message: string; plain_text_token: string }>('/account/tokens', {
        name: tokenName.trim(),
        expires_in_days: tokenExpiryDays ? Number(tokenExpiryDays) : null,
      });
      setRevealedToken(res.plain_text_token);
      setTokenName('');
      setTokenExpiryDays('');
      notify(res.message);
      reloadTokens();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create API token.', 'error');
    } finally {
      setCreatingToken(false);
    }
  };

  const confirmRevokeToken = async () => {
    if (!revokeTarget) return;
    try {
      const res = await api.delete<{ message: string }>(`/account/tokens/${revokeTarget.id}`);
      notify(res.message, 'info');
      setRevokeTarget(null);
      reloadTokens();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not revoke token.', 'error');
    }
  };

  const confirmAccountDeletion = async () => {
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>('/account', { password: deletePassword });
      setConfirmDeleteOpen(false);
      clearSession();
      notify(res.message, 'info');
      navigate('/', { replace: true });
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete account.', 'error');
      setConfirmDeleteOpen(false);
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-8">
      <SectionHeader
        as="h1"
        eyebrow="Account & API Access"
        title="Profile, Security, Sessions & Sanctum Tokens"
        description="Update credentials with Argon2id session & token rotation, inspect active browser devices, and issue expiring Bearer tokens for /api/v1 & MCP automation."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <form onSubmit={(e) => void handleProfile(e)} className="df-card space-y-4 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <User className="h-4 w-4 text-[var(--accent)]" /> Profile Information
          </h2>
          <Field label="Full Name" error={profileErrors.name}>
            <input required value={name} onChange={(e) => setName(e.target.value)} className="df-input" />
          </Field>
          <Field label="Email Address" error={profileErrors.email}>
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="df-input" />
          </Field>
          {emailChanged && (
            <Field
              label="Current Password (required to confirm email change)"
              error={profileErrors.current_password}
            >
              <PasswordInput
                required
                value={profilePassword}
                onChange={(e) => setProfilePassword(e.target.value)}
                placeholder="Verify current password"
              />
            </Field>
          )}
          <Button type="submit" variant="primary" loading={savingProfile}>Save Profile</Button>
        </form>

        <form onSubmit={(e) => void handlePassword(e)} className="df-card space-y-4 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Lock className="h-4 w-4 text-[var(--accent)]" /> Change Password (Argon2id)
          </h2>
          <Field label="Current Password" error={passwordErrors.current_password}>
            <PasswordInput required value={currentPassword} onChange={(e) => setCurrentPassword(e.target.value)} />
          </Field>
          <Field label="New Password" error={passwordErrors.password}>
            <PasswordInput required showStrength value={password} onChange={(e) => setPassword(e.target.value)} />
          </Field>
          <Field label="Confirm New Password">
            <PasswordInput required value={passwordConfirmation} onChange={(e) => setPasswordConfirmation(e.target.value)} />
          </Field>
          <Button type="submit" variant="primary" loading={savingPassword}>Update Password</Button>
        </form>
      </div>

      <div className="df-card space-y-5 p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
              <KeyRound className="h-4 w-4 text-[var(--accent)]" /> Sanctum Personal Access Tokens
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Authenticate CLI tools, MCP clients, or CI scripts against <code className="font-mono">/api/v1/*</code> with{' '}
              <code className="font-mono">Authorization: Bearer &lt;token&gt;</code>.
            </p>
          </div>
          <Badge>{tokens.length} / 10 active</Badge>
        </div>

        <form onSubmit={(e) => void handleCreateToken(e)} className="flex flex-col gap-2.5 sm:flex-row">
          <input
            required
            value={tokenName}
            onChange={(e) => setTokenName(e.target.value)}
            placeholder="Token label (e.g. Claude MCP Client, GitHub Actions)"
            className="df-input flex-1"
          />
          <select
            value={tokenExpiryDays}
            onChange={(e) => setTokenExpiryDays(e.target.value)}
            aria-label="Token expiration"
            className="df-input sm:w-40"
          >
            <option value="">No expiration</option>
            <option value="7">Expires in 7 days</option>
            <option value="30">Expires in 30 days</option>
            <option value="90">Expires in 90 days</option>
            <option value="365">Expires in 1 year</option>
          </select>
          <Button type="submit" variant="primary" loading={creatingToken}>
            <Plus className="h-4 w-4" /> Generate Token
          </Button>
        </form>

        {revealedToken && (
          <Alert tone="success" title="Copy your new Bearer token now — it will never be shown again">
            <div className="mt-2 flex items-center gap-2">
              <code className="flex-1 overflow-x-auto rounded bg-[var(--bg-surface)] px-3 py-2 font-mono text-xs text-[var(--text-primary)]">
                {revealedToken}
              </code>
              <CopyButton text={revealedToken} />
            </div>
          </Alert>
        )}

        {tokens.length === 0 ? (
          <p className="text-sm text-[var(--text-muted)]">No personal access tokens issued yet.</p>
        ) : (
          <div className="divide-y divide-[var(--border-hairline)]">
            {tokens.map((tok) => (
              <div key={tok.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div>
                  <p className="text-sm font-semibold text-[var(--text-primary)]">{tok.name}</p>
                  <p className="font-mono text-xs text-[var(--text-muted)]">
                    Created {formatDate(tok.created_at)} · Last used {tok.last_used_at ? formatDate(tok.last_used_at) : 'Never'}
                    {tok.expires_at ? ` · Expires ${formatDate(tok.expires_at)}` : ' · Never expires'}
                  </p>
                </div>
                <Button variant="danger" size="sm" onClick={() => setRevokeTarget(tok)}>
                  <Trash2 className="h-3.5 w-3.5" /> Revoke
                </Button>
              </div>
            ))}
          </div>
        )}
      </div>

      <ActiveSessionsPanel />

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card space-y-4 p-6">
          <h2 className="text-base font-bold text-[var(--text-primary)]">Appearance</h2>
          <p className="text-xs text-[var(--text-secondary)]">Switch between warm paper-ivory light mode and obsidian-slate dark mode.</p>
          <div className="flex gap-3">
            <Button type="button" variant={theme === 'light' ? 'primary' : 'secondary'} onClick={() => setTheme('light')}>
              <Sun className="h-4 w-4" /> Light Paper
            </Button>
            <Button type="button" variant={theme === 'dark' ? 'primary' : 'secondary'} onClick={() => setTheme('dark')}>
              <Moon className="h-4 w-4" /> Obsidian Dark
            </Button>
          </div>
        </div>

        <form
          onSubmit={(e) => {
            e.preventDefault();
            if (deletePassword) setConfirmDeleteOpen(true);
          }}
          className="df-card space-y-4 border-red-500/25 p-6"
        >
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--danger-ink)]">
            <AlertTriangle className="h-4 w-4" /> Danger Zone
          </h2>
          <p className="text-xs text-[var(--text-secondary)]">
            Permanently deactivate your account and revoke all active Sanctum API tokens &amp; browser sessions.
          </p>
          <PasswordInput
            required
            value={deletePassword}
            onChange={(e) => setDeletePassword(e.target.value)}
            placeholder="Enter current password to confirm"
          />
          <Button type="submit" variant="danger">Delete Account Permanently</Button>
        </form>
      </div>

      <ConfirmDialog
        open={revokeTarget !== null}
        title="Revoke Personal Access Token?"
        description={`Any CLI or automation script using "${revokeTarget?.name ?? ''}" will immediately receive 401 Unauthorized.`}
        confirmLabel="Revoke Token"
        onConfirm={confirmRevokeToken}
        onClose={() => setRevokeTarget(null)}
      />

      <ConfirmDialog
        open={confirmDeleteOpen}
        title="Permanently Delete Account?"
        description="This immediately removes your account access and revokes all Sanctum tokens. This action cannot be undone."
        confirmLabel="Delete Forever"
        loading={deleting}
        onConfirm={confirmAccountDeletion}
        onClose={() => setConfirmDeleteOpen(false)}
      />
    </div>
  );
}
