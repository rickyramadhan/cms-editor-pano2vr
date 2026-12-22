"""Worker Voice Over RTX untuk CMS (OmniVoice di GPU lokal, suara narator yang sama dengan Map Explorer).

Dijalankan oleh voice-rtx.php (atau tools/vo-rtx/enqueue.php) di latar belakang:
    python vo_rtx_worker.py <folder data/vo-rtx>

Antrean ada di <data>/jobs/<id>.json (dibuat PHP dengan state "queued"). Worker mengambil antrean
terlama, menulis kemajuan ke berkas yang sama (state, stage, pct, eta), lalu menyimpan MP3 ke
jalur target + catatan sumber di vo-info.json (engine "rtx"). Hanya satu worker berjalan (kunci
worker.lock); model tetap di GPU selama masih ada antrean dan dilepas setelah menganggur.
Batal: PHP membuat <data>/jobs/<id>.cancel; worker berhenti di langkah dekode berikutnya.

Mode lain (dipakai setup-rtx.ps1 saat memasang di komputer baru):
    python vo_rtx_worker.py <data> --prepare-voice <rekaman.wav|mp3>   potong ±10–15 dtk + transkripsi → suara-narator.wav/.txt
    python vo_rtx_worker.py <data> --selftest                           unduh model bila perlu, buat selftest.mp3, cetak waktu
"""
import hashlib, json, math, os, re, shutil, sys, threading, time, traceback
from datetime import datetime
from pathlib import Path

DATA = Path(sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else Path(__file__).resolve().parents[2] / 'data' / 'vo-rtx')
MODE = next((a for a in sys.argv[1:] if a in ('--selftest', '--prepare-voice')), '')
JOBS = DATA / 'jobs'
RUNTIME = {}
for _name in ('config.json', 'runtime.json'):        # config.json = pemasangan komputer ini; runtime.json = ditulis PHP saat worker dijalankan
    try:
        RUNTIME.update(json.loads((DATA / _name).read_text(encoding='utf-8-sig')))
    except (OSError, ValueError):
        pass
RUNTIME.setdefault('voice_wav', str(DATA / 'suara-narator.wav'))
RUNTIME.setdefault('voice_txt', str(DATA / 'suara-narator.txt'))
if RUNTIME.get('hf_home'):
    os.environ['HF_HOME'] = RUNTIME['hf_home']
if not MODE:
    os.environ.setdefault('HF_HUB_OFFLINE', '1')      # model sudah tersimpan; jangan cek internet saat bekerja
os.environ.setdefault('TRANSFORMERS_VERBOSITY', 'error')
os.environ.setdefault('HF_HUB_VERBOSITY', 'error')                  # tanpa "unauthenticated requests ... HF_TOKEN"
os.environ.setdefault('HF_HUB_DISABLE_SYMLINKS_WARNING', '1')       # Windows tanpa Developer Mode: cache tetap jalan, peringatannya hanya membingungkan
if not MODE:   # saat memasang (--selftest) bilah unduhan model ±4 GB tetap tampil supaya jendela tidak terlihat macet
    os.environ.setdefault('HF_HUB_DISABLE_PROGRESS_BARS', '1')
    os.environ.setdefault('TQDM_DISABLE', '1')
import warnings
warnings.filterwarnings('ignore', message=".*Couldn't find ffmpeg or avconv.*")   # pydub (dipakai OmniVoice) tidak perlu ffmpeg di sini; MP3 dibuat lameenc
try:
    sys.stdout.reconfigure(encoding='utf-8', line_buffering=True); sys.stderr.reconfigure(encoding='utf-8', line_buffering=True)
except Exception:
    pass

IDLE_EXIT = float(RUNTIME.get('idle_exit', 180))     # detik menganggur sebelum model dilepas dari GPU
SR = 24000
OMNI_LANG = {'id': 'id', 'en': 'en', 'zh': 'zh', 'ar': 'arb', 'ru': 'ru', 'ja': 'ja'}   # OmniVoice: Arab baku = arb
WHISPER_LANG = {'id': 'indonesian', 'en': 'english', 'zh': 'chinese', 'ar': 'arabic', 'ru': 'russian', 'ja': 'japanese'}
TARGET_RMS = float(RUNTIME.get('target_rms', 0.25))  # setara VO ElevenLabs yang sudah ada (~ -12 dBFS saat bicara)
CEILING = 0.95
# Tempo bicara (9 Des 2026): VO RTX terdengar terburu-buru (ID ±6,2 suku kata/dtk, EN ±200 kata/mnt) karena OmniVoice meniru tempo rekaman
# narator. Kini durasi tiap kelompok dihitung dari target tempo per bahasa. Nilai: (target, batas bawah, batas atas) dalam pace_units per detik
# audio jadi (jeda antarkalimat ikut dihitung, sama dengan cara VO lama diukur). VO ElevenLabs ZH/AR yang terdengar santai ada di ±4,0–4,2.
# Bisa diubah per komputer lewat config.json › "pace": {"id": [5.2, 4.8, 5.6]} atau {"id": 5.0}.
PACE = {'id': (5.2, 4.8, 5.6), 'en': (4.2, 3.9, 4.6), 'zh': (4.1, 3.8, 4.4), 'ar': (4.0, 3.7, 4.3), 'ru': (4.6, 4.2, 5.0), 'ja': (5.5, 5.0, 6.0)}
for _lang, _v in (RUNTIME.get('pace') or {}).items():
    try:
        _v = [float(x) for x in _v] if isinstance(_v, (list, tuple)) else [float(_v)]
        PACE[_lang] = tuple(_v[:3]) if len(_v) >= 3 else (_v[0], _v[0] * 0.92, _v[0] * 1.08)
    except (TypeError, ValueError, IndexError):
        pass
