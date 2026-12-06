#!/usr/bin/env node
/**
 * Browser sweep (redesign Task 14): node tools/ui-check.js [--quick] [--no-shots] [--only=public,admin,flows] [--verbose]
 *
 * Builds a fresh sample site (tools/lib/site.js: new temporary database, seed_sample_data(), FC_I18N_STRICT=1), takes
 * the address list from `php tools/check-pages.php --list`, and in Chromium:
 *   public   every public page at 320, 390, 768, 1280 and 1440 px in English and Sinhala: no sideways scrolling, no axe-core
 *            serious/critical violation (tags wcag2a wcag2aa wcag21aa wcag22aa), links/buttons/fields at least 44 x 44 px
 *            (links in running text of a p or li excepted), and a visible focus ring on every control (each one is
 *            focused and its outline compared with before). Screenshots of every page at 390 and 1440 px in both
 *            languages go to tools/out/.
 *   admin    every admin page (main admin) and doctor-portal page (demo doctor) at 320, 390 and 1440 px: no sideways scrolling,
 *            no axe serious/critical violation, a focus ring on every control; screenshots at 390 and 1440 px.
 *   flows    the menu with JavaScript (aria-expanded, Escape closes, focus kept inside and given back) and without it
 *            (#menu through :target); with JavaScript off, a whole booking and a doctor search.
 * Exit code 1 on any failure, one line per failure. --quick checks one page of each address shape.
 *
 * The browser, page and flow helpers are shared with tools/interaction-audit.js (ruling R21), which this file requires.
 * Needs the playwright package with its Chromium, and axe-core (cd tools && npm install).
 */
'use strict';

const fs = require('fs');
const path = require('path');
const audit = require('./interaction-audit');
const { startSite, pageList } = require('./lib/site');

const args = process.argv.slice(2);
const has = f => args.includes(f);
const optVal = name => { const a = args.find(x => x.startsWith(`--${name}=`)); return a ? a.split('=')[1] : null; };
const QUICK = has('--quick');
const SHOTS = !has('--no-shots');
const VERBOSE = has('--verbose');
const ONLY = new Set((optVal('only') || 'public,admin,flows').split(','));

const WIDTHS = [320, 390, 768, 1280, 1440];
const SHOT_WIDTHS = [390, 1440];
const AREA_WIDTHS = [320, 390, 1440];
const AXE_TAGS = ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'];
const OUT = path.join(__dirname, 'out');
const CONCURRENCY = 4;
const sleep = ms => new Promise(r => setTimeout(r, ms));
const { check, fail, failures } = audit;

/* ------------------------------------------------------------------ browser contexts ------------------------------------------------------------------ */
function viewport(width) {
  return { viewport: { width, height: width < 768 ? 844 : 900 }, isMobile: width <= 390, hasTouch: width <= 768 };
}

async function context(width, lang, extra = {}) {
  const ctx = await audit.browser.newContext({ ...viewport(width), ...extra });
  await ctx.addCookies([{ name: 'lang', value: lang, url: audit.base.href }]);
  return ctx;
}

/* ------------------------------------------------------------------ checks in the page ------------------------------------------------------------------ */
/** How far the page scrolls sideways, and the deepest elements that stick out past the right edge */
function overflow(page) {
  return page.evaluate(() => {
    const W = document.documentElement.clientWidth;
    const over = document.documentElement.scrollWidth - W;
    if (over <= 1) return { over, culprits: [] };
    const out = [];
    // Content inside a box that scrolls or clips sideways itself (a wide table in .table-scroll) is not the cause
    const clipped = el => { for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) if (getComputedStyle(p).overflowX !== 'visible') return true; return false; };
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect();
      if (clipped(el)) continue;
      if (r.right > W + 1 && r.width > 0 && ![...el.children].some(ch => ch.getBoundingClientRect().right > W + 1)) {
        out.push(`${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}${typeof el.className === 'string' && el.className ? '.' + el.className.trim().split(/\s+/).join('.') : ''} (right ${Math.round(r.right)})`);
        if (out.length >= 3) break;
      }
    }
    return { over, culprits: out };
  });
}

/**
 * Focus every visible control in turn (after a real Tab press, so :focus-visible applies as it does for keyboard users)
 * and compare its outline, and its parents' (a card shows the ring for the link inside it), with before.
 * Returns the controls that show no change: no outline of 3 px or more and no new box-shadow.
 */
