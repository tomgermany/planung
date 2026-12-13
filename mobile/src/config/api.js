/**
 * Zentrale Konfiguration für alle PHP-API-Aufrufe.
 *
 * Die öffentliche Serveradresse ist hier zentral hinterlegt. Für lokale
 * Entwicklung kann VITE_API_BASE_URL in einer .env-Datei gesetzt werden.
 * Ein späterer Domain-/URL-Wechsel erfordert dadurch keine Änderungen
 * an Screens oder einzelnen API-Funktionen.
 *
 * Der signierte Fernkonfigurationsabruf ist ausdrücklich NICHT implementiert.
 */
const productionBaseUrl = 'https://planung.rueger.eu';
const configuredBaseUrl = import.meta.env.VITE_API_BASE_URL?.trim() || productionBaseUrl;

export const API_BASE_URL = configuredBaseUrl.replace(/\\/+$/, '');

export function apiUrl(path) {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  return `${API_BASE_URL}${normalizedPath}`;
}
