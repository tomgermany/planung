/**
 * Zentrale Konfiguration für alle PHP-API-Aufrufe.
 *
 * Die Serveradresse wird absichtlich nur an dieser Stelle festgelegt.
 * Für lokale Entwicklung kann VITE_API_BASE_URL in einer .env-Datei gesetzt
 * werden. Ein späterer Domain-/URL-Wechsel erfordert dadurch keine Änderungen
 * an Screens oder einzelnen API-Funktionen.
 *
 * Der signierte Fernkonfigurationsabruf ist ausdrücklich NICHT implementiert.
 */
const configuredBaseUrl = import.meta.env.VITE_API_BASE_URL?.trim() ?? '';

export const API_BASE_URL = configuredBaseUrl.replace(/\/+$/, '');

export function apiUrl(path) {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  return `${API_BASE_URL}${normalizedPath}`;
}
