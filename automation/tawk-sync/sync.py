"""Prepare public Ugolini knowledge; commit only after the Tawk UI verifies the upload."""
import argparse
import concurrent.futures
import csv
import hashlib
import html
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
from datetime import datetime, timezone
from html.parser import HTMLParser
from pathlib import Path

BASE = Path(os.environ.get('UGOLINI_SYNC_BASE', Path(__file__).resolve().parents[2]))
STATE = BASE / 'outputs/tawk-auto-sync/state'
SITE = 'https://ugolinigroup.com'
NS = {'s': 'http://www.sitemaps.org/schemas/sitemap/0.9'}
VOID = set('area base br col embed hr img input link meta param source track wbr'.split())
BLOCK = set('div p section article main li ul ol h1 h2 h3 h4 h5 h6 tr dt dd details summary br footer label option figcaption'.split())
PRIVATE = re.compile(r'^/(?:wp-admin|wp-json|wp-login|wp-content|wp-includes|author|feed|checkout|cart|customer-dashboard|account|thank-you|grazie)(?:/|[.\-]|$)|/(?:feed|embed)/?$', re.I)


def canonical(url, base=SITE):
    p = urllib.parse.urlsplit(urllib.parse.urljoin(base, html.unescape(url)))
    if p.scheme not in ('http', 'https') or p.hostname != 'ugolinigroup.com' or p.port:
        return ''
    return urllib.parse.urlunsplit(('https', p.hostname, p.path or '/', p.query, ''))


def page_url(url):
    p = urllib.parse.urlsplit(url)
    return bool(url and not p.query and not PRIVATE.search(urllib.parse.unquote(p.path))
                and not re.search(r'\.[a-z0-9]{2,5}$', p.path, re.I))


class Page(HTMLParser):
    def __init__(self, url):
        super().__init__(convert_charrefs=True)
        self.url, self.stack = url, []
        self.title, self.main, self.footer, self.links, self.media = [], [], [], [], []

    def start(self, tag, attrs):
        a = dict(attrs)
        classes = a.get('class', '').split()
        ignored = tag in {'script', 'style', 'noscript', 'svg', 'template', 'nav', 'header'}
        ignored |= 'hidden' in a or a.get('aria-hidden') == 'true'
        # Related recommendations change order on every request and are not this product's facts.
        ignored |= bool({'ugolini-related-products', 'ugolini-related-content'} & set(classes))
        ignored |= '/products/' in self.url and 'ugolini-testimonials' in classes
        ignored |= any(x[1] for x in self.stack)
        if tag in BLOCK and not ignored:
            self.append('\n')
        if tag not in VOID:
            self.stack.append((tag, ignored))
        if ignored:
            return
        if tag == 'a' and a.get('href'):
            u = urllib.parse.urljoin(self.url, a['href'])
            if u.startswith(('https://', 'http://', 'mailto:', 'tel:')):
                self.links.append(u)
        if tag in {'img', 'source', 'video', 'audio'}:
            for key in ('src', 'poster'):
                if a.get(key) and not a[key].startswith('data:'):
                    self.media.append((urllib.parse.urljoin(self.url, a[key]), a.get('alt', '')))
        if tag in {'img', 'input'} and a.get('alt'):
            self.append(' [Image: ' + a['alt'] + '] ')

    def handle_starttag(self, tag, attrs):
        self.start(tag, attrs)

    def handle_startendtag(self, tag, attrs):
        self.start(tag, attrs)
        if tag not in VOID:
            self.handle_endtag(tag)

    def handle_endtag(self, tag):
        for i in range(len(self.stack) - 1, -1, -1):
            if self.stack[i][0] == tag:
                del self.stack[i:]
                break
        if tag in BLOCK:
            self.append('\n')

    def handle_data(self, text):
        if any(t == 'title' for t, _ in self.stack):
            self.title.append(text)
        self.append(text)

    def append(self, text):
        if any(ignored for _, ignored in self.stack):
            return
        if any(t == 'main' for t, _ in self.stack):
            self.main.append(text)
        elif any(t == 'footer' for t, _ in self.stack):
            self.footer.append(text)

    def result(self):
        text = ''.join(self.main)
        if self.url.rstrip('/') == SITE:
            text += '\nINFORMAZIONI AZIENDALI NEL FOOTER\n' + ''.join(self.footer)
        return '\n'.join(s for line in text.splitlines() if (s := re.sub(r'\s+', ' ', line).strip()))


