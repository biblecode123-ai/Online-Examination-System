/**
 * Centralized API transport for the Ofijan student examination portal.
 *
 * Every HTTP call in this app goes through `apiRequest` so that:
 *  - the base URL is configured in exactly one place (VITE_API_BASE_URL),
 *  - the Sanctum bearer token is attached consistently,
 *  - 401 / network failures / rate limits are surfaced as one typed error,
 *  - request cancellation and timeouts work the same everywhere.
 *
 * The backend contract was verified against the Ofijan backend repository
 * (routes/api/v1/*.php) and the live API at https://instructor.ofijan.com/.
 */

/** Production backend. Override with VITE_API_BASE_URL when needed. */
export const DEFAULT_API_BASE_URL = 'https://instructor.ofijan.com';

const RAW_BASE =
  (typeof import.meta.env.VITE_API_BASE_URL === 'string' &&
    import.meta.env.VITE_API_BASE_URL.trim()) ||
  DEFAULT_API_BASE_URL;

/** e.g. https://instructor.ofijan.com (no trailing slash) */
export const API_BASE_URL = RAW_BASE.replace(/\/+$/, '');

/** All backend routes live under /api (see ofijan-backend/routes/api.php). */
export const API_ROOT_DIRECT = `${API_BASE_URL}/api`;

/** Same-origin proxy path, served only by a deployment that really has it
 *  (the Vercel serverless function in api/proxy.js). */
export const PROXY_ROOT = '/api/proxy';

const PROXY_PROBE_TIMEOUT_MS = 4_000;

/**
 * Ask the current origin whether it serves the proxy. The request goes to the
 * backend health route through the proxy, so only a live proxy answers JSON.
 * A static host answers with the SPA HTML or 404 instead.
 */
async function proxyIsAvailable(): Promise<boolean> {
  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), PROXY_PROBE_TIMEOUT_MS);
  try {
    const response = await fetch(`${PROXY_ROOT}/health`, {
      method: 'GET',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
      credentials: 'omit',
      cache: 'no-store',
    });
    if (!response.ok) return false;
    const text = (await response.text()).trim();
    if (!text.startsWith('{')) return false;
    const body = JSON.parse(text) as Record<string, unknown> | null;
    if (!body || typeof body !== 'object') return false;
    return body.status === 'ok' || body.success === true;
  } catch {
    return false;
  } finally {
    window.clearTimeout(timer);
  }
}

let rootPromise: Promise<string> | null = null;

/**
 * Decide where `/api` lives for this build. Development and any host without
 * the proxy talk to the backend directly; only a host that really answers
 * `/api/proxy` with JSON is routed through it.
 */
export function resolveApiRoot(): Promise<string> {
  if (!import.meta.env.PROD) return Promise.resolve(API_ROOT_DIRECT);
  if (!rootPromise) {
    rootPromise = proxyIsAvailable().then((available) =>
      available ? PROXY_ROOT : API_ROOT_DIRECT,
    );
  }
  return rootPromise;
}

// Start the probe while the app boots, so the first request does not wait.
if (import.meta.env.PROD) void resolveApiRoot();

/**
 * Resolve a QuestionResource `question_image` value into an <img src>.
 *
 * The backend returns either an absolute/data URL or a public-disk relative
 * path such as "questions/abc123.jpeg". A bare relative path would resolve
 * against the page origin (the SPA dev server / Vercel rewrite) and 404, so
 * storage paths are rebased onto the API origin's /storage route.
 */
export function resolveQuestionImage(src?: string | null): string | null {
  const value = src?.trim();
  if (!value) return null;
  if (/^(https?:|data:)/i.test(value)) return value;
  if (value.startsWith('/')) return `${API_BASE_URL}${value}`;
  if (value.startsWith('storage/')) return `${API_BASE_URL}/${value}`;
  return `${API_BASE_URL}/storage/${value}`;
}

const TOKEN_STORAGE_KEY = 'ofijan.student.token.v1';

export type ApiErrorKind = 'http' | 'network' | 'timeout' | 'parse';

export class ApiError extends Error {
  readonly status: number;
  readonly kind: ApiErrorKind;
  /** Backend `error_code` (e.g. DEPARTMENT_MISMATCH), when supplied. */
  readonly code?: string;
  /** Backend validation errors (`errors` bag), when supplied. */
  readonly errors?: Record<string, string[]>;
  /** Full parsed response body, so callers can read structured payloads. */
  readonly body?: unknown;

