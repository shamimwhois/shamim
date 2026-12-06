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
    if (field && this.errors[field]?.[0]) {
      return this.errors[field][0];
    }
    const values = Object.values(this.errors);
    return values[0]?.[0] ?? this.message;
  }
}

function readCookie(name: string): string | null {
  const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`));
  return match?.[1] ? decodeURIComponent(match[1]) : null;
}

function readMetaCsrf(): string | null {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? null;
}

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
  } = {},
): Promise<T> {
  const method = options.method ?? 'GET';
  const isMutation = method !== 'GET';

  if (isMutation) {
    await ensureCsrfCookie();
  }

  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };

  if (isMutation) {
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) {
      headers['X-XSRF-TOKEN'] = xsrf;
    } else {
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

  const response = await fetch(`/api/v1${path}`, {
    method,
    credentials: 'same-origin',
    headers,
    body,
  });

  if (response.status === 419 && isMutation) {
    csrfReady = false;
    await ensureCsrfCookie();
    const retryXsrf = readCookie('XSRF-TOKEN');
    if (retryXsrf) headers['X-XSRF-TOKEN'] = retryXsrf;

    const retry = await fetch(`/api/v1${path}`, {
      method,
      credentials: 'same-origin',
      headers,
      body,
    });
    return parseJsonResponse<T>(retry);
  }

  return parseJsonResponse<T>(response);
}

async function parseJsonResponse<T>(response: Response): Promise<T> {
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
    const message = typeof parsed.message === 'string' && parsed.message.length > 0
      ? parsed.message
      : `Request failed with status ${response.status}`;
    const errors = (typeof parsed.errors === 'object' && parsed.errors !== null
      ? parsed.errors
      : {}) as Record<string, string[]>;
    throw new ApiError(message, response.status, errors);
  }

  return parsed as T;
}

export const api = {
  get: <T>(path: string) => apiRequest<T>(path, { method: 'GET' }),
  post: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'POST', body }),
  put: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'PUT', body }),
  patch: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'PATCH', body }),
  delete: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'DELETE', body }),
  upload: <T>(path: string, formData: FormData) => apiRequest<T>(path, { method: 'POST', formData }),
};
