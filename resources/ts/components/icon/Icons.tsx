import type { ComponentType } from 'react';
import {
  Activity,
  Bot,
  BrainCircuit,
  Building2,
  Code2,
  Cpu,
  CreditCard,
  Database,
  FlaskConical,
  Globe,
  Landmark,
  Layers,
  Lock,
  Mail,
  Rss,
  Server,
  ShieldCheck,
  Smartphone,
  Sparkles,
  Wallet,
  Workflow,
  Zap,
} from 'lucide-react';
import {
  siAnthropic,
  siBinance,
  siBitcoin,
  siDocker,
  siGithub,
  siGmail,
  siGooglegemini,
  siKubernetes,
  siLaravel,
  siMistralai,
  siMysql,
  siOllama,
  siOpenrouter,
  siPaypal,
  siPhp,
  siPostgresql,
  siReact,
  siRedis,
  siStripe,
  siTailwindcss,
  siTelegram,
  siTypescript,
  siVite,
  siWhatsapp,
  siX,
  type SimpleIcon,
} from 'simple-icons';

export interface IconProps {
  className?: string;
  title?: string;
}

/**
 * Custom geometric ShamimStack / DevFolio emblem matching /favicon.svg.
 */
export function BrandMarkIcon({ className = 'h-7 w-7', title }: IconProps) {
  return (
    <svg
      viewBox="0 0 64 64"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      className={className}
      aria-hidden={title ? undefined : true}
      role={title ? 'img' : undefined}
    >
      {title && <title>{title}</title>}
      <rect x="2" y="2" width="60" height="60" rx="15" fill="#0F172A" />
      <rect x="3" y="3" width="58" height="58" rx="14" stroke="#10B981" strokeOpacity="0.45" strokeWidth="2.5" />
      <path d="M18 22L29 32L18 42" stroke="#10B981" strokeWidth="4.75" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M33 42H46" stroke="#F8FAFC" strokeWidth="4.75" strokeLinecap="round" />
      <circle cx="44" cy="22" r="4.25" fill="#10B981" />
    </svg>
  );
}

const SIMPLE_ICON_MAP: Record<string, SimpleIcon> = {
  github: siGithub,
  x: siX,
  twitter: siX,
  telegram: siTelegram,
  laravel: siLaravel,
  php: siPhp,
  react: siReact,
  typescript: siTypescript,
  ts: siTypescript,
  postgresql: siPostgresql,
  postgres: siPostgresql,
  mysql: siMysql,
  redis: siRedis,
  docker: siDocker,
  kubernetes: siKubernetes,
  k8s: siKubernetes,
  stripe: siStripe,
  binance: siBinance,
  bitcoin: siBitcoin,
  crypto: siBitcoin,
  gemini: siGooglegemini,
  'google-gemini': siGooglegemini,
  anthropic: siAnthropic,
  claude: siAnthropic,
  ollama: siOllama,
  openrouter: siOpenrouter,
  mistral: siMistralai,
  vite: siVite,
  tailwind: siTailwindcss,
  tailwindcss: siTailwindcss,
  paypal: siPaypal,
  whatsapp: siWhatsapp,
  gmail: siGmail,
};

function renderSimpleIcon(icon: SimpleIcon, className: string, title?: string) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="currentColor"
      className={className}
      aria-hidden={title ? undefined : true}
      role={title ? 'img' : undefined}
    >
      {title && <title>{title}</title>}
      <path d={icon.path} />
    </svg>
  );
}

/**
 * Renders authentic brand/tech vector marks backed by `simple-icons` plus
 * clean geometric SVGs for providers omitted by upstream brand trademark lists.
 */
export function BrandIcon({
  name,
  className = 'h-4 w-4',
  title,
}: IconProps & { name: string }) {
  const key = name.trim().toLowerCase();

  const simple = SIMPLE_ICON_MAP[key];
  if (simple) {
    return renderSimpleIcon(simple, className, title);
  }

  if (key === 'linkedin') {
    return (
      <svg
        viewBox="0 0 24 24"
        fill="currentColor"
        className={className}
        aria-hidden={title ? undefined : true}
        role={title ? 'img' : undefined}
      >
        {title && <title>{title}</title>}
        <path d="M19 3A2 2 0 0 1 21 5V19A2 2 0 0 1 19 21H5A2 2 0 0 1 3 19V5A2 2 0 0 1 5 3H19M8.34 17.34V10.17H6V17.34H8.34M7.17 9.21C7.92 9.21 8.53 8.6 8.53 7.84C8.53 7.09 7.92 6.48 7.17 6.48C6.42 6.48 5.81 7.09 5.81 7.84C5.81 8.6 6.42 9.21 7.17 9.21M18 17.34V13.4C18 11.47 16.97 10.02 14.99 10.02C13.86 10.02 13.06 10.64 12.74 11.23H12.7V10.17H10.46V17.34H12.8V13.79C12.8 12.85 12.98 11.95 14.13 11.95C15.27 11.95 15.66 12.99 15.66 13.85V17.34H18Z" />
      </svg>
    );
  }

  if (key === 'openai') {
    return (
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.75"
        strokeLinecap="round"
        strokeLinejoin="round"
        className={className}
        aria-hidden={title ? undefined : true}
        role={title ? 'img' : undefined}
      >
        {title && <title>{title}</title>}
        <circle cx="12" cy="12" r="9" />
        <path d="M12 3v9l7.8 4.5M12 12L4.2 16.5M12 12l7.8-4.5M12 12L4.2 7.5M12 21v-9" />
      </svg>
    );
  }

  if (key === 'deepseek' || key === 'xai' || key === 'groq') {
    return <BrainCircuit className={className} aria-hidden="true" />;
  }

  if (key === 'email' || key === 'mail') {
    return <Mail className={className} aria-hidden="true" />;
  }

  if (key === 'rss') {
    return <Rss className={className} aria-hidden="true" />;
  }

  return <Globe className={className} aria-hidden="true" />;
}

