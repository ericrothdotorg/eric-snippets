"""
READING CHECK - what the read-aloud button says and what screen readers are given.

Run after every change to the theme, a snippet or a synced pattern, before handing over and again once it is live:
    python3 checks/reading.py                     one page of every kind + 5 random entries
    python3 checks/reading.py --all               every page of the sitemap (about 30 min)
    python3 checks/reading.py URL URL ...         these pages
    python3 checks/reading.py --patch FILE.py     before it is live: FILE.py has patch(url, text) and returns the
                                                  changed text of a page, stylesheet or script of the site
Needs Python with Playwright. Opens the live site only, changes nothing. Ends with "All good" or a list of what is wrong.

A new kind of page, or something new that should (not) be read: add it to PAGES, or a rule to PAGE_CHECKS.
What is read is decided in one place: readRoots() in the snippet "Toggle - Mute | Unmute".
"""
import importlib.util, os, random, re, sys
from playwright.sync_api import sync_playwright

SITE  = 'https://ericroth.org'
AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36'
PAGES = [
    '/spotlight/site-anniversary/',          # post: sidebar, slider, timeline, numbers
    '/terra-shapes/the-continents/',         # post: videos, accordion with a slider
    '/my-interests/fractal-geometry/',       # interest: own slider and videos in columns
    '/my-interests/business-excellence/',    # interest: lists, synced patterns
    '/my-traits/my-iq/',                     # trait: no sidebar
    '/my-quotes/professional/',              # single quote
    '/about-me/',                            # page: many sliders, quotes
    '/about-me/my-quotes/',                  # page: pullquote, tabs
    '/personal/my-blog/',                    # list, no text of its own
    '/category/terra-shapes/',               # filtered list
    '/this-site/site-overview/',             # page: dropdowns, tag cloud
    '/this-site/site-journey/',              # page: Site Atlas
    '/berufswelt/',                          # German page
]

# A voice that only writes down what it is told to say
VOICE = """(() => {
  window.__said = [];
  window.SpeechSynthesisUtterance = class { constructor(t) { this.text = t; } };
  const s = { speaking: false, paused: false, pending: false, getVoices: () => [{ name: 'Google', lang: 'en-US' }],
    addEventListener() {}, removeEventListener() {}, cancel() {}, pause() {}, resume() {},
    speak(u) { __said.push(u.text); setTimeout(() => { u.onstart && u.onstart(); u.onend && u.onend(); }, 0); } };
  Object.defineProperty(window, 'speechSynthesis', { value: s });
})()"""

# Runs in the page after everything was read; returns what is wrong, one line each
PAGE_CHECKS = r"""async () => {
  const bad = [], all = (s, r = document) => [...r.querySelectorAll(s)];
  const norm = t => (t || '').replace(/\s+/g, ' ').trim();
  const said = norm(__said.join(' '));
  const text = document.querySelector('main .entry-content') || document.querySelector('main .er-cpt-grid');
  const title = document.querySelector('.er-hero-section .page-title');
  const words = t => norm(t).split(' ').map(w => w.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '')).filter(Boolean);

  // ---- Read-aloud ----
  if (!said) bad.push('read-aloud: says nothing');
  if (title && !said.startsWith(norm(title.textContent))) bad.push('read-aloud: does not start with the title, but with "' + said.slice(0, 60) + '"');
  if (text) {
    const known = new Set(words('A slideshow follows here. A video follows here. ' + text.innerText));
    all('.er-hero-section .page-title, .er-hero-section .page-description').forEach(e => words(e.textContent).forEach(w => known.add(w)));
    all('*', text).concat(text).forEach(e => e.childNodes.forEach(n => n.nodeType === 3 && words(n.data).forEach(w => known.add(w)))); // closed or moving parts too
    const odd = [...new Set(words(said))].filter(w => !known.has(w) && !/^\d/.test(w) && /\p{Ll}\p{Lu}|\p{L}\d/u.test(w));
    if (odd.length) bad.push('read-aloud: words run together: ' + odd.slice(0, 5).join(', '));
    const next = text.nextElementSibling, after = next && norm(next.textContent).length > 5 && norm(next.textContent);
    if (after && said.endsWith(after)) bad.push('read-aloud: goes on after the text with "' + after.slice(0, 40) + '"');
    const end = all('main h3[id="This-Entry"]')[0];
    if (end && !text.contains(end) && / This Entry\. /.test(said + ' ')) bad.push('read-aloud: reads Entry End ("This Entry")');
    all('.tts-cue').filter(c => !text.contains(c)).forEach(c => bad.push('read-aloud: "' + c.textContent + '" stands outside the text'));
    all('[class*="slideshow-"], .wp-block-embed-youtube', text).forEach(e => {
      if (e.closest('.tts-skip') || (e.parentElement.closest('[class*="slideshow-"]'))) return;
      const key = e.matches('.wp-block-embed-youtube') ? 'video' : 'slideshow';
      for (let at = e; at && at !== text; at = at.parentElement)
        for (let p = at.previousElementSibling; p && p.classList.contains('tts-cue'); p = p.previousElementSibling)
          if (p.dataset.cueKey === key) return;
      bad.push('read-aloud: a ' + key + ' in the text is not announced');
    });
  }

  // ---- Screen readers ----
  const gone = e => e.closest('[aria-hidden="true"], [inert]') || !e.checkVisibility({ visibilityProperty: true });
  const name = e => norm(e.getAttribute('aria-label') || (e.getAttribute('aria-labelledby') || '').split(' ').map(i => document.getElementById(i)?.textContent).join(' ')
    || [...(e.labels || [])].map(l => l.textContent).join(' ') || e.textContent || all('img', e).map(i => i.alt).join(' ') || e.title || e.placeholder || e.value);
  const shown = s => all(s).filter(e => !gone(e));
  if (shown('h1').length !== 1) bad.push('screen reader: ' + shown('h1').length + ' main titles (h1), should be 1');
  if (shown('main').length !== 1) bad.push('screen reader: ' + shown('main').length + ' main areas, should be 1');
  all('.sidebar-content').filter(e => !e.matches('aside[aria-label]') && !e.closest('aside[aria-label]')).forEach(() => bad.push('screen reader: the sidebar is not marked as one'));
  shown('img:not([alt])').slice(0, 3).forEach(e => bad.push('screen reader: picture without alt: ' + e.src.split('/').pop()));
  shown('a[href], button, select, textarea, input:not([type=hidden])').filter(e => !name(e)).slice(0, 3).forEach(e => bad.push('screen reader: no name: ' + e.outerHTML.slice(0, 90)));
  const lists = shown('select').map(name);
  [...new Set(lists.filter((n, i) => lists.indexOf(n) !== i))].forEach(n => bad.push('screen reader: several dropdowns are called "' + n + '"'));
  shown('h1, h2, h3, h4, h5, h6').filter(h => /^(\P{L}*)(Discover All|Read more)$/iu.test(norm(h.textContent))).slice(0, 1).forEach(h => bad.push('screen reader: a link is marked as a heading: "' + norm(h.textContent) + '"'));
  const unseen = e => { for (let p = e; p; p = p.parentElement) if (getComputedStyle(p).opacity === '0') return true; };
  const suspects = shown('a[href], button, select').filter(unseen).slice(0, 12); // many only fade in once they are reached
  for (const e of suspects) {
    e.focus();
    await new Promise(r => setTimeout(r, 900));
    if (unseen(e) && document.activeElement === e) bad.push('screen reader: can be reached but not seen: ' + name(e));
  }
  all('.eric-slider-slide').filter(s => s.getAttribute('aria-hidden') === 'true' && !s.inert).slice(0, 1).forEach(() => bad.push('screen reader: hidden slides can be reached'));
  all('.er-contents a[href^="#"]').filter(a => !document.getElementById(decodeURIComponent(a.hash.slice(1)))).forEach(a => bad.push('Contents: "' + norm(a.textContent) + '" leads nowhere'));
  return [...new Set(bad)];
}"""


