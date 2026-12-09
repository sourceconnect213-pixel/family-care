#!/usr/bin/env node
/**
 * Interaction audit (redesign Task 11b; Task 14's CI runs it too). Drives the real site in Chromium, page by page and
 * button by button, in English and Sinhala, at 390 px and 1440 px, with JavaScript on and off, and exits non-zero on
 * any failure.
 *
 *   node tools/interaction-audit.js <base-url> [--quick] [--skip=crawl,flows,admin] [--only=en-phone-js] [--axe] [--verbose]
 *                                   [--inventory=<file.json>]
 *
 * Run it against a fresh sample site (the website forms take 8 messages an hour from one address; the audit sends 5):
 *   FC_DB_PATH=/tmp/fc-audit.sqlite php -r 'require "includes/functions.php"; require "tools/lib/sample_data.php"; seed_sample_data(db());'
 *   FC_DB_PATH=/tmp/fc-audit.sqlite FC_I18N_STRICT=1 php -d display_errors=1 -S 127.0.0.1:8080 &
 *   node tools/interaction-audit.js http://127.0.0.1:8080/
 * or let it do all three (a new temporary database each run): node tools/interaction-audit.js --fresh
 * A run that checked fewer than MIN_CHECKS things (say --skip=crawl,flows,admin) fails, so a sweep cannot pass by doing nothing.
 *
 * What it checks
 *   crawl   every public page reached from index.php (each address shape capped, see CAP): status 200, no PHP warning or
 *           notice, no i18n-missing marker, no console error, no failed request, no sideways scrolling, every image has
 *           alt, no duplicate id, every link/button/field has a name, tap targets of 44 x 44 px (inline text links
 *           excepted), tel:/mailto:/WhatsApp/map links well formed, target=_blank only with rel=noopener, every
 *           #fragment lands on an element, the language switch keeps the page and its query; with JavaScript the menu
 *           opens, keeps focus, closes on Escape and gives focus back; without it, it opens and closes through #menu;
 *           the only running animation is the on-duty pulse, and none at all under prefers-reduced-motion.
 *   flows   search and chips, a doctor's dates, "See more dates", step 1 -> 2 -> 3 -> confirm (busy button, double
 *           submit blocked, back/forward-cache restore), confirmation (copy reference, print, .ics download), My booking
 *           (wrong details, cancel question, keep, cancel, book again), every enquiry form with each kind of wrong input
 *           (translated error, values kept, focus on the error list) and once with good input, the 404s.
 *   admin   signs in to the admin panel and the doctor portal and opens every page their menus reach.
 *
 * Needs the playwright package (and its Chromium); --axe also needs axe-core. HTTPS_PROXY is used for Google Fonts.
 */
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

/* ------------------------------------------------------------------ options ------------------------------------------------------------------ */
// Set by configure(): from the command line when run, or by tools/ui-check.js, which requires this file for its browser,
// page and flow helpers (module.exports at the end)
let BASE, QUICK = false, SKIP = new Set(), AXE = false, INVENTORY = null, ONLY = null, VERBOSE = false, FLOW = null;
function configure(o) {
  const b = String(o.base);
  BASE = new URL(b.endsWith('/') ? b : b + '/');
  QUICK = !!o.quick;
  SKIP = new Set(String(o.skip || '').split(',').filter(Boolean));
  AXE = !!o.axe;
  INVENTORY = o.inventory || null;
  ONLY = o.only || null; // e.g. --only=en-phone-js: the flows of one language, size and JavaScript setting
  VERBOSE = !!o.verbose;
  FLOW = o.flow || null; // e.g. --flow=booking: only the flow steps whose name starts with this
}
const LANGS = ['en', 'si'];
const VIEWPORTS = { phone: { width: 390, height: 844, isMobile: true, hasTouch: true }, desktop: { width: 1440, height: 900 } };
const CONCURRENCY = 4;
/** The floor: a run that checked fewer things than this (everything skipped, a crawl that found nothing) fails */
const MIN_CHECKS = 200;
const MIN_PAGES = { full: 25, quick: 10 };

/* ------------------------------------------------------------------ results ------------------------------------------------------------------ */
const failures = [];
let checks = 0;
const log = (...a) => console.log(...a);
function fail(where, msg) { failures.push(`${where}: ${msg}`); console.log(`FAIL ${where}: ${msg}`); }
function check(cond, where, msg) { checks++; if (!cond) fail(where, msg); return !!cond; }

/* ------------------------------------------------------------------ addresses ------------------------------------------------------------------ */
/** Page key relative to the base: "doctor.php?id=3" (lang dropped, fragment dropped); null when not a public page */
function pageKey(href) {
  let u;
  try { u = new URL(href, BASE); } catch { return null; }
  if (u.origin !== BASE.origin || !u.pathname.startsWith(BASE.pathname)) return null;
  let p = u.pathname.slice(BASE.pathname.length);
  if (p === '') p = 'index.php';
  if (!p.endsWith('.php')) return null;
  u.searchParams.delete('lang');
  const q = u.searchParams.toString();
  return p + (q ? '?' + q : '');
}
const area = key => key.split('/')[0].includes('.php') ? 'public' : key.split('/')[0];
/** Address shape, for the cap: "doctor.php|id" */
function shape(key) {
  const [p, q = ''] = key.split('?');
  return p + '|' + [...new URLSearchParams(q).keys()].sort().join(',');
}
/** How many addresses of one shape are visited: every doctor, department, page, article and filter; a few of the rest */
function cap(sh) {
  if (QUICK) return 2;
  const params = sh.split('|')[1];
  return ['', 'id', 'slug', 'specialty'].includes(params) ? 200 : 4;
}
/** Public pages the crawl must not open by itself (they need a booking made in the same browser) */
const NOT_CRAWLED = /^(booking|ics)\.php/;
const label = c => `[${c.lang} ${c.vp} ${c.js ? 'js' : 'no-js'}]`;

/* ------------------------------------------------------------------ browser ------------------------------------------------------------------ */
let browser;
async function launch() {
  const proxy = process.env.HTTPS_PROXY || process.env.https_proxy;
  browser = await chromium.launch(proxy ? { proxy: { server: proxy, bypass: '127.0.0.1,localhost,' + BASE.hostname } } : {});
  // YouTube thumbnails (gallery and home band tiles) are answered with a local sample photo, so the checks do not
  // depend on i.ytimg.com being reachable from the runner; the page still asks for the real address
  const make = browser.newContext.bind(browser);
  browser.newContext = async (...a) => {
    const ctx = await make(...a);
    await ctx.route(/^https:\/\/i\.ytimg\.com\/vi\/[\w-]{11}\/hqdefault\.jpg$/, r => r.fulfill({ path: path.join(__dirname, '..', 'assets', 'sample', 'home_600.jpg'), contentType: 'image/jpeg' }));
    return ctx;
  };
}

async function newContext(c, extra = {}) {
  const ctx = await browser.newContext({
    viewport: { width: VIEWPORTS[c.vp].width, height: VIEWPORTS[c.vp].height },
    isMobile: !!VIEWPORTS[c.vp].isMobile, hasTouch: !!VIEWPORTS[c.vp].hasTouch,
    javaScriptEnabled: c.js, acceptDownloads: true, ...extra,
  });
  await ctx.addCookies([{ name: 'lang', value: c.lang, url: BASE.href }]);
  return ctx;
}

/** Console errors, uncaught exceptions, failed requests and 4xx/5xx sub-resources of a page, since the last reset */
function watch(page) {
  const w = { errors: [], expect404: null };
  page.on('console', m => {
    if (m.type() !== 'error') return;
    const at = m.location()?.url || '';
    if (w.expect404 && at === w.expect404) return; // the browser logs the expected 404 document itself
    w.errors.push(`console error: ${m.text().slice(0, 200)}`);
  });
  page.on('pageerror', e => w.errors.push(`script error: ${e.message.slice(0, 200)}`));
  page.on('requestfailed', r => {
    const why = r.failure()?.errorText || '';
    if (/ERR_ABORTED|NS_BINDING_ABORTED/.test(why)) return; // navigation moved on while it loaded
    if (r.frame() !== page.mainFrame() && !r.url().startsWith(BASE.origin)) return; // a third-party embed's own business
    w.errors.push(`request failed: ${r.url()} (${why})`);
  });
  page.on('response', r => {
    if (r.status() < 400) return;
    if (w.expect404 && r.url() === w.expect404 && r.status() === 404) return;
    if (r.frame() !== page.mainFrame() && !r.url().startsWith(BASE.origin)) return;
    w.errors.push(`HTTP ${r.status()}: ${r.url()}`);
  });
  w.take = () => w.errors.splice(0);
  return w;
}

/** Run fn over a growing queue with n workers */
async function pool(queue, n, fn) {
  let active = 0;
  await new Promise((resolve, reject) => {
    const next = () => {
      if (!queue.length && !active) return resolve();
      while (active < n && queue.length) {
        const item = queue.shift();
        active++;
        Promise.resolve(fn(item)).then(() => { active--; next(); }, reject);
      }
    };
    next();
  });
}

/* ------------------------------------------------------------------ page checks ------------------------------------------------------------------ */
const SINHALA = /[\u0D80-\u0DFF]/;
const PHP_ERROR = /<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>:|(^|\n)(PHP )?(Warning|Notice|Deprecated|Fatal error): |Stack trace:\s*#0/;

