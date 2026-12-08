import { Link } from 'react-router-dom';
import { ArrowLeft, CheckCircle2, Lock, Mail, ShieldCheck, Smartphone, Trash2 } from 'lucide-react';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import { Badge } from '@/design-system';

const SIGNING_CERT_SHA256 =
  'F1:13:DA:A4:5A:AA:91:49:19:5F:EE:1F:A3:52:26:9E:EE:09:5A:10:1C:ED:79:BA:86:F4:4E:04:6E:E5:AB:18';

export function PrivacyPolicyPage() {
  useDocumentTitle('Privacy Policy & Android Data Safety');

  return (
    <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 sm:py-16">
      <div className="mb-6">
        <Link
          to="/download"
          className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-secondary)] transition-colors hover:text-[var(--accent)]"
        >
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Android App Download
        </Link>
      </div>

      <article className="df-card space-y-8 p-6 sm:p-10">
        <header className="border-b border-[var(--border-hairline)] pb-6">
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone="emerald">Effective: December 2026</Badge>
            <Badge>Web &amp; Android (com.shamimstack.devfolio)</Badge>
          </div>
          <h1 className="mt-3 text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">
            Privacy Policy &amp; Android Data Safety
          </h1>
          <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">
            This policy explains exactly how <strong>ShamimStack</strong> (
            <code className="font-mono text-[var(--text-primary)]">https://www.shamimstack.com</code> and the official
            Android companion app <code className="font-mono text-[var(--text-primary)]">com.shamimstack.devfolio</code>)
            handles account data, permissions, and security.
          </p>
        </header>

        <section className="space-y-3">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Smartphone className="h-4 w-4 text-[var(--accent)]" /> 1. Minimal Android Permissions (3 Total)
          </h2>
          <p className="text-sm leading-relaxed text-[var(--text-secondary)]">
            The ShamimStack Android app requests strictly <strong>three</strong> non-intrusive permissions and zero
            sensitive device permissions:
          </p>
          <ul className="space-y-2 text-sm text-[var(--text-secondary)]">
            <li className="flex items-start gap-2">
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
              <span>
                <code className="font-mono text-[var(--text-primary)]">INTERNET</code> &amp;{' '}
                <code className="font-mono text-[var(--text-primary)]">ACCESS_NETWORK_STATE</code> — Used solely to
                communicate over encrypted HTTPS with{' '}
                <code className="font-mono text-[var(--text-primary)]">https://www.shamimstack.com/api/v1</code>.
              </span>
            </li>
            <li className="flex items-start gap-2">
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
              <span>
                <code className="font-mono text-[var(--text-primary)]">POST_NOTIFICATIONS</code> (optional, Android
                13+) — Used only when you sign in and grant permission to display real-time chat support, order, and
                inquiry alerts.
              </span>
            </li>
            <li className="flex items-start gap-2">
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
              <span>
                <strong>Zero Restricted Permissions:</strong> We never request SMS, Call Logs, Contacts, Camera,
                Microphone, Location, Accessibility, Notification Listener, Background Boot Persistence, or
                third-party Advertising/Tracking SDKs.
              </span>
            </li>
          </ul>
        </section>

        <section className="space-y-3">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Lock className="h-4 w-4 text-[var(--accent)]" /> 2. Data Collected &amp; Cryptographic Protection
          </h2>
          <ul className="list-disc space-y-2 pl-5 text-sm leading-relaxed text-[var(--text-secondary)]">
            <li>
              <strong>Account Information:</strong> Name and email address provided voluntarily when registering or
              signing in. Passwords are hashed server-side using <strong>Argon2id</strong>; session tokens are stored
              on Android using native <strong>Android KeyStore AES-256-GCM</strong> hardware-backed encryption and
              excluded from cloud backups.
            </li>
            <li>
              <strong>Support Chat &amp; Inquiries:</strong> Messages, project briefs, and optional documents you
              voluntarily send to the AI Concierge or Hiring Desk are stored solely to answer your inquiry and deliver
              client support.
            </li>
            <li>
              <strong>Orders &amp; Licenses:</strong> Purchase records and digital license keys are linked to your
              authenticated account for invoice access and software downloads.
            </li>
            <li>
              <strong>No Data Sale or Ad Tracking:</strong> ShamimStack contains zero third-party analytics, ad
              networks, or data brokers. We never sell or rent user data.
            </li>
          </ul>
        </section>

        <section className="space-y-3">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <Trash2 className="h-4 w-4 text-[var(--accent)]" /> 3. Account &amp; Data Deletion
          </h2>
          <p className="text-sm leading-relaxed text-[var(--text-secondary)]">
            Authenticated users can revoke device tokens or permanently delete their account and associated personal
            sessions at any time from <strong>Account Settings → Delete Account</strong> (
            <code className="font-mono text-[var(--text-primary)]">DELETE /api/v1/account</code>) or by emailing{' '}
            <a href="mailto:hello@shamimstack.com" className="font-medium text-[var(--accent)] hover:underline">
              hello@shamimstack.com
            </a>
            .
          </p>
        </section>

        <section className="space-y-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-5">
          <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
            <ShieldCheck className="h-4 w-4 text-[var(--accent)]" /> 4. Publisher Identity &amp; APK Authenticity
          </h2>
          <div className="space-y-1.5 font-mono text-xs text-[var(--text-secondary)]">
            <p>
              <strong>Developer:</strong> Md. Shamim Hossain (ShamimStack, Dhaka, Bangladesh)
            </p>
            <p>
              <strong>Android Package:</strong> com.shamimstack.devfolio
            </p>
            <p className="break-all">
              <strong>Release Signing Cert SHA-256:</strong> {SIGNING_CERT_SHA256}
            </p>
            <p>
              <strong>Digital Asset Links:</strong>{' '}
              <a
                href="/.well-known/assetlinks.json"
                target="_blank"
                rel="noopener noreferrer"
                className="text-[var(--accent)] hover:underline"
              >
                https://www.shamimstack.com/.well-known/assetlinks.json
              </a>
            </p>
            <p className="flex items-center gap-1.5 pt-1">
              <Mail className="h-3.5 w-3.5 text-[var(--accent)]" />
              <a href="mailto:hello@shamimstack.com" className="text-[var(--accent)] hover:underline">
                hello@shamimstack.com
              </a>
            </p>
          </div>
        </section>
      </article>
    </div>
  );
}
