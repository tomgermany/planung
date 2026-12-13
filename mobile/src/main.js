import './styles.css';
import { Capacitor } from '@capacitor/core';
import { renderCalendar } from './screens/calendar.js';
import { renderLogin } from './screens/login.js';
import {
  getBiometricLoginAvailability,
  login,
  logout,
  restoreSession,
} from './services/auth.js';

const root = document.querySelector('#app');
if (!root) throw new Error('App-Container #app wurde nicht gefunden.');

/** Rendert die Kalenderansicht mit Benutzerkontext und expliziter Abmeldung. */
function showCalendar(user, biometricReady = false) {
  renderCalendar(root, {
    user,
    biometricReady,
    onLogout: async () => { await logout(); showLogin(); },
    onSessionExpired: async () => { await logout().catch(() => {}); showLogin(); },
  });
}

/** Zeigt verfügbare Anmeldeoptionen und wechselt nach erfolgreicher Anmeldung zum Kalender. */
async function showLogin() {
  const biometricAvailable = await getBiometricLoginAvailability().catch(() => false);
  renderLogin(root, {
    biometricAvailable,
    onLogin: async (email, password, options) => {
      const result = await login(email, password, options);
      showCalendar(result.user, result.biometricReady);
    },
  });
}

/** Prüft beim Start eine vorhandene native oder PWA-Sitzung. */
async function startApp() {
  const user = await restoreSession();
  if (user) showCalendar(user, true);
  else await showLogin();
}

startApp().catch((error) => {
  console.error('App-Start fehlgeschlagen.', error);
  showLogin();
});

/** PWA-Service-Worker nur im Browser registrieren, nicht in der nativen App. */
if (!Capacitor.isNativePlatform() && 'serviceWorker' in navigator && window.isSecureContext) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register(`${import.meta.env.BASE_URL}sw.js`, {
      scope: import.meta.env.BASE_URL,
    }).catch((error) => console.warn('PWA-Service-Worker konnte nicht registriert werden.', error));
  });
}