def request(url):
    if not canonical(url):
        raise ValueError('Refusing non-Ugolini request: ' + url)
    for attempt in range(2):
        try:
            req = urllib.request.Request(urllib.parse.quote(url, safe=':/?=&%#@+;,'), headers={
                'User-Agent': 'UgoliniPublicKnowledgeSync/1.0', 'Cache-Control': 'no-cache'})
            with urllib.request.urlopen(req, timeout=30) as response:
                if not canonical(response.geturl()):
                    raise ValueError('Redirected away from Ugolini')
                return response.read(), response.geturl()
        except (OSError, ValueError):
            if attempt:
                raise


def sitemap(url, visited=None):
    visited = set() if visited is None else visited
    if url in visited:
        return set()
    if len(visited) > 30:
        raise ValueError('Unexpected sitemap expansion')
    visited.add(url)
    root = ET.fromstring(request(url)[0])
    urls = set()
    for loc in root.findall('.//s:loc', NS):
        u = canonical(loc.text)
        if root.tag.endswith('sitemapindex'):
            if u and not any(s in u for s in ('mailpoet', 'users-')):
                urls |= sitemap(u, visited)
        elif page_url(u):
            urls.add(u)
    return urls


def fetch(url):
    try:
        raw, final = request(url)
    except urllib.error.HTTPError as error:
        if error.code in (404, 410):
            return {'url': url, 'removed': True}
        raise
    source = raw.decode('utf-8-sig', 'replace')
    p = Page(url)
    p.feed(source)
    title, text = ''.join(p.title).strip(), p.result()
    if len(text) < 30 or re.search(r'page not found|pagina non trovata|404 not found|access denied|just a moment', title, re.I):
        raise ValueError('Missing main content or blocked page: ' + url)
    return dict(url=url, final_url=final, title=title, text=text,
                links=sorted(set(p.links)), media=sorted(set(p.media)),
                source=source if url == SITE + '/products/' else '')


def catalogue(source):
    cards = []
    for m in re.finditer(r'<article\b([^>]*\bdata-product-card\b[^>]*)>(.*?)</article>', source, re.S):
        attrs = dict((k, html.unescape(v)) for k, v in re.findall(r'([\w-]+)="([^"]*)"', m[1]))
        h3 = re.search(r'<h3[^>]*>(.*?)</h3>', m[2], re.S)[1]
        plain = lambda t: re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', '', t))).strip()
        cards.append(dict(name=plain(h3), url=canonical(re.search('href="([^"]+)"', h3)[1]),
                          labels=plain(re.search(r'<p[^>]*class="ugolini-product-card-meta"[^>]*>(.*?)</p>', m[2], re.S)[1]),
                          collections=attrs['data-collections'].split('|'),
                          price=plain(re.search(r'<p[^>]*class="preview-product-price"[^>]*>(.*?)</p>', m[2], re.S)[1])))
    match = re.search(r'data-shop-count[^>]*>\s*(\d+)\s+prodott', source)
    if not cards or not match or int(match[1]) != len(cards) or len({c['url'] for c in cards}) != len(cards):
        raise ValueError('Shop cards do not match the displayed total; keep the previous knowledge')
    return cards


def digest(value):
    return hashlib.sha256(json.dumps(value, ensure_ascii=False, sort_keys=True).encode()).hexdigest()


