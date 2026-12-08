/**
 * Google Apps Script Web App — Penyimpanan Komentar & Catatan Review Hub
 *
 * Cara pasang:
 * 1. Buat Google Spreadsheet baru (mis. "Govirtual Review Hub").
 * 2. Menu Extensions -> Apps Script, hapus isi default, tempel seluruh kode ini.
 * 3. Ganti nilai SECRET di bawah dengan string acak yang sama dengan 'sheet_secret' di review-config.php.
 * 4. Klik Deploy -> New deployment -> Type: Web app
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 5. Salin Web App URL (https://script.google.com/macros/s/.../exec) ke 'sheet_url' di review-config.php.
 */

const SECRET = 'GANTI_DENGAN_RAHASIA_ACAK_YANG_SAMA_DENGAN_REVIEW_CONFIG';
const SHEET_REVIEWS = 'Reviews';
const SHEET_COMMENTS = 'Comments';

const REVIEWS_HEADERS = ['project', 'slug', 'item', 'status', 'note', 'label', 'by', 'at'];
const COMMENTS_HEADERS = ['project', 'slug', 'id', 'parent_id', 'key', 'text', 'by', 'at', 'sec', 'pan', 'tilt', 'x', 'y', 't'];

function doGet() {
  return jsonOut({ ok: true, service: 'govirtual-review-sheets' });
}

function doPost(e) {
  try {
    const raw = (e && e.postData && e.postData.contents) ? e.postData.contents : '{}';
    const req = JSON.parse(raw);
    if (!req || typeof req !== 'object') return jsonOut({ ok: false, error: 'Payload tidak valid.' });
    if (SECRET && String(req.secret || '') !== SECRET) {
      return jsonOut({ ok: false, error: 'Secret tidak valid.' });
    }

    const action = String(req.action || '');
    if (action === 'reviews-load') return jsonOut({ ok: true, locations: loadReviews(String(req.project || '')) });
    if (action === 'comments-load') return jsonOut({ ok: true, comments: loadComments(String(req.project || ''), String(req.slug || '')) });

    const lock = LockService.getScriptLock();
    lock.waitLock(15000);
    try {
      if (action === 'reviews-save') return jsonOut({ ok: true, entry: saveReview(req) });
      if (action === 'comments-add') return jsonOut({ ok: true, comment: addComment(req) });
      if (action === 'comments-reply') return jsonOut({ ok: true, reply: addReply(req) });
      if (action === 'comments-del') { deleteComment(req); return jsonOut({ ok: true }); }
      return jsonOut({ ok: false, error: 'Aksi tidak dikenal: ' + action });
    } finally {
      lock.releaseLock();
    }
  } catch (err) {
    return jsonOut({ ok: false, error: String(err && err.message ? err.message : err) });
  }
}