async function focusRing(page) {
  await page.keyboard.press('Tab');
  return page.evaluate(() => {
    const vis = el => { const s = getComputedStyle(el); const r = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 0 && r.height > 0; };
    const ring = el => {
      const s = getComputedStyle(el);
      return { o: s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 3 ? `${s.outlineStyle} ${s.outlineWidth} ${s.outlineColor}` : '', b: s.boxShadow };
    };
    const desc = el => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}${typeof el.className === 'string' && el.className ? '.' + el.className.trim().split(/\s+/).join('.') : ''} "${(el.getAttribute('aria-label') || el.textContent || el.value || '').replace(/\s+/g, ' ').trim().slice(0, 30)}"`;
    const bad = [];
    const els = document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary, [tabindex]:not([tabindex="-1"])');
    for (const el of els) {
      if (el.disabled || !vis(el) || el.closest('[aria-hidden="true"], [hidden], .hp')) continue;
      const chain = [];
      for (let p = el, i = 0; p && p !== document.body && i < 5; p = p.parentElement, i++) chain.push(p);
      if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
      const before = chain.map(ring);
      el.focus({ preventScroll: true });
      if (document.activeElement !== el) continue; // not focusable in this state
      const after = chain.map(ring);
      const ok = after[0].o !== '' || after.some((a, i) => a.o !== '' && a.o !== before[i].o) || (after[0].b !== before[0].b && after[0].b !== 'none');
      if (!ok) bad.push(desc(el));
      el.blur();
    }
    return bad;
  });
}

let axeSrc = null;
async function axeCheck(page, where) {
  if (axeSrc === null) axeSrc = audit.axeSource() || '';
  if (!axeSrc) return;
  await audit.settle(page);
  await page.addScriptTag({ content: axeSrc });
  const res = await page.evaluate(tags => window.axe.run(document, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), AXE_TAGS);
  let bad = 0;
  for (const v of res.violations) {
    if (!['serious', 'critical'].includes(v.impact)) continue;
    bad++;
    fail(where, `axe ${v.id} (${v.impact}): ${v.help}: ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`);
  }
  check(bad === 0, where, 'axe found serious or critical problems (above)');
}

/** Load one page and run every check on it; a screenshot when asked */
async function sweepPage(page, w, key, where, { publicPage, shot }) {
  w.take();
  let resp;
  // On a phone (390 px) no public page may download an image over 200 KB
  const heavy = [];
  const onImage = async r => {
    if (r.request().resourceType() !== 'image') return;
    const n = Number(r.headers()['content-length']) || (await r.body().catch(() => Buffer.alloc(0))).length;
    if (n > 200 * 1024) heavy.push(`${r.url().split('/').pop()} ${Math.round(n / 1024)} KB`);
  };
  const phone = publicPage && page.viewportSize().width === 390;
  if (phone) page.on('response', onImage);
  try {
    resp = await page.goto(new URL(key, audit.base).href, { waitUntil: 'load', timeout: 45000 });
  } catch (e) {
    fail(where, `did not load: ${e.message.split('\n')[0]}`);
    return;
  }
  if (!check(resp && resp.status() === 200, where, `HTTP ${resp && resp.status()}`)) return;
  await page.evaluate(() => document.fonts && document.fonts.ready).catch(() => {});
  for (const e of w.take()) fail(where, e);
  if (phone) { page.off('response', onImage); check(heavy.length === 0, where, `image over 200 KB: ${heavy.join(', ')}`); }
  const o = await overflow(page);
  check(o.over <= 1, where, `scrolls sideways by ${o.over} px: ${o.culprits.join(', ')}`);
  if (publicPage) audit.checkControls(await audit.snapshot(page), where, true);
  if (shot) {
    // A full-page picture is taken without scrolling, so lazy images further down would stay empty: load them first
    await page.evaluate(() => Promise.all([...document.images].map(i => { i.loading = 'eager'; return i.complete ? null : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 5000); }); })));
    // …and show the reveal blocks a scrolling reader would see (a full-page picture never scrolls them into view)
    await page.evaluate(() => document.documentElement.classList.remove('js-reveal'));
    await page.screenshot({ path: shot, fullPage: true });
  }
  for (const c of await focusRing(page)) fail(where, `no visible focus ring on ${c}`);
  checks.pages++;
  await axeCheck(page, where);
}

const checks = { pages: 0 };
const shotName = (lang, width, key) => path.join(OUT, `${lang}-${width}-${key.replace(/\.php/g, '').replace(/[^a-z0-9]+/gi, '-').replace(/-$/, '')}.png`);

/** One page of each address shape (doctor.php?id=, book.php?schedule=&date=, ...) */
const sample = keys => [...new Map(keys.map(k => [audit.shape(k), k])).values()];

async function sweep(keys, widths, lang, { publicPage, storageState, areaName }) {
  for (const width of widths) {
    const ctx = await context(width, lang, storageState ? { storageState } : {});
    const workers = await Promise.all(Array.from({ length: CONCURRENCY }, async () => { const p = await ctx.newPage(); return { p, w: audit.watch(p) }; }));
    const free = [...workers];
    await audit.pool([...keys], CONCURRENCY, async key => {
      const wk = free.pop();
      try {
        const shot = SHOTS && SHOT_WIDTHS.includes(width) ? shotName(lang, width, key) : null;
        await sweepPage(wk.p, wk.w, key, `[${areaName} ${lang} ${width}] ${key}`, { publicPage, shot });
      } catch (e) {
        fail(`[${areaName} ${lang} ${width}] ${key}`, `stopped: ${e.message.split('\n')[0]}`);
      } finally { free.push(wk); }
    });
    await ctx.close();
    console.log(`${areaName} ${lang} ${width} px: ${keys.length} pages`);
  }
}

/* ------------------------------------------------------------------ signing in ------------------------------------------------------------------ */
/** Sign in once and keep the cookies, so every width uses the same session (the portal may ask for a new password once) */
async function signIn(area, user) {
  const ctx = await context(1440, 'en');
  const page = await ctx.newPage();
  await page.goto(new URL(`${area}/login.php`, audit.base).href);
  await page.fill('input[name=username]', user);
  await page.fill('input[name=password]', 'preview-only');
  await Promise.all([page.waitForEvent('load'), page.locator('button[type=submit]').click()]);
  if (/password\.php/.test(page.url())) {
    await page.fill('input[name=current]', 'preview-only');
    await page.fill('input[name=new]', 'ui-check-password-1');
    await page.fill('input[name=new2]', 'ui-check-password-1');
    await Promise.all([page.waitForEvent('load'), page.locator('button[type=submit]').click()]);
  }
  check(!/login\.php/.test(page.url()), `[${area}] sign in`, `${user} could not sign in (${page.url()})`);
  const state = await ctx.storageState();
  await ctx.close();
  return state;
}

/* ------------------------------------------------------------------ flows ------------------------------------------------------------------ */
async function flows() {
  const run = async (c, name, fn) => {
    const ctx = await audit.newContext(c);
    const page = await ctx.newPage();
    page.setDefaultTimeout(15000);
    const w = audit.watch(page);
    try { await fn(page, w); } catch (e) { fail(`${audit.label(c)} ${name}`, `stopped: ${e.message.split('\n')[0]}`); }
    await ctx.close();
    console.log(`flow ${audit.label(c)} ${name}`);
  };
  // The menu: with JavaScript a toggle (aria-expanded, Escape closes, focus trapped and given back); without, #menu
  for (const lang of audit.LANGS) for (const vp of ['phone', 'desktop']) for (const js of [true, false]) {
    await run({ lang, vp, js }, 'menu', (page, w) => audit.flowMenu(page, w, { lang, vp, js }, 'index.php'));
  }
  // JavaScript off: a doctor search and a whole booking
  await run({ lang: 'en', vp: 'phone', js: false }, 'doctor search', (page, w) => audit.flowDirectory(page, w, { lang: 'en', vp: 'phone', js: false }));
  await run({ lang: 'si', vp: 'desktop', js: false }, 'doctor search', (page, w) => audit.flowDirectory(page, w, { lang: 'si', vp: 'desktop', js: false }));
  for (const c of [{ lang: 'en', vp: 'phone', js: false }, { lang: 'si', vp: 'phone', js: false }]) {
    await run(c, 'booking', async (page, w) => {
      const b = await audit.flowBooking(page, w, c, null);
      check(!!b && !!b.ref, `${audit.label(c)} booking`, 'the booking without JavaScript did not finish');
    });
  }
}

/** Calm motion on the home page at 390 px: nothing runs under reduced motion, everything shows without JavaScript, no layout shift, and every reveal lands */
async function motion() {
  const c = { lang: 'en', vp: 'phone' };
  const open = async (extra, js = true) => {
    const ctx = await audit.newContext({ ...c, js }, extra);
    const page = await ctx.newPage();
    await page.goto(new URL('index.php', audit.base).href, { waitUntil: 'load' });
    return { ctx, page };
  };
  let { ctx, page } = await open({ reducedMotion: 'reduce' });
  const running = await page.evaluate(() => document.getAnimations().filter(a => a.playState === 'running').length);
  check(running === 0, 'motion reduced', `${running} animations run on load`);
  await ctx.close();

  ({ ctx, page } = await open({}, false));
  const hidden = await page.evaluate(() => [...document.querySelectorAll('[data-reveal]')].filter(e => getComputedStyle(e).opacity !== '1').length);
  const total = await page.evaluate(() => document.querySelectorAll('[data-reveal]').length);
  check(total > 0 && hidden === 0, 'motion no-js', `${hidden} of ${total} [data-reveal] elements are not visible without JavaScript`);
  await ctx.close();

  ({ ctx, page } = await open({}));
  // Right after load, before any scroll: blocks in view are shown at once, with nothing fading
  const load = await page.evaluate(() => ({
    anims: document.getAnimations().filter(a => a.effect && a.effect.target && a.effect.target.closest('[data-reveal]')).length,
    notIn: [...document.querySelectorAll('[data-reveal]')].filter(e => e.getBoundingClientRect().top < innerHeight && (!e.classList.contains('is-in') || getComputedStyle(e).opacity !== '1')).length,
  }));
  check(load.anims === 0, 'motion load', `${load.anims} animations/transitions on [data-reveal] blocks right after load`);
  check(load.notIn === 0, 'motion load', `${load.notIn} in-view [data-reveal] blocks not shown at once`);
  await page.evaluate(() => { window.__cls = 0; new PerformanceObserver(l => l.getEntries().forEach(e => { if (!e.hadRecentInput) window.__cls += e.value; })).observe({ type: 'layout-shift', buffered: true }); });
  for (let y = 0; y < 12; y++) { await page.mouse.wheel(0, 700); await sleep(120); }
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await sleep(600);
  const r = await page.evaluate(() => ({
    cls: window.__cls,
    left: [...document.querySelectorAll('[data-reveal]')].filter(e => !e.classList.contains('is-in') || getComputedStyle(e).opacity !== '1').length,
  }));
  check(r.cls === 0, 'motion cls', `layout shift ${r.cls} on the home page`);
  check(r.left === 0, 'motion reveal', `${r.left} [data-reveal] elements not revealed after scrolling to the bottom`);
  await ctx.close();
}

/** Admin Today view: the menu works after loading with #admin-menu, and the check-in buttons are 44px tall without sideways scroll */
async function adminToday(state, urls) {
  for (const width of [390, 320]) {
    const ctx = await audit.browser.newContext({ ...viewport(width), storageState: state });
    const page = await ctx.newPage();
    const where = `[admin ${width}] Today`;
    if (width === 390) {
      await page.goto(new URL('admin/index.php#admin-menu', audit.base).href);
      const menu = page.locator('#admin-menu');
      const hash = await page.evaluate(() => location.hash);
      check(hash === '', where, `the URL kept a hash: ${hash}`);
      await page.locator('a.menu-btn').click();
      const afterFirst = await menu.isVisible();
      await page.locator('a.menu-btn').click();
      const afterSecond = await menu.isVisible();
      console.log(`menu after #admin-menu load: Menu press 1 visible=${afterFirst}, press 2 visible=${afterSecond}`);
      check(afterFirst !== afterSecond, where, `Menu press 1 visible=${afterFirst}, press 2 visible=${afterSecond}`);
    }
    let m;
    for (const url of urls) { // the session pages without patients have no buttons
      await page.goto(new URL(url, audit.base).href);
      m = await page.evaluate(() => ({
        heights: [...document.querySelectorAll('.checkin .btn')].map(b => Math.round(b.getBoundingClientRect().height)),
        over: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      }));
      if (m.heights.length) break;
    }
    console.log(`Today @${width}px: ${m.heights.length} check-in buttons, min height ${Math.min(...m.heights)}px, horizontal overflow ${m.over}px`);
    check(m.heights.length > 0 && Math.min(...m.heights) >= 44, where, `button heights ${m.heights}`);
    check(m.over <= 0, where, `sideways scroll ${m.over}px`);
    await ctx.close();
  }
}

