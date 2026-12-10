// pano-prefetch.js — Lightweight Neighbor Tile Prefetcher (exact ?ts= match + AbortController + post-intro + SW)
(function () {
  'use strict';
  if (window.__badungPanoPrefetch) return;
  window.__badungPanoPrefetch = true;

  // 1. Daftarkan Service Worker di root (/sw.js) untuk cache persisten tile WebP & aset
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      var swUrl = new URL('../sw.js', location.href).href;
      var swScope = new URL('../', location.href).href;
      navigator.serviceWorker.register(swUrl, { scope: swScope }).catch(function () {});
    }, { once: true });
  }

  // Hormati mode hemat data / jaringan lambat
  var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
  if (conn && (conn.saveData || conn.effectiveType === '2g' || conn.effectiveType === 'slow-2g')) return;

  var prefetched = new Set(); // nodeId yang l_0+l_1 nya sudah di-cache
  var adjacency = new Map();  // nodeId -> [neighborIds]
  var nodeSpecs = new Map();  // nodeId -> { pattern, tileSize, levels }
  var graphReady = false;
  var introDone = false;
  var activeCtrl = null;

  // Ambil query ?ts=... yang dipakai tile Pano2VR (buang akhiran -optN agar cocok 100% dengan setQueryParameter tile!)
  var tsQuery = '';
  var xmlQuery = '';
  var preloadXml = document.querySelector('link[rel="preload"][href^="pano.xml"]');
  if (preloadXml) {
    var mTs = (preloadXml.getAttribute('href') || '').match(/(\?ts=[^&]+)/);
    if (mTs) { xmlQuery = mTs[1]; tsQuery = mTs[1].replace(/-opt\d+$/, ''); }
  }
  if (!tsQuery) {
    var pScript = document.querySelector('script[src*="pano2vr_player.js?ts="]');
    if (pScript) {
      var mTs2 = (pScript.getAttribute('src') || '').match(/(\?ts=[^&]+)/);
      if (mTs2) tsQuery = mTs2[1].replace(/-opt\d+$/, '');
    }
  }

  function isIntroActive() {
    if (introDone) return false;
    var ts = window.TemplateSkin;
    if (ts && typeof ts.getState === 'function') {
      if (ts.getState() === 'ready') { introDone = true; return false; }
      return true;
    }
    var host = document.getElementById('template-skin-overlay');
    if (!host) { introDone = true; return false; }
    return true;
  }

  function abortPending() {
    if (activeCtrl) {
      try { activeCtrl.abort(); } catch (_) {}
      activeCtrl = null;
    }
  }

  function buildTileUrls(nodeId, levelIdx) {
    var spec = nodeSpecs.get(nodeId);
    if (!spec || levelIdx >= spec.levels.length) return [];
    var grid = Math.max(1, Math.ceil(spec.levels[levelIdx] / spec.tileSize));
    var urls = [];
    for (var c = 0; c < 6; c++) {
      for (var x = 0; x < grid; x++) {
        for (var y = 0; y < grid; y++) {
          urls.push(
            spec.pattern
              .replace(/%c/g, c)
              .replace(/%l/g, levelIdx)
              .replace(/%x/g, x)
              .replace(/%y/g, y) + tsQuery
          );
        }
      }
    }
    return urls;
  }

  function queueFetch(urls, signal, concurrency) {
    if (!urls.length) return Promise.resolve();
    var idx = 0;
    function worker() {
      if (signal && signal.aborted) return Promise.resolve();
      if (idx >= urls.length) return Promise.resolve();
      var url = urls[idx++];
      return fetch(url, { priority: 'low', credentials: 'same-origin', signal: signal })
        .catch(function () {})
        .then(worker);
    }
    var n = Math.min(concurrency || 2, urls.length);
    var jobs = [];
    for (var i = 0; i < n; i++) jobs.push(worker());
    return Promise.all(jobs);
  }

  function parsePanoXml() {
    if (graphReady) return Promise.resolve();
    var xmlUrl = 'pano.xml' + (xmlQuery || tsQuery);
    return fetch(xmlUrl, { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : ''; })
      .then(function (text) {
        if (!text) return;
        var doc = new DOMParser().parseFromString(text, 'text/xml');
        doc.querySelectorAll('panorama').forEach(function (p) {
          var id = p.getAttribute('id');
          if (!id) return;
          var input = p.querySelector('input');
          if (input) {
            var pattern = input.getAttribute('leveltileurl') || ('tiles/' + id + '/cf_%c/l_%l/c_%x/tile_%y.webp');
            var tileSize = parseInt(input.getAttribute('leveltilesize') || '512', 10) || 512;
            var widths = [];
            input.querySelectorAll('level').forEach(function (lv) {
              var w = parseInt(lv.getAttribute('width') || '0', 10);
              if (w > 0) widths.push(w);
            });
            widths.sort(function (a, b) { return a - b; });
            if (widths.length) nodeSpecs.set(id, { pattern: pattern, tileSize: tileSize, levels: widths });
          }
          var targets = new Set();
          p.querySelectorAll('hotspot[url^="{node"]').forEach(function (h) {
            var target = (h.getAttribute('url') || '').replace(/[{}]/g, '');
            if (target && target !== id) targets.add(target);
          });
          adjacency.set(id, Array.from(targets));
        });
        graphReady = true;
      })
      .catch(function () {});
  }

  // Prefetch ringan: HANYA l_0 + l_1 untuk maks 4 node tetangga langsung, concurrency 2, dibatalkan seketika saat user pindah node
  function prefetchNeighbors(currentNode) {
    if (!graphReady || !currentNode || isIntroActive()) return;
    abortPending();
    var neighbors = (adjacency.get(currentNode) || []).filter(function (n) { return !prefetched.has(n); }).slice(0, 4);
    if (!neighbors.length) return;

    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    activeCtrl = ctrl;
    var signal = ctrl ? ctrl.signal : undefined;

    // Utamakan semua l_0 tetangga dulu (sangat kecil ~35 KB/node), lalu l_1 (~140 KB/node)
    var urls = [];
    neighbors.forEach(function (n) { urls.push.apply(urls, buildTileUrls(n, 0)); });
    neighbors.forEach(function (n) { urls.push.apply(urls, buildTileUrls(n, 1)); });

    queueFetch(urls, signal, 2).then(function () {
      if (!signal || !signal.aborted) {
        neighbors.forEach(function (n) { prefetched.add(n); });
      }
    });
  }

  function schedulePrefetch(nodeId, delayMs) {
    setTimeout(function () {
      if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(function () { prefetchNeighbors(nodeId); }, { timeout: 2000 });
      } else {
        prefetchNeighbors(nodeId);
      }
    }, delayMs || 800);
  }

  // Tunggu instance global `pano` siap
  var tries = 0;
  var poll = setInterval(function () {
    tries++;
    if (tries > 150) { clearInterval(poll); return; }
    var p = window.pano;
    if (!p || typeof p.on !== 'function') return;
    clearInterval(poll);

    // Begitu user klik pindah panorama, batalkan semua prefetch background agar 100% bandwidth dipakai panorama baru
    p.on('beforechangenode', abortPending);
    p.on('changenode', function () {
      abortPending();
      var cur = typeof p.getCurrentNode === 'function' ? p.getCurrentNode() : '';
      if (cur) schedulePrefetch(cur, 1200);
    });
    p.on('imagesready', function () {
      var cur = typeof p.getCurrentNode === 'function' ? p.getCurrentNode() : '';
      if (!graphReady) {
        parsePanoXml().then(function () { if (cur) schedulePrefetch(cur, 1000); });
      } else if (cur) {
        schedulePrefetch(cur, 1000);
      }
    });

    // Tunggu sampai video intro selesai (tidak berebut bandwidth dengan video 300 MB)
    var introWait = setInterval(function () {
      if (!isIntroActive()) {
        clearInterval(introWait);
        parsePanoXml().then(function () {
          var cur = typeof p.getCurrentNode === 'function' ? p.getCurrentNode() : '';
          if (cur) schedulePrefetch(cur, 800);
        });
      }
    }, 500);
  }, 100);
})();