  constructor(
    message: string,
    status: number,
    kind: ApiErrorKind = 'http',
    code?: string,
    errors?: Record<string, string[]>,
    body?: unknown,
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.kind = kind;
    this.code = code;
    this.errors = errors;
    this.body = body;
  }

  /** 429 from the backend's throttle middlewares. */
  get isRateLimited(): boolean {
    return this.status === 429;
  }

  get isUnauthorized(): boolean {
    return this.status === 401;
  }

  /** Recoverable without user intervention — worth a manual retry. */
  get isRetryable(): boolean {
    return this.kind === 'network' || this.kind === 'timeout' || this.status >= 500;
  }
}

// ---------------------------------------------------------------------------
// Token storage
// ---------------------------------------------------------------------------

export function getToken(): string | null {
  try {
    return window.localStorage.getItem(TOKEN_STORAGE_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) window.localStorage.setItem(TOKEN_STORAGE_KEY, token);
    else window.localStorage.removeItem(TOKEN_STORAGE_KEY);
  } catch {
    /* storage unavailable — the session simply won't survive a reload */
  }
}

// ---------------------------------------------------------------------------
// Session expiry broadcast (any 401 outside of login drops the session)
// ---------------------------------------------------------------------------

type Listener = () => void;
const sessionListeners = new Set<Listener>();

export function onSessionExpired(listener: Listener): () => void {
  sessionListeners.add(listener);
  return () => sessionListeners.delete(listener);
}

function broadcastSessionExpired(): void {
  sessionListeners.forEach((listener) => {
    try {
      listener();
    } catch {
      /* one bad listener must not break the rest */
    }
  });
}

// ---------------------------------------------------------------------------
// Request
// ---------------------------------------------------------------------------

export type QueryValue = string | number | boolean | null | undefined;

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  /** JSON body (serialized automatically). */
  body?: unknown;
  /** Query string parameters; null/undefined entries are dropped. */
  query?: Record<string, QueryValue>;
  /** Caller-controlled cancellation (React Query abort signals, etc.). */
  signal?: AbortSignal;
  /** Defaults to 20s for reads, 30s for writes. */
  timeoutMs?: number;
  /** Do not attach the bearer token (login/logout-less public routes). */
  skipAuth?: boolean;
  /** Override the base URL for this request (e.g., bypass proxy). */
  baseUrl?: string;
}

const DEFAULT_TIMEOUT_READ = 20_000;
const DEFAULT_TIMEOUT_WRITE = 30_000;

// ---------------------------------------------------------------------------
// Server clock sampling
// ---------------------------------------------------------------------------

let serverClock: { serverMs: number; sampledAt: number } | null = null;

/** Record an authoritative server timestamp (heartbeat `server_time`, etc.). */
export function noteServerTime(iso: string | number | null | undefined): void {
  if (iso === null || iso === undefined) return;
  const serverMs = typeof iso === 'number' ? iso : Date.parse(iso);
  if (Number.isNaN(serverMs)) return;
  serverClock = { serverMs, sampledAt: Date.now() };
}

/**
 * Best-effort current server time, so countdowns are immune to a skewed
 * client clock. Falls back to the local clock before the first sample.
 */
export function serverNow(): number {
  if (!serverClock) return Date.now();
  return serverClock.serverMs + (Date.now() - serverClock.sampledAt);
}

async function buildUrl(
  path: string,
  query?: Record<string, QueryValue>,
  baseUrl?: string,
): Promise<string> {
  // e.g. /api/proxy + /v1/login, or https://instructor.ofijan.com/api + /v1/login
  const root = baseUrl || (await resolveApiRoot());
  const url = `${root}${path.startsWith('/') ? path : `/${path}`}`;
  if (!query) return url;
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === null || value === undefined || value === '') continue;
    params.append(key, String(value));
  }
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

function linkSignals(
  external: AbortSignal | undefined,
  timeoutMs: number,
): { signal: AbortSignal; cleanup: () => void; timedOut: () => boolean } {
  const controller = new AbortController();
  let timedOut = false;

  const timer = window.setTimeout(() => {
    timedOut = true;
    controller.abort();
  }, timeoutMs);

  const onExternalAbort = () => controller.abort();
  if (external) {
    if (external.aborted) controller.abort();
    else external.addEventListener('abort', onExternalAbort);
  }

  return {
    signal: controller.signal,
    cleanup: () => {
      window.clearTimeout(timer);
      external?.removeEventListener('abort', onExternalAbort);
    },
    timedOut: () => timedOut,
  };
}

