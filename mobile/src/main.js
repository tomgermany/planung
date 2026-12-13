import './styles.css';
import { renderCalendar } from './screens/calendar.js';

const root = document.querySelector('#app');

if (!root) {
  throw new Error('App-Container #app wurde nicht gefunden.');
}

renderCalendar(root);

/**
 * Register the shell-only service worker for PWA installation.
 * API responses are excluded by public/sw.js and are never cached offline.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register(`${import.meta.env.BASE_URL}sw.js`, {
      scope: import.meta.env.BASE_URL,
    }).catch((error) => {
      // PWA registration is optional in native builds and must not block the UI.
      console.warn('PWA-Service-Worker konnte nicht registriert werden.', error);
    });
  });
}