def save(path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_suffix(path.suffix + '.tmp')
    tmp.write_text(json.dumps(value, ensure_ascii=False, indent=2))
    tmp.replace(path)


def read(path, default):
    return json.loads(path.read_text()) if path.exists() else default


def prepare():
    STATE.mkdir(parents=True, exist_ok=True)
    applied = read(STATE / 'applied.json', {})
    prior = applied.get('pages', [])
    urls = sitemap(SITE + '/wp-sitemap.xml') | {SITE + '/', SITE + '/products/'}
    urls |= {x['url'] for x in prior if page_url(x['url'])}
    seen, pages, removed = set(), [], []
    while urls - seen:
        todo = sorted(urls - seen)
        with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
            for row in pool.map(fetch, todo):
                seen.add(row['url'])
                if row.get('removed'):
                    removed.append(row['url'])
                else:
                    pages.append(row)
                    urls |= {u for href in row['links'] if page_url(u := canonical(href))}
        if len(seen) > 1000:
            raise ValueError('Unexpected site growth beyond 1000 pages; review before changing knowledge')
    by = {p['url']: p for p in pages}
    cards = catalogue(by[SITE + '/products/']['source'])
    if any(c['url'] not in by for c in cards):
        raise ValueError('A current shop product could not be captured')
    for p in pages:
        p.pop('source', None)
    pages.sort(key=lambda p: p['url'])
    if applied and len(pages) < len(applied['pages']) * 0.7:
        raise ValueError('More than 30% of pages disappeared; review before replacing knowledge')
    fingerprints = {p['url']: digest(p) for p in pages}
    now = datetime.now(timezone.utc).isoformat()
    snapshot = digest({'pages': fingerprints, 'catalogue': cards})
    check = dict(checked_at=now, fingerprint=snapshot, page_count=len(pages), product_count=len(cards))
    if snapshot == applied.get('fingerprint'):
        check['status'] = 'UNCHANGED'
        save(STATE / 'latest-check.json', check)
        return check
    previous = applied.get('fingerprints', {})
    changes = dict(added=sorted(set(fingerprints) - set(previous)),
                   changed=sorted(u for u in fingerprints.keys() & previous.keys() if fingerprints[u] != previous[u]),
                   removed=sorted(set(previous) - set(fingerprints)))
    pending = read(STATE / 'pending.json', {})
    if pending.get('fingerprint') == snapshot and all(Path(f['path']).exists() and hashlib.sha256(Path(f['path']).read_bytes()).hexdigest() == f['sha256'] for f in pending['files']):
        check.update(status='PENDING_UPLOAD', manifest=str(STATE / 'pending.json'), changes=changes)
        save(STATE / 'latest-check.json', check)
        return check
    run = datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    out = STATE / 'runs' / run
    out.mkdir(parents=True, exist_ok=True)
    header = ('UGOLINI AUTOMATIC PUBLIC WEBSITE SNAPSHOT\nORIGIN_SITE: ugolinigroup.com\n'
              f'CAPTURED_UTC: {now}\nSYNC_BATCH: {run}\n'
              'Current public source at capture time, not live stock or checkout. Match the exact product URL and brand. '
              'Do not transfer prices, formats, availability, certifications or storage between references. '
              'Historical articles, PDF and image descriptions are not current offers.\n\n')
    index = [header, f'SOURCE_URL: {SITE}/products/', f'Current distinct shop product listings: {len(cards)}.',
             'Collection counts overlap. A listing is not a real-time stock guarantee.']
    counts = {}
    for c in cards:
        for collection in c['collections']:
            counts[collection] = counts.get(collection, 0) + 1
        index += [f"\nPRODUCT: {c['name']}\nSOURCE_URL: {c['url']}\nBRAND_AND_CATEGORY: {c['labels']}\nDISPLAYED_PRICE_AT_CAPTURE: {c['price']}"]
    index += ['\nCollection membership counts from unique shop cards: ' + json.dumps(counts, ensure_ascii=False)]
    (out / f'ugolini-sync-{run}-catalogue.txt').write_text('\n'.join(index))
    chunks = [header]
    for p in pages:
        # Repeat provenance inside each retrieval-sized block to prevent cross-product attribution.
        words, blocks, block = p['text'].split(), [], ''
        for word in words:
            if len(block) + len(word) > 700:
                blocks.append(block)
                block = ''
            block += (' ' if block else '') + word
        if block:
            blocks.append(block)
        body = ''
        for block in blocks:
            body += f"\nTITLE: {p['title']}\nSOURCE_URL: {p['url']}\nSOURCE_TEXT: {block}\n"
        body += '\nPUBLIC_LINKS:\n' + '\n'.join(p['links']) + '\nMEDIA_LINKS_AND_SITE_LABELS:\n' + '\n'.join(u + ' — ' + label for u, label in p['media']) + '\n'
        if len(chunks[-1]) + len(body) > 270000:
            chunks.append(header)
        chunks[-1] += body
    for i, chunk in enumerate(chunks, 1):
        (out / f'ugolini-sync-{run}-pages-{i:02}.txt').write_text(chunk)
    with (out / f'ugolini-sync-{run}-products.csv').open('w', newline='') as stream:
        writer = csv.writer(stream)
        writer.writerow(['Question', 'Answer', 'Source_URL', 'Captured_UTC'])
        for c in cards:
            text = by[c['url']]['text']
            intro = text.split('Dettagli del prodotto')[0]
            intro = intro[:550] if len(intro) > 550 else intro
            writer.writerow([f"{c['name']} prezzo price 价格 acquisto purchase 购买", f"{c['name']} — {c['labels']}. Displayed price: {c['price']}. Specific product page: {intro}", c['url'], now])
    files = [dict(name=f.name, path=str(f), bytes=f.stat().st_size, sha256=hashlib.sha256(f.read_bytes()).hexdigest()) for f in sorted(out.iterdir())]
    if not all(f['bytes'] < 5000000 for f in files):
        raise ValueError('Generated file exceeds Tawk upload limit')
    pending = dict(fingerprint=snapshot, captured_at=now, batch=run, pages=pages, catalogue=cards,
                   fingerprints=fingerprints, changes=changes, files=files,
                   previous_batch=applied.get('batch'), previous_files=applied.get('files', []))
    save(STATE / 'pending.json', pending)
    save(out / 'manifest.json', {k: v for k, v in pending.items() if k != 'pages'})
    check.update(status='PENDING_UPLOAD', manifest=str(STATE / 'pending.json'), changes=changes, files=files)
    save(STATE / 'latest-check.json', check)
    return check


def commit(receipt_path):
    pending = read(STATE / 'pending.json', None)
    receipt = read(Path(receipt_path), None)
    if not pending or not receipt or receipt.get('batch') != pending['batch']:
        raise ValueError('Receipt does not match pending batch')
    rows = receipt.get('documents', [])
    names = {f['name'] for f in pending['files']}
    for name in names:
        matches = [r for r in rows if r['name'] == name and r.get('enabled') and r.get('status') == 'UPLOADED']
        if len(matches) != 1:
            raise ValueError('Fresh document not uniquely uploaded and enabled: ' + name)
    stale = [r['name'] for r in rows if r.get('enabled') and (
        (r['name'].startswith('ugolini-sync-') and r['name'] not in names)
        or re.match(r'ugolini-current-2026-12-08-(?:pages-|catalogue-index|beluga-references)', r['name']))]
    if stale or not receipt.get('tests_passed') or not receipt.get('rules_use_latest_batch'):
        raise ValueError('Retirement, answer tests or latest-source priority not verified: ' + str(stale))
    for f in pending['files']:
        if hashlib.sha256(Path(f['path']).read_bytes()).hexdigest() != f['sha256']:
            raise ValueError('Prepared upload file changed: ' + f['name'])
    pending['committed_at'] = datetime.now(timezone.utc).isoformat()
    pending['receipt'] = str(Path(receipt_path).resolve())
    save(STATE / 'applied.json', pending)
    return dict(status='SYNCED', batch=pending['batch'], pages=len(pending['pages']), products=len(pending['catalogue']))


def self_test():
    assert canonical('https://evil.example/x') == ''
    assert not page_url(SITE + '/wp-admin/') and not page_url(SITE + '/checkout/')
    assert canonical('/products/x/?variant=2#top') == SITE + '/products/x/?variant=2'
    source = '<html><head><title>Product</title></head><body><main><h1>A</h1><p>4,26 €</p><p>Allergeni: soia, sedano.</p><div hidden>Out of stock</div><section class="ugolini-related-products">RANDOM</section></main><footer>Company</footer></body></html>'
    p = Page(SITE + '/products/a/')
    p.feed(source)
    assert all(s in p.result() for s in ('A', '4,26 €', 'Allergeni: soia, sedano.'))
    assert all(s not in p.result() for s in ('RANDOM', 'Company', 'Out of stock'))
    q = Page(p.url)
    q.feed(source.replace('RANDOM', 'OTHER'))
    assert p.result() == q.result()
    q = Page(p.url)
    q.feed(source.replace('4,26 €', '4,50 €'))
    assert p.result() != q.result()
    sample = '<p data-shop-count>1 prodotto</p><article data-product-card data-collections="sughi|ugolini-gourmet"><h3><a href="/products/a/">A</a></h3><p class="ugolini-product-card-meta">Sughi | Ugolini Group</p><p class="preview-product-price">4,26 €</p></article>'
    assert catalogue(sample)[0]['price'] == '4,26 €'
    try:
        catalogue(sample.replace('1 prodotto', '2 prodotti'))
    except ValueError:
        pass
    else:
        raise AssertionError('Incomplete catalogue must fail')
    return {'status': 'SELF_TEST_PASSED'}


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('action', choices=['check', 'commit', 'self-test'])
    cli.add_argument('--receipt')
    args = cli.parse_args()
    try:
        result = self_test() if args.action == 'self-test' else commit(args.receipt) if args.action == 'commit' else prepare()
        print(json.dumps(result, ensure_ascii=False, indent=2))
    except Exception as error:
        failure = {'status': 'FAILED', 'checked_at': datetime.now(timezone.utc).isoformat(), 'error': str(error)}
        save(STATE / 'latest-check.json', failure)
        print(json.dumps(failure, ensure_ascii=False))
        sys.exit(1)
