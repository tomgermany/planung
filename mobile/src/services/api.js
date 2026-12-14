import { apiUrl } from '../config/api.js';
import { getValidAccessToken } from './auth.js';
import { isNativeApp } from './native-secure-storage.js';

/**
 * Gemeinsamer API-Client für PWA und native App.
 * Native Aufrufe verwenden ausschließlich Bearer-Tokens und den freigegebenen
 * /mobile/data/-Pfad. Die PWA nutzt weiterhin PHP-Cookies und CSRF.
 */
export async function apiRequest(path, { method = 'GET', body, csrfToken, signal } = {}) {
  const native = isNativeApp();
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (csrfToken && !native) headers['X-CSRF-Token'] = csrfToken;

  let requestPath = path;
  if (native && path.startsWith('/api/v1/team/')) {
    requestPath = path.replace('/api/v1/team/', '/api/v1/mobile/data/team/');
  }

  if (native) {
    const token = await getValidAccessToken();
    headers.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(apiUrl(requestPath), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: native ? 'omit' : 'same-origin',
    cache: 'no-store',
    signal,
  });

  const payload = await response.json().catch(() => null);
  if (!response.ok) {
    const error = new Error(payload?.message || `API-Anfrage fehlgeschlagen (${response.status}).`);
    error.status = response.status;
    error.code = payload?.code;
    throw error;
  }
  return payload;
}
