/* Subtitle video teaser di CMS (sama di cms-editor-pano2vr dan badung/portal).
 * <div class="tsa" data-tsa='{endpoint, csrf, canEdit, video, player, ui}'> — endpoint sudah memuat id lokasi, tinggal ditambah &op=…
 * Pratinjau memakai pemutar subtitle yang sama dengan tur (assets/template-skin/teaser-subtitle.js), jadi hurufnya sama persis. */
(() => {
    'use strict';
    const TXT = {
        id: { none: 'Belum ada subtitle', lines: 'baris', insert: 'Pasang SRT', replace: 'Ganti SRT', download: 'Unduh SRT', remove: 'Hapus', edit: 'Isi subtitle', save: 'Simpan teks', busy: 'Menyimpan…',
            hint: 'Putar video untuk melihat subtitle seperti di virtual tour. Klik bahasa di samping untuk menggantinya.', empty: 'Tempel atau ketik isi SRT di sini, lalu simpan.', over: 'Subtitle berakhir setelah videonya selesai. Periksa waktunya.',
            sure: 'Hapus subtitle {x}? Versi ini tetap tersimpan di cadangan CMS.', dirty: 'Teks belum disimpan', note: 'Versi lama otomatis dicadangkan.', novideo: 'Video teaser belum ada di komputer ini, jadi pratinjau tidak bisa diputar.' },
        en: { none: 'No subtitle yet', lines: 'lines', insert: 'Insert SRT', replace: 'Replace SRT', download: 'Download SRT', remove: 'Remove', edit: 'Subtitle text', save: 'Save text', busy: 'Saving…',
            hint: 'Play the video to see the subtitle exactly as it looks in the virtual tour. Pick a language to switch.', empty: 'Paste or type SRT content here, then save.', over: 'The subtitle ends after the video does. Check the timing.',
            sure: 'Remove the {x} subtitle? This version stays in the portal backups.', dirty: 'Text not saved yet', note: 'The previous version is backed up automatically.', novideo: 'The teaser video is not on this computer, so the preview cannot play.' },
    };
    const NAMES = { id: 'Indonesian', en: 'English', zh: 'Chinese', ar: 'Arabic', ru: 'Russian', ja: 'Japanese' };
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
    const toast = (msg, kind) => { const t = window.cmsToast; if (t) (t[kind] || t)(msg); else if (kind === 'error') alert(msg); };

    function mount(root) {
        const cfg = JSON.parse(root.dataset.tsa), T = TXT[cfg.ui] || TXT.id;
        let rows = [], lang = 'id', player = null, dirty = false;
        const name = (r) => (cfg.ui === 'en' ? NAMES[r.lang] : r.label);

        const left = el('div'), stage = el('div', 'tsa__stage'), video = el('video'), hint = el('p', 'tsa__hint', cfg.video ? T.hint : T.novideo);
        video.controls = true; video.playsInline = true; video.preload = 'metadata'; if (cfg.video) video.src = cfg.video;
        stage.append(video); left.append(stage, hint);
        const right = el('div'), list = el('ul', 'tsa__rows'), edit = el('div', 'tsa__edit'), label = el('label'), area = el('textarea'), foot = el('div', 'tsa__foot'), note = el('span'), save = el('button', 'tsa__btn is-main', T.save);
        area.id = 'tsaText'; label.htmlFor = 'tsaText'; area.spellcheck = false; area.placeholder = T.empty; area.readOnly = !cfg.canEdit; save.type = 'button';
        foot.append(note); if (cfg.canEdit) foot.append(save);
        edit.append(label, area, foot); right.append(list, edit); root.replaceChildren(left, right);

        const request = async (op, body) => {
            const opts = { headers: { Accept: 'application/json' } };
            if (body) { body.append('csrf', cfg.csrf); opts.method = 'POST'; opts.body = body; }
            const r = await fetch(cfg.endpoint + '&op=' + op, opts), d = await r.json().catch(() => ({ success: false, message: 'Server ' + r.status }));
            if (!r.ok || !d.success) throw new Error(d.message || 'Server ' + r.status);
            return d;
        };
        const current = () => rows.find((r) => r.lang === lang);
        const preview = () => { player?.setSrt(area.value, lang); check(); };
        const check = () => {
            const cues = window.BadungSubtitle?.parse(area.value) || [], late = cues.length && video.duration && cues[cues.length - 1].b > video.duration + 0.3;
            hint.textContent = late ? T.over : (cfg.video ? T.hint : T.novideo); hint.classList.toggle('is-warn', !!late);
        };
        const state = () => { note.textContent = dirty ? T.dirty : T.note; save.disabled = !dirty || !area.value.trim(); };
        const pick = (code) => {
            lang = code; const r = current(); dirty = false; area.value = r.srt; area.lang = code; label.textContent = T.edit + ' · ' + name(r); area.dir = 'auto';
            list.querySelectorAll('.tsa__row').forEach((n) => n.classList.toggle('is-on', n.dataset.lang === code)); state(); preview();
        };
        const badge = () => document.querySelectorAll('[data-tsa-count]').forEach((n) => { n.textContent = rows.filter((r) => r.installed).length; });
        const send = async (op, body, code) => { try { const d = await request(op, body); rows = d.rows; draw(); pick(code); toast(d.message, 'success'); } catch (e) { toast(e.message, 'error'); state(); } };

        const draw = () => {
            list.replaceChildren(...rows.map((r) => {
                const li = el('li', 'tsa__row'), b = el('button', 'tsa__name'), acts = el('div', 'tsa__acts'); li.dataset.lang = r.lang; b.type = 'button';
                b.append(el('span', '', r.flag), el('span', '', name(r))); b.addEventListener('click', () => pick(r.lang)); b.dataset.pick = r.lang;
                li.addEventListener('click', (e) => { if (!e.target.closest('.tsa__acts,button')) pick(r.lang); });
                if (cfg.canEdit) {
                    const up = el('label', 'tsa__btn' + (r.installed ? '' : ' is-main'), r.installed ? T.replace : T.insert), f = el('input'); f.type = 'file'; f.accept = '.srt,.vtt'; f.setAttribute('aria-label', (r.installed ? T.replace : T.insert) + ' ' + name(r)); up.style.position = 'relative';
                    f.addEventListener('change', () => { if (!f.files[0]) return; const d = new FormData(); d.append('lang', r.lang); d.append('srt', f.files[0]); send('save', d, r.lang); f.value = ''; }); up.append(f); acts.append(up);
                }
                if (r.installed) {
                    const dl = el('a', 'tsa__btn', T.download); dl.href = cfg.endpoint + '&op=download&lang=' + r.lang; dl.setAttribute('download', ''); acts.append(dl);
                    if (cfg.canEdit) { const rm = el('button', 'tsa__btn', T.remove); rm.type = 'button'; rm.addEventListener('click', () => { if (!confirm(T.sure.replace('{x}', name(r)))) return; const d = new FormData(); d.append('lang', r.lang); send('delete', d, r.lang); }); acts.append(rm); }
                }
                li.append(b, el('span', 'tsa__meta', r.installed ? r.count + ' ' + T.lines + ' · ' + r.updated : T.none), acts); return li;
            }));
            badge();
        };
        area.addEventListener('input', () => { dirty = true; state(); preview(); });
        video.addEventListener('loadedmetadata', check);
        save.addEventListener('click', () => { const d = new FormData(); d.append('lang', lang); d.append('text', area.value); save.disabled = true; note.textContent = T.busy; send('save', d, lang); });
        addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });

        const ready = () => { player = window.BadungSubtitle.attach(video, stage, { srt: '', lang }); if (rows.length) preview(); };
        const s = document.createElement('script'); s.src = cfg.player; s.onload = ready; document.head.append(s);
        request('list').then((d) => { rows = d.rows; draw(); pick((rows.find((r) => r.installed) || rows[0]).lang); }).catch((e) => { hint.textContent = e.message; hint.classList.add('is-warn'); });
    }
    const start = () => document.querySelectorAll('[data-tsa]').forEach(mount);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
