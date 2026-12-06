import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlertTriangle, Check, Copy, KeyRound, Lock, Moon, Plus, Sun, Trash2, User } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { useApp } from '@/context/AppContext';
import { Badge, Button, formatDate, SectionHeader } from '@/components/ui/Primitives';
import type { AuthUser, PersonalToken } from '@/types/api';

export function AccountSettingsPage() {
  const { user, setUser, theme, setTheme, logout, notify } = useApp();
  const navigate = useNavigate();

  // Profile state
  const [name, setName] = useState(user?.name ?? '');
  const [email, setEmail] = useState(user?.email ?? '');
  const [savingProfile, setSavingProfile] = useState(false);

  // Password state
  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [savingPassword, setSavingPassword] = useState(false);

  // Sanctum API Tokens
  const [tokens, setTokens] = useState<PersonalToken[]>([]);
  const [tokenName, setTokenName] = useState('');
  const [creatingToken, setCreatingToken] = useState(false);
  const [revealedToken, setRevealedToken] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);

  // Account Deletion
  const [deletePassword, setDeletePassword] = useState('');
  const [deleting, setDeleting] = useState(false);

  const loadTokens = useCallback(async () => {
    try {
      const res = await api.get<{ tokens: PersonalToken[] }>('/account/tokens');
      setTokens(res.tokens);
    } catch {
      // Ignore if unauthenticated during sign-out transition
    }
  }, []);

  useEffect(() => {
    void loadTokens();
  }, [loadTokens]);

  const handleProfileSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingProfile(true);
    try {
      const res = await api.put<{ message: string; user: AuthUser }>('/account/profile', { name, email });
      setUser(res.user);
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not update profile.', 'error');
    } finally {
      setSavingProfile(false);
    }
  };

  const handlePasswordSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingPassword(true);
    try {
      const res = await api.put<{ message: string }>('/account/password', {
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      });
      setCurrentPassword('');
      setPassword('');
      setPasswordConfirmation('');
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not update password.', 'error');
    } finally {
      setSavingPassword(false);
    }
  };

  const handleCreateToken = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!tokenName.trim()) return;
    setCreatingToken(true);
    try {
      const res = await api.post<{ message: string; plain_text_token: string; token: PersonalToken }>('/account/tokens', {
        name: tokenName.trim(),
      });
      setRevealedToken(res.plain_text_token);
      setTokenName('');
      setCopied(false);
      notify(res.message);
      await loadTokens();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create API token.', 'error');
    } finally {
      setCreatingToken(false);
    }
  };

  const handleRevokeToken = async (id: number) => {
    try {
      const res = await api.delete<{ message: string }>(`/account/tokens/${id}`);
      notify(res.message, 'info');
      await loadTokens();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not revoke token.', 'error');
    }
  };

  const handleCopyToken = async () => {
    if (!revealedToken) return;
    await navigator.clipboard.writeText(revealedToken);
    setCopied(true);
    notify('Bearer token copied to clipboard.');
  };

  const handleDeleteAccount = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!window.confirm('Permanently delete your account? This action cannot be undone.')) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>('/account', { password: deletePassword });
      notify(res.message, 'info');
      await logout();
      navigate('/');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete account.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Account & API Access"
        title="Profile, Security & Sanctum Tokens"
        description="Update account credentials, switch display theme, and issue Bearer tokens for headless /api/v1 automation."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <form onSubmit={(e) => void handleProfileSubmit(e)} className="df-card space-y-4 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <User className="h-4 w-4 text-[var(--accent)]" /> Profile Information
          </h2>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Full Name</label>
            <input required value={name} onChange={(e) => setName(e.target.value)} className="df-input" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Email Address</label>
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="df-input" />
          </div>
          <Button type="submit" variant="primary" loading={savingProfile}>Save Profile</Button>
        </form>

        <form onSubmit={(e) => void handlePasswordSubmit(e)} className="df-card space-y-4 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Lock className="h-4 w-4 text-[var(--accent)]" /> Change Password (Argon2id)
          </h2>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Current Password</label>
            <input
              required
              type="password"
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
              className="df-input"
            />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">New Password</label>
            <input
              required
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="df-input"
            />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Confirm New Password</label>
            <input
              required
              type="password"
              value={passwordConfirmation}
              onChange={(e) => setPasswordConfirmation(e.target.value)}
              className="df-input"
            />
          </div>
          <Button type="submit" variant="primary" loading={savingPassword}>Update Password</Button>
        </form>
      </div>

      {/* Sanctum Personal Access Tokens */}
      <div className="df-card space-y-5 p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
              <KeyRound className="h-4 w-4 text-[var(--accent)]" /> Sanctum Personal Access Tokens
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Authenticate CLI tools, CI scripts, or mobile clients against <code className="font-mono">/api/v1/*</code> using{' '}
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
            placeholder="Token label (e.g. GitHub Actions Deployer, CLI)"
            className="df-input flex-1"
          />
          <Button type="submit" variant="primary" loading={creatingToken}>
            <Plus className="h-4 w-4" /> Generate Token
          </Button>
        </form>

        {revealedToken && (
          <div className="rounded-lg border border-emerald-500/35 bg-[var(--accent-soft)] p-4">
            <p className="text-xs font-semibold text-[var(--accent-ink)]">
              Copy your new Bearer token now — for security, it will never be displayed again:
            </p>
            <div className="mt-2 flex items-center gap-2">
              <code className="flex-1 overflow-x-auto rounded bg-[var(--bg-surface)] px-3 py-2 font-mono text-xs text-[var(--text-primary)]">
                {revealedToken}
              </code>
              <Button variant="secondary" size="sm" onClick={() => void handleCopyToken()}>
                {copied ? <Check className="h-3.5 w-3.5 text-[var(--accent)]" /> : <Copy className="h-3.5 w-3.5" />}
                {copied ? 'Copied' : 'Copy'}
              </Button>
            </div>
          </div>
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
                  </p>
                </div>
                <Button variant="danger" size="sm" onClick={() => void handleRevokeToken(tok.id)}>
                  <Trash2 className="h-3.5 w-3.5" /> Revoke
                </Button>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Theme & Danger Zone */}
      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card space-y-4 p-6">
          <h2 className="text-base font-bold text-[var(--text-primary)]">Appearance</h2>
          <p className="text-xs text-[var(--text-secondary)]">
            Choose warm paper-ivory light mode or obsidian-slate dark mode.
          </p>
          <div className="flex gap-3">
            <Button
              type="button"
              variant={theme === 'light' ? 'primary' : 'secondary'}
              onClick={() => setTheme('light')}
            >
              <Sun className="h-4 w-4" /> Light Paper
            </Button>
            <Button
              type="button"
              variant={theme === 'dark' ? 'primary' : 'secondary'}
              onClick={() => setTheme('dark')}
            >
              <Moon className="h-4 w-4" /> Obsidian Dark
            </Button>
          </div>
        </div>

        <form onSubmit={(e) => void handleDeleteAccount(e)} className="df-card space-y-4 border-red-500/25 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--danger-ink)]">
            <AlertTriangle className="h-4 w-4" /> Danger Zone
          </h2>
          <p className="text-xs text-[var(--text-secondary)]">
            Permanently delete your account and revoke all Sanctum API tokens. Confirm with your current password.
          </p>
          <input
            required
            type="password"
            value={deletePassword}
            onChange={(e) => setDeletePassword(e.target.value)}
            placeholder="Enter password to confirm deletion"
            className="df-input"
          />
          <Button type="submit" variant="danger" loading={deleting}>
            Delete Account Permanently
          </Button>
        </form>
      </div>
    </div>
  );
}