async function parseBody(response: Response): Promise<unknown> {
  const text = await response.text();
  if (!text) return null;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return null;
  }
}

function messageFromBody(body: unknown, fallback: string): string {
  if (body && typeof body === 'object') {
    const record = body as Record<string, unknown>;
    if (typeof record.message === 'string' && record.message) return record.message;
    if (typeof record.error === 'string' && record.error) return record.error;
    if (typeof record.error_type === 'string' && record.error_type) return record.error_type;
  }
  return fallback;
}

/**
 * Perform an API request against the Ofijan backend.
 *
 * Resolves with the parsed JSON body, rejects with {@link ApiError}.
 */
export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const {
    method = 'GET',
    body,
    query,
    signal,
    timeoutMs = body ? DEFAULT_TIMEOUT_WRITE : DEFAULT_TIMEOUT_READ,
    skipAuth = false,
    baseUrl,
  } = options;

  const headers: Record<string, string> = { Accept: 'application/json' };
  // A FormData body must be sent as-is so the browser can set the multipart
  // boundary; everything else is JSON.
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body !== undefined && !isFormData) headers['Content-Type'] = 'application/json';

  const token = skipAuth ? null : getToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  const { signal: linkedSignal, cleanup, timedOut } = linkSignals(signal, timeoutMs);

  let response: Response;
  try {
    response = await fetch(await buildUrl(path, query, baseUrl), {
      method,
      headers,
      body:
        body === undefined ? undefined : isFormData ? (body as FormData) : JSON.stringify(body),
      signal: linkedSignal,
      credentials: 'omit',
    });
  } catch (error) {
    cleanup();
    if (timedOut()) {
      throw new ApiError('The server took too long to respond. Please try again.', 0, 'timeout');
    }
    if ((error as Error)?.name === 'AbortError') throw error;
    throw new ApiError(
      'Could not reach the examination server. Check your connection and retry.',
      0,
      'network',
    );
  }
  cleanup();

  // CORS-safelisted `Date` header gives a server-clock sample on every call.
  const dateHeader = response.headers.get('date');
  if (dateHeader) noteServerTime(dateHeader);

  const parsed = await parseBody(response);

  if (!response.ok) {
    const status = response.status;
    const record = (parsed ?? {}) as Record<string, unknown>;
    const errors =
      record.errors && typeof record.errors === 'object'
        ? (record.errors as Record<string, string[]>)
        : undefined;
    const code =
      typeof record.error_code === 'string'
        ? record.error_code
        : typeof record.code === 'string'
          ? record.code
          : undefined;

    // A 401 on any authenticated call means the token is gone/expired.
    if (status === 401 && !skipAuth && !path.endsWith('/login')) {
      setToken(null);
      broadcastSessionExpired();
    }

    throw new ApiError(
      messageFromBody(parsed, `Request failed (HTTP ${status}).`),
      status,
      'http',
      code,
      errors,
      parsed,
    );
  }

  return parsed as T;
}

/**
 * Download a binary payload (an Excel export) from the Ofijan backend.
 *
 * `apiRequest` parses JSON, so binary responses need their own path. This
 * helper still goes through the same base URL, the same bearer token and the
 * same timeout/Abort handling as every other call.
 */
export async function apiBlob(
  path: string,
  options: { query?: Record<string, QueryValue>; signal?: AbortSignal; timeoutMs?: number } = {},
): Promise<Blob> {
  const { query, signal, timeoutMs = 120_000 } = options;

  const headers: Record<string, string> = { Accept: '*/*' };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  const { signal: linkedSignal, cleanup, timedOut } = linkSignals(signal, timeoutMs);

  let response: Response;
  try {
    response = await fetch(await buildUrl(path, query), {
      method: 'GET',
      headers,
      signal: linkedSignal,
      credentials: 'omit',
    });
  } catch (error) {
    cleanup();
    if (timedOut()) {
      throw new ApiError('The export took too long to download. Please try again.', 0, 'timeout');
    }
    if ((error as Error)?.name === 'AbortError') throw error;
    throw new ApiError(
      'Could not reach the examination server. Check your connection and retry.',
      0,
      'network',
    );
  }
  cleanup();

  if (!response.ok) {
    const parsed = await parseBody(response);
    if (response.status === 401) {
      setToken(null);
      broadcastSessionExpired();
    }
    throw new ApiError(
      messageFromBody(parsed, `The export failed (HTTP ${response.status}).`),
      response.status,
      'http',
      undefined,
      undefined,
      parsed,
    );
  }

  return response.blob();
}