/** What the page holds, read in the browser */
async function snapshot(page) {
  await page.waitForFunction(() => !document.querySelector('.dial.is-intro')); // the home dial's one-off intro (v3) ends by itself
  return page.evaluate(() => {
    const vis = el => { const s = getComputedStyle(el); const r = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 0 && r.height > 0; };
    const name = el => {
      const lb = el.getAttribute('aria-labelledby');
      const byId = lb ? lb.split(/\s+/).map(id => document.getElementById(id)?.textContent || '').join(' ') : '';
      const own = el.getAttribute('aria-label') || byId;
      if (el.matches('input, select, textarea')) {
        const labels = el.labels ? [...el.labels].map(l => l.textContent).join(' ') : '';
        const btnText = el.matches('input[type=submit], input[type=button]') ? el.value : '';
        return (own || labels || btnText || el.getAttribute('title') || '').replace(/\s+/g, ' ').trim();
      }
      const imgs = [...el.querySelectorAll('img[alt], svg[aria-label]')].map(i => i.getAttribute('alt') || i.getAttribute('aria-label')).join(' ');
      const text = (el.textContent + ' ' + imgs).replace(/\s+/g, ' ').trim();
      return (own || text || el.getAttribute('title') || '').replace(/\s+/g, ' ').trim();
    };
    const hiddenUp = el => !!el.closest('[aria-hidden="true"], .sr-only, [hidden], .hp');
    const docW = document.documentElement.clientWidth;
    const items = [];
    for (const el of document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary')) {
      const r = el.getBoundingClientRect();
      const s = getComputedStyle(el);
      // Inline text link: shown inline, inside a block that has more text than the link (spec §10: excepted from the size rule)
      const block = el.closest('p, li, dd, td, label, h1, h2, h3, address, small');
      const inline = s.display === 'inline' && !!block && block.textContent.replace(/\s+/g, ' ').trim().length > el.textContent.replace(/\s+/g, ' ').trim().length + 1;
      let tap = el;
      if (el.matches('input[type=checkbox], input[type=radio]') && el.closest('label')) tap = el.closest('label');
      // A whole-card link (::after stretched over its card): the card is what a finger taps
      const after = getComputedStyle(el, '::after');
      if (after.content !== 'none' && after.position === 'absolute') {
        let p = el;
        while (p && getComputedStyle(p).position === 'static') p = p.parentElement;
        if (p) tap = p;
      }
      const tr = tap.getBoundingClientRect();
      items.push({
        tag: el.tagName.toLowerCase(), type: el.getAttribute('type') || '', id: el.id, cls: el.className && el.className.baseVal === undefined ? el.className : '',
        href: el.getAttribute('href'), abs: el.href || '', target: el.getAttribute('target') || '', rel: el.getAttribute('rel') || '',
        name: name(el), visible: vis(el), hidden: hiddenUp(el), inline,
        offscreen: r.right <= 0 || r.bottom <= 0 || r.left >= docW || el.matches('.skip-link'),
        w: Math.round(tr.width * 10) / 10, h: Math.round(tr.height * 10) / 10,
        role: el.getAttribute('role') || '', formMethod: el.form ? (el.form.getAttribute('method') || 'get') : '',
        region: el.closest('.site-header') ? 'header' : el.closest('#menu') ? 'menu' : el.closest('.site-footer') ? 'footer'
          : el.closest('.bottom-bar') ? 'bottom bar' : el.closest('.skip-link') || el.matches('.skip-link') ? 'skip link' : 'main',
      });
    }
    const ids = [...document.querySelectorAll('[id]')].map(e => e.id);
    return {
      lang: document.documentElement.lang,
      title: document.title,
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      imgsNoAlt: [...document.querySelectorAll('img:not([alt])')].map(i => i.src),
      ids,
      dupIds: ids.filter((id, i) => ids.indexOf(id) !== i),
      items,
      forms: [...document.forms].map(f => ({ method: (f.getAttribute('method') || 'get').toLowerCase(), action: f.action, id: f.id })),
      animations: document.getAnimations ? document.getAnimations().filter(a => a.playState === 'running').map(a => a.animationName || a.constructor.name) : [],
    };
  });
}

const fragmentsWanted = []; // [where, key, id]
const linksSeen = new Map(); // every internal page address any link points at -> where it was first seen
const idsSeen = new Map(); // key -> Set(ids), per language (ids don't depend on it)

function checkLinks(snap, c, key, where, discovered) {
  for (const it of snap.items) {
    if (it.tag !== 'a') continue;
    const h = it.href || '';
    if (h === '' || h === '#') { fail(where, `link "${it.name}" has an empty href`); continue; }
    if (/^javascript:/i.test(h)) { fail(where, `link "${it.name}" uses javascript:`); continue; }
    if (h.startsWith('tel:')) { check(/^tel:\+?\d{6,15}$/.test(h), where, `bad tel link ${h}`); continue; }
    if (h.startsWith('mailto:')) { check(/^mailto:[^@\s?]+@[^@\s?]+\.[a-z]{2,}$/i.test(h), where, `bad mailto link ${h}`); continue; }
    let u;
    try { u = new URL(it.abs); } catch { fail(where, `unparseable link ${h}`); continue; }
    if (u.origin !== BASE.origin) {
      check(u.protocol === 'https:', where, `external link is not https: ${h}`);
      if (/wa\.me/.test(u.host)) check(/^\/\d{8,15}$/.test(u.pathname), where, `bad WhatsApp link ${h}`);
      if (it.target === '_blank') check(/\bnoopener\b|\bnoreferrer\b/.test(it.rel), where, `target=_blank without rel=noopener: ${h}`);
      continue;
    }
    if (it.target === '_blank') check(/\bnoopener\b/.test(it.rel), where, `target=_blank without rel=noopener: ${h}`);
    const k = pageKey(it.abs);
    if (k && !linksSeen.has(k)) linksSeen.set(k, where);
    if (u.hash.length > 1) fragmentsWanted.push([where, k ?? key, decodeURIComponent(u.hash.slice(1))]);
    if (k && discovered) discovered(k);
  }
}

function checkControls(snap, where, publicPage) {
  for (const it of snap.items) {
    if (!it.visible || it.hidden) continue;
    check(it.name !== '', where, `${it.tag}${it.id ? '#' + it.id : ''}${it.cls ? '.' + String(it.cls).split(' ')[0] : ''} has no accessible name`);
    if (publicPage && !it.inline && !it.offscreen) {
      check(it.w >= 44 && it.h >= 44, where, `tap target ${it.w}x${it.h} px < 44: ${it.tag} "${it.name.slice(0, 40)}"${it.cls ? ' .' + String(it.cls).split(' ').join('.') : ''}`);
    }
  }
}

/** One public page in one context: load it, check everything, return the snapshot */
async function visit(page, w, c, key, discovered) {
  const where = `${label(c)} ${key}`;
  w.take();
  let resp;
  try {
    resp = await page.goto(new URL(key, BASE).href, { waitUntil: 'load', timeout: 45000 });
  } catch (e) {
    fail(where, `did not load: ${e.message.split('\n')[0]}`);
    return null;
  }
  const status = resp ? resp.status() : 0;
  if (!check(status === 200, where, `HTTP ${status}`)) return null;
  const raw = await resp.text();
  check(!PHP_ERROR.test(raw), where, `PHP warning/notice/error in the page: ${(raw.match(PHP_ERROR) || [''])[0]}`);
  const miss = raw.match(/<!--i18n-missing:([^>]*)-->/g);
  check(!miss, where, `missing translation ${(miss || []).join(' ')}`);
  await page.waitForTimeout(c.js ? 150 : 30);
  const snap = await snapshot(page);
  for (const e of w.take()) fail(where, e);
  check(snap.lang === c.lang, where, `<html lang="${snap.lang}">, expected ${c.lang}`);
  check(snap.overflow <= 1, where, `scrolls sideways by ${snap.overflow} px`);
  check(!snap.imgsNoAlt.length, where, `images without alt: ${snap.imgsNoAlt.join(', ')}`);
  check(!snap.dupIds.length, where, `duplicate ids: ${[...new Set(snap.dupIds)].join(', ')}`);
  const set = idsSeen.get(key) || new Set();
  snap.ids.forEach(id => set.add(id));
  idsSeen.set(key, set);
  checkLinks(snap, c, key, where, discovered);
  checkControls(snap, where, true);
  // Language switch: the same page, the same query, the other language
  const sw = snap.items.find(i => i.tag === 'a' && /\blang-switch\b/.test(i.cls));
  if (check(!!sw, where, 'no language switch')) {
    const u = new URL(sw.abs);
    const other = c.lang === 'si' ? 'en' : 'si';
    check(u.searchParams.get('lang') === other, where, `language switch goes to lang=${u.searchParams.get('lang')}`);
    check(pageKey(sw.abs) === key, where, `language switch goes to ${pageKey(sw.abs)}, not this page`);
  }
  // Motion: only the on-duty pulse runs by itself. Allowed: CSSTransition (hover/press shades, the card lift). Scroll arrival (fc-arrive, grouped items only, scroll-driven) is allowed.
  for (const a of snap.animations) check(a === 'fc-pulse' || a === 'fc-arrive' || a === 'CSSTransition', where, `unexpected running animation ${a}`);
  return snap;
}

