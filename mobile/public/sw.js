/*
 * PWA service worker – caches only the static application shell.
 * Personal roster/API responses are never written to the Cache API.
 */
const CACHE_NAME = 'planung-mobile-shell-v1';

self.addEventListener('install', (event) => {
  const scopeUrl = self.registration.scope;
  const shellFiles = [
    new URL('./', scopeUrl).toString(),
    new URL('index.html', scopeUrl).toString(),
    new URL('app-icon.svg', scopeUrl).toString(),
    new URL('manifest.webmanifest', scopeUrl).toString(),
  ];

  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(shellFiles))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);

  // Never cache API responses or non-GET requests: roster data is personal.
  if (request.method !== 'GET' || url.pathname.includes('/api/')) return;
  if (url.origin !== self.location.origin) return;

  event.respondWith(
    caches.match(request).then((cached) => cached || fetch(request))
  );
});