GAP = 0.22   # jeda di antara kelompok kalimat (detik)


class Cancelled(Exception):
    pass


def log(*a):
    print(time.strftime('%H:%M:%S'), *a, flush=True)


def write_json(path, data):
    tmp = path.with_name(path.name + '.%d.tmp' % os.getpid())
    tmp.write_text(json.dumps(data, ensure_ascii=False, indent=1), encoding='utf-8')
    for i in range(40):                      # PHP bisa sedang membaca berkas yang sama (Windows menolak replace sesaat)
        try:
            os.replace(tmp, path); return
        except PermissionError:
            time.sleep(0.05)
    tmp.unlink(missing_ok=True)


def read_json(path):
    for i in range(5):
        try:
            return json.loads(path.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            time.sleep(0.05)
    return None


# ---------- kunci satu worker ----------
def acquire_lock(exit_code=0):
    DATA.mkdir(parents=True, exist_ok=True)
    fh = open(DATA / 'worker.lock', 'a+')
    try:
        if os.name == 'nt':
            import msvcrt
            msvcrt.locking(fh.fileno(), msvcrt.LK_NBLCK, 1)
        else:
            import fcntl
            fcntl.flock(fh, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        if exit_code:
            print('Worker RTX sedang memakai GPU. Tunggu antreannya selesai lalu ulangi.', flush=True)
        sys.exit(exit_code)                  # worker lain sudah berjalan
    return fh


# ---------- status worker + kemajuan pekerjaan (ditulis berkala oleh satu thread) ----------
class State:
    def __init__(self):
        self.lock = threading.Lock()
        self.worker = {'pid': os.getpid(), 'started': time.time(), 'state': 'starting', 'gpu': '', 'job': None}
        self.job = None              # dict pekerjaan yang sedang berjalan
        self.job_path = None
        self.timer = None            # (t0, durasi perkiraan, pct awal, pct akhir) untuk mengisi bar di tahap tanpa langkah
        self.stop = False

    def set(self, **kw):
        with self.lock:
            if self.job is not None:
                pct = kw.pop('pct', None)
                if pct is not None:
                    self.job['pct'] = max(float(self.job.get('pct') or 0), min(99.0, float(pct)))
                self.job.update(kw)
                self.job['updated'] = time.time()
                write_json(self.job_path, self.job)

    def tick(self):
        with self.lock:
            self.worker['heartbeat'] = time.time()
            write_json(DATA / 'worker.json', self.worker)
            if self.job is not None and self.job.get('state') == 'running':
                if self.timer:
                    t0, dur, a, b = self.timer
                    frac = 1 - math.exp(-(time.time() - t0) / max(1.0, dur))   # mendekati b tanpa melewatinya
                    self.job['pct'] = max(float(self.job.get('pct') or 0), a + (b - a) * frac * 0.95)
                self.job['elapsed'] = round(time.time() - self.job.get('startedAt', time.time()), 1)
                self.job['updated'] = time.time()
                write_json(self.job_path, self.job)


S = State()


def heartbeat():
    while not S.stop:
        try:
            S.tick()
        except Exception:
            pass
        time.sleep(0.5)


# ---------- statistik waktu (perkiraan bar dan ETA makin akurat) ----------
STATS_PATH = DATA / 'stats.json'
STATS = read_json(STATS_PATH) if STATS_PATH.exists() else None
STATS = STATS or {'load': 45.0, 'step': 0.9, 'asr': 12.0}


def learn(key, value):
    STATS[key] = round(STATS.get(key, value) * 0.6 + value * 0.4, 3)
    try:
        write_json(STATS_PATH, STATS)
    except Exception:
        pass


# ---------- teks: angka dan satuan dibaca dalam kata ----------
def spoken_text(text, lang):
    t = re.sub(r'\s+', ' ', text).strip()
    if lang not in ('id', 'en'):
        return t
    try:
        from num2words import num2words
    except ImportError:
        return t
    W = lambda n, **k: num2words(int(n), lang=lang, **k)
    units = ({'km': 'kilometer', 'm': 'meter', 'cm': 'sentimeter', 'mm': 'milimeter', 'kg': 'kilogram', 'ha': 'hektare',
              'mdpl': 'meter di atas permukaan laut', 'm2': 'meter persegi', 'km2': 'kilometer persegi'} if lang == 'id' else
             {'km': 'kilometres', 'm': 'metres', 'cm': 'centimetres', 'mm': 'millimetres', 'kg': 'kilograms', 'ha': 'hectares',
              'masl': 'metres above sea level', 'm2': 'square metres', 'km2': 'square kilometres'})
    t = re.sub(r'(\d)\s*(' + '|'.join(sorted(map(re.escape, units), key=len, reverse=True)) + r')\b', lambda m: m.group(1) + ' ' + units[m.group(2)], t)
    t = re.sub(r'\bRp\.?\s*(\d[\d.,]*\d|\d)', r'\1 rupiah', t)
    t = re.sub(r'(\d)\s*%', r'\1 ' + ('persen' if lang == 'id' else 'percent'), t)
    t = re.sub(r'(\d)\s*°\s*C\b', r'\1 ' + ('derajat Celsius' if lang == 'id' else 'degrees Celsius'), t)
    if lang == 'id':
        t = re.sub(r'\bke-(\d+)', lambda m: 'ke' + W(m.group(1)), t)
        t = re.sub(r'\b(\d+)-an\b', lambda m: W(m.group(1)) + 'an', t)
        def num(m):
            whole = W(m.group(1).replace('.', ''))
            return whole + (' koma ' + ' '.join(W(d) for d in m.group(2)) if m.group(2) else '')
        t = re.sub(r'\b(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?\b', num, t)
    else:
        def plural(words):
            return words[:-1] + 'ies' if words.endswith('y') else words + 's'
        t = re.sub(r'\b(1[1-9]\d\d|20\d\d)s\b', lambda m: plural(W(m.group(1), to='year')), t)
        t = re.sub(r'\b(\d+)(st|nd|rd|th)\b', lambda m: W(m.group(1), to='ordinal'), t)
        def num(m):
            raw = m.group(1).replace(',', '')
            if not m.group(2) and len(raw) == 4 and 1100 <= int(raw) <= 2099:
                return W(raw, to='year')
            return W(raw) + (' point ' + ' '.join(W(d) for d in m.group(2)) if m.group(2) else '')
        t = re.sub(r'\b(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d+))?\b', num, t)
    return re.sub(r'\s+', ' ', t).strip()


def split_text(text, lang):
    """Potong per kalimat menjadi kelompok ±20 detik bicara (satu panggilan GPU per kelompok); kalimat yang terlalu panjang dipotong di koma.
    Satu panggilan selalu 32 langkah dekode berapa pun panjangnya, jadi kelompok besar lebih cepat; batasnya VRAM 4 GB."""
    limit = {'zh': 100, 'ja': 110, 'ar': 260}.get(lang, 330)
    sentences = [s for s in re.split(r'(?<=[.!?。！？])\s*', text) if s.strip()]
    parts = []
    for s in sentences:
        while len(s) > limit:
            cut = max(s.rfind(',', 0, limit), s.rfind('，', 0, limit), s.rfind('،', 0, limit))
            if cut < limit * 0.4:
                cut = s.rfind(' ', 0, limit)
            if cut <= 0:
                cut = limit
            parts.append(s[:cut + 1].strip()); s = s[cut + 1:].strip()
        if s:
            parts.append(s.strip())
    groups, cur = [], ''
    for p in parts:
        if cur and len(cur) + 1 + len(p) > limit:
            groups.append(cur); cur = p
        else:
            cur = (cur + ' ' + p).strip()
    if cur:
        groups.append(cur)
    # Kalimat tanpa tanda baca akhir (mis. naskah Pantai Canggu ID) kadang membuat OmniVoice mengembalikan audio kosong: selalu akhiri dengan titik.
    end = '。' if lang in ('zh', 'ja') else '.'
    groups = [g if re.search(r'[.!?。！？…]\s*["\'”’)\]]*\s*$', g) else g.rstrip(',;:，、 ') + end for g in groups]
    return groups or [text]


def pace_units(text, lang):
    """Satuan tempo bicara: suku kata (ID/EN, dari kelompok vokal), aksara Han (ZH), suku kata kasar Arab tanpa harakat (±2,2 huruf)."""
    if lang == 'zh':
        return len(re.findall(r'[\u4e00-\u9fff]', text))
    if lang == 'ja':
        return len(re.findall(r'[\u3040-\u30ff\u4e00-\u9fff]', text))
    if lang == 'ru':
        return len(re.findall(r'[аеёиоуыэюя]', text.lower()))
    if lang == 'ar':
        return sum(max(1, round(len(w) / 2.2)) for w in re.findall(r'[\u0600-\u06FF]+', text))
    t = text.lower()
    if lang == 'en':
        n = 0
        for w in re.findall(r"[a-z']+", t):
            g = re.findall(r'[aeiouy]+', w)
            n += max(1, len(g) - (1 if w.endswith('e') and len(g) > 1 else 0))
        return n
    return sum(max(1, len(re.findall(r'[aiueo]+', w))) for w in re.findall(r'[a-z]+', t))


def pace_plan(groups, lang, fit=1.0):
    """Durasi (detik) yang diminta ke OmniVoice per kelompok agar tempo keseluruhan = target. None = tempo bawaan model.
    fit = panjang audio yang benar-benar keluar dibanding durasi yang diminta (dipelajari per bahasa di stats.json)."""
    target = PACE.get(lang)
    units = [pace_units(g, lang) for g in groups]
    total = sum(units)
    if not target or total < 12:   # teks sangat pendek: tempo bawaan saja
        return None, units
    budget = max(total / target[0] - GAP * (len(groups) - 1), total / target[0] * 0.6)
    return [max(1.0, budget * u / total / max(0.5, fit)) for u in units], units


# ---------- kemiripan transkripsi Whisper dengan naskah (sama dengan tools/narasi/generate.py) ----------
def similarity(a, b, lang):
    def spell(s):
        try:
            from num2words import num2words
            return re.sub(r'\d+', lambda m: ' ' + num2words(int(m.group()), lang=lang) + ' ', s)
        except Exception:
            return s
    def norm(s):
        if lang == 'zh':
            try:
                from zhconv import convert
                s = convert(s, 'zh-cn')
            except ImportError:
                pass
            s = re.sub(r'[0-9零一二三四五六七八九十百千万两]', '', s)
        elif lang == 'ar':
            s = re.sub(r'[ً-ْـ]', '', s)
            s = re.sub('[أإآ]', 'ا', s).replace('ى', 'ي').replace('ة', 'ه').replace('ؤ', 'و').replace('ئ', 'ي')
        s = re.sub(r'[^\w ]+', ' ', spell(s).lower().replace('-', ' '))
        return [c for c in s if not c.isspace()] if lang in ('zh', 'ar', 'ja') else s.split()
    x, y = norm(a), norm(b)
    d = list(range(len(y) + 1))
    for i in range(1, len(x) + 1):
        prev, d[0] = d[0], i
        for j in range(1, len(y) + 1):
            cur = d[j]
            d[j] = min(d[j] + 1, d[j - 1] + 1, prev + (x[i - 1] != y[j - 1]))
            prev = cur
    return max(0.0, 1 - d[len(y)] / max(1, len(x)))


# ---------- model ----------
MODEL = None
PROMPT = None
ASR = None
STEPS = {'n': 0, 'cancel': None}


def load_model():
    global MODEL, PROMPT
    if MODEL is not None:
        return
    import torch
    from omnivoice import OmniVoice
    t0 = time.time()
    MODEL = OmniVoice.from_pretrained('k2-fsa/OmniVoice', device_map='cuda:0', dtype=torch.float16)
    if torch.cuda.get_device_properties(0).total_memory < 7 * 2**30 and not RUNTIME.get('codec_on_gpu'):
        # Codec audio (200 jt parameter, fp32 ±800 MB) hanya dipakai sekali per potongan untuk mengubah token jadi suara.
        # Di GPU 4 GB, memori sisanya dipakai aplikasi lain (browser, Discord) → VRAM penuh, tumpah ke RAM, langkah dekode
        # jadi ±3 dtk. Di CPU codec cukup beberapa detik dan langkah dekode di GPU kembali cepat.
        MODEL.audio_tokenizer.to('cpu')
        torch.cuda.empty_cache()
    ref_text = Path(RUNTIME['voice_txt']).read_text(encoding='utf-8').strip()
    PROMPT = MODEL.create_voice_clone_prompt(ref_audio=RUNTIME['voice_wav'], ref_text=ref_text)

    def on_step(module, args):            # satu panggilan forward = satu langkah dekode iteratif
        STEPS['n'] += 1
        if STEPS['cancel'] and STEPS['cancel'].exists():
            raise Cancelled()
    MODEL.register_forward_pre_hook(on_step)
    learn('load', time.time() - t0)
    with S.lock:
        S.worker['gpu'] = torch.cuda.get_device_name(0)
        S.worker['state'] = 'ready'
    log('model siap', S.worker['gpu'], '%.0f dtk' % (time.time() - t0))


def transcribe(audio, lang):
    global ASR
    if ASR is None:
        from transformers import pipeline
        import torch
        # Whisper-small fp16 hanya ±0,5 GB. Di GPU 6 GB yang masih lapang, GPU jauh lebih cepat daripada CPU; VRAM 4 GB atau sempit: tetap CPU.
        gpu_ok = torch.cuda.is_available() and torch.cuda.mem_get_info()[0] > 1.5 * 2**30
        ASR = pipeline('automatic-speech-recognition', model='openai/whisper-small', device=0 if gpu_ok else -1, torch_dtype=torch.float16 if gpu_ok else None)
        log('pemeriksa suara (Whisper) di', 'GPU' if gpu_ok else 'CPU')
    import numpy as np
    out = ASR({'raw': np.asarray(audio, dtype=np.float32), 'sampling_rate': SR},
              return_timestamps=True,   # wajib untuk audio > 30 dtk (long-form); teks hasilnya tetap sama
              generate_kwargs={'language': WHISPER_LANG[lang], 'task': 'transcribe'})
    return out['text']


def finish_audio(audio):
    """Samakan kerasnya dengan VO yang sudah ada: RMS bagian bersuara ke TARGET_RMS, puncak dibatasi limiter halus."""
    import numpy as np, torch
    x = np.asarray(audio, dtype=np.float32)
    hop = int(0.05 * SR)
    fr = x[: len(x) // hop * hop].reshape(-1, hop)
    r = np.sqrt((fr ** 2).mean(1)) if len(fr) else np.array([0.0])
    act = r[r > max(0.005, r.max() * 0.08)]
    rms = float(np.sqrt((act ** 2).mean())) if len(act) else 0.0
    if rms <= 0:
        return x
    w = int(0.006 * SR) | 1
    for _ in range(3):
        y = x * (TARGET_RMS / rms)
        env = torch.nn.functional.max_pool1d(torch.from_numpy(np.abs(y))[None, None], w, 1, w // 2)[0, 0].numpy()
        g = np.minimum(1.0, CEILING / np.maximum(env, 1e-6))
        g = -torch.nn.functional.max_pool1d(torch.from_numpy(-g)[None, None], w, 1, w // 2)[0, 0].numpy()   # min-filter
        g = np.convolve(g, np.ones(w) / w, mode='same')
        y = y * g
        fr = y[: len(y) // hop * hop].reshape(-1, hop)
        r2 = np.sqrt((fr ** 2).mean(1)); act2 = r2[r2 > max(0.005, r2.max() * 0.08)]
        got = float(np.sqrt((act2 ** 2).mean())) if len(act2) else TARGET_RMS
        if got >= TARGET_RMS * 0.97:
            break
        rms *= got / TARGET_RMS                 # limiter menurunkan RMS: naikkan gain sedikit dan ulangi
    return np.clip(y, -CEILING, CEILING)


def to_mp3(audio, path, kbps=96):
    import lameenc, numpy as np
    enc = lameenc.Encoder()
    enc.set_bit_rate(kbps); enc.set_in_sample_rate(SR); enc.set_channels(1); enc.set_quality(2)
    data = enc.encode((np.clip(audio, -1, 1) * 32767).astype(np.int16).tobytes()) + enc.flush()
    path.write_bytes(data)


# ---------- satu pekerjaan ----------
def run_job(path, job):
    import torch
    cancel_flag = JOBS / (job['id'] + '.cancel')
    STEPS['cancel'] = cancel_flag
    lang = job['language']
    text = spoken_text(job['text'], lang)
    tries = max(1, min(4, int(job.get('tries') or 3)))
    with S.lock:
        job.update(state='running', startedAt=time.time(), pct=1, stage='Menyiapkan', error=None, pid=os.getpid())
        S.job, S.job_path = job, path
        S.worker['job'] = job['id']; S.worker['state'] = 'busy'
        write_json(path, job)
    try:
        if MODEL is None:
            S.timer = (time.time(), STATS['load'], 2, 14)
            S.set(stage='Memuat model OmniVoice ke GPU', pct=2)
            load_model()
            S.timer = None
        with S.lock:
            S.worker['state'] = 'busy'
        S.set(gpu=S.worker['gpu'], pct=14)
        groups = split_text(text, lang)
        total_steps = 32 * len(groups)
        plan, units = pace_plan(groups, lang, float(STATS.get('pace_fit_' + lang, 1.0)))
        pace_t = PACE.get(lang)
        best = None
        lo = 14.0
        for t in range(tries):
            if cancel_flag.exists():
                raise Cancelled()
            hi = 82.0 if t == 0 else lo + (92 - lo) * 0.6
            S.set(stage='Membuat suara di GPU' + (' · percobaan %d' % (t + 1) if t else ''), attempt=t + 1, pct=lo)
            torch.manual_seed(1000 + t)
            STEPS['n'] = 0
            t0 = time.time()

            done = threading.Event()
            def follow():                    # bar mengikuti langkah dekode yang sebenarnya
                while not done.is_set():
                    n = STEPS['n']
                    frac = min(1.0, n / total_steps)
                    left = max(0.0, (total_steps - n) * STATS['step'])
                    S.set(pct=lo + (hi - lo) * 0.92 * frac, step=n, steps=total_steps, eta=round(left + STATS['asr'] + 2, 1))
                    done.wait(0.4)
            th = threading.Thread(target=follow, daemon=True); th.start()
            try:
                import numpy as np

                def synth(plan):
                    pieces, empty, spoken = [], False, 0
                    for i, g in enumerate(groups):   # satu potongan per panggilan: batch kecil supaya muat di VRAM 4 GB (batch besar tumpah ke RAM dan 10x lebih lambat)
                        kw = {'duration': round(plan[i], 2)} if plan else {}
                        piece = np.asarray(MODEL.generate(text=g, language=OMNI_LANG.get(lang), voice_clone_prompt=PROMPT,
                                                          audio_chunk_threshold=999.0, **kw)[0], dtype=np.float32).reshape(-1)
                        if len(piece) < int(0.3 * SR):   # sesekali model mengembalikan audio kosong: ulangi potongan ini sekali dengan seed lain
                            log('  potongan %d kosong, diulang dengan seed lain' % (i + 1))
                            torch.manual_seed(5000 + 10 * t + i)
                            piece = np.asarray(MODEL.generate(text=g, language=OMNI_LANG.get(lang), voice_clone_prompt=PROMPT,
                                                              audio_chunk_threshold=999.0, **kw)[0], dtype=np.float32).reshape(-1)
                        empty = empty or len(piece) < int(0.3 * SR)
                        spoken += len(piece)
                        pieces.append(piece)
                        if i < len(groups) - 1:
                            pieces.append(np.zeros(int(GAP * SR), dtype=np.float32))
                    if plan and not empty:
                        learn('pace_fit_' + lang, (spoken / SR) / sum(plan))
                    return np.concatenate(pieces), empty

                audio, empty = synth(plan)
                pace = sum(units) / (len(audio) / SR) if len(audio) else 0.0
                if plan and not empty and not (pace_t[1] <= pace <= pace_t[2]):
                    # di luar batas santai: buat ulang sekali, durasi dikoreksi sebanding (tempo berbanding terbalik dengan durasi)
                    log('  tempo %.2f di luar %.1f–%.1f, dibuat ulang lebih %s' % (pace, pace_t[1], pace_t[2], 'santai' if pace > pace_t[2] else 'cepat'))
                    plan = [d * pace / pace_t[0] for d in plan]
                    total_steps += 32 * len(groups)
                    S.set(stage='Menyesuaikan tempo bicara' + (' · percobaan %d' % (t + 1) if t else ''))
                    audio, empty = synth(plan)
                    pace = sum(units) / (len(audio) / SR) if len(audio) else 0.0
                torch.cuda.empty_cache()
            finally:
                done.set(); th.join()
            if STEPS['n']:
                learn('step', (time.time() - t0) / STEPS['n'])
            if cancel_flag.exists():
                raise Cancelled()
            if empty:   # ada kalimat yang tidak bersuara: percobaan ini tidak dipakai (jangan sampai Whisper menerima audio kosong)
                log(job['location'], job['audioCode'], 'percobaan', t + 1, 'audio kosong, dicoba lagi')
                lo = hi
                continue
            a = lo + (hi - lo) * 0.92
            S.timer = (time.time(), STATS['asr'], a, hi)
            S.set(stage='Memeriksa pengucapan (Whisper)', pct=a, eta=round(STATS['asr'], 1))
            t1 = time.time()
            heard = transcribe(audio, lang)
            score = similarity(text, heard, lang)
            log('  terdengar:', heard.strip())
            learn('asr', time.time() - t1)
            S.timer = None
            pace_ok = not plan or pace_t[1] <= pace <= pace_t[2]
            log(job['location'], job['audioCode'], 'percobaan', t + 1, 'kemiripan %.2f' % score, '%.1f dtk' % (len(audio) / SR), 'tempo %.2f' % pace)
            if best is None or (pace_ok, score) > (best[2], best[0]):
                best = (score, audio, pace_ok, pace)
            lo = hi
            if score >= 0.86 and pace_ok:   # Whisper kecil sering salah menulis nama tempat; di atas ini pengucapan sudah benar
                break
        if best is None:
            raise RuntimeError('Mesin RTX menghasilkan audio kosong untuk teks ini %d kali. Ubah sedikit teksnya (mis. pecah kalimat yang sangat panjang) lalu coba lagi.' % tries)
        S.set(stage='Menyimpan MP3', pct=max(lo, 93), eta=1)
        audio = finish_audio(best[1])
        target = Path(job['target'])
        target.parent.mkdir(parents=True, exist_ok=True)
        meta_path = target.parent / 'vo-info.json'
        meta = read_json(meta_path) if meta_path.exists() else None
        meta = meta if isinstance(meta, dict) else {}
        if target.exists() and job.get('backupDir'):
            bdir = Path(job['backupDir']); bdir.mkdir(parents=True, exist_ok=True)
            old = (meta.get(job['audioCode']) or {}).get('engine') or 'lama'
            shutil.copy2(target, bdir / ('%s-%s-%s.mp3' % (job['audioCode'], datetime.now().strftime('%Y%m%d-%H%M%S'), old)))
        tmp = target.with_name(target.name + '.rtx.tmp')
        to_mp3(audio, tmp)
        os.replace(tmp, target)
        dur = round(len(audio) / SR, 2)
        meta[job['audioCode']] = {
            'engine': 'rtx', 'label': 'RTX', 'model': 'OmniVoice', 'voice': 'suara narator', 'gpu': S.worker['gpu'],
            'created': datetime.now().astimezone().isoformat(timespec='seconds'), 'duration': dur, 'asr': round(best[0], 2),
            'textHash': hashlib.sha1(job['text'].strip().encode('utf-8')).hexdigest()[:12],
            'pace': round(best[3], 2), 'paceTarget': pace_t[0] if pace_t else None,   # tempo bicara (pace_units/dtk), lihat PACE
        }
        write_json(meta_path, meta)
        S.set(state='done', stage='Selesai', pct=100, eta=0, finishedAt=time.time(),
              result={'duration': dur, 'asr': round(best[0], 2), 'file': job.get('file') or target.name, 'gpu': S.worker['gpu']})
        log(job['location'], job['audioCode'], 'selesai', dur, 'dtk, kemiripan %.2f, tempo %.2f' % (best[0], best[3]))
    except Cancelled:
        S.timer = None
        S.set(state='cancelled', stage='Dibatalkan', finishedAt=time.time(), eta=0)
        log(job['location'], job['audioCode'], 'dibatalkan')
    except Exception as e:
        S.timer = None
        msg = str(e) or e.__class__.__name__
        if 'out of memory' in msg.lower():
            msg = 'Memori GPU penuh. Tutup aplikasi lain yang memakai GPU lalu coba lagi.'
        S.set(state='failed', stage='Gagal', error=msg, finishedAt=time.time(), eta=0)
        log('GAGAL', job.get('location'), job.get('audioCode'), traceback.format_exc())
        try:
            torch.cuda.empty_cache()
        except Exception:
            pass
    finally:
        cancel_flag.unlink(missing_ok=True)
        with S.lock:
            S.job = S.job_path = None
            S.worker['job'] = None
            S.worker['state'] = 'ready' if MODEL is not None else 'starting'


def next_job():
    items = []
    for p in JOBS.glob('*.json'):
        j = read_json(p)
        if isinstance(j, dict) and j.get('state') == 'queued':
            items.append((j.get('created', 0), p, j))
    if not items:
        return None, None
    items.sort(key=lambda x: x[0])
    return items[0][1], items[0][2]


def main():
    JOBS.mkdir(parents=True, exist_ok=True)
    lock = acquire_lock()
    # pekerjaan "running" dari worker sebelumnya yang mati di tengah jalan: diulang sekali, setelah itu dianggap gagal
    for p in JOBS.glob('*.json'):
        j = read_json(p)
        if isinstance(j, dict) and j.get('state') == 'running':
            j['restarts'] = int(j.get('restarts') or 0) + 1
            if j['restarts'] <= 1:
                j.update(state='queued', stage='Menunggu antrean GPU', pct=0, step=None, eta=None)
            else:
                j.update(state='failed', stage='Gagal', error='Proses RTX berhenti dua kali sebelum selesai. Coba lagi.', finishedAt=time.time())
            write_json(p, j)
    threading.Thread(target=heartbeat, daemon=True).start()
    log('worker mulai, pid', os.getpid())
    idle_since = time.time()
    try:
        while True:
            path, job = next_job()
            if job is None:
                if time.time() - idle_since > IDLE_EXIT:
                    break
                time.sleep(1)
                continue
            if (JOBS / (job['id'] + '.cancel')).exists():
                job.update(state='cancelled', stage='Dibatalkan', finishedAt=time.time())
                write_json(path, job); (JOBS / (job['id'] + '.cancel')).unlink(missing_ok=True)
                continue
            run_job(path, job)
            idle_since = time.time()
    finally:
        S.stop = True
        with S.lock:
            S.worker.update(state='stopped', job=None, heartbeat=time.time())
            write_json(DATA / 'worker.json', S.worker)
        log('worker berhenti (menganggur)')
        lock.close()


def prepare_voice(src):
    """Rekaman narator → referensi kloning: dipotong di jeda tersunyi antara 9–15 dtk, puncak 0,9, lalu ditranskripsi.
    Bila di sebelah rekaman ada .txt bernama sama dan rekaman tidak perlu dipotong, teks itu dipakai apa adanya."""
    import numpy as np, soundfile as sf, torch, torchaudio
    src = Path(src)
    audio, sr = sf.read(str(src), dtype='float32', always_2d=True)
    audio = audio.mean(axis=1)
    if sr != SR:
        audio = torchaudio.functional.resample(torch.from_numpy(audio), sr, SR).numpy()
    trimmed = False
    if len(audio) / SR > 15:
        hop = int(0.02 * SR)
        rms = np.sqrt(np.convolve(audio ** 2, np.ones(hop * 5) / (hop * 5), mode='same'))
        a, b = int(9 * SR), int(15 * SR)
        audio = audio[: a + int(np.argmin(rms[a:b]))]
        trimmed = True
    if len(audio) / SR < 3:
        sys.exit('Rekaman terlalu pendek (minimal ±5 detik bicara).')
    audio = audio / (np.max(np.abs(audio)) or 1.0) * 0.9
    sibling = src.with_suffix('.txt')
    if not trimmed and sibling.exists() and sibling.read_text(encoding='utf-8').strip():
        text = sibling.read_text(encoding='utf-8').strip()
    else:
        from transformers import pipeline
        asr = pipeline('automatic-speech-recognition', model='openai/whisper-small', device=-1)
        text = asr({'raw': audio, 'sampling_rate': SR}, return_timestamps=True, generate_kwargs={'task': 'transcribe'})['text'].strip()
    sf.write(RUNTIME['voice_wav'], audio, SR)
    Path(RUNTIME['voice_txt']).write_text(text, encoding='utf-8')
    print('Suara narator disimpan: %.1f dtk' % (len(audio) / SR))
    print('Transkripsi: ' + text)
    print('Bila transkripsinya keliru, perbaiki ' + RUNTIME['voice_txt'] + ' (harus sama persis dengan isi rekaman).')


def selftest():
    import torch
    lock = acquire_lock(3)
    if not torch.cuda.is_available():
        sys.exit('PyTorch tidak melihat GPU NVIDIA (CUDA). Perbarui driver NVIDIA lalu ulangi.')
    for p in (RUNTIME['voice_wav'], RUNTIME['voice_txt']):
        if not Path(p).exists():
            sys.exit('Suara narator belum ada: ' + p)
    t0 = time.time()
    print('Memuat OmniVoice (unduhan pertama ±3 GB)...', flush=True)
    load_model()
    t1 = time.time()
    text = 'Halo, mesin suara RTX sudah siap dipakai di CMS.'
    STEPS['n'] = 0
    audio = MODEL.generate(text=text, language='id', voice_clone_prompt=PROMPT, audio_chunk_threshold=999.0)[0]
    t2 = time.time()
    print('Memeriksa hasil dengan Whisper (unduhan pertama ±1 GB)...', flush=True)
    score = similarity(text, transcribe(audio, 'id'), 'id')
    to_mp3(finish_audio(audio), DATA / 'selftest.mp3')
    print('GPU      : %s, %.1f GB' % (torch.cuda.get_device_name(0), torch.cuda.get_device_properties(0).total_memory / 2**30))
    print('Model    : siap dalam %.0f dtk' % (t1 - t0))
    print('Suara    : %.1f dtk audio dibuat dalam %.0f dtk (%d langkah)' % (len(audio) / SR, t2 - t1, STEPS['n']))
    print('Kemiripan: %.0f%%  (hasil: %s)' % (score * 100, DATA / 'selftest.mp3'))
    lock.close()


if __name__ == '__main__':
    if MODE == '--prepare-voice':
        prepare_voice(sys.argv[sys.argv.index('--prepare-voice') + 1])
    elif MODE == '--selftest':
        selftest()
    else:
        main()