/* ------------------------------------------------------------------ crawl ------------------------------------------------------------------ */
async function crawl() {
  const pages = []; // keys, in the order found
  const inventory = {};
  for (const lang of LANGS) {
    // Discovery: desktop, no JavaScript (every link is in the server's HTML)
    const c = { lang, vp: 'desktop', js: false };
    const ctx = await newContext(c);
    const seen = new Set();
    const perShape = new Map();
    const queue = [];
    const add = key => {
      if (seen.has(key) || NOT_CRAWLED.test(key) || area(key) !== 'public') return;
      const sh = shape(key);
      if ((perShape.get(sh) || 0) >= cap(sh)) return;
      perShape.set(sh, (perShape.get(sh) || 0) + 1);
      seen.add(key);
      queue.push(key);
    };
    add('index.php');
    const workers = await Promise.all(Array.from({ length: CONCURRENCY }, async () => { const p = await ctx.newPage(); return { p, w: watch(p) }; }));
    const free = [...workers];
    await pool(queue, CONCURRENCY, async key => {
      const wk = free.pop();
      try {
        await visit(wk.p, wk.w, c, key, add);
        if (lang === 'en' && !pages.includes(key)) pages.push(key);
      } finally { free.push(wk); }
    });
    await ctx.close();
    log(`crawl ${lang}: ${seen.size} pages found and checked ${label(c)}`);
    if (lang === 'si') for (const k of seen) if (!pages.includes(k)) pages.push(k);
  }

  // The same pages in the other three contexts of each language
  for (const lang of LANGS) {
    for (const [vp, js] of [['phone', true], ['phone', false], ['desktop', true]]) {
      const c = { lang, vp, js };
      const ctx = await newContext(c);
      const workers = await Promise.all(Array.from({ length: CONCURRENCY }, async () => { const p = await ctx.newPage(); return { p, w: watch(p) }; }));
      const free = [...workers];
      const queue = [...pages];
      await pool(queue, CONCURRENCY, async key => {
        const wk = free.pop();
        try {
          const snap = await visit(wk.p, wk.w, c, key, null);
          if (snap && js && lang === 'en' && vp === 'desktop' && INVENTORY) {
            inventory[key] = snap.items.filter(i => (i.visible && !i.hidden) || i.region === 'menu' || i.region === 'skip link')
              .map(i => ({ region: i.region, tag: i.tag, type: i.type, cls: i.cls, name: i.name, href: i.href, role: i.role }));
          }
        } finally { free.push(wk); }
      });
      await ctx.close();
      log(`crawl ${lang}: ${pages.length} pages checked ${label(c)}`);
    }
  }

  // Every internal link, also those the cap left out of the page checks, answers 200 (after any redirect)
  const reqCtx = await newContext({ lang: 'en', vp: 'desktop', js: false });
  const req = reqCtx.request;
  let n = 0;
  await pool([...linksSeen.entries()].filter(([k]) => !pages.includes(k) && area(k) === 'public' && !NOT_CRAWLED.test(k)), CONCURRENCY, async ([k, where]) => {
    n++;
    const r = await req.get(new URL(k, BASE).href, { maxRedirects: 3 }).catch(e => null);
    check(r && r.status() === 200, where, `link to ${k}: HTTP ${r ? r.status() : 'no answer'}`);
    if (r) check(!PHP_ERROR.test(await r.text()), where, `link to ${k}: PHP warning in the page`);
  });
  await reqCtx.close();
  log(`crawl: ${n} more linked addresses answered`);

  // Every #fragment a link points at is on its page
  for (const [where, key, id] of fragmentsWanted) {
    if (!idsSeen.has(key)) continue; // a page the crawl does not open (booking.php) or capped away
    check(idsSeen.get(key).has(id), where, `link to ${key}#${id}: no element with id "${id}" there`);
  }
  if (INVENTORY) fs.writeFileSync(INVENTORY, JSON.stringify(inventory, null, 1));
  return pages;
}

/* ------------------------------------------------------------------ helpers for flows ------------------------------------------------------------------ */
const sleep = ms => new Promise(r => setTimeout(r, ms));
let phoneSeq = Date.now() % 1000000;
const newPhone = () => '071' + String(1000000 + (phoneSeq++ % 8999999)).slice(-7);

async function go(page, w, where, key, expect = 200) {
  w.take();
  const url = new URL(key, BASE).href;
  if (expect === 404) w.expect404 = url;
  const r = await page.goto(url, { waitUntil: 'load' });
  w.expect404 = null;
  await page.evaluate(() => document.fonts && document.fonts.ready).catch(() => {}); // text settled, so nothing shifts under a measure
  check(r && r.status() === expect, where, `${key}: HTTP ${r && r.status()}, expected ${expect}`);
  return r;
}

/** After a navigation or click: no script errors, failed requests, PHP warnings or missing translations */
async function clean(page, w, where) {
  await page.waitForLoadState('load');
  for (const e of w.take()) fail(where, e);
  const html = await page.content();
  check(!PHP_ERROR.test(html), where, `PHP warning in ${page.url()}`);
  check(!/i18n-missing/.test(html), where, `missing translation in ${page.url()}`);
  const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  check(over <= 1, where, `${page.url()} scrolls sideways by ${over} px`);
}

const activeId = page => page.evaluate(() => document.activeElement && (document.activeElement.id || document.activeElement.tagName));
const keyOf = page => pageKey(page.url());

/**
 * Hold POSTed page loads until release(), so the page that sent them stays while the busy state is looked at.
 * The page records that state itself (a script added to every page): while a page load is on its way, Playwright's
 * own calls into the page wait for it to finish.
 */
async function holdPosts(page) {
  const st = { hold: false, count: 0, waiting: [] };
  await page.addInitScript(() => {
    window.addEventListener('submit', e => {
      const arm = window.__auditArm;
      if (!arm) return;
      window.__auditArm = null;
      const form = e.target;
      const b = e.submitter;
      setTimeout(() => { // after the site's own submit handler
        const look = () => ({ busy: b && b.getAttribute('aria-busy'), disabled: !!(b && b.disabled), text: b ? b.innerText.trim() : '' });
        const r = look();
        if (b) b.click(); // a second press
        try { form.requestSubmit(); } catch (x) { /* no submit button left */ }
        if (arm.restore) {
          window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })); // as when Back restores the page
          r.after = look();
        }
        sessionStorage.setItem('audit-busy', JSON.stringify(r));
      }, 0);
    }, true);
  });
  await page.route(u => u.origin === BASE.origin && u.pathname.endsWith('.php'), async route => {
    const r = route.request();
    if (r.method() === 'POST' && r.isNavigationRequest()) {
      st.count++;
      if (st.hold) await new Promise(res => st.waiting.push(res));
    }
    await route.continue();
  });
  st.release = () => { st.hold = false; st.waiting.splice(0).forEach(f => f()); };
  return st;
}

/**
 * Press a submit button with JavaScript on and check the busy state: aria-busy, disabled, its text changed, a second
 * press and a script resubmit send nothing, and a back/forward-cache restore (pageshow) gives the button back.
 */
async function pressBusy(page, hold, sel, where, { restoreCheck = false } = {}) {
  const before = (await page.locator(sel).innerText()).trim();
  await page.evaluate(arm => { window.__auditArm = arm; sessionStorage.removeItem('audit-busy'); }, { restore: restoreCheck });
  hold.hold = true;
  const sent = hold.count;
  const loaded = page.waitForEvent('load', { timeout: 30000 });
  await page.locator(sel).click({ noWaitAfter: true });
  await sleep(700);
  hold.release();
  await loaded;
  const r = JSON.parse(await page.evaluate(() => sessionStorage.getItem('audit-busy')) || 'null');
  if (!check(r, where, `"${before}": the press was not seen`)) return;
  check(r.busy === 'true', where, `"${before}" has no aria-busy while sending`);
  check(r.disabled, where, `"${before}" is not disabled while sending`);
  check(r.text !== before && r.text.length > 0, where, `"${before}" keeps its text while sending (expected a busy label), got "${r.text}"`);
  check(hold.count === sent + 1, where, `"${before}" sent ${hold.count - sent} requests for one press (double submit)`);
  if (restoreCheck) check(r.after && !r.after.busy && !r.after.disabled && r.after.text === before, where, `"${before}" stays busy after a back/forward-cache restore: ${JSON.stringify(r.after)}`);
}

/** Press something that loads a new page, and wait for that page */
async function submitAndWait(page, locator) {
  const loaded = page.waitForEvent('load', { timeout: 30000 });
  loaded.catch(() => {}); // when the click itself fails, that is the error to report
  await locator.click();
  await loaded;
}

/** Tap the middle of an element by its position, as a finger would (a covering whole-card link gets the tap) */
async function tapAt(page, locator) {
  await locator.evaluate(e => e.scrollIntoView({ block: 'center' }));
  const b = await locator.boundingBox();
  await page.mouse.click(b.x + Math.min(b.width / 2, 20), b.y + b.height / 2);
}

