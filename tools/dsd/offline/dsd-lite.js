/* dsd-lite.js — DSD: Kirana hanya bercerita (panorama ke panorama), tidak menerima pertanyaan. Menyembunyikan tombol/kotak tanya-jawab. */
(function () {
  'use strict';
  var ASK = /tanya|riwayat|balas|mode lengkap/i;
  function sweep() {
    var list = document.querySelectorAll('.cp-act, .cp-tile, .cp-chat, .tour-chat__ai-btn');
    for (var i = 0; i < list.length; i++) {
      var n = list[i];
      if (n.classList.contains('cp-chat') || n.classList.contains('tour-chat__ai-btn') || ASK.test(n.textContent || '')) n.remove();
    }
  }
  new MutationObserver(sweep).observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', sweep);
})();
