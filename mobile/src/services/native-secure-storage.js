import { Capacitor } from '@capacitor/core';

const INSTALLATION_ID_KEY = 'de.planung.mobile.installation-id.v1';
const REFRESH_TOKEN_KEY = 'de.planung.mobile.refresh-token.v1';

/** Liefert das native Biometrie-Plugin ausschließlich auf echten Geräten. */
async function getNativeBiometricPlugin() {
  if (!Capacitor.isNativePlatform()) throw new Error('NATIVE_STORAGE_NOT_AVAILABLE');
  return import('@capgo/capacitor-native-biometric');
}

export function isNativeApp() {
  return Capacitor.isNativePlatform();
}

/** Prüft, ob auf diesem Gerät aktuell Biometrie eingerichtet und nutzbar ist. */
export async function isBiometricAvailable() {
  if (!isNativeApp()) return false;
  try {
    const { NativeBiometric } = await getNativeBiometricPlugin();
    const result = await NativeBiometric.isAvailable({ useFallback: false });
    return result.isAvailable === true;
  } catch (error) {
    console.warn('Biometrische Anmeldung ist auf diesem Gerät nicht verfügbar.');
    return false;
  }
}

/** Ermittelt eine stabile, nicht geheime Installationskennung im Gerätespeicher. */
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
 * Speichert den Refresh-Token verschlüsselt im nativen Speicher.
 * Mit biometric=true ist zum Lesen eine biometrische Bestätigung erforderlich.
 */
export async function storeRefreshToken(refreshToken, { biometric = true } = {}) {
  if (typeof refreshToken !== 'string' || refreshToken.length < 40) {
    throw new Error('INVALID_REFRESH_TOKEN');
  }
  const { NativeBiometric, AccessControl } = await getNativeBiometricPlugin();
  const options = { key: REFRESH_TOKEN_KEY, value: refreshToken };
  if (biometric) {
    options.accessControl = AccessControl.BIOMETRY_CURRENT_SET;
    options.authValidityDuration = 60;
    options.title = 'Dienstplanung entsperren';
    options.negativeButtonText = 'Abbrechen';
  } else {
    options.accessControl = AccessControl.NONE;
  }
  await NativeBiometric.setData(options);
}

/** Liest je nach gewählter Anmeldeart mit oder ohne biometrische Bestätigung. */
export async function readRefreshToken({ biometric = true } = {}) {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  const saved = await NativeBiometric.isDataSaved({ key: REFRESH_TOKEN_KEY });
  if (!saved.isSaved) return null;
  const result = biometric
    ? await NativeBiometric.getSecureData({
      key: REFRESH_TOKEN_KEY,
      reason: 'Dienstplanung sicher entsperren',
      authValidityDuration: 60,
    })
    : await NativeBiometric.getData({ key: REFRESH_TOKEN_KEY });
  return typeof result.value === 'string' && result.value ? result.value : null;
}

export async function clearRefreshToken() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  await NativeBiometric.deleteData({ key: REFRESH_TOKEN_KEY });
}

/** Entfernt Sitzung und Gerätekennung bei einem vollständigen Zurücksetzen. */
export async function resetNativeInstallation() {
  const { NativeBiometric } = await getNativeBiometricPlugin();
  await NativeBiometric.deleteData({ key: REFRESH_TOKEN_KEY }).catch(() => {});
  await NativeBiometric.deleteData({ key: INSTALLATION_ID_KEY }).catch(() => {});
}
