/* Badung Virtual Tour Service Worker — Cache-First untuk tile WebP + Network-First untuk runtime/XML/CSS agar update langsung aktif tanpa Ctrl+Shift+R */
const TILE_CACHE = 'badung-tiles-v1';
const ASSET_CACHE = 'badung-assets-v2';
const MAX_TILE_ENTRIES = 1800;

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((k) => k !== TILE_CACHE && k !== ASSET_CACHE)
          .map((k) => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  );
});

async function trimCache(cacheName, maxEntries) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  if (keys.length <= maxEntries) return;
  const excess = keys.length - maxEntries;
  for (let i = 0; i < excess; i++) {
    await cache.delete(keys[i]);
  }
}

function isTileRequest(url) {
  return /\/tiles\/[^/]+\/cf_\d+\/l_\d+\/c_\d+\/tile_\d+\.(webp|jpg|jpeg|png)$/i.test(url.pathname);
}

function isImmutableAsset(url) {
  const p = url.pathname;
  if (/\.woff2$/i.test(p)) return true;
  if (/\/webview\/assets\/img\/loc\/thumb\/.+\.webp$/i.test(p)) return true;
  if (/\/images\/ht_node_thumb_.+\.webp$/i.test(p)) return true;
  return false;
}

function isCodeOrXml(url) {
  const p = url.pathname;
  if (/\/(pano2vr_player|skin)\.js$/i.test(p)) return true;
  if (/\/pano\.xml$/i.test(p)) return true;
  if (/\/(assets\/main-loader|assets\/template-skin|smart-kit)\/.+\.(js|css|html|json)$/i.test(p)) return true;
  return false;
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  if (req.headers.has('range')) return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (/\.(mp4|webm|mp3|m4a|wav|ogg)$/i.test(url.pathname)) return;
  if (url.pathname.includes('/api/')) return;

  // 1. Tile panorama: Cache-First (0 ms network saat pindah/kembali ke panorama)
  if (isTileRequest(url)) {
    event.respondWith(
      caches.open(TILE_CACHE).then(async (cache) => {
        const cached = await cache.match(req, { ignoreSearch: true });
        if (cached) return cached;
        const res = await fetch(req);
        if (res && res.ok && res.status === 200) {
          cache.put(req, res.clone()).then(() => {
            if (Math.random() < 0.05) trimCache(TILE_CACHE, MAX_TILE_ENTRIES);
          });
        }
        return res;
      })
    );
    return;
  }

  // 2. Font WOFF2 & thumbnail statis: Cache-First
  if (isImmutableAsset(url)) {
    event.respondWith(
      caches.open(ASSET_CACHE).then(async (cache) => {
        const cached = await cache.match(req);
        if (cached) return cached;
        const res = await fetch(req);
        if (res && res.ok && res.status === 200) cache.put(req, res.clone());
        return res;
      })
    );
    return;
  }

  // 3. JS/CSS/XML/HTML runtime: Network-First dengan cache:'no-cache' agar melewati HTTP disk-cache lama browser tanpa Ctrl+Shift+R
  if (isCodeOrXml(url)) {
    event.respondWith(
      caches.open(ASSET_CACHE).then(async (cache) => {
        try {
          const res = await fetch(req, { cache: 'no-cache' });
          if (res && res.ok && res.status === 200) cache.put(req, res.clone());
          return res;
        } catch {
          return (await cache.match(req)) || Response.error();
        }
      })
    );
  }
});
