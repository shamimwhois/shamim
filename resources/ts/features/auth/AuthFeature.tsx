import React, { useState } from 'react';
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, KeyRound, Lock, Mail, UserPlus } from 'lucide-react';
import { BrandMarkIcon } from '@/components/icon/Icons';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import { Alert, Button, Field, PasswordInput } from '@/design-system';
import type { AuthUser } from '@/types/api';

function AuthShell({
  eyebrow,
  icon: Icon,
  title,
  subtitle,
  children,
  footer,
}: {
  eyebrow: string;
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  subtitle: string;
  children: React.ReactNode;
  footer: React.ReactNode;
}) {
  return (
    <div className="mx-auto flex min-h-[75vh] max-w-md flex-col justify-center px-4 py-12">
      <div className="df-card p-7">
        <div className="flex items-center gap-2 font-mono text-xs text-[var(--accent)]">
          <Icon className="h-4 w-4" /> {eyebrow}
        </div>
        <h1 className="mt-2 text-2xl font-bold tracking-tight text-[var(--text-primary)]">{title}</h1>
        <p className="mt-1 text-sm text-[var(--text-secondary)]">{subtitle}</p>
        <div className="mt-5">{children}</div>
        <div className="mt-5 text-center text-xs text-[var(--text-secondary)]">{footer}</div>
      </div>
    </div>
  );
}

