"""Unduh font Google (OFL) subset latin ke tools/dsd/fonts + dsd-fonts.css. Jalankan sekali: python tools/dsd/fetch-fonts.py"""
import os, re, urllib.request

HERE = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'fonts')
UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36'
URLS = [
    'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap',
    'https://fonts.googleapis.com/css2?family=Open+Sans:wght@300..800&display=swap',
    'https://fonts.googleapis.com/css2?family=Cinzel:wght@400..900&display=swap',
    'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400..800&display=swap',
    'https://fonts.googleapis.com/css2?family=Roboto+Condensed:wght@300;400;700&display=swap',
]


def get(u):
    return urllib.request.urlopen(urllib.request.Request(u, headers={'User-Agent': UA}), timeout=30).read()


os.makedirs(HERE, exist_ok=True)
out, seen = [], {}
for u in URLS:
    css = get(u).decode('utf-8')
    for m in re.finditer(r'/\*\s*([\w-]+)\s*\*/\s*(@font-face\s*\{.*?\})', css, re.S):
        if m.group(1) != 'latin':
            continue
        block = m.group(2)
        url = re.search(r'url\((https://[^)]+)\)', block).group(1)
        if url not in seen:
            name = re.sub(r'[^a-z0-9]+', '-', (re.search(r"font-family:\s*'([^']+)'", block).group(1) + '-' + re.search(r'font-weight:\s*([\d ]+)', block).group(1)).lower()).strip('-') + '.woff2'
            open(os.path.join(HERE, name), 'wb').write(get(url))
            seen[url] = name
        out.append(block.replace(url, seen[url]))
open(os.path.join(HERE, 'dsd-fonts.css'), 'w', encoding='utf-8').write('/* font lokal DSD (OFL, subset latin) */\n' + '\n'.join(out) + '\n')
print(len(seen), 'berkas woff2', sum(os.path.getsize(os.path.join(HERE, f)) for f in os.listdir(HERE)) // 1024, 'KB')
