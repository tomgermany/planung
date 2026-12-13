import './styles.css';
import { renderCalendar } from './screens/calendar.js';
import { renderLogin } from './screens/login.js';
import { login, logout, restoreSession } from './services/auth.js';

const root = document.querySelector('#app');

if (!root) {
  throw new Error('App-Container #app wurde nicht gefunden.');
}

/** Rendert die Kalenderansicht mit Benutzerkontext und expliziter Abmeldung. */
function showCalendar(user, biometricReady = true) {
  renderCalendar(root, {
    user,
    biometricReady,
    onLogout: async () => {
      await logout();
      showLogin();
    },
    onSessionExpired: async () => {
      await logout().catch(() => {});
      showLogin();
    },
  });
}

/** Zeigt die Anmeldemaske und wechselt nach erfolgreicher Anmeldung zum Kalender. */
function showLogin() {
  renderLogin(root, {
    onLogin: async (email, password) => {
      const result = await login(email, password);
      showCalendar(result.user, result.biometricReady);
    },
  });
}

/** Prüft beim Start eine vorhandene native oder PWA-Sitzung. */
async function startApp() {
  const user = await restoreSession();
  if (user) showCalendar(user, true);
  else showLogin();
}

startApp().catch((error) => {
  console.error('App-Start fehlgeschlagen.', error);
  showLogin();
});

/**
 * Register the shell-only service worker for PWA installation.
 * API responses are excluded by public/sw.js and are never cached offline.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register(`${import.meta.env.BASE_URL}sw.js`, {
      scope: import.meta.env.BASE_URL,
    }).catch((error) => {
      console.warn('PWA-Service-Worker konnte nicht registriert werden.', error);
    });
  });
}