function jsonOut(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function getOrCreateSheet(name, headers) {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  let sh = ss.getSheetByName(name);
  if (!sh) {
    sh = ss.insertSheet(name);
    sh.appendRow(headers);
    sh.setFrozenRows(1);
  } else if (sh.getLastRow() === 0) {
    sh.appendRow(headers);
    sh.setFrozenRows(1);
  }
  return sh;
}

function loadReviews(project) {
  const sh = getOrCreateSheet(SHEET_REVIEWS, REVIEWS_HEADERS);
  const rows = sh.getDataRange().getValues();
  const out = {};
  for (let i = 1; i < rows.length; i++) {
    const r = rows[i];
    if (String(r[0]) !== project) continue;
    const slug = String(r[1] || '');
    const item = String(r[2] || '');
    if (!slug || !item) continue;
    if (!out[slug]) out[slug] = {};
    out[slug][item] = {
      status: String(r[3] || ''),
      note: String(r[4] || ''),
      label: String(r[5] || ''),
      by: String(r[6] || ''),
      at: String(r[7] || ''),
    };
  }
  return out;
}

function saveReview(req) {
  const sh = getOrCreateSheet(SHEET_REVIEWS, REVIEWS_HEADERS);
  const project = String(req.project || '');
  const slug = String(req.slug || '');
  const item = String(req.item || '');
  const status = String(req.status || '');
  const note = String(req.note || '');
  const label = String(req.label || '');
  const by = String(req.by || '');
  const at = String(req.at || new Date().toISOString());

  const rows = sh.getDataRange().getValues();
  let matchRow = -1;
  for (let i = 1; i < rows.length; i++) {
    if (String(rows[i][0]) === project && String(rows[i][1]) === slug && String(rows[i][2]) === item) {
      matchRow = i + 1;
      break;
    }
  }

  if (status === '' && note === '') {
    if (matchRow > 0) sh.deleteRow(matchRow);
    return null;
  }

  const rowVals = [project, slug, item, status, note, label, by, at];
  if (matchRow > 0) {
    sh.getRange(matchRow, 1, 1, rowVals.length).setValues([rowVals]);
  } else {
    sh.appendRow(rowVals);
  }
  return { status: status, note: note, label: label, by: by, at: at };
}

function loadComments(project, onlySlug) {
  const sh = getOrCreateSheet(SHEET_COMMENTS, COMMENTS_HEADERS);
  const rows = sh.getDataRange().getValues();
  const bySlug = {};
  const byId = {};
  const replies = [];

  for (let i = 1; i < rows.length; i++) {
    const r = rows[i];
    if (String(r[0]) !== project) continue;
    const slug = String(r[1] || '');
    if (onlySlug && slug !== onlySlug) continue;
    const id = String(r[2] || '');
    const parentId = String(r[3] || '');
    if (!slug || !id) continue;

    if (!parentId) {
      const c = {
        id: id,
        key: String(r[4] || ''),
        text: String(r[5] || ''),
        by: String(r[6] || ''),
        at: String(r[7] || ''),
        sec: String(r[8] || ''),
        replies: [],
      };
      if (r[9] !== '' && r[9] !== null && r[10] !== '' && r[10] !== null) {
        c.pan = Number(r[9]);
        c.tilt = Number(r[10]);
      } else if (r[11] !== '' && r[11] !== null && r[12] !== '' && r[12] !== null) {
        c.x = Number(r[11]);
        c.y = Number(r[12]);
        c.t = r[13] !== '' && r[13] !== null ? Number(r[13]) : 0;
      }
      if (!bySlug[slug]) bySlug[slug] = [];
      bySlug[slug].push(c);
      byId[slug + '|' + id] = c;
    } else {
      replies.push({
        slug: slug,
        parentId: parentId,
        data: {
          id: id,
          text: String(r[5] || ''),
          by: String(r[6] || ''),
          at: String(r[7] || ''),
          sec: String(r[8] || ''),
        },
      });
    }
  }

  for (let i = 0; i < replies.length; i++) {
    const rep = replies[i];
    const parent = byId[rep.slug + '|' + rep.parentId];
    if (parent) parent.replies.push(rep.data);
  }
  return onlySlug ? (bySlug[onlySlug] || []) : bySlug;
}

function addComment(req) {
  const sh = getOrCreateSheet(SHEET_COMMENTS, COMMENTS_HEADERS);
  const project = String(req.project || '');
  const slug = String(req.slug || '');
  const c = req.comment || {};
  const existing = loadComments(project, slug);
  if (existing.length >= 500) throw new Error('Komentar di lokasi ini sudah penuh.');

  sh.appendRow([
    project,
    slug,
    String(c.id || ''),
    '',
    String(c.key || ''),
    String(c.text || ''),
    String(c.by || ''),
    String(c.at || ''),
    String(c.sec || ''),
    c.pan !== undefined ? c.pan : '',
    c.tilt !== undefined ? c.tilt : '',
    c.x !== undefined ? c.x : '',
    c.y !== undefined ? c.y : '',
    c.t !== undefined ? c.t : '',
  ]);
  return c;
}

function addReply(req) {
  const sh = getOrCreateSheet(SHEET_COMMENTS, COMMENTS_HEADERS);
  const project = String(req.project || '');
  const slug = String(req.slug || '');
  const parentId = String(req.parent_id || '');
  const r = req.reply || {};

  const rows = sh.getDataRange().getValues();
  let foundParent = false;
  let replyCount = 0;
  for (let i = 1; i < rows.length; i++) {
    if (String(rows[i][0]) !== project || String(rows[i][1]) !== slug) continue;
    if (String(rows[i][2]) === parentId && String(rows[i][3]) === '') foundParent = true;
    if (String(rows[i][3]) === parentId) replyCount++;
  }
  if (!foundParent) throw new Error('Komentar tidak ditemukan.');
  if (replyCount >= 100) throw new Error('Balasan sudah penuh.');

  sh.appendRow([
    project,
    slug,
    String(r.id || ''),
    parentId,
    '',
    String(r.text || ''),
    String(r.by || ''),
    String(r.at || ''),
    String(r.sec || ''),
    '', '', '', '', '',
  ]);
  return r;
}

function deleteComment(req) {
  const sh = getOrCreateSheet(SHEET_COMMENTS, COMMENTS_HEADERS);
  const project = String(req.project || '');
  const slug = String(req.slug || '');
  const id = String(req.id || '');
  const me = String(req.sec || '');

  const rows = sh.getDataRange().getValues();
  let targetIdx = -1;
  let isParent = false;
  for (let i = 1; i < rows.length; i++) {
    if (String(rows[i][0]) === project && String(rows[i][1]) === slug && String(rows[i][2]) === id) {
      targetIdx = i;
      isParent = String(rows[i][3]) === '';
      break;
    }
  }
  if (targetIdx < 0) throw new Error('Komentar tidak ditemukan.');
  if (String(rows[targetIdx][8]) !== me) {
    throw new Error(isParent ? 'Hanya penulis yang bisa menghapus komentarnya.' : 'Hanya penulis yang bisa menghapus balasannya.');
  }

  const toDelete = [targetIdx + 1];
  if (isParent) {
    for (let i = 1; i < rows.length; i++) {
      if (String(rows[i][0]) === project && String(rows[i][1]) === slug && String(rows[i][3]) === id) {
        if (String(rows[i][8]) !== me) {
          throw new Error('Sudah ada balasan orang lain, komentar ini tidak bisa dihapus.');
        }
        toDelete.push(i + 1);
      }
    }
  }
  toDelete.sort(function(a, b) { return b - a; });
  for (let i = 0; i < toDelete.length; i++) {
    sh.deleteRow(toDelete[i]);
  }
}
