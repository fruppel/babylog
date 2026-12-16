const API_BASE = '/api'
export const TOKEN_KEY = 'babylog_admin_token'

/**
 * "Angemeldet bleiben" keeps the token in localStorage; without it, sessionStorage, which the browser
 * drops with the tab. Whichever holds one is the session.
 */
export function storedItem(key: string): string | null {
  return localStorage.getItem(key) ?? sessionStorage.getItem(key)
}

/** An answer other than 2xx, with the message the API wrote for people. */
export class ApiError extends Error {
  readonly status: number
  readonly body: Record<string, unknown>

  constructor(status: number, body: Record<string, unknown>) {
    super(typeof body.error === 'string' ? body.error : `Fehler ${status}`)
    this.status = status
    this.body = body
  }
}

/** Fired on any 401, so the auth context can drop a token the server no longer accepts. */
export const UNAUTHORIZED_EVENT = 'babylog:unauthorized'

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const token = storedItem(TOKEN_KEY)
  let res: Response
  try {
    res = await fetch(`${API_BASE}${path}`, {
      method,
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new ApiError(0, { error: 'Keine Verbindung zum Server.' })
  }

  if (res.status === 204) return undefined as T

  const data = (await res.json().catch(() => ({}))) as Record<string, unknown>
  if (!res.ok) {
    if (res.status === 401 && token) window.dispatchEvent(new Event(UNAUTHORIZED_EVENT))
    throw new ApiError(res.status, data)
  }
  return data as T
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body: unknown = {}) => request<T>('POST', path, body),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, body),
  del: (path: string) => request<void>('DELETE', path),
}