/* ------------------------------------------------------------------ flows ------------------------------------------------------------------ */
async function flowMenu(page, w, c, key) {
  const where = `${label(c)} menu on ${key}`;
  await go(page, w, where, key);
  const btn = page.locator('.site-header .menu-button');
  const sheet = page.locator('#menu');
  const press = async (loc, k = 'Enter') => { await loc.evaluate(e => e.focus({ preventScroll: true })); await page.keyboard.press(k); };
  check(await sheet.isHidden(), where, 'menu sheet shows before it is opened');
  // Opened and closed from part-way down the page, with the keyboard, so nothing else scrolls it
  const y = await page.evaluate(() => { window.scrollTo(0, 400); return window.scrollY; });
  if (c.js) {
    check(await btn.getAttribute('role') === 'button', where, 'menu control is not a button');
    check(await btn.getAttribute('aria-expanded') === 'false', where, 'aria-expanded is not false while closed');
    await press(btn);
    check(await sheet.isVisible(), where, 'menu does not open');
    check(await btn.getAttribute('aria-expanded') === 'true', where, 'aria-expanded is not true while open');
    for (let i = 0; i < 40; i++) await page.keyboard.press('Tab');
    check(await page.evaluate(() => document.getElementById('menu').contains(document.activeElement)), where, 'Tab lets focus out of the open menu');
    await page.keyboard.press('Escape');
    check(await sheet.isHidden(), where, 'Escape does not close the menu');
    check(await page.evaluate(() => document.activeElement && document.activeElement.matches('.menu-button')), where, 'focus does not go back to the menu button');
    await press(btn, ' ');
    check(await sheet.isVisible(), where, 'Space does not open the menu');
    await page.locator('#menu .sheet__close').click();
    check(await sheet.isHidden(), where, '"Close menu" does not close it');
  } else {
    await press(btn);
    await page.waitForURL(u => new URL(u).hash === '#menu', { timeout: 2000 }).catch(() => {}); // Enter on a link lands a moment later under load
    check(new URL(page.url()).hash === '#menu', where, 'menu link does not go to #menu');
    check(await sheet.isVisible(), where, 'menu does not open without JavaScript');
    await press(page.locator('#menu .sheet__close'));
    check(await sheet.isHidden(), where, 'close link does not close the menu');
  }
  const y2 = await page.evaluate(() => window.scrollY);
  check(Math.abs(y2 - y) < 2, where, `opening and closing the menu moved the page from ${y} to ${y2}`);
  // A link in the menu goes to its page
  await btn.click();
  const link = page.locator('#menu .sheet__links a[href*="timetable.php"]');
  await Promise.all([page.waitForURL(/timetable\.php/), link.click()]);
  await page.waitForLoadState('load');
  await page.locator('#menu').waitFor({ state: 'hidden', timeout: 2000 }).catch(() => {}); // the new document may land a moment later under load
  check(await page.locator('#menu').isHidden(), where, 'menu still open on the next page');
  await clean(page, w, where);
}

async function flowLanguage(page, w, c, key) {
  const where = `${label(c)} language switch on ${key}`;
  await go(page, w, where, key);
  const other = c.lang === 'si' ? 'en' : 'si';
  await Promise.all([page.waitForURL(u => new URL(u).searchParams.get('lang') === other), page.locator('.lang-switch').click()]);
  check(await page.evaluate(() => document.documentElement.lang) === other, where, 'page did not change language');
  check(keyOf(page) === key, where, `landed on ${keyOf(page)}, not the same page`);
  await clean(page, w, where);
  await Promise.all([page.waitForURL(u => new URL(u).searchParams.get('lang') === c.lang), page.locator('.lang-switch').click()]);
  check(await page.evaluate(() => document.documentElement.lang) === c.lang, where, 'switching back did not change the language back');
}

async function flowDirectory(page, w, c) {
  const where = `${label(c)} doctors directory`;
  // Home search
  await go(page, w, where, 'index.php');
  const firstName = await page.locator('.doc-tile__name a').first().innerText().catch(() => '');
  const word = (firstName.replace(/^Dr\.?\s*/i, '').split(/[\s.]+/).find(s => s.length > 3) || 'Demo');
  await page.locator('#home-q').fill(word);
  await Promise.all([page.waitForURL(/doctors\.php\?/), page.locator('.home-search button[type=submit]').click()]);
  check(new URL(page.url()).searchParams.get('q') === word, where, 'home search did not carry the words to the directory');
  const shown = await page.locator('.doc-card:visible').count();
  check(shown >= 1, where, `home search for "${word}" shows no doctor`);
  await clean(page, w, where);

  await go(page, w, where, 'doctors.php');
  const total = await page.locator('.doc-card').count();
  const chip = page.locator('.dir-filters [data-chip="specialty"]').first();
  const specId = await chip.getAttribute('data-id');
  if (c.js) {
    await page.locator('#dir-q').fill('zzzzzz');
    check(await page.locator('.doc-card:visible').count() === 0, where, 'typing a word nobody has still shows cards');
    check(await page.locator('#doctors-empty').isVisible(), where, 'no "no doctor found" message');
    await page.locator('#dir-q').fill('');
    check(await page.locator('.doc-card:visible').count() === total, where, 'clearing the search does not bring every card back');
    await chip.click();
    check(await chip.getAttribute('aria-current') === 'true', where, 'chosen specialty chip is not marked');
    const specs = await page.locator('.doc-card:visible').evaluateAll(cs => cs.map(x => x.dataset.specialty));
    check(specs.length > 0 && specs.every(s => s === specId), where, 'specialty chip shows doctors of other specialties');
    const u = new URL(page.url());
    check(u.searchParams.get('specialty') === specId, where, 'address does not keep the chosen specialty');
    check(u.searchParams.get('lang') === null || u.searchParams.get('lang') === c.lang, where, 'address lost or changed the language');
    await page.locator('.dir-filters [data-chip="today"]').click();
    check(await page.locator('.dir-filters [data-chip="today"]').getAttribute('aria-current') === 'true', where, '"Available today" is not marked when on');
    await page.locator('.dir-filters [data-chip="all"]').click();
    await page.locator('.dir-filters [data-chip="today"]').click();
    check(await page.locator('.doc-card:visible').count() === total, where, '"All" and "Available today" off do not show every card');
    // The address keeps ?lang= when it was there (carried item 4)
    await go(page, w, where, `doctors.php?lang=${c.lang}`);
    await page.locator('#dir-q').fill('a');
    check(new URL(page.url()).searchParams.get('lang') === c.lang, where, 'typing in the search drops lang from the address');
  } else {
    await page.locator('#dir-q').fill('zzzzzz');
    await Promise.all([page.waitForURL(/q=zzzzzz/), page.locator('#dir-q').press('Enter')]);
    check(await page.locator('.doc-card:visible').count() === 0, where, 'searching for a word nobody has still shows cards');
    check(await page.locator('#doctors-empty').isVisible(), where, 'no "no doctor found" message');
    await go(page, w, where, 'doctors.php');
    await Promise.all([page.waitForURL(/specialty=/), page.locator('.dir-filters [data-chip="specialty"]').first().click()]);
    check(await page.locator(`.dir-filters [data-chip="specialty"][data-id="${specId}"]`).getAttribute('aria-current') === 'true', where, 'chosen specialty chip is not marked');
    const specs = await page.locator('.doc-card:visible').evaluateAll(cs => cs.map(x => x.dataset.specialty));
    check(specs.length > 0 && specs.every(s => s === specId), where, 'specialty chip shows doctors of other specialties');
    await Promise.all([page.waitForURL(/today=1/), page.locator('.dir-filters [data-chip="today"]').click()]);
    check(await page.locator('.dir-filters [data-chip="today"]').getAttribute('aria-current') === 'true', where, '"Available today" is not marked when on');
  }
  await clean(page, w, where);

  // Whole card: a tap on the card body (not on its button) opens the profile
  await go(page, w, where, 'doctors.php');
  const card = page.locator('.doc-card').first();
  const prof = await card.locator('.doc-tile__name a').getAttribute('href');
  await tapAt(page, card.locator('.doc-tile__spec, .doc-card__qual').first());
  await page.waitForURL(/doctor\.php\?id=/, { timeout: 5000 }).catch(() => {});
  check(keyOf(page) === pageKey(new URL(prof, BASE).href), where, `a tap on a doctor card does not open the profile (at ${keyOf(page)})`);
}

