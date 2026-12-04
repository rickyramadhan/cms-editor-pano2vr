/* offline-ai.js — AI Guide tanpa internet/PHP untuk paket DSD (Pasflix).
 * Dimuat PALING AWAL di index.html tur. Dua tugas:
 *  1. Mencegat fetch ke .../tour-chat.php dan .../ai-status.php lalu menjawab dari data lokasi (window.GV_OFFLINE_DATA) —
 *     Kirana (smart-kit/companion.js) dan panel AI Guide (govirtual-ai/frontend/guide.js) tidak perlu diubah.
 *  2. Menolak cepat permintaan ke host online (cuaca, peta, font) supaya tidak menunggu timeout di pesawat.
 * Cara menjawab (urut): sapaan -> navigasi "bawa saya ke ..." -> pertanyaan terkurasi (alias/kata kunci, port ai_curated_match)
 *  -> pencarian pengetahuan (leksikal, port ai_retrieve tanpa embedding) -> jawaban sopan + saran pertanyaan.
 * Tidak ada karangan: setiap jawaban = teks yang sudah dikurasi di Hub / fakta bersumber.
 * shortcut: pencocokan leksikal (tanpa model bahasa); ganti ke pencarian semantik kecil bila jawaban meleset, lihat docs DSD. */
(function () {
  'use strict';
  var D = window.GV_OFFLINE_DATA || {};
  var realFetch = window.fetch ? window.fetch.bind(window) : null;
  var ONLINE_ONLY = /^https?:\/\/(?:[a-z0-9-]+\.)*(?:open-meteo\.com|openstreetmap\.org|arcgisonline\.com|googleapis\.com|gstatic\.com|google\.com|youtube\.com|youtube-nocookie\.com|tiktok\.com|unpkg\.com|cloudflare\.com|jsdelivr\.net)\b/i;

  // ---------- util ----------
  var norm = function (s) { return String(s || '').toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, ' ').replace(/\s+/g, ' ').trim(); };
  var asc = function (s) { return norm(s).normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  var STOP = { yang: 1, dan: 1, atau: 1, dari: 1, untuk: 1, saya: 1, anda: 1, ada: 1, apa: 1, ini: 1, itu: 1, ke: 1, di: 1, the: 1, and: 1, for: 1, what: 1, where: 1, adalah: 1, dengan: 1, pada: 1, sih: 1, dong: 1, ya: 1, kah: 1, bisa: 1, tolong: 1 };
  var tokens = function (s) { var seen = {}, out = []; asc(s).split(' ').forEach(function (t) { if (t.length >= 2 && !STOP[t] && !seen[t]) { seen[t] = 1; out.push(t); } }); return out; };
  var td = function () { return window.GoVirtualTourData || {}; };
  var scenes = function (body) { var s = (body && body.tourContext && body.tourContext.scenes) || td().scenes || []; return Array.isArray(s) ? s : []; };
  var sceneName = function (s) { return String((s && (s.displayName || s.name || s.rawName)) || '').trim(); };

  // ---------- 1. curated (port ai_curated_match) ----------
  var intents = ((D['curated-answers'] || {}).intents) || [];
  var cmatch = function (message) {
    var n = norm(message); if (!n) return null;
    var best = null, bs = 0;
    intents.forEach(function (it) {
      if (it.requiresState) return;                     // butuh state sesi server: tidak tersedia offline
      var score = 0, i;
      var al = it.aliases || [];
      for (i = 0; i < al.length; i++) {
        var a = norm(al[i]); if (a.length < 3) continue;
        if (n === a) { score = Math.max(score, 100); break; }
        if (a.length >= 5 && n.indexOf(a) >= 0) score = Math.max(score, 80 + (a.length / n.length) * 10);
        if (n.length >= 5 && a.indexOf(n) >= 0) score = Math.max(score, 60);
      }
      if (score < 60 && it.keywords && it.keywords.length) {
        var all = true; for (i = 0; i < it.keywords.length; i++) { var k = norm(it.keywords[i]); if (!k || n.indexOf(k) < 0) { all = false; break; } }
        if (all) score = Math.max(score, 50 + it.keywords.length * 5);
      }
      (it.negativePatterns || []).forEach(function (ng) { var x = norm(ng); if (x && n.indexOf(x) >= 0) score = Math.max(0, score - 30); });
      if (score > bs) { bs = score; best = it; }
    });
    return best && bs >= 45 ? { intent: best, score: bs } : null;
  };

  // ---------- 2. pengetahuan (port ai_retrieve leksikal) ----------
  var entries = ((D['knowledge'] || {}).entries) || [];
  var kIndex = entries.map(function (e) {
    var ta = asc((e.title || '') + ' ' + (e.aliases || []).join(' '));
    return { e: e, ta: ta, taw: ta.split(' '), all: asc(ta + ' ' + (e.categories || []).join(' ') + ' ' + (e.content || '')) };
  });
  var retrieve = function (q, sceneId) {
    var tk = tokens(q); if (!tk.length) return [];
    var out = [];
    kIndex.forEach(function (x) {
      var entity = 0, hits = 0;
      tk.forEach(function (t) {
        if (x.ta.indexOf(t) >= 0) entity = 1;
        else if (t.length >= 5 && entity < 0.75) for (var i = 0; i < x.taw.length; i++) if (x.taw[i].length >= 4 && (x.taw[i].indexOf(t.slice(0, 5)) === 0)) { entity = 0.75; break; }
        if (x.all.indexOf(t) >= 0) hits++;
      });
      var lex = hits / tk.length;
      var sc = sceneId && (x.e.sceneIds || []).indexOf(sceneId) >= 0 ? 1 : 0;
      var score = 0.25 * entity + 0.55 * lex + 0.08 * sc + 0.05 * ((x.e.routeIds || []).length ? 1 : 0);
      if (score >= 0.2) out.push({ e: x.e, score: Math.min(1, score) });
    });
    out.sort(function (a, b) { return b.score - a.score; });
    var seen = {}, res = [];
    out.forEach(function (o) { var k = asc(o.e.title); if (!seen[k] && res.length < 4) { seen[k] = 1; res.push(o); } });
    return res;
  };

  // ---------- 3. navigasi ----------
  var NAV = /\b(bawa saya|antar saya|pergi ke|menuju|pindah ke|ajak saya|tunjukkan|tunjukin|lihat|go to|take me)\b/i;
  var findScene = function (message, body) {
    var q = tokens(message.replace(NAV, ' ')); if (!q.length) return null;
    var best = null, bs = 0;
    scenes(body).forEach(function (s) {
      var nm = asc(sceneName(s)); if (!nm) return;
      var hit = q.filter(function (t) { return nm.indexOf(t) >= 0; }).length, sc = hit / q.length;
      if (nm === q.join(' ')) sc = 2;
      if (hit && sc > bs) { bs = sc; best = s; }
    });
    return bs >= 0.6 ? best : null;
  };

  // ---------- jawaban ----------
  var base = function (reply, intent, extra) {
    var r = { reply: reply, intent: intent || 'GENERAL_CONVERSATION', confidence: 0.8, entities: [], profile_updates: [], needs_clarification: false, clarification_options: [], actions: [], cards: [], sources: [], action: 'none', scene: null, hotspot: null, route: null, provider: 'offline' };
    for (var k in (extra || {})) r[k] = extra[k];
    return r;
  };
  var starters = function (sceneId) {
    var si = ((D['scene-identity'] || {}).scenes || {})[sceneId] || {}, own = (si.suggestedQuestions || []).filter(function (q) { return q && q.length <= 110; });
    var rq = (((D['recommended-questions'] || {}).state1 || {}).starters || []).map(function (x) { return x.query || x.label; }).filter(Boolean);
    return own.concat(rq.filter(function (q) { return own.indexOf(q) < 0; })).slice(0, 3);
  };
  var trim = function (t, n) { t = String(t || '').trim(); if (t.length <= n) return t; var c = t.slice(0, n), p = Math.max(c.lastIndexOf('. '), c.lastIndexOf('; ')); return (p > n * 0.5 ? c.slice(0, p + 1) : c.replace(/\s+\S*$/, '') + '...'); };
  var answer = function (body) {
    var msg = String((body && body.message) || '').trim(), n = norm(msg), sceneId = String((body && body.currentScene) || '');
    var tname = td().name || ((D['scene-guide'] || {}).REGION || {}).name || 'lokasi ini';
    if (/^(halo|hai|hi|hello|selamat (pagi|siang|sore|malam)|permisi)\b/.test(n) && n.split(' ').length <= 4) return base('Halo! Saya pemandu virtual ' + tname + '. Silakan tanya tentang tempat yang sedang Anda lihat, atau pilih salah satu pertanyaan di bawah.', 'GREETING', { suggestions: starters(sceneId) });
    if (/^(terima kasih|makasih|thanks|thank you|oke|ok|siap)\b/.test(n) && n.split(' ').length <= 4) return base('Sama-sama. Kalau ada yang ingin ditanyakan lagi tentang ' + tname + ', silakan.', 'GREETING');
    if (NAV.test(msg)) {
      var s = findScene(msg, body);
      if (s) return base('Tentu. Mari kita menuju ' + sceneName(s) + '.', 'NAVIGATION_REQUEST', { confidence: 1, action: 'go_to_scene', scene: s.id, entities: [{ type: 'destination', id: s.id, name: sceneName(s) }] });
    }
    // dinamis: posisi saat ini
    var cur = scenes(body).filter(function (x) { return x.id === sceneId; })[0];
    var cm = cmatch(msg);
    if (cm) {
      var it = cm.intent;
      if (it.id === 'G01_CURRENT_LOCATION' || it.id === 'G02_AREA_DESCRIPTION') {
        var si2 = ((D['scene-identity'] || {}).scenes || {})[sceneId] || {};
        var nm = cur ? sceneName(cur) : tname;
        var desc = si2.description || si2.summary || '';
        return base('Anda sekarang berada di ' + nm + '.' + (desc ? ' ' + trim(desc, 300) : '') + ' Dari sini Anda bisa melanjutkan menjelajah bagian lain ' + tname + '.', 'CURRENT_LOCATION', { confidence: 1 });
      }
      if (it.category !== 'navigation' && String(it.response || '').trim()) return base(String(it.response), 'ENTITY_DESCRIPTION', { confidence: 1, provider: 'curated' });
    }
    var hits = retrieve(msg, sceneId);
    if (hits.length && hits[0].score >= 0.3) {
      var e = hits[0].e;
      var txt = trim(String(e.content || e.title), 420);
      return base(txt, 'FACTUAL_QUESTION', { confidence: Math.round(hits[0].score * 100) / 100, entities: [{ type: e.type || 'information', id: e.id, name: e.title }], sources: [{ id: e.id, title: e.title, url: e.source || '', relevance: hits[0].score }] });
    }
    var sug = starters(sceneId);
    return base('Maaf, saya belum punya jawaban untuk itu. Saya hanya menjawab dari data resmi lokasi ini, tanpa internet.' + (sug.length ? ' Coba tanyakan: ' + sug.join(' / ') : ''), 'UNKNOWN_FACT', { confidence: 0.2, suggestions: sug });
  };

  // ---------- fetch ----------
  var jres = function (obj) { return new Response(JSON.stringify(obj), { status: 200, headers: { 'Content-Type': 'application/json; charset=utf-8' } }); };
  window.GV_OFFLINE_AI = { answer: answer, retrieve: retrieve, match: cmatch };
  window.fetch = function (input, init) {
    var url = typeof input === 'string' ? input : (input && input.url) || '';
    if (/\/tour-chat\.php(\?|$)/.test(url)) {
      var body = {}; try { body = JSON.parse((init && init.body) || (input && input.body) || '{}'); } catch (e) {}
      return new Promise(function (ok) { setTimeout(function () { ok(jres(answer(body))); }, 250); });   // jeda singkat: terasa seperti berpikir
    }
    if (/\/ai-status\.php(\?|$)/.test(url)) return Promise.resolve(jres({ providers: { offline: { configured: true, cooldown: false } }, mode: 'offline' }));
    if (ONLINE_ONLY.test(url)) return Promise.reject(new TypeError('offline'));
    if (!realFetch) return Promise.reject(new TypeError('fetch tidak tersedia'));
    return realFetch(input, init);
  };
})();
