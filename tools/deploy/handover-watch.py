"""Pemantau latar belakang untuk agen pengganti (Antigravity atau agen AI lain).
Jalankan: python tools/deploy/handover-watch.py <wilayah>
Mencetak satu baris tiap kejadian yang butuh tindakan:
  AMBIL-ALIH <isi>        berkas docs/HANDOVER-TRIGGER.json berubah ke status ambil_alih
  CERITA-LENGKAP <slug>   audio cerita lokal satu lokasi lengkap (siap deploy paket utuh)
  RTX-SEPI                tidak ada job queued/running (antrean habis)
Tidak menulis apa pun ke folder wilayah."""
import json, os, sys, time, glob

region = sys.argv[1] if len(sys.argv) > 1 else "badung"
SMART = os.environ.get("SMARTKIT", r"C:\xampp\htdocs\smart-kit")
WEB = os.environ.get("WEBROOT", r"C:\xampp\htdocs")
RTX = os.environ.get("RTXDIR", r"C:\xampp\htdocs\cms-editor-pano2vr\data\vo-rtx\jobs")
trig = os.path.join(SMART, "docs", "HANDOVER-TRIGGER.json")
seen_trig, seen_done, idle_said, first = None, set(), False, True
REPORT_ALL = "--semua" in sys.argv  # tanpa ini, lokasi yang sudah lengkap saat start tidak dicetak

def stops(slug):
    p = os.path.join(SMART, "packs", region, slug, "story.json")
    try:
        d = json.load(open(p, encoding="utf-8"))
        return len(d.get("stops") or d.get("scenes") or [])
    except Exception:
        return 0

while True:
    try:
        t = os.path.getmtime(trig) if os.path.exists(trig) else None
        if t != seen_trig:
            seen_trig = t
            if t:
                j = json.load(open(trig, encoding="utf-8"))
                if j.get("status") == "ambil_alih":
                    print("AMBIL-ALIH", j.get("alasan", ""), flush=True)
        states = {}
        for f in glob.glob(os.path.join(RTX, "*.json")):
            try:
                j = json.load(open(f, encoding="utf-8"))
            except Exception:
                continue
            slug = (j.get("location") or "").split("/")[0]
            if (j.get("location") or "").endswith("/cerita"):
                states.setdefault(slug, []).append(j.get("state"))
        busy = False
        for slug, st in states.items():
            if any(s in ("queued", "running") for s in st):
                busy = True
            elif slug not in seen_done and st and all(s == "done" for s in st):
                seen_done.add(slug)
                if REPORT_ALL or not first:
                    print("CERITA-LENGKAP", slug, flush=True)
        if not busy and states and not idle_said:
            idle_said = True
            print("RTX-SEPI", flush=True)
        if busy:
            idle_said = False
        first = False
    except Exception as e:
        print("GALAT", e, flush=True)
    time.sleep(120)
