import { apiUrl } from '../config/api.js';

/**
 * Minimaler API-Client für die bestehende PHP-REST-API.
 *
 * In dieser Grundstufe werden bewusst noch keine Zugangsdaten gespeichert und
 * keine native Token-Anmeldung simuliert. Der Client ist vorbereitet, wird
 * aber erst nach Umsetzung des sicheren Mobile-Login-Flows produktiv genutzt.
 */
export async function apiRequest(path, { method = 'GET', body, csrfToken, signal } = {}) {
  const headers = { Accept: 'application/json' };

  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

  const response = await fetch(apiUrl(path), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: 'include',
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