/** Directory -> profile -> date chip -> step 1 -> 2 -> 3 -> confirm -> confirmation; returns {ref, phone, doctorKey} */
async function flowBooking(page, w, c, hold) {
  const where = `${label(c)} booking`;
  await go(page, w, where, 'doctors.php');
  // The first doctor whose card has a red "Book" (an open session)
  const card = page.locator('.doc-card').filter({ has: page.locator('a.btn--red[href*="book.php"]') }).first();
  if (!check(await card.count() === 1, where, 'no doctor with an open session to book')) return null;
  await Promise.all([page.waitForURL(/doctor\.php\?id=/), card.locator('.doc-tile__name a').click()]);
  const doctorKey = keyOf(page);
  await clean(page, w, where);
  // "See more dates" on the profile
  const moreP = page.locator('.doctor-book a[href*="more=1"]');
  if (await moreP.count()) {
    const before = await page.locator('.date-chips li').count();
    await Promise.all([page.waitForURL(/more=1/), moreP.click()]);
    check(await page.locator('.date-chips li').count() > before, where, '"See more dates" shows no more dates');
    check(new URL(page.url()).hash === '#dates', where, '"See more dates" does not keep the place');
    await clean(page, w, where);
  }
  const offChip = page.locator('.date-chip.is-off').first();
  if (await offChip.count()) check(await offChip.evaluate(e => e.tagName !== 'A' && e.getAttribute('aria-disabled') === 'true'), where, 'a full/closed date is a link');
  const chip = page.locator('a.date-chip').first();
  await Promise.all([page.waitForURL(/book\.php\?doctor=/), chip.click()]);
  await clean(page, w, where);
  check(await page.locator('.steps [aria-current="step"] .steps__num').innerText() === '1', where, 'step 1 is not marked as the current step');
  // A second date chip on step 1 moves to that date
  const chips = page.locator('.date-chips a.date-chip');
  if (await chips.count() > 1) {
    const second = chips.nth(1);
    const href = await second.getAttribute('href');
    await Promise.all([page.waitForURL(u => u.href.includes(new URL(href, page.url()).searchParams.get('date'))), second.click()]);
    check(await page.locator('.date-chips a.date-chip').nth(1).getAttribute('aria-current') === 'date', where, 'chosen date chip is not marked');
    check(new URL(page.url()).hash === '#sessions', where, 'a date chip does not go to the sessions');
  }
  const moreB = page.locator('a.book-more');
  if (await moreB.count()) {
    const before = await page.locator('.date-chips li').count();
    await Promise.all([page.waitForURL(/more=1/), moreB.click()]);
    check(await page.locator('.date-chips li').count() > before, where, 'step 1 "See more dates" shows no more dates');
  }
  // Whole row: a tap on the session's time opens step 2
  const slot = page.locator('.slot:not(.slot--off)').first();
  const slotHref = await slot.locator('.slot__book').getAttribute('href');
  await tapAt(page, slot.locator('.slot__time'));
  await page.waitForURL(/book\.php\?schedule=/, { timeout: 5000 }).catch(() => {});
  if (!check(/book\.php\?schedule=/.test(page.url()), where, 'a tap on a session row does not open step 2')) await go(page, w, where, pageKey(new URL(slotHref, page.url()).href));
  const step2Key = keyOf(page);
  await clean(page, w, where);
  check(await page.locator('.steps [aria-current="step"] .steps__num').innerText() === '2', where, 'step 2 is not marked as the current step');
  if (c.vp === 'phone') {
    check(await page.locator('.bottom-bar--summary').isVisible(), where, 'phone summary bar missing on step 2');
    if (c.js) {
      await page.locator('#f-patient_name').focus();
      check(await page.locator('.bottom-bar--summary').isHidden(), where, 'summary bar covers the form while typing');
      await page.locator('#f-patient_name').blur();
    }
  }
  // Wrong input: errors, values kept, focus on the list
  await page.locator('#f-patient_name').fill('');
  await submitAndWait(page, page.locator('button[value="review"]'));
  await page.waitForSelector('#book-errors');
  await clean(page, w, where);
  check(await page.locator('#book-errors li').count() >= 3, where, 'empty details do not list the name, phone and agreement errors');
  if (c.lang === 'si') check(SINHALA.test(await page.locator('#book-errors').innerText()), where, 'the error list is not in Sinhala');
  if (c.js) {
    check(await activeId(page) === 'book-errors', where, `focus is on ${await activeId(page)}, not the error list`);
    await page.locator('#book-errors a[href="#f-phone"]').click();
    check(await activeId(page) === 'f-phone', where, 'an error in the list does not take you to its field');
  }
  await page.locator('#f-patient_name').fill('Audit Patient');
  await page.locator('#f-phone').fill('12');
  await submitAndWait(page, page.locator('button[value="review"]'));
  await page.waitForSelector('#book-errors');
  check(await page.locator('#f-patient_name').inputValue() === 'Audit Patient', where, 'the name is not kept after an error');
  check(await page.locator('#f-phone').getAttribute('aria-invalid') === 'true', where, 'wrong phone is not marked aria-invalid');
  for (const [id, want] of [['f-patient_name', ['text', 'name']], ['f-phone', ['tel', 'tel']]]) {
    const a = await page.locator('#' + id).evaluate(e => [e.type, e.getAttribute('autocomplete'), e.getAttribute('inputmode'), e.maxLength]);
    check(a[0] === want[0] && a[1] === want[1] && a[3] > 0, where, `#${id} type/autocomplete/maxlength: ${a.join(' ')}`);
  }
  // Good input -> review (step 3)
  const phone = newPhone();
  await page.locator('#f-phone').fill(phone);
  await page.locator('#f-agree').check();
  if (c.js) await pressBusy(page, hold, 'button[value="review"]', where);
  else await submitAndWait(page, page.locator('button[value="review"]'));
  await page.waitForSelector('button[value="confirm"]');
  await clean(page, w, where);
  check(await page.locator('.steps [aria-current="step"] .steps__num').innerText() === '3', where, 'review is not step 3');
  // "Change details" keeps them
  await submitAndWait(page, page.locator('button[value="edit"]'));
  await page.waitForSelector('#f-phone');
  check(await page.locator('#f-phone').inputValue() === phone, where, '"Change details" loses the phone number');
  await page.locator('#f-agree').check();
  await submitAndWait(page, page.locator('button[value="review"]'));
  await page.waitForSelector('button[value="confirm"]');
  // Confirm
  const confirm = page.locator('button[value="confirm"]');
  if (c.js) await pressBusy(page, hold, 'button[value="confirm"]', where, { restoreCheck: true });
  else await submitAndWait(page, confirm);
  await page.waitForURL(/booking\.php\?ref=/);
  await clean(page, w, where);
  const ref = new URL(page.url()).searchParams.get('ref');
  check(/^[A-Z0-9]{6,12}$/.test(ref || ''), where, `no reference in ${page.url()}`);
  check((await page.locator('.ticket__ref dd').innerText()).includes(ref), where, 'the ticket does not show the reference');
  check(await page.locator('.ticket__number strong').isVisible(), where, 'no appointment number on the confirmation');
  // Copy reference
  const copy = page.locator('[data-copy]');
  if (c.js) {
    if (check(await copy.isVisible(), where, 'no "Copy reference" button')) {
      await copy.click();
      await page.waitForFunction(() => document.querySelector('[data-copy-status]')?.textContent.trim(), null, { timeout: 3000 }).catch(() => {});
      const status = await page.locator('[data-copy-status]').innerText().catch(() => '');
      check(status.trim().length > 0, where, '"Copy reference" says nothing to a screen reader');
      if (await page.evaluate(() => window.isSecureContext && !!navigator.clipboard)) {
        const got = await page.evaluate(() => navigator.clipboard.readText()).catch(() => null);
        check(got === ref, where, `clipboard holds ${got}, not the reference`);
      }
    }
  } else {
    check(await copy.count() === 0 || await copy.isHidden(), where, '"Copy reference" shows without JavaScript (it cannot work)');
  }
  // Print
  const print = page.locator('.confirm__actions [data-print]');
  if (c.js) {
    await page.evaluate(() => { window.__printed = 0; window.print = () => { window.__printed++; }; });
    await print.click();
    check(await page.evaluate(() => window.__printed) === 1, where, 'Print does not open the print dialog');
    check(await page.locator('[data-print-hint]').isHidden(), where, 'print hint still shows with JavaScript');
  } else {
    check(await print.isHidden(), where, 'Print button shows without JavaScript (it cannot work)');
    check(await page.locator('[data-print-hint]').isVisible(), where, 'no print hint without JavaScript');
  }
  // Add to calendar: an .ics download
  const [dl] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), page.locator('.confirm__actions a[href*="ics.php"]').click()]);
  check(/\.ics$/.test(dl.suggestedFilename()), where, `calendar file is named ${dl.suggestedFilename()}`);
  const ics = fs.readFileSync(await dl.path(), 'utf8');
  check(ics.startsWith('BEGIN:VCALENDAR\r\n') && ics.includes(ref) && /END:VCALENDAR\r\n$/.test(ics), where, 'calendar file is not a VCALENDAR with the reference');
  // The "My booking" link in the notes keeps the reference
  check(await page.locator(`.confirm__notes a[href*="check.php?ref=${ref}"]`).count() === 1, where, 'no My booking link with the reference');
  for (const e of w.take()) fail(where, e);
  return { ref, phone, doctorKey, step2Key };
}

