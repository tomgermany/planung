import { Capacitor } from '@capacitor/core';
import { apiUrl } from '../config/api.js';
import {
  clearRefreshToken,
  getInstallationId,
  isNativeApp,
  readRefreshToken,
  storeRefreshToken,
} from './native-secure-storage.js';

let accessToken = null;
let accessTokenExpiresAt = 0;
let currentUser = null;
let refreshInFlight = null;
let csrfToken = null;

function isNative() {
  return isNativeApp();
}

/** Einheitlicher JSON-Aufruf; native Tokens und PWA-Cookies bleiben getrennt. */
async function requestJson(path, { method = 'GET', body, token, csrf, native = isNative() } = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;
  if (csrf) headers['X-CSRF-Token'] = csrf;

  const response = await fetch(apiUrl(path), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: native ? 'omit' : 'same-origin',
    cache: 'no-store',
  });

  const payload = await response.json().catch(() => null);
  if (!response.ok) {
    const error = new Error(payload?.message || `Anmeldung fehlgeschlagen (${response.status}).`);
    error.status = response.status;
    error.code = payload?.code;
    throw error;
  }
  return payload;
}

/** Holt für PWA-Anfragen das CSRF-Token aus der bestehenden PHP-Sitzung. */
async function getCsrfToken() {
  const result = await requestJson('/api/v1/auth/csrf', { native: false });
  csrfToken = result.csrf_token;
  return csrfToken;
}

/** Liefert einen zufälligen, nicht geheimen Gerätenamen ohne zusätzliche Geräteberechtigungen. */
function getDeviceName(platform) {
  const agent = navigator.userAgent || '';
  if (platform === 'ios') return /iPad/i.test(agent) ? 'iPad' : 'iPhone';
  if (/Android/i.test(agent)) return 'Android-Gerät';
  return 'Mobilgerät';
}

/** Speichert Token nur im Arbeitsspeicher und setzt dessen lokale Ablaufzeit. */
function acceptTokens(tokens) {
  accessToken = tokens.access_token;
  accessTokenExpiresAt = Date.now() + (Number(tokens.expires_in) || 900) * 1000;
}

/**
 * Rotiert den Refresh-Token genau einmal gleichzeitig.
 * Das ist wichtig, weil der Server jede Wiederverwendung eines bereits
 * verbrauchten Refresh-Tokens als möglichen Angriff wertet und das Gerät sperrt.
 */
async function refreshNativeSession() {
  if (refreshInFlight) return refreshInFlight;

  refreshInFlight = (async () => {
    const refreshToken = await readRefreshToken();
    if (!refreshToken) throw new Error('LOGIN_REQUIRED');

    const result = await requestJson('/api/v1/mobile/auth/refresh', {
      method: 'POST',
      body: { refresh_token: refreshToken },
      native: true,
    });

    // Erst den neuen Refresh-Token sicher ablegen, dann den Access-Token freigeben.
    // Bei Speicherfehlern wird keine alte, bereits verbrauchte Token-Version benutzt.
    await storeRefreshToken(result.refresh_token);
    acceptTokens(result);
    return accessToken;
  })();

  try {
    return await refreshInFlight;
  } finally {
    refreshInFlight = null;
  }
}

/** Liefert einen gültigen Access-Token und erneuert ihn vor Ablauf. */
export async function getValidAccessToken() {
  if (!isNative()) return null;
  if (accessToken && accessTokenExpiresAt > Date.now() + 30_000) return accessToken;
  return refreshNativeSession();
}

/** Meldet ein natives Gerät an und fordert die biometrische Speicherung an. */
export async function login(email, password) {
  if (isNative()) {
    const platform = Capacitor.getPlatform();
    const installationId = await getInstallationId();
    const result = await requestJson('/api/v1/mobile/auth/login', {
      method: 'POST',
      body: {
        email: email.trim(),
        password,
        installation_id: installationId,
        platform,
        device_name: getDeviceName(platform),
        app_version: '0.1.0',
      },
      native: true,
    });

    acceptTokens(result);
    currentUser = result.user;

    try {
      await storeRefreshToken(result.refresh_token);
      return { user: currentUser, biometricReady: true };
    } catch (error) {
      // Kein unsicherer Fallback: Ohne Biometrie bleibt nur der kurzlebige
      // Access-Token im RAM. Nach dessen Ablauf ist eine Passwortanmeldung nötig.
      console.warn('Biometrisch geschützter Sitzungsspeicher nicht verfügbar.');
      return { user: currentUser, biometricReady: false, storageError: error };
    }
  }

  const csrf = await getCsrfToken();
  const result = await requestJson('/api/v1/auth/login', {
    method: 'POST',
    body: { email: email.trim(), password },
    csrf,
    native: false,
  });
  csrfToken = result.csrf_token;
  currentUser = result.user;
  return { user: currentUser, biometricReady: false };
}

/** Stellt eine vorhandene native Sitzung per Biometrie oder eine PWA-Sitzung per Cookie wieder her. */
export async function restoreSession() {
  try {
    if (isNative()) {
      await refreshNativeSession();
      const result = await requestJson('/api/v1/mobile/auth/me', {
        token: accessToken,
        native: true,
      });
      currentUser = result.user;
      return currentUser;
    }

    const result = await requestJson('/api/v1/auth/me', { native: false });
    currentUser = result.user;
    return currentUser;
  } catch (error) {
    // Diagnose ohne Geheimnisse: Weder Access- noch Refresh-Token protokollieren.
    // So lässt sich unterscheiden, ob Secure Storage, Biometrie oder API scheitert.
    console.warn('Sitzungswiederherstellung fehlgeschlagen.', {
      name: error?.name,
      message: error?.message,
      code: error?.code,
      status: error?.status,
    });

    // Biometrie-Abbruch ist kein Server-Logout. Der Benutzer kann die Anmeldung
    // erneut versuchen; ein ungültiger/abgelaufener Token führt zum Login-Bildschirm.
    if (error.code === 'USER_CANCEL' || error.code === 'APP_CANCEL') return null;
    accessToken = null;
    accessTokenExpiresAt = 0;
    currentUser = null;
    return null;
  }
}

/** Beendet die aktuelle Sitzung serverseitig und löscht native Geheimnisse. */
export async function logout() {
  if (isNative()) {
    try {
      const token = await getValidAccessToken();
      await requestJson('/api/v1/mobile/auth/logout', { method: 'POST', token, native: true });
    } finally {
      await clearRefreshToken().catch(() => {});
      accessToken = null;
      accessTokenExpiresAt = 0;
      currentUser = null;
    }
    return;
  }

  try {
    const csrf = csrfToken || await getCsrfToken();
    await requestJson('/api/v1/auth/logout', { method: 'POST', csrf, native: false });
  } finally {
    currentUser = null;
    csrfToken = null;
  }
}

export function getCurrentUser() {
  return currentUser;
}
