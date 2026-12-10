/* Self-unregistering cleanup SW: hapus CacheStorage lama (badung-tiles-v1 / badung-assets-*) agar browser memakai native O(1) HTTP cache + VRAM pool pano2vr_player.js tanpa bottleneck SW. */
self.addEventListener('install', () => { self.skipWaiting(); });
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.map((k) => caches.delete(k))))
      .then(() => self.registration.unregister())
      .then(() => self.clients.matchAll({ type: 'window' }))
      .then((clients) => clients.forEach((c) => { try { c.navigate(c.url); } catch (_) {} }))
  );
});
