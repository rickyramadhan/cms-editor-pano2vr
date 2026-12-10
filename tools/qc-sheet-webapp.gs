/**
 * Google Apps Script Web App — tanggal export Pano2VR dari CMS ke spreadsheet produksi (mis. tab "Lokasi Update QC").
 *
 * CMS (Smart Hub › Lokasi & Paket › Spreadsheet QC) mengirim tanggal export Pano2VR terakhir tiap lokasi (gginfo.json › creationdate)
 * setiap kali tanggalnya berubah. Script ini HANYA menulis kolom UPDATE pada baris yang NAMA LOKASI-nya sama dengan ID lokasi CMS.
 * Kolom lain (mis. STATUS), baris lain, dan tab lain tidak disentuh. Baris yang tidak ada di tab tidak dibuat; CMS melaporkannya.
 *
 * Cara pasang (sekali, oleh pemilik spreadsheet):
 * 1. Di CMS tekan "Salin kode Apps Script" (SECRET dan tab sudah terisi otomatis).
 * 2. Buka spreadsheet → Ekstensi › Apps Script → hapus isi default → tempel → Simpan.
 * 3. Terapkan › Deployment baru › Jenis: Aplikasi web. Jalankan sebagai: Saya. Yang memiliki akses: Siapa saja. → Terapkan → izinkan akses.
 * 4. Salin "URL aplikasi web" (berakhiran /exec) ke CMS, tekan "Simpan & kirim".
 * Bila kode diubah nanti: Terapkan › Kelola deployment › edit › Versi: Baru (URL tetap sama).
 */

const SECRET = 'GANTI_DENGAN_RAHASIA_DARI_CMS';
const SHEET_GID = 0;                       // gid tab (angka setelah #gid= di alamat spreadsheet); 0 = pakai SHEET_NAME
const SHEET_NAME = 'Lokasi Update QC';
const NAME_HEADER = 'NAMA LOKASI';
const DATE_HEADER = 'UPDATE';
const DATE_FORMAT = 'd mmm yyyy, hh:mm';   // tampil sesuai zona waktu spreadsheet (File › Setelan)

function doGet() {
  return out({ ok: true, service: 'govirtual-qc-sheet' });
}

function doPost(e) {
  try {
    const req = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    if (!SECRET || SECRET.indexOf('GANTI_') === 0 || String(req.secret || '') !== SECRET) return out({ ok: false, error: 'Secret tidak valid.' });
    if (req.action === 'ping') {
      const sheet = findSheet();
      return out({ ok: true, sheet: sheet.getName(), rows: Math.max(0, sheet.getLastRow() - 1) });
    }
    if (req.action !== 'pano2vr-dates') return out({ ok: false, error: 'Aksi tidak dikenal: ' + req.action });
    const lock = LockService.getScriptLock();
    lock.waitLock(15000);
    try {
      return out(Object.assign({ ok: true }, writeDates(req.rows || [])));
    } finally {
      lock.releaseLock();
    }
  } catch (err) {
    return out({ ok: false, error: String(err && err.message ? err.message : err) });
  }
}

function findSheet() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  const byGid = SHEET_GID ? ss.getSheets().filter(function (s) { return s.getSheetId() === SHEET_GID; })[0] : null;
  const sheet = byGid || ss.getSheetByName(SHEET_NAME);
  if (!sheet) throw new Error('Tab "' + SHEET_NAME + '" tidak ditemukan di spreadsheet ini.');
  return sheet;
}

/** rows: [{id, export (ISO 8601)}] → tulis tanggal ke kolom UPDATE baris yang cocok. Sel yang nilainya sudah sama tidak ditulis ulang. */
function writeDates(rows) {
  const sheet = findSheet();
  const lastRow = sheet.getLastRow(), lastCol = sheet.getLastColumn();
  if (lastRow < 2) throw new Error('Tab "' + sheet.getName() + '" belum berisi daftar lokasi.');
  const head = sheet.getRange(1, 1, 1, lastCol).getDisplayValues()[0].map(function (h) { return String(h).trim().toUpperCase(); });
  const nameCol = head.indexOf(NAME_HEADER) + 1, dateCol = head.indexOf(DATE_HEADER) + 1;
  if (!nameCol || !dateCol) throw new Error('Baris 1 tab "' + sheet.getName() + '" harus memuat kolom ' + NAME_HEADER + ' dan ' + DATE_HEADER + '.');
  const names = sheet.getRange(2, nameCol, lastRow - 1, 1).getDisplayValues().map(function (r) { return String(r[0]).trim().toLowerCase(); });
  const current = sheet.getRange(2, dateCol, lastRow - 1, 1).getValues();
  const want = {};
  rows.forEach(function (r) {
    const d = r && r.id && r.export ? new Date(r.export) : null;
    if (d && !isNaN(d.getTime())) want[String(r.id).trim().toLowerCase()] = d;
  });
  let updated = 0, unchanged = 0;
  const found = {};
  names.forEach(function (name, i) {
    const d = want[name];
    if (!d) return;
    found[name] = true;
    const cur = current[i][0];
    if (cur instanceof Date && Math.abs(cur.getTime() - d.getTime()) < 60000) { unchanged++; return; }
    sheet.getRange(i + 2, dateCol).setValue(d).setNumberFormat(DATE_FORMAT);
    updated++;
  });
  return { sheet: sheet.getName(), updated: updated, unchanged: unchanged, missing: Object.keys(want).filter(function (id) { return !found[id]; }) };
}

function out(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