export function LoginPage() {
  useDocumentTitle('Sign In');
  const { setUser, refreshBootstrap, notify } = useApp();
  const navigate = useNavigate();
  const location = useLocation();
  const rawRedirect = (location.state as { from?: unknown } | null)?.from;
  const redirectTarget =
    typeof rawRedirect === 'string' &&
    rawRedirect.startsWith('/') &&
    !rawRedirect.startsWith('//') &&
    !rawRedirect.startsWith('/\\')
      ? rawRedirect
      : undefined;

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [banner, setBanner] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setErrors({});
    setBanner(null);
    try {
      const res = await api.post<{ user: AuthUser; message: string }>('/auth/login', { email, password, remember });
      setUser(res.user);
      await refreshBootstrap();
      notify(`Welcome back, ${res.user.name}.`);
      navigate(redirectTarget ?? res.user.dashboard_path ?? '/dashboard', { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setErrors(err.fieldMap());
        setBanner(err.firstError());
      } else {
        setBanner('Sign in failed.');
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthShell
      eyebrow="Sanctum API Authentication"
      icon={BrandMarkIcon}
      title="Sign in to DevFolio"
      subtitle="Access your workspace, articles, licenses, and Bearer API tokens."
      footer={
        <>
          New to DevFolio?{' '}
          <Link to="/register" className="font-medium text-[var(--accent)] hover:underline">
            Create an account
          </Link>
        </>
      }
    >
      {banner && <Alert tone="danger" className="mb-4">{banner}</Alert>}

      <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
        <Field label="Email address" htmlFor="login-email" error={errors.email}>
          <input
            id="login-email"
            type="email"
            required
            autoComplete="email"
            className="df-input"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="you@shamimstack.com"
          />
        </Field>

        <Field
          label="Password"
          htmlFor="login-password"
          error={errors.password}
          action={
            <Link to="/forgot-password" className="text-[11px] font-medium text-[var(--accent)] hover:underline">
              Forgot password?
            </Link>
          }
        >
          <PasswordInput
            id="login-password"
            required
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
        </Field>

        <label className="flex cursor-pointer items-center gap-2 text-xs text-[var(--text-secondary)]">
          <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} className="accent-[var(--accent)]" />
          Keep this session active
        </label>

        <Button type="submit" loading={loading} className="w-full">
          <Lock className="h-4 w-4" /> Sign in
        </Button>
      </form>
    </AuthShell>
  );
}

export function RegisterPage() {
  useDocumentTitle('Create Account');
  const { setUser, refreshBootstrap, notify } = useApp();
  const navigate = useNavigate();

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [banner, setBanner] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setErrors({});
    setBanner(null);
    try {
      const res = await api.post<{ user: AuthUser }>('/auth/register', {
        name,
        email,
        password,
        password_confirmation: confirmation,
      });
      setUser(res.user);
      await refreshBootstrap();
      notify('Account created.');
      navigate('/dashboard', { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setErrors(err.fieldMap());
        setBanner(err.firstError());
      } else {
        setBanner('Registration failed.');
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthShell
      eyebrow="Argon2id Secured Account"
      icon={UserPlus}
      title="Create your account"
      subtitle="Purchase packages, download licenses, join discussions, and issue Sanctum tokens."
      footer={
        <>
          Already have an account?{' '}
          <Link to="/login" className="font-medium text-[var(--accent)] hover:underline">
            Sign in
          </Link>
        </>
      }
    >
      {banner && <Alert tone="danger" className="mb-4">{banner}</Alert>}

      <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
        <Field label="Full name" htmlFor="reg-name" error={errors.name}>
          <input id="reg-name" required className="df-input" value={name} onChange={(e) => setName(e.target.value)} />
        </Field>
        <Field label="Email address" htmlFor="reg-email" error={errors.email}>
          <input id="reg-email" type="email" required className="df-input" value={email} onChange={(e) => setEmail(e.target.value)} />
        </Field>
        <Field label="Password" htmlFor="reg-pass" error={errors.password} hint="Minimum 8 chars (12+ mixed in production)">
          <PasswordInput
            id="reg-pass"
            required
            showStrength
            autoComplete="new-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
        </Field>
        <Field label="Confirm password" htmlFor="reg-confirm">
          <PasswordInput
            id="reg-confirm"
            required
            autoComplete="new-password"
            value={confirmation}
            onChange={(e) => setConfirmation(e.target.value)}
          />
        </Field>
        <Button type="submit" loading={loading} className="w-full">
          Create Account
        </Button>
      </form>
    </AuthShell>
  );
}

export function ForgotPasswordPage() {
  useDocumentTitle('Reset Password');
  const [email, setEmail] = useState('');
  const [loading, setLoading] = useState(false);
  const [sentMessage, setSentMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setError(null);
    try {
      const res = await api.post<{ message: string }>('/auth/forgot-password', { email });
      setSentMessage(res.message);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not send reset link.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthShell
      eyebrow="Account Recovery"
      icon={Mail}
      title="Forgot your password?"
      subtitle="Enter your account email and we will send a signed single-use recovery link."
      footer={
        <Link to="/login" className="inline-flex items-center gap-1 font-medium text-[var(--accent)] hover:underline">
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Sign in
        </Link>
      }
    >
      {sentMessage ? (
        <Alert tone="success" title="Recovery instructions dispatched">
          {sentMessage}
        </Alert>
      ) : (
        <>
          {error && <Alert tone="danger" className="mb-4">{error}</Alert>}
          <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
            <Field label="Account email" htmlFor="forgot-email">
              <input
                id="forgot-email"
                type="email"
                required
                autoComplete="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="you@shamimstack.com"
                className="df-input"
              />
            </Field>
            <Button type="submit" loading={loading} className="w-full">
              Send Reset Link
            </Button>
          </form>
        </>
      )}
    </AuthShell>
  );
}

export function ResetPasswordPage() {
  useDocumentTitle('Set New Password');
  const { token } = useParams<{ token: string }>();
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const { notify } = useApp();

  const [email, setEmail] = useState(searchParams.get('email') ?? '');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [banner, setBanner] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setErrors({});
    setBanner(null);
    try {
      const res = await api.post<{ message: string }>('/auth/reset-password', {
        token: token ?? '',
        email,
        password,
        password_confirmation: confirmation,
      });
      notify(res.message);
      navigate('/login', { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setErrors(err.fieldMap());
        setBanner(err.firstError());
      } else {
        setBanner('Password reset failed.');
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthShell
      eyebrow="Argon2id Recovery"
      icon={KeyRound}
      title="Set a new password"
      subtitle="Completing reset rotates your remember token and revokes active sessions and API tokens."
      footer={
        <Link to="/login" className="font-medium text-[var(--accent)] hover:underline">
          Return to Sign in
        </Link>
      }
    >
      {banner && <Alert tone="danger" className="mb-4">{banner}</Alert>}

      <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
        <Field label="Email address" htmlFor="reset-email" error={errors.email}>
          <input id="reset-email" type="email" required className="df-input" value={email} onChange={(e) => setEmail(e.target.value)} />
        </Field>
        <Field label="New password" htmlFor="reset-pass" error={errors.password}>
          <PasswordInput
            id="reset-pass"
            required
            showStrength
            autoComplete="new-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
        </Field>
        <Field label="Confirm new password" htmlFor="reset-confirm">
          <PasswordInput
            id="reset-confirm"
            required
            autoComplete="new-password"
            value={confirmation}
            onChange={(e) => setConfirmation(e.target.value)}
          />
        </Field>
        <Button type="submit" loading={loading} className="w-full">
          Reset Password
        </Button>
      </form>
    </AuthShell>
  );
}