/**
 * A send that never answers (dropped connection, Stop pressed): after 15 s (real time: this step waits for it) the busy button is given back, with its own
 * label, so the visitor can send again. The send is aborted in the browser, so nothing reaches the server.
 */
async function flowGiveBack() {
  const c = { lang: 'en', vp: 'phone', js: true };
  const where = `${audit.label(c)} busy button given back`;
  const ctx = await audit.newContext(c);
  const page = await ctx.newPage();
  const held = [];
  await page.route(u => u.pathname.endsWith('/contact.php'), route => {
    if (route.request().method() !== 'POST') return route.continue();
    held.push(route);
    return route.abort('aborted'); // as when the visitor presses Stop: the page stays, the busy button with it

  });
  await page.goto(new URL('contact.php', audit.base).href);
  const state = () => page.evaluate(() => { const b = document.querySelector('.form-submit'); return { text: b.innerText.trim(), disabled: b.disabled, busy: b.getAttribute('aria-busy') }; });
  const before = await state();
  await page.locator('.form-submit').click({ noWaitAfter: true });
  let st = await state();
  check(st.disabled && st.busy === 'true' && st.text !== before.text, where, `the button is not busy while sending: ${JSON.stringify(st)}`);
  await sleep(13000);
  check((await state()).disabled, where, 'the button came back before 15 s');
  await sleep(2500);
  st = await state();
  check(!st.disabled && st.busy === null && st.text === before.text, where, `15 s after a send that never answered the button is not given back: ${JSON.stringify(st)}, expected "${before.text}"`);
  check(held.length === 1, where, `${held.length} requests sent for one press`);
  await ctx.close();
  console.log(`flow ${where}`);
}

