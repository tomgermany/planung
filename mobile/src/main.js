import './styles.css';
import { renderCalendar } from './screens/calendar.js';
import { renderLogin } from './screens/login.js';
import { login, logout, restoreSession } from './services/auth.js';

const root = document.querySelector('#app');

if (!root) {
  throw new Error('App-Container #app wurde nicht gefunden.');
}

/** Rendert die Kalenderansicht mit einer expliziten Abmeldefunktion. */
function showCalendar() {
  renderCalendar(root, {
    onLogout: async () => {
      await logout();
      showLogin();
    },
  });
}

/** Zeigt die Anmeldemaske und wechselt nach erfolgreicher Anmeldung zum Kalender. */
function showLogin() {
  renderLogin(root, {
    onLogin: async (email, password) => {
      const result = await login(email, password);
      showCalendar();
      if (!result.biometricReady && result.user) {
        const notice = root.querySelector('.notice-card p');
        if (notice) {
          notice.textContent = 'Die Anmeldung ist aktiv, aber biometrischer Gerätespeicher ist nicht verfügbar. Nach Ablauf des kurzen Zugriffstokens ist eine erneute Passwortanmeldung nötig.';
        }
      }
    },
  });
}

/** Prüft beim Start eine vorhandene native oder PWA-Sitzung. */
async function startApp() {
  const user = await restoreSession();
  if (user) showCalendar();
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
