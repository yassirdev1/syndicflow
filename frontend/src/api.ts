// In local development, route API requests through Vite so the browser stays
// on one origin (localhost OR 127.0.0.1) and Sanctum cookies remain first-party.
const configuredApi = (import.meta.env.VITE_API_URL || '').trim().replace(/\/$/, '')
const API = (() => {
  if (!configuredApi || typeof window === 'undefined') return ''
  try {
    return new URL(configuredApi, window.location.origin).origin === window.location.origin
      ? ''
      : configuredApi
  } catch {
    return configuredApi
  }
})()

function xsrf() {
  const part = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
  return part ? decodeURIComponent(part.split('=').slice(1).join('=')) : ''
}

export async function api<T = any>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  headers.set('X-Requested-With', 'XMLHttpRequest')
  if (!(options.body instanceof FormData) && options.body) headers.set('Content-Type', 'application/json')

  if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
    const token = xsrf()
    if (token) headers.set('X-XSRF-TOKEN', token)
  }

  const response = await fetch(`${API}${path}`, { ...options, headers, credentials: 'include' })
  if (response.status === 204) return undefined as T

  const payload = await response.json().catch(() => ({}))
  if (!response.ok) {
    const errors = Object.values(payload.errors || {}).flat()
    throw new Error(String(payload.message || errors.join(' ') || `HTTP ${response.status}`))
  }
  return payload as T
}

export async function csrf() {
  const response = await fetch(`${API}/sanctum/csrf-cookie`, { credentials: 'include' })
  if (!response.ok) throw new Error('Impossible d’initialiser la session sécurisée.')
}

export { API }
