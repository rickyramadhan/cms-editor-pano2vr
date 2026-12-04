/* dsd-lite.js — DSD: Kirana hanya bercerita (tanpa tanya-jawab), cuaca dimatikan, halaman yang butuh internet menampilkan pemberitahuan. */
(function () {
  'use strict';
  var ASK = /tanya|riwayat|balas|mode lengkap|kondisi|sunset|cuaca/i;
  function sweep() {
    var list = document.querySelectorAll('.cp-act, .cp-tile, .cp-chat, .tour-chat__ai-btn');
    for (var i = 0; i < list.length; i++) {
      var n = list[i];
      if (n.classList.contains('cp-chat') || n.classList.contains('tour-chat__ai-btn') || ASK.test(n.textContent || '')) n.remove();
    }
  }
  new MutationObserver(sweep).observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', sweep);

  /* pemberitahuan "butuh internet" (dipakai tautan Layanan Publik dan sejenisnya) */
  window.__dsdNote = function () {
    var o = document.createElement('div');
    o.style.cssText = 'position:fixed;inset:0;z-index:2147483000;display:grid;place-items:center;background:rgba(10,20,35,.55);padding:20px';
    var b = document.createElement('div');
    b.style.cssText = 'max-width:420px;background:#fff;color:#14213d;border-radius:18px;padding:24px;font:500 15px/1.5 Poppins,system-ui,sans-serif;box-shadow:0 20px 60px rgba(0,0,0,.35);text-align:center';
    b.innerHTML = '<div style="font-size:34px;margin-bottom:6px">\u2708\uFE0F</div><b style="display:block;font-size:17px;margin-bottom:6px">Perlu koneksi internet</b>'
      + 'Halaman ini membutuhkan internet. Silakan coba lagi ketika sudah sampai tujuan atau sedang tidak di pesawat.'
      + '<small style="display:block;margin-top:8px;opacity:.7">This page needs an internet connection. Please try again once you have landed.</small>'
      + '<button type="button" style="margin-top:16px;border:0;border-radius:999px;background:#014E91;color:#fff;padding:10px 28px;font:600 14px Poppins,system-ui,sans-serif;cursor:pointer">OK</button>';
    o.appendChild(b);
    o.onclick = function (e) { if (e.target === o || e.target.tagName === 'BUTTON') o.remove(); };
    (document.body || document.documentElement).appendChild(o);
  };
})();
