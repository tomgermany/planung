import { Capacitor } from '@capacitor/core';

/**
 * Schlüssel für die native Gerätekennung und den Refresh-Token.
 * Keine dieser Informationen wird in localStorage oder sessionStorage abgelegt.
 */
const INSTALLATION_ID_KEY = 'de.planung.mobile.installation-id.v1';
const REFRESH_TOKEN_KEY = 'de.planung.mobile.refresh-token.v1';

/** Liefert das Plugin erst nach positiver nativer Plattformprüfung. */
async function getNativeBiometricPlugin() {
  if (!Capacitor.isNativePlatform()) {
    throw new Error('NATIVE_STORAGE_NOT_AVAILABLE');
  }

  // Dynamischer Import verhindert, dass die Web/PWA jemals den Plugin-Mock
  // als vermeintlich sichere Speicherung verwenden kann.
  return import('@capgo/capacitor-native-biometric');
}

/** Gibt an, ob diese Laufzeit ein echtes Capacitor-Gerät ist. */
export function isNativeApp() {
  return Capacitor.isNativePlatform();
}

/**
 * Ermittelt eine stabile Installationskennung.
 * Sie ist kein Geheimnis, wird aber ebenfalls nur im nativen Secure Storage gehalten.
 */
export async function getInstallationId() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  const saved = await NativeBiometric.isDataSaved({ key: INSTALLATION_ID_KEY });
  if (saved.isSaved) {
    const existing = await NativeBiometric.getData({ key: INSTALLATION_ID_KEY });
    if (typeof existing.value === 'string' && existing.value) return existing.value;
  }

  const installationId = globalThis.crypto?.randomUUID?.();
  if (!installationId) throw new Error('SECURE_RANDOM_UNAVAILABLE');

  await NativeBiometric.setData({ key: INSTALLATION_ID_KEY, value: installationId });
  return installationId;
}

/**
 * Speichert ausschließlich den Refresh-Token.
 * BIOMETRY_CURRENT_SET bindet den Zugriff an die aktuell registrierten
 * biometrischen Merkmale. Nach einer Änderung der Fingerabdrücke/Face-ID
 * muss sich der Benutzer bewusst erneut mit Passwort anmelden.
 */
export async function storeRefreshToken(refreshToken) {
  if (typeof refreshToken !== 'string' || refreshToken.length < 40) {
    throw new Error('INVALID_REFRESH_TOKEN');
  }

  const { NativeBiometric, AccessControl } = await getNativeBiometricPlugin();
  await NativeBiometric.setData({
    key: REFRESH_TOKEN_KEY,
    value: refreshToken,
    accessControl: AccessControl.BIOMETRY_CURRENT_SET,
    // Android verlangt bei biometrisch geschütztem setData sonst auch für
    // das Schreiben nach einer Token-Rotation eine zweite Biometrie-Abfrage.
    // Ein kurzes 60-Sekunden-Fenster erlaubt nur den unmittelbar zugehörigen
    // Refresh-Vorgang; der Token bleibt weiterhin Keystore-geschützt.
    authValidityDuration: 60,
    title: 'Dienstplanung entsperren',
    negativeButtonText: 'Abbrechen',
  });
}

/** Liest den Refresh-Token nur nach erfolgreicher System-Biometrie. */
export async function readRefreshToken() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  const saved = await NativeBiometric.isDataSaved({ key: REFRESH_TOKEN_KEY });
  if (!saved.isSaved) return null;

  const result = await NativeBiometric.getSecureData({
    key: REFRESH_TOKEN_KEY,
    reason: 'Dienstplanung sicher entsperren',
    // Passt zum kurzen Schreibfenster in storeRefreshToken(), damit die
    // Rotation nicht unmittelbar eine zweite Biometrie-Abfrage auslöst.
    authValidityDuration: 60,
  });
  return typeof result.value === 'string' && result.value ? result.value : null;
}

/** Entfernt den Refresh-Token lokal; die Server-Widerrufung erfolgt separat. */
export async function clearRefreshToken() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  await NativeBiometric.deleteData({ key: REFRESH_TOKEN_KEY });
}

/** Entfernt auch die Installationskennung, z. B. bei einem expliziten Neu-Registrieren. */
export async function resetNativeInstallation() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  await NativeBiometric.deleteData({ key: REFRESH_TOKEN_KEY }).catch(() => {});
  await NativeBiometric.deleteData({ key: INSTALLATION_ID_KEY }).catch(() => {});
}
