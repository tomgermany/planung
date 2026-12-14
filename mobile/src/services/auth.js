import { Capacitor } from '@capacitor/core';
import { apiUrl } from '../config/api.js';
import {
  clearRefreshToken,
  getInstallationId,
  isNativeApp,
  isBiometricAvailable,
  readRefreshToken,
  storeRefreshToken,
} from './native-secure-storage.js';

const LOGIN_PREFERENCE_KEY = 'planung.mobile.login-preference.v1';
let accessToken = null;
let accessTokenExpiresAt = 0;
let currentUser = null;
let refreshInFlight = null;
let csrfToken = null;
let memoryRefreshToken = null;

function isNative() { return isNativeApp(); }

/**
 * Entfernt beim nativen Logout ausschließlich temporäre Dateien der Teilen-Funktion.
 * Fehler beim Aufräumen dürfen die Abmeldung und das Löschen der Sitzung nicht verhindern.
 */
async function clearShareCache() {
  if (!isNative()) return;
  try {
    const { Filesystem, Directory } = await import('@capacitor/filesystem');
    await Filesystem.rmdir({
      path: 'planung-share',
      directory: Directory.Cache,
      recursive: true,
    });
  } catch {
    // Das Verzeichnis kann bereits fehlen oder vom Betriebssystem bereinigt worden sein.
  }
}

/** Liest die nicht geheime Nutzerentscheidung für die nächste App-Sitzung. */
function getLoginPreference() {
  try {
    const saved = localStorage.getItem(LOGIN_PREFERENCE_KEY);
    if (saved === 'biometric' || saved === 'remember' || saved === 'none') return saved;
  } catch { /* Browser-Speicher nicht verfügbar: sichere Standardanmeldung. */ }
  return null;
}

function setLoginPreference(value) {
  try { localStorage.setItem(LOGIN_PREFERENCE_KEY, value); } catch { /* Optionaler Komfortwert. */ }
}

