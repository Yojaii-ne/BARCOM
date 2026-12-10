/* BARCOM service worker.
 *
 * What it does:
 *   - keeps the app's own CSS, JavaScript, logos and the offline page on the
 *     device, so pages open faster and an "offline" page shows without internet;
 *   - always fetches pages live from the server.
 *
 * What it deliberately does NOT do: store pages, case details, uploads or
 * anything a logged-in person sees. Complaints (VAWC above all) must not be
 * left on a shared or lost phone.
 *
 * Bump VERSION when the precache list changes; old caches are removed.
 */
const VERSION = 'barcom-v3';
const PRECACHE = [
  'offline.html',
  'css/ds.css',
  'css/barcom.css',
  'js/barcom.js',
  'images/barcom-logo-96.png',
  'images/barcom-logo-512.png',
  'images/dasmarinas-seal.png',
  'images/pwa/icon-192.png',
  'images/pwa/icon-512.png',
  'images/favicon-32.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(VERSION)
      // One missing file must not stop the app from installing.
      .then((cache) => Promise.all(PRECACHE.map((u) => cache.add(u).catch(() => null))))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

const scopePath = new URL(self.registration.scope).pathname;
const isStatic = (url) => {
  const p = url.pathname.slice(scopePath.length);
  return /^(css|js|images|fonts)\//.test(p) && !/^images\/uploads\//.test(p);
};

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;                    // forms, uploads: always live
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;     // maps, fonts CDN: leave alone

  // Pages: always live; offline page only when the network is gone.
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match('offline.html')));
    return;
  }

  // The app's own static files: serve the saved copy, refresh it in the background.
  if (isStatic(url) && !url.pathname.includes('/uploads/')) {
    event.respondWith(
      caches.open(VERSION).then((cache) =>
        // Exact match, version stamp (?v=...) included: a newly uploaded
        // barcom.js has a new stamp, so it is fetched fresh, never the old copy.
        cache.match(req).then((hit) => {
          const net = fetch(req).then((res) => {
            if (res && res.ok && res.type === 'basic') {
              // Drop older stamps of the same file so the cache does not grow.
              cache.keys().then((keys) => keys.forEach((k) => {
                const ku = new URL(k.url);
                if (ku.pathname === url.pathname && ku.search !== url.search) cache.delete(k);
              }));
              cache.put(req, res.clone());
            }
            return res;
          }).catch(() => hit);
          return hit || net;
        })
      )
    );
  }
  // Everything else (uploads, PHP, JSON): straight to the network, not stored.
});

/* Phone notifications (Web Push).
 * The message arrives encrypted from BARCOM; the browser has already
 * decrypted it here. Confidential cases arrive with generic text only. */
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data ? event.data.text() : '' }; }
  const base = self.registration.scope;
  event.waitUntil(self.registration.showNotification(data.title || 'BARCOM', {
    body: data.body || '',
    icon: new URL('images/pwa/icon-192.png', base).href,
    badge: new URL('images/favicon-32.png', base).href,
    tag: data.tag || 'barcom',
    renotify: true,
    data: { url: data.url || base }
  }));
});

/* Tapping the notification opens the case - in an open BARCOM window if
 * there is one, otherwise in a new one. */
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = (event.notification.data && event.notification.data.url) || self.registration.scope;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if (c.url.startsWith(self.registration.scope) && 'focus' in c) {
          return c.focus().then((w) => (w && 'navigate' in w ? w.navigate(target) : w));
        }
      }
      return self.clients.openWindow(target);
    })
  );
});