/**
 * Distinct brand icon for each Multi-LLM Registry driver.
 */
export function LlmDriverIcon({ driver, className = 'h-4 w-4' }: { driver: string; className?: string }) {
  const key = driver.trim().toLowerCase();
  if (key === 'gemini') return <BrandIcon name="gemini" className={className} />;
  if (key === 'openai') return <BrandIcon name="openai" className={className} />;
  if (key === 'anthropic') return <BrandIcon name="anthropic" className={className} />;
  if (key === 'ollama') return <BrandIcon name="ollama" className={className} />;
  if (key === 'openrouter') return <BrandIcon name="openrouter" className={className} />;
  if (key === 'mistral') return <BrandIcon name="mistral" className={className} />;
  if (key === 'xai') return <BrandIcon name="x" className={className} />;
  if (key === 'deepseek' || key === 'groq') return <BrainCircuit className={className} aria-hidden="true" />;
  if (key === 'openai-compatible') return <Server className={className} aria-hidden="true" />;
  return <Cpu className={className} aria-hidden="true" />;
}

/**
 * Distinct visual icon for each real payment gateway driver.
 */
export function PaymentGatewayIcon({ driver, className = 'h-4 w-4' }: { driver: string; className?: string }) {
  const key = driver.trim().toLowerCase();
  if (key === 'stripe') return <BrandIcon name="stripe" className={className} />;
  if (key === 'binance') return <BrandIcon name="binance" className={className} />;
  if (key === 'crypto') return <BrandIcon name="bitcoin" className={className} />;
  if (key === 'sslcommerz') return <ShieldCheck className={className} aria-hidden="true" />;
  if (key === 'bkash') return <Wallet className={className} aria-hidden="true" />;
  if (key === 'nagad') return <Smartphone className={className} aria-hidden="true" />;
  if (key === 'manual') return <Landmark className={className} aria-hidden="true" />;
  return <CreditCard className={className} aria-hidden="true" />;
}

/**
 * Resolve optional tech brand icon from a stack chip label (returns null when generic).
 */
export function resolveTechBrandKey(label: string): string | null {
  const v = label.trim().toLowerCase();
  if (v.includes('laravel')) return 'laravel';
  if (v.startsWith('php')) return 'php';
  if (v.includes('react')) return 'react';
  if (v.includes('typescript')) return 'typescript';
  if (v.includes('postgres')) return 'postgresql';
  if (v.includes('mysql')) return 'mysql';
  if (v.includes('redis')) return 'redis';
  if (v.includes('docker')) return 'docker';
  if (v.includes('kubernetes') || v === 'k8s') return 'kubernetes';
  if (v.includes('stripe')) return 'stripe';
  if (v.includes('telegram')) return 'telegram';
  if (v.includes('vite')) return 'vite';
  if (v.includes('tailwind')) return 'tailwind';
  if (v.includes('ollama')) return 'ollama';
  if (v.includes('gemini')) return 'gemini';
  if (v.includes('github')) return 'github';
  if (v.includes('paypal')) return 'paypal';
  return null;
}

const CAPABILITY_ICON_MAP: Record<string, ComponentType<{ className?: string }>> = {
  'cube-transparent': Layers,
  'circle-stack': Database,
  'shield-check': ShieldCheck,
  sparkles: Sparkles,
  signal: Activity,
  bolt: Zap,
  beaker: FlaskConical,
  brain: BrainCircuit,
  bot: Bot,
  code: Code2,
  server: Server,
  globe: Globe,
  lock: Lock,
  cpu: Cpu,
  workflow: Workflow,
  building: Building2,
};

export const CAPABILITY_ICON_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'cube-transparent', label: 'Architecture Layers' },
  { value: 'circle-stack', label: 'Database Stack' },
  { value: 'shield-check', label: 'Security Shield' },
  { value: 'sparkles', label: 'AI & Automation' },
  { value: 'brain', label: 'AI Brain' },
  { value: 'signal', label: 'Observability & Signal' },
  { value: 'bolt', label: 'High Performance' },
  { value: 'code', label: 'Code & APIs' },
  { value: 'server', label: 'Infrastructure' },
  { value: 'beaker', label: 'Testing & QA' },
  { value: 'lock', label: 'Identity & Auth' },
  { value: 'workflow', label: 'Pipelines & Queues' },
];

export function CapabilityIcon({ name, className = 'h-4 w-4' }: { name?: string | null; className?: string }) {
  const key = (name ?? 'cube-transparent').trim().toLowerCase();
  const Icon = CAPABILITY_ICON_MAP[key] ?? Layers;
  return <Icon className={className} aria-hidden="true" />;
}