/* ------------------------------------------------------------------ main ------------------------------------------------------------------ */
(async () => {
  const started = Date.now();
  const site = await startSite();
  audit.configure({ base: site.base });
  const list = pageList();
  await audit.launch();
  if (SHOTS) {
    fs.rmSync(OUT, { recursive: true, force: true });
    fs.mkdirSync(OUT, { recursive: true });
  }
  try {
    const pub = QUICK ? sample(list.public) : list.public;
    if (ONLY.has('public')) for (const lang of audit.LANGS) await sweep(pub, WIDTHS, lang, { publicPage: true, areaName: 'public' });
    if (ONLY.has('admin')) {
      const adminState = await signIn('admin', 'admin');
      const today = list.admin.filter(u => /index\.php\?schedule=\d+/.test(u)).map(u => u.replace(/^\//, ''));
      check(today.length > 0, 'ui-check', 'no admin index.php?schedule= page listed');
      await adminToday(adminState, today);
      await sweep(QUICK ? sample(list.admin) : list.admin, AREA_WIDTHS, 'en', { publicPage: false, areaName: 'admin', storageState: await signIn('admin', 'admin') });
      await sweep(list.portal, AREA_WIDTHS, 'en', { publicPage: false, areaName: 'portal', storageState: await signIn('portal', 'demo') });
    }
    if (ONLY.has('flows')) {
      await flows();
      try { await motion(); } catch (e) { fail('motion', `stopped: ${e.message.split('\n')[0]}`); }
      try { await flowGiveBack(); } catch (e) { fail('busy button given back', `stopped: ${e.message.split('\n')[0]}`); }
    }
    // A floor: a sweep that silently checked nothing (no pages listed, a site that would not load) must fail
    const want = (ONLY.has('public') ? pub.length * WIDTHS.length * 2 : 0);
    if (ONLY.has('public')) check(pub.length >= (QUICK ? 10 : 25) && checks.pages >= want, 'ui-check', `only ${checks.pages} page checks ran for ${pub.length} public pages (expected ${want})`);
  } catch (e) {
    fail('ui-check', `crashed: ${e.stack}`);
  } finally {
    await audit.browser.close();
    site.stop();
  }
  console.log(`\n${checks.pages} page checks, ${audit.checks} checks, ${failures.length} failures, ${Math.round((Date.now() - started) / 1000)} s`);
  process.exit(failures.length ? 1 : 0);
})();
