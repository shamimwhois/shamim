export class ApiError extends Error {
  public readonly status: number;
  public readonly errors: Record<string, string[]>;

  constructor(message: string, status: number, errors: Record<string, string[]> = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }

  firstError(field?: string): string {
    if (field && this.errors[field]?.[0]) return this.errors[field][0];
    return Object.values(this.errors)[0]?.[0] ?? this.message;
  }

  fieldMap(): Record<string, string> {
    const out: Record<string, string> = {};
    for (const [k, list] of Object.entries(this.errors)) {
      if (list[0]) out[k] = list[0];
    }
    return out;
  }
}

function readCookie(name: string): string | null {
  const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`));
  return match?.[1] ? decodeURIComponent(match[1]) : null;
}

const readMetaCsrf = (): string | null =>
  document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? null;

let csrfReady = false;

async function ensureCsrfCookie(): Promise<void> {
  if (csrfReady || readCookie('XSRF-TOKEN')) {
    csrfReady = true;
    return;
  }
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
  csrfReady = true;
}

export async function apiRequest<T>(
  path: string,
  options: {
    method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    body?: unknown;
    formData?: FormData;
    signal?: AbortSignal;
    headers?: Record<string, string>;
  } = {},
): Promise<T> {
  const method = options.method ?? 'GET';
  const isMutation = method !== 'GET';

  if (isMutation) await ensureCsrfCookie();

  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    ...(options.headers ?? {}),
  };

  if (isMutation) {
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;
    else {
      const meta = readMetaCsrf();
      if (meta) headers['X-CSRF-TOKEN'] = meta;
    }
  }

  let body: BodyInit | undefined;
  if (options.formData) {
    body = options.formData;
  } else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }

  const exec = () =>
    fetch(`/api/v1${path}`, {
      method,
      credentials: 'same-origin',
      headers,
      body,
      signal: options.signal,
    });

  let response = await exec();

  if (response.status === 419 && isMutation) {
    csrfReady = false;
    await ensureCsrfCookie();
    const retryXsrf = readCookie('XSRF-TOKEN');
    if (retryXsrf) headers['X-XSRF-TOKEN'] = retryXsrf;
    response = await exec();
  }

  const text = await response.text();
  let parsed: Record<string, unknown> = {};
  if (text) {
    try {
      parsed = JSON.parse(text) as Record<string, unknown>;
    } catch {
      parsed = { message: text };
    }
  }

  if (!response.ok) {
    const message =
      typeof parsed.message === 'string' && parsed.message.length > 0
        ? parsed.message
        : `Request failed (${response.status})`;
    const errors = (typeof parsed.errors === 'object' && parsed.errors !== null
      ? parsed.errors
      : {}) as Record<string, string[]>;
    throw new ApiError(message, response.status, errors);
  }

  return parsed as T;
}

export const api = {
  get: <T>(path: string, signal?: AbortSignal, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'GET', signal, headers }),
  post: <T>(path: string, body?: unknown, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'POST', body, headers }),
  put: <T>(path: string, body?: unknown, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'PUT', body, headers }),
  patch: <T>(path: string, body?: unknown, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'PATCH', body, headers }),
  delete: <T>(path: string, body?: unknown, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'DELETE', body, headers }),
  upload: <T>(path: string, formData: FormData, headers?: Record<string, string>) =>
    apiRequest<T>(path, { method: 'POST', formData, headers }),
};