async function requestJson(path, { method = 'GET', body, token, csrf, native = isNative() } = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;
  if (csrf) headers['X-CSRF-Token'] = csrf;
  const response = await fetch(apiUrl(path), {
    method, headers,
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

async function getCsrfToken() {
  const result = await requestJson('/api/v1/auth/csrf', { native: false });
  csrfToken = result.csrf_token;
  return csrfToken;
}

function getDeviceName(platform) {
  const agent = navigator.userAgent || '';
  if (platform === 'ios') return /iPad/i.test(agent) ? 'iPad' : 'iPhone';
  if (/Android/i.test(agent)) return 'Android-Gerät';
  return 'Mobilgerät';
}

function acceptTokens(tokens) {
  accessToken = tokens.access_token;
  accessTokenExpiresAt = Date.now() + (Number(tokens.expires_in) || 900) * 1000;
}

/** Erneuert eine native Sitzung; der Refresh-Token bleibt bei Nicht-Merken nur im RAM. */
async function refreshNativeSession() {
  if (refreshInFlight) return refreshInFlight;
  refreshInFlight = (async () => {
    const preference = getLoginPreference();
    const biometric = preference === 'biometric';
    let refreshToken = memoryRefreshToken;
    if (!refreshToken && (preference === 'biometric' || preference === 'remember')) {
      refreshToken = await readRefreshToken({ biometric });
    }
    if (!refreshToken) throw new Error('LOGIN_REQUIRED');
    const result = await requestJson('/api/v1/mobile/auth/refresh', {
      method: 'POST', body: { refresh_token: refreshToken }, native: true,
    });
    memoryRefreshToken = result.refresh_token;
    if (preference === 'biometric' || preference === 'remember') {
      await storeRefreshToken(result.refresh_token, { biometric });
    }
    acceptTokens(result);
    return accessToken;
  })();
  try { return await refreshInFlight; } finally { refreshInFlight = null; }
}

export async function getValidAccessToken() {
  if (!isNative()) return null;
  if (accessToken && accessTokenExpiresAt > Date.now() + 30_000) return accessToken;
  return refreshNativeSession();
}

/**
 * Meldet an und speichert die Sitzung nur entsprechend der aktiven Auswahl.
 * Der Refresh-Token bleibt bei deaktiviertem "Angemeldet bleiben" nur im RAM.
 */
export async function login(email, password, { biometric = false, remember = false } = {}) {
  if (isNative()) {
    const platform = Capacitor.getPlatform();
    const installationId = await getInstallationId();
    const result = await requestJson('/api/v1/mobile/auth/login', {
      method: 'POST',
      body: {
        email: email.trim(), password, installation_id: installationId,
        platform, device_name: getDeviceName(platform), app_version: '0.1.0',
      },
      native: true,
    });
    acceptTokens(result);
    currentUser = result.user;
    memoryRefreshToken = result.refresh_token;

    const preference = biometric ? 'biometric' : (remember ? 'remember' : 'none');
    setLoginPreference(preference);
    try {
      if (preference === 'biometric' || preference === 'remember') {
        await storeRefreshToken(result.refresh_token, { biometric });
      } else {
        await clearRefreshToken().catch(() => {});
      }
    } catch (error) {
      // Bei einem Speicherfehler bleibt die aktuelle Sitzung nutzbar, aber nicht dauerhaft.
      setLoginPreference('none');
      await clearRefreshToken().catch(() => {});
      console.warn('Dauerhafte Anmeldung konnte nicht eingerichtet werden.', {
        name: error?.name, message: error?.message, code: error?.code,
      });
      return { user: currentUser, biometricReady: false, storageError: error };
    }
    return { user: currentUser, biometricReady: biometric, rememberEnabled: biometric || remember };
  }

  const csrf = await getCsrfToken();
  const result = await requestJson('/api/v1/auth/login', {
    method: 'POST', body: { email: email.trim(), password }, csrf, native: false,
  });
  csrfToken = result.csrf_token;
  currentUser = result.user;
  return { user: currentUser, biometricReady: false };
}

/** Stellt eine gespeicherte native Sitzung oder die bestehende PWA-Cookie-Sitzung wieder her. */
export async function restoreSession() {
  try {
    if (isNative()) {
      const preference = getLoginPreference();
      // Keine automatische Wiederanmeldung, wenn der Nutzer dies nicht gewählt hat.
      if (preference === 'none') return null;
      // Ältere Installationen hatten noch keine Einstellung; deren Biometrie-Token bleibt nutzbar.
      if (!preference) {
        const available = await isBiometricAvailable();
        setLoginPreference(available ? 'biometric' : 'none');
        if (!available) return null;
      }
      await refreshNativeSession();
      const result = await requestJson('/api/v1/mobile/auth/me', { token: accessToken, native: true });
      currentUser = result.user;
      return currentUser;
    }
    const result = await requestJson('/api/v1/auth/me', { native: false });
    currentUser = result.user;
    return currentUser;
  } catch (error) {
    console.warn('Sitzungswiederherstellung fehlgeschlagen.', {
      name: error?.name, message: error?.message, code: error?.code, status: error?.status,
    });
    if (error.code === 'USER_CANCEL' || error.code === 'APP_CANCEL') return null;
    accessToken = null;
    accessTokenExpiresAt = 0;
    memoryRefreshToken = null;
    currentUser = null;
    return null;
  }
}

export async function logout() {
  if (isNative()) {
    try {
      const token = await getValidAccessToken();
      await requestJson('/api/v1/mobile/auth/logout', { method: 'POST', token, native: true });
    } finally {
      await clearRefreshToken().catch(() => {});
      await clearShareCache();
      setLoginPreference('none');
      memoryRefreshToken = null;
      accessToken = null;
      accessTokenExpiresAt = 0;
      currentUser = null;
    }
    return;
  }
  try {
    const csrf = csrfToken || await getCsrfToken();
    await requestJson('/api/v1/auth/logout', { method: 'POST', csrf, native: false });
  } finally { currentUser = null; csrfToken = null; }
}

export async function getBiometricLoginAvailability() {
  return isNative() ? isBiometricAvailable() : false;
}

export function getCurrentUser() { return currentUser; }