async function flowCheck(page, w, c, hold, b) {
  const where = `${label(c)} my booking`;
  await go(page, w, where, 'check.php');
  await page.locator('#ref').fill('FCNOTREAL');
  await page.locator('#phone').fill(b.phone);
  if (c.js) await pressBusy(page, hold, '.my-booking__form button[type=submit]', where);
  else await submitAndWait(page, page.locator('.my-booking__form button[type=submit]'));
  await clean(page, w, where);
  check(await page.locator('.alert--error').count() === 1, where, 'wrong reference gives no error');
  if (c.lang === 'si') check(SINHALA.test(await page.locator('.alert--error').innerText()), where, 'the error is not in Sinhala');
  check(await page.locator('#ref').inputValue() === 'FCNOTREAL' && await page.locator('#phone').inputValue() === b.phone, where, 'the typed reference and phone are not kept');
  if (c.js) check(await page.evaluate(() => document.activeElement.matches('.alert--error')), where, 'focus is not on the error');
  // The right details
  await page.locator('#ref').fill(b.ref.toLowerCase());
  await submitAndWait(page, page.locator('.my-booking__form button[type=submit]'));
  check(await page.locator('.ticket--booked').count() === 1, where, 'the booking is not found with the right details (lower-case reference)');
  // Cancel booking? -> No, keep it
  await submitAndWait(page, page.locator('.confirm__actions form button[type=submit]'));
  check(await page.locator('.cancel-ask').isVisible(), where, 'Cancel booking does not ask first');
  if (c.js) check(await page.evaluate(() => document.activeElement.matches('.cancel-ask')), where, 'focus does not move to the cancel question');
  await submitAndWait(page, page.locator('.cancel-ask__actions form').nth(1).locator('button'));
  check(await page.locator('.cancel-ask').count() === 0 && await page.locator('.ticket--booked').count() === 1, where, '"No, keep it" does not keep the booking');
  // Cancel booking? -> Yes
  await submitAndWait(page, page.locator('.confirm__actions form button[type=submit]'));
  const yes = page.locator('.cancel-ask__actions form').first().locator('button');
  if (c.js) await pressBusy(page, hold, '.cancel-ask__actions form:first-child button', where);
  else await submitAndWait(page, yes);
  await clean(page, w, where);
  check(await page.locator('.ticket--cancelled').count() === 1, where, 'the booking is not shown as cancelled');
  check(await page.locator('.alert--success').count() === 1, where, 'no "cancelled" message');
  if (c.js) check(await page.evaluate(() => document.activeElement.matches('.alert--success')), where, 'focus is not on the "cancelled" message');
  await Promise.all([page.waitForURL(/book\.php\?doctor=/), page.locator('.my-booking__links a.btn').click()]);
  check(await page.locator('.steps [aria-current="step"] .steps__num').innerText() === '1', where, '"Book again" does not open step 1');
  await clean(page, w, where);
}

let pdfFile, txtFile;
function files() {
  if (!pdfFile) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'fc-audit-'));
    pdfFile = path.join(dir, 'cv.pdf');
    txtFile = path.join(dir, 'cv.txt');
    fs.writeFileSync(pdfFile, '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n');
    fs.writeFileSync(txtFile, 'This is not a CV file.\n');
  }
  return { pdfFile, txtFile };
}

