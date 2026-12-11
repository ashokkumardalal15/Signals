/* Market Signals service worker.
 *
 * Present only so the app can be installed as a PWA. It intentionally has NO
 * fetch handler: it never intercepts or caches requests. So when the server is
 * stopped the browser shows its normal "site can't be reached" page, and other
 * apps served later on the same localhost port are never affected.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
  // Remove caches left by older versions of this worker (they cached CSS/icons
  // and served an offline page).
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('ms-')).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});