def main():
    args = sys.argv[1:]
    patch = None
    if '--patch' in args:
        i = args.index('--patch')
        spec = importlib.util.spec_from_file_location('patch', args[i + 1])
        patch = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(patch)
        del args[i:i + 2]
    proxy = os.environ.get('HTTPS_PROXY')
    with sync_playwright() as pw:
        browser = pw.chromium.launch(proxy={'server': proxy} if proxy else None)
        context = browser.new_context(user_agent=AGENT, viewport={'width': 1440, 'height': 1000}, service_workers='block')  # 1440: with sidebar
        context.add_init_script(VOICE)
        context.add_init_script("localStorage.removeItem('ttsEnabled'); localStorage.removeItem('ttsPlaying')")
        if patch:
            def change(route):
                answer = route.fetch()
                kind = answer.headers.get('content-type', '')
                if re.search('html|css|javascript', kind):
                    route.fulfill(response=answer, body=patch.patch(route.request.url, answer.text()))
                else:
                    route.fulfill(response=answer)
            context.route(re.compile(re.escape(SITE) + r'/(?!wp-content/uploads)'), change)
        sitemap = [u for u in re.findall(r'<loc>([^<]+)', context.request.get(SITE + '/sitemap.xml').text()) if u != SITE + '/']
        urls = [a for a in args if a.startswith('http')] or (sitemap if '--all' in args else
               [SITE + p for p in PAGES] + random.sample(sitemap, 5))
        page = context.new_page()
        crashes = []
        page.on('pageerror', lambda e: crashes.append(str(e)[:120]))
        wrong = 0
        for url in urls:
            crashes.clear()
            try:
                page.goto(url, timeout=60000)
                page.wait_for_timeout(1500)
                found = ['page: no read-aloud switch'] if not page.query_selector('#tts-toggle-switch') else []
                if not found:
                    hidden = page.evaluate("getComputedStyle(document.getElementById('tts-controls')).visibility")
                    if hidden != 'hidden':
                        found.append('screen reader: Play, Pause and Stop can be reached while read-aloud is off')
                    page.evaluate("() => { const t = document.getElementById('tts-toggle-switch'); t.checked = true; t.dispatchEvent(new Event('change')); }")
                    page.wait_for_function("/finished|No readable/.test(document.getElementById('tts-status').textContent)", timeout=30000)
                    found += page.evaluate(PAGE_CHECKS)
            except Exception as e:
                found = ['page: could not be checked: ' + str(e).split('\n')[0][:120]]
            found += ['page: script error: ' + c for c in dict.fromkeys(crashes)]
            wrong += bool(found)
            print(('WRONG  ' if found else 'ok     ') + url.replace(SITE, '') + ''.join('\n         - ' + f for f in found), flush=True)
        print('\nAll good: ' + str(len(urls)) + ' pages' if not wrong else '\n' + str(wrong) + ' of ' + str(len(urls)) + ' pages have something wrong')
        browser.close()
        return 1 if wrong else 0


if __name__ == '__main__':
    sys.exit(main())