/** One enquiry form: every kind of wrong input, then (when goodHere) a good one. */
async function flowForm(page, w, c, hold, f, goodHere) {
  const where = `${label(c)} ${f.kind} form on ${f.key}`;
  const form = `#form-${f.kind} form`;
  const submit = page.locator(`${form} button[type=submit]`);
  const fill = async v => {
    if (f.type) await page.locator(`${form} input[name=type][value=${f.type}]`).check();
    await page.locator(`#f-${f.kind}-name`).fill(v.name ?? '');
    await page.locator(`#f-${f.kind}-phone`).fill(v.phone ?? '');
    await page.locator(`#f-${f.kind}-email`).fill(v.email ?? '');
    if (await page.locator(`#f-${f.kind}-message`).count()) await page.locator(`#f-${f.kind}-message`).fill(v.message ?? '');
    if (v.cv) await page.locator(`#f-${f.kind}-cv`).setInputFiles(v.cv);
    const box = page.locator(`#f-${f.kind}-consent`);
    if (v.consent) await box.check(); else await box.uncheck();
  };
  const send = async (busy) => {
    if (c.js && busy) await pressBusy(page, hold, `${form} button[type=submit]`, where);
    else await submitAndWait(page, submit);
    await clean(page, w, where);
  };
  const expectErrors = async (names, what) => {
    const box = page.locator(`#errors-${f.kind}`);
    if (!check(await box.count() === 1, where, `${what}: no error list`)) return;
    for (const n of names) {
      check(await page.locator(`#e-${f.kind}-${n}`).count() === 1, where, `${what}: no error under ${n}`);
      check(await box.locator(`a[href="#f-${f.kind}-${n}"]`).count() === 1, where, `${what}: error list does not link to ${n}`);
    }
    check(new URL(page.url()).hash === `#form-${f.kind}`, where, `${what}: page does not open at the form (no-JavaScript anchor)`);
    if (c.lang === 'si') check(SINHALA.test(await box.innerText()), where, `${what}: the error list is not in Sinhala`);
    if (c.js) check(await activeId(page) === `errors-${f.kind}`, where, `${what}: focus is on ${await activeId(page)}, not the error list`);
    // The error list is not told by colour alone: an icon and a heavier border
    const style = await box.evaluate(b => ({ icon: !!b.querySelector('svg'), border: parseFloat(getComputedStyle(b).borderLeftWidth) }));
    check(style.icon && style.border >= 4, where, `${what}: errors marked by colour alone`);
  };

  await go(page, w, where, f.key);
  if (f.ref) check(await page.locator(`#f-${f.kind}-ref`).inputValue() === f.ref, where, `${f.key} does not pre-select ${f.ref}`);
  for (const [id, type, ac] of [['name', 'text', 'name'], ['phone', 'tel', 'tel'], ['email', 'email', 'email']]) {
    const a = await page.locator(`#f-${f.kind}-${id}`).evaluate(e => [e.type, e.getAttribute('autocomplete'), e.maxLength, e.getAttribute('inputmode')]);
    check(a[0] === type && a[1] === ac && a[2] > 0, where, `${id} field type/autocomplete/maxlength: ${a.join(' ')}`);
    if (id === 'phone') check(a[3] === 'tel', where, 'phone field has no inputmode=tel');
  }
  // 1. Nothing filled in
  await fill({});
  await send(true);
  await expectErrors(['name', 'phone', 'consent'], 'empty form');
  if (f.ref) check(await page.locator(`#f-${f.kind}-ref`).inputValue() === f.ref, where, 'the chosen option is lost after an error');
  // 2. A bad email (and the values kept)
  await fill({ name: 'Audit Visitor', phone: '0771234567', email: 'not-an-email', message: f.message, consent: true });
  await send(false);
  await expectErrors(['email'], 'bad email');
  check(await page.locator(`#f-${f.kind}-name`).inputValue() === 'Audit Visitor', where, 'name not kept after an error');
  check(await page.locator(`#f-${f.kind}-phone`).inputValue() === '0771234567', where, 'phone not kept after an error');
  check(await page.locator(`#f-${f.kind}-email`).inputValue() === 'not-an-email', where, 'email not kept after an error');
  check(await page.locator(`#f-${f.kind}-consent`).isChecked(), where, 'consent not kept after an error');
  // 3. A bad phone number
  await fill({ name: 'Audit Visitor', phone: '12345', message: f.message, consent: true });
  await send(false);
  await expectErrors(['phone'], 'bad phone');
  // 4. Form-specific
  if (f.kind === 'contact') {
    await fill({ name: 'Audit Visitor', phone: '0771234567', message: 'Hi', consent: true });
    await send(false);
    await expectErrors(['message'], 'message too short');
  }
  if (f.kind === 'job') {
    await fill({ name: 'Audit Visitor', phone: '0771234567', cv: files().txtFile, consent: true });
    await send(false);
    await expectErrors(['cv'], 'CV of the wrong type');
  }
  // 5. Good input: stored, and a thank-you where the form was
  if (goodHere) {
    await fill({ name: `Audit ${f.kind} ${c.lang}`, phone: '0771234567', email: 'audit@example.org', message: 'Sent by the interaction audit.', cv: f.kind === 'job' ? files().pdfFile : null, consent: true });
    await send(true);
    check(await page.locator(`#form-${f.kind} .alert--success`).count() === 1, where, 'good input: no "sent" message (not stored?)');
    check(await page.locator(`#errors-${f.kind}`).count() === 0 && await page.locator(`#form-${f.kind} .alert--error`).count() === 0, where,
      `good input refused: ${(await page.locator(`#form-${f.kind} .alert--error`).allInnerTexts()).join(' ')}`);
    check(new URL(page.url()).hash === `#form-${f.kind}`, where, 'after sending, the page does not open at the form');
    if (c.js) check(await page.evaluate(() => document.activeElement.matches('.alert--success')), where, 'focus is not on the "sent" message');
  }
}

async function flowExtras(page, w, c) {
  const where = `${label(c)} page controls`;
  // Careers: a job opens in place (when there are jobs)
  await go(page, w, where, 'careers.php');
  const job = page.locator('details.job').first();
  if (await job.count()) {
    await job.locator('summary').click();
    if (c.js) check(await job.evaluate(d => d.getAnimations().some(a => a.effect.getKeyframes().some(k => k.height))), where, 'a job opens without animating its height');
    await page.waitForFunction(el => el.open && !el.getAnimations().length, await job.elementHandle());
    check(await job.evaluate(d => d.open), where, 'a job does not open');
  }
  // Photos & videos: no player before a tap; a photo opens in the lightbox (JS) or its full image (no JS)
  await go(page, w, where, 'gallery.php');
  check(await page.locator('iframe, video[src], video:not([preload="none"])').count() === 0, where, 'a video player loads before anyone taps play');
  const photo = page.locator('a[data-lightbox]').first();
  if (await photo.count()) {
    if (c.js) {
      await photo.click();
      check(await page.locator('#lightbox[open]').count() === 1, where, 'a photo does not open in the lightbox');
      check(await page.evaluate(() => document.getElementById('lightbox').contains(document.activeElement)), where, 'focus is not inside the open lightbox');
      await page.keyboard.press('Escape');
      await page.waitForFunction(() => !document.getElementById('lightbox').open);
      check(await photo.evaluate(a => a === document.activeElement), where, 'closing the lightbox does not return focus to the photo');
    } else {
      check(/\/uploads\/site\/[a-f0-9]{20}\.(jpg|png|webp)$/.test(await photo.evaluate(a => a.href)), where, 'without JavaScript a photo does not link to its full image');
    }
  }
  const yt = page.locator('button[data-video-id]').first();
  if (c.js && await yt.count()) {
    const id = await yt.getAttribute('data-video-id');
    await yt.click();
    check(await page.locator(`iframe[src^="https://www.youtube-nocookie.com/embed/${id}"]`).count() === 1, where, 'tapping a YouTube tile does not load the youtube-nocookie player');
  }
  // Academy: level chips filter, course details open, "Apply" picks the course
  await go(page, w, where, 'academy.php');
  const level = page.locator('.chips .chip[data-level]:not([data-level=""])').first();
  if (await level.count()) {
    const lv = await level.getAttribute('data-level');
    if (c.js) await level.click(); else await Promise.all([page.waitForURL(/level=/), level.click()]);
    const levels = await page.locator('.course:visible').evaluateAll(cs => cs.map(x => x.dataset.level));
    check(levels.length > 0 && levels.every(l => l === lv), where, `level chip "${lv}" shows other levels`);
    check(await page.locator(`.chips .chip[data-level="${lv}"]`).getAttribute('aria-current') === 'true', where, 'chosen level chip is not marked');
  }
  await go(page, w, where, 'academy.php');
  const more = page.locator('.course__more').first();
  if (await more.count()) { await more.locator('summary').click(); check(await more.evaluate(d => d.open), where, 'course details do not open'); }
  const apply = page.locator('.course .btn--iht').first();
  const cHref = await apply.getAttribute('href');
  await Promise.all([page.waitForURL(/course=/), apply.click()]);
  check(await page.locator('#f-course-ref').inputValue() === new URL(cHref, BASE).searchParams.get('course'), where, '"Apply" does not choose the course');
  // Timetable chips
  await go(page, w, where, 'timetable.php');
  const tchip = page.locator('.tt-filter .chip').nth(1);
  await Promise.all([page.waitForURL(/specialty=/), tchip.click()]);
  check(await page.locator('.tt-filter .chip').nth(1).getAttribute('aria-current') === 'true', where, 'timetable chip is not marked');
  // Skip link: first Tab shows it, Enter goes to the content
  await go(page, w, where, 'index.php');
  if (c.vp === 'desktop') {
    await page.keyboard.press('Tab');
    const sk = await page.evaluate(() => { const a = document.activeElement; const r = a.getBoundingClientRect(); return { skip: a.matches('.skip-link'), inView: r.top >= 0 && r.bottom <= innerHeight }; });
    check(sk.skip && sk.inView, where, 'first Tab does not show "Skip to content"');
    // Every control reached with Tab shows a 3 px ring (on itself or the frame around it)
    for (let i = 0; i < 25; i++) {
      await page.keyboard.press('Tab');
      const ring = await page.evaluate(() => {
        let el = document.activeElement;
        for (let up = 0; el && up < 4; up++, el = el.parentElement) {
          const s = getComputedStyle(el);
          if (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 3) return 'ok';
        }
        const a = document.activeElement;
        return `${a.tagName.toLowerCase()}.${a.className} "${(a.textContent || '').trim().slice(0, 30)}"`;
      });
      check(ring === 'ok', where, `no 3 px focus ring on ${ring}`);
    }
  }
  for (const e of w.take()) fail(where, e);
}

async function flow404(page, w, c) {
  const where = `${label(c)} not found`;
  for (const [key, link] of [['doctor.php?id=999999', 'doctors.php'], ['book.php?schedule=999999&date=2026-12-01', 'doctors.php'], ['book.php?doctor=999999', 'doctors.php'],
    ['post.php?id=999999', 'news.php'], ['page.php?slug=no-such-page', 'index.php'], ['specialty.php?id=999999', 'services.php']]) {
    await go(page, w, `${where} ${key}`, key, 404);
    const main = page.locator('.not-found a.btn').first();
    const href = await main.getAttribute('href');
    check(pageKey(new URL(href, page.url()).href) === link, `${where} ${key}`, `main link goes to ${href}, expected ${link}`);
    await submitAndWait(page, main);
    check(keyOf(page) === link, `${where} ${key}`, `main link landed on ${keyOf(page)}`);
    for (const e of w.take()) fail(`${where} ${key}`, e);
  }
  // A bare book.php goes to the doctors list
  await page.goto(new URL('book.php', BASE).href);
  check(keyOf(page) === 'doctors.php', `${where} book.php`, `bare book.php lands on ${keyOf(page)}, expected doctors.php`);
}

/** The language switch keeps the reader's place: the scroll share on the other language's page is within 5% */
async function flowScroll(page, w, c) {
  const where = `${label(c)} language switch keeps scroll`;
  await go(page, w, where, 'index.php');
  const ratio = () => page.evaluate(() => scrollY / (document.documentElement.scrollHeight - innerHeight));
  await page.evaluate(() => scrollTo(0, (document.documentElement.scrollHeight - innerHeight) / 2));
  const before = await ratio();
  const other = c.lang === 'si' ? 'en' : 'si';
  await Promise.all([page.waitForURL(u => new URL(u).searchParams.get('lang') === other), page.locator('.lang-switch').evaluate(a => a.click())]); // a script click: Playwright's own click scrolls the (unpinned) header into view first
  await page.waitForTimeout(300);
  const after = await ratio();
  check(Math.abs(after - before) <= 0.05, where, `scroll share went from ${before.toFixed(2)} to ${after.toFixed(2)}`);
  await Promise.all([page.waitForURL(u => new URL(u).searchParams.get('lang') === c.lang), page.locator('.lang-switch').click()]);
}

async function flowMotion(c) {
  const where = `${label(c)} reduced motion`;
  const ctx = await newContext(c, { reducedMotion: 'reduce' });
  const page = await ctx.newPage();
  const w = watch(page);
  for (const key of ['index.php', 'opd.php']) {
    await go(page, w, where, key);
    const anims = await page.evaluate(() => document.getAnimations().filter(a => a.playState === 'running').length);
    check(anims === 0, `${where} ${key}`, `${anims} animations run under prefers-reduced-motion`);
    const t = await page.evaluate(() => getComputedStyle(document.querySelector('.btn')).transitionDuration);
    check(/^0s(, 0s)*$/.test(t), `${where} ${key}`, `buttons still transition (${t}) under prefers-reduced-motion`);
  }
  await go(page, w, where, 'careers.php');
  const acc = page.locator('details.acc').first();
  if (await acc.count()) {
    await acc.locator('summary').click();
    check(await acc.evaluate(d => d.open && !d.getAnimations().length), where, 'an accordion is not instant under prefers-reduced-motion');
  }
  await ctx.close();
}

/** Addresses the flows use, read from the site itself (so other data works too) */
async function pickKeys() {
  const ctx = await newContext({ lang: 'en', vp: 'desktop', js: false });
  const page = await ctx.newPage();
  const href = async (key, sel, attr = 'href') => { await page.goto(new URL(key, BASE).href); const v = await page.locator(sel).first().getAttribute(attr); return v; };
  const k = {};
  k.doctor = pageKey(new URL(await href('doctors.php', '.doc-card .doc-tile__name a'), BASE).href);
  k.specialty = await href('doctors.php', '.dir-filters [data-chip="specialty"]', 'data-id');
  k.course = new URL(await href('academy.php', '.course .btn--iht'), BASE).searchParams.get('course');
  await ctx.close();
  return k;
}

async function flows() {
  const k = await pickKeys();
  const forms = [
    { kind: 'contact', key: 'contact.php', type: 'contact', message: 'Is there parking for patients?' },
    { kind: 'contact', key: 'contact.php', type: 'feedback', message: 'The staff were kind.', label: 'feedback' },
    { kind: 'job', key: 'careers.php' },
    { kind: 'course', key: `academy.php?course=${k.course}`, ref: k.course },
  ];
  // Each form is sent with good input once in all (4 messages; the site takes 8 an hour from one address)
  const good = { 'contact|en|phone|1': 0, 'feedback|si|desktop|0': 1, 'job|en|desktop|0': 2, 'course|en|desktop|1': 3 };
  const combos = [];
  for (const lang of LANGS) for (const vp of Object.keys(VIEWPORTS)) for (const js of [true, false]) combos.push({ lang, vp, js });
  for (const c of combos) {
    if (ONLY && ONLY !== `${c.lang}-${c.vp}-${c.js ? 'js' : 'no-js'}`) continue;
    const ctx = await newContext(c);
    if (c.js) await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE.origin });
    const page = await ctx.newPage();
    const w = watch(page);
    const hold = c.js ? await holdPosts(page) : null;
    page.setDefaultTimeout(15000);
    const step = async (name, fn) => {
      if (FLOW && !name.startsWith(FLOW)) return;
      if (VERBOSE) log(`  ${name}`);
      let timer;
      const limit = new Promise((_, rej) => { timer = setTimeout(() => rej(new Error('took over 3 minutes')), 180000); });
      try { await Promise.race([fn(), limit]); } catch (e) { fail(`${label(c)} ${name}`, `stopped: ${VERBOSE ? e.message : e.message.split('\n')[0]}`); } finally { clearTimeout(timer); }
    };
    log(`flows ${label(c)}`);
    for (const key of ['index.php', 'doctors.php', 'contact.php', 'timetable.php']) await step(`menu ${key}`, () => flowMenu(page, w, c, key));
    for (const key of [k.doctor, `doctors.php?specialty=${k.specialty}&today=1`, `academy.php?course=${k.course}`]) await step(`language ${key}`, () => flowLanguage(page, w, c, key));
    await step('directory', () => flowDirectory(page, w, c));
    let booking = null;
    await step('booking', async () => { booking = await flowBooking(page, w, c, hold); });
    if (booking) {
      await step('language on step 2', () => flowLanguage(page, w, c, booking.step2Key));
      await step('my booking', () => flowCheck(page, w, c, hold, booking));
    }
    for (const f of forms) {
      const id = `${f.label || f.kind}|${c.lang}|${c.vp}|${c.js ? 1 : 0}`;
      await step(`${f.label || f.kind} form`, () => flowForm(page, w, c, hold, f, id in good));
    }
    await step('page controls', () => flowExtras(page, w, c));
    if (c.js) await step('scroll', () => flowScroll(page, w, c));
    await step('404', () => flow404(page, w, c));
    await ctx.close();
  }
  await flowMotion({ lang: 'en', vp: 'phone', js: true });
  await flowMotion({ lang: 'si', vp: 'desktop', js: true });
}

