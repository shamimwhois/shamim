import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Lock, Terminal, UserPlus } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { useApp } from '@/context/AppContext';
import type { AuthUser } from '@/types/api';
import { Button } from '@/components/ui/Primitives';

export function LoginPage() {
  const { setUser, refreshBootstrap, notify } = useApp();
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setError(null);
    try {
      const res = await api.post<{ user: AuthUser; message: string }>('/auth/login', {
        email,
        password,
        remember,
      });
      setUser(res.user);
      await refreshBootstrap();
      notify(`Welcome back, ${res.user.name}.`, 'success');
      navigate(res.user.dashboard_path ?? '/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Sign in failed.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="mx-auto flex min-h-[75vh] max-w-md flex-col justify-center px-4 py-12">
      <div className="df-card p-7">
        <div className="flex items-center gap-2 font-mono text-xs text-[var(--accent)]">
          <Terminal className="h-4 w-4" /> Sanctum API Authentication
        </div>
        <h1 className="mt-2 text-2xl font-bold tracking-tight text-[var(--text-primary)]">Sign in to DevFolio</h1>
        <p className="mt-1 text-sm text-[var(--text-secondary)]">
          Access your workspace, published articles, digital licenses, and API tokens.
        </p>

        {error && (
          <div className="mt-4 rounded-lg border border-red-500/30 bg-[var(--danger-soft)] px-3.5 py-2.5 text-xs text-[var(--danger-ink)]">
            {error}
          </div>
        )}

        <form onSubmit={(e) => void handleSubmit(e)} className="mt-5 space-y-4">
          <div>
            <label htmlFor="login-email" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Email address
            </label>
            <input
              id="login-email"
              type="email"
              required
              autoComplete="email"
              className="df-input"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="you@example.com"
            />
          </div>

          <div>
            <label htmlFor="login-password" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Password
            </label>
            <input
              id="login-password"
              type="password"
              required
              autoComplete="current-password"
              className="df-input"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
            />
          </div>

          <label className="flex items-center gap-2 text-xs text-[var(--text-secondary)]">
            <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
            Keep this session active
          </label>

          <Button type="submit" loading={loading} className="w-full">
            <Lock className="h-4 w-4" /> Sign in
          </Button>
        </form>

        <p className="mt-5 text-center text-xs text-[var(--text-secondary)]">
          New to DevFolio?{' '}
          <Link to="/register" className="font-medium text-[var(--accent)] hover:underline">
            Create an account
          </Link>
        </p>
      </div>
    </div>
  );
}

export function RegisterPage() {
  const { setUser, refreshBootstrap, notify } = useApp();
  const navigate = useNavigate();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setError(null);
    try {
      const res = await api.post<{ user: AuthUser; message: string }>('/auth/register', {
        name,
        email,
        password,
        password_confirmation: confirmation,
      });
      setUser(res.user);
      await refreshBootstrap();
      notify('Account created.', 'success');
      navigate('/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Registration failed.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="mx-auto flex min-h-[75vh] max-w-md flex-col justify-center px-4 py-12">
      <div className="df-card p-7">
        <div className="flex items-center gap-2 font-mono text-xs text-[var(--accent)]">
          <UserPlus className="h-4 w-4" /> Argon2id Secured Account
        </div>
        <h1 className="mt-2 text-2xl font-bold tracking-tight text-[var(--text-primary)]">Create your account</h1>
        <p className="mt-1 text-sm text-[var(--text-secondary)]">
          Purchase packages, track invoices, comment on articles, and issue Sanctum API tokens.
        </p>

        {error && (
          <div className="mt-4 rounded-lg border border-red-500/30 bg-[var(--danger-soft)] px-3.5 py-2.5 text-xs text-[var(--danger-ink)]">
            {error}
          </div>
        )}

        <form onSubmit={(e) => void handleSubmit(e)} className="mt-5 space-y-4">
          <div>
            <label htmlFor="reg-name" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Full name
            </label>
            <input id="reg-name" required className="df-input" value={name} onChange={(e) => setName(e.target.value)} />
          </div>
          <div>
            <label htmlFor="reg-email" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Email address
            </label>
            <input id="reg-email" type="email" required className="df-input" value={email} onChange={(e) => setEmail(e.target.value)} />
          </div>
          <div>
            <label htmlFor="reg-pass" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Password
            </label>
            <input id="reg-pass" type="password" required className="df-input" value={password} onChange={(e) => setPassword(e.target.value)} />
          </div>
          <div>
            <label htmlFor="reg-confirm" className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Confirm password
            </label>
            <input id="reg-confirm" type="password" required className="df-input" value={confirmation} onChange={(e) => setConfirmation(e.target.value)} />
          </div>
          <Button type="submit" loading={loading} className="w-full">
            Create Account
          </Button>
        </form>

        <p className="mt-5 text-center text-xs text-[var(--text-secondary)]">
          Already have an account?{' '}
          <Link to="/login" className="font-medium text-[var(--accent)] hover:underline">
            Sign in
          </Link>
        </p>
      </div>
    </div>
  );
}