/* ------------------------------------------------------------------ admin panel and doctor portal ------------------------------------------------------------------ */
async function crawlArea(page, w, areaName, start, skip) {
  const seen = new Set([start]);
  const perShape = new Map();
  const queue = [start];
  let n = 0;
  while (queue.length) {
    const key = queue.shift();
    const where = `[admin-area] ${key}`;
    w.take();
    let resp;
    try {
      resp = await page.goto(new URL(key, BASE).href, { waitUntil: 'load' });
    } catch (e) {
      if (/Download is starting/.test(e.message)) { checks++; continue; }
      fail(where, `did not load: ${e.message.split('\n')[0]}`);
      continue;
    }
    n++;
    check(resp && resp.status() === 200, where, `HTTP ${resp && resp.status()}`);
    const raw = resp ? await resp.text() : '';
    check(!PHP_ERROR.test(raw), where, `PHP warning/notice/error: ${(raw.match(PHP_ERROR) || [''])[0]}`);
    for (const e of w.take()) fail(where, e);
    const snap = await snapshot(page); // phase 2 redesigns these screens: only breakage is checked here
    for (const it of snap.items) {
      if (it.tag !== 'a' || !it.abs) continue;
      const k = pageKey(it.abs);
      if (!k || !k.startsWith(areaName + '/') || seen.has(k) || skip.test(k)) continue;
      const sh = shape(k);
      if ((perShape.get(sh) || 0) >= (QUICK ? 1 : 3)) continue;
      perShape.set(sh, (perShape.get(sh) || 0) + 1);
      seen.add(k);
      queue.push(k);
    }
  }
  log(`${areaName}: ${n} pages checked`);
}

async function admin() {
  const c = { lang: 'en', vp: 'desktop', js: true };
  const ctx = await newContext(c);
  const page = await ctx.newPage();
  const w = watch(page);
  // Admin panel (main admin of the sample data)
  await go(page, w, '[admin] login', 'admin/login.php');
  await page.fill('input[name=username]', 'admin');
  await page.fill('input[name=password]', 'preview-only');
  await submitAndWait(page, page.locator('button[type=submit]'));
  check(/admin\/(index\.php)?$/.test(page.url()), '[admin] login', `sign-in landed on ${page.url()}`);
  await crawlArea(page, w, 'admin', 'admin/index.php', /logout\.php|download\.php|print\.php/);
  // Doctor portal (the demo doctor); a first sign-in may ask for a new password
  await go(page, w, '[portal] login', 'portal/login.php');
  await page.fill('input[name=username]', 'demo');
  await page.fill('input[name=password]', 'preview-only');
  await submitAndWait(page, page.locator('button[type=submit]'));
  if (/password\.php/.test(page.url())) {
    await page.fill('input[name=current]', 'preview-only');
    await page.fill('input[name=new]', 'audit-password-1');
    await page.fill('input[name=new2]', 'audit-password-1');
    await submitAndWait(page, page.locator('button[type=submit]'));
  }
  check(/portal\/(index\.php)?/.test(page.url()), '[portal] login', `sign-in landed on ${page.url()}`);
  await crawlArea(page, w, 'portal', 'portal/index.php', /logout\.php/);
  await ctx.close();
}

/* ------------------------------------------------------------------ axe (optional) ------------------------------------------------------------------ */
/** axe-core's script, from tools/node_modules (npm install in tools/); null, with a failure, when it is not installed */
function axeSource() {
  try { return fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8'); } catch { fail('[axe]', 'axe-core is not installed (cd tools && npm install)'); return null; }
}

/** Scroll to the bottom (lazy images load), then wait for any running transition to end (axe reads a half-faded colour as low contrast) */
async function settle(page) {
  await page.evaluate(async () => {
    window.scrollTo(0, document.body.scrollHeight);
    await new Promise(r => setTimeout(r, 100));
    await Promise.all(document.getAnimations().filter(a => a.effect.getComputedTiming().iterations !== Infinity).map(a => a.finished.catch(() => {})));
    window.scrollTo(0, 0);
  });
}

async function axe(pages) {
  const src = axeSource();
  if (!src) return;
  for (const lang of LANGS) for (const vp of Object.keys(VIEWPORTS)) {
    const c = { lang, vp, js: true };
    const ctx = await newContext(c);
    const page = await ctx.newPage();
    for (const key of pages) {
      await page.goto(new URL(key, BASE).href, { waitUntil: 'load' });
      await settle(page);
      await page.addScriptTag({ content: src });
      await page.emulateMedia({ reducedMotion: 'reduce' }); // scroll arrival dims items below the fold; judge the settled page
      const res = await page.evaluate(() => window.axe.run(document, { resultTypes: ['violations'] }));
      await page.emulateMedia({ reducedMotion: null });
      for (const v of res.violations) {
        if (!['serious', 'critical'].includes(v.impact)) continue;
        fail(`${label(c)} axe ${key}`, `${v.id} (${v.impact}): ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`);
      }
      checks++;
    }
    await ctx.close();
  }
}

/* ------------------------------------------------------------------ main ------------------------------------------------------------------ */
async function main() {
  const args = process.argv.slice(2);
  let baseArg = args.find(a => !a.startsWith('--'));
  if (!baseArg && args.includes('--fresh')) baseArg = (await require('./lib/site').startSite()).base;
  if (!baseArg) {
    console.error('Usage: node tools/interaction-audit.js <base-url>|--fresh [--quick] [--skip=crawl,flows,admin] [--axe] [--inventory=<file.json>]');
    process.exit(2);
  }
  const opt = name => { const a = args.find(x => x === `--${name}` || x.startsWith(`--${name}=`)); return a === undefined ? null : (a.split('=')[1] ?? true); };
  configure({ base: baseArg, quick: opt('quick'), skip: opt('skip'), axe: opt('axe'), inventory: opt('inventory'), only: opt('only'), verbose: opt('verbose'), flow: opt('flow') });
  const started = Date.now();
  await launch();
  let pages = [];
  try {
    if (!SKIP.has('crawl')) {
      pages = await crawl();
      const min = QUICK ? MIN_PAGES.quick : MIN_PAGES.full;
      check(pages.length >= min, 'audit', `the crawl found only ${pages.length} pages (expected at least ${min})`);
    }
    if (!SKIP.has('flows')) await flows();
    if (!SKIP.has('admin')) await admin();
    if (AXE) {
      const sample = pages.length ? [...new Map(pages.map(k => [shape(k), k])).values()] : ['index.php'];
      await axe(sample);
    }
  } catch (e) {
    fail('audit', `crashed: ${e.stack}`);
  } finally {
    await browser.close();
  }
  // --skip=crawl,flows,admin (or a site that answers nothing) must not pass by checking nothing
  if (!ONLY && !FLOW && checks < MIN_CHECKS) fail('audit', `only ${checks} checks ran (expected at least ${MIN_CHECKS}): nothing was really audited`);
  log(`\n${checks} checks, ${failures.length} failures, ${Math.round((Date.now() - started) / 1000)} s`);
  process.exit(failures.length ? 1 : 0);
}

if (require.main === module) main();

module.exports = {
  settle,
  configure, launch, newContext, watch, pool, snapshot, visit, checkLinks, checkControls, check, fail, label, pageKey, shape,
  go, clean, flowMenu, flowDirectory, flowBooking, pickKeys, axeSource,
  failures, LANGS, PHP_ERROR,
  get browser() { return browser; },
  get checks() { return checks; },
  get base() { return BASE; },
};
