#!/usr/bin/env node
/**
 * Browser sweep (redesign Task 14): node tools/ui-check.js [--quick] [--no-shots] [--only=public,admin,flows,header] [--verbose]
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
 *            (#menu through :target); with JavaScript off, a whole booking and a doctor search; the doctors filter
 *            (a <ul> of rows at 320 px that slide into place, instantly under reduced motion); booking taps (date strip,
 *            session details, inline checks, summary bar, Confirm progress, the token ticket and its print).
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
  // Scroll arrival (.arrive) dims items still below the fold; contrast is judged on the settled page
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const res = await page.evaluate(tags => window.axe.run(document, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), AXE_TAGS);
  await page.emulateMedia({ reducedMotion: null });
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
  // Every public page has a mist or night section, except the form flows (their own plain card pages)
  if (publicPage && page.viewportSize().width === 390 && !/^\/?(book|booking|check|reports|callback)\.php/.test(key)) {
    check(await page.locator('.section--mist, .section--night').count() > 0, where, 'no .section--mist or .section--night');
  }
  const o = await overflow(page);
  check(o.over <= 1, where, `scrolls sideways by ${o.over} px: ${o.culprits.join(', ')}`);
  if (publicPage) audit.checkControls(await audit.snapshot(page), where, true);
  if (shot) {
    // A full-page picture is taken without scrolling, so lazy images further down would stay empty: load them first
    await page.evaluate(() => Promise.all([...document.images].map(i => { i.loading = 'eager'; return i.complete ? null : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 5000); }); })));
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

/** Calm motion on the home page at 390 px: nothing runs under reduced motion (the pulse dot aside), a pressed button
    darkens without a transform (a transformed .btn breaks its row cover, .slot__book::after), and no layout shift */
async function motion() {
  const c = { lang: 'en', vp: 'phone' };
  const open = async (extra) => {
    const ctx = await audit.newContext({ ...c, js: true }, extra);
    const page = await ctx.newPage();
    await page.goto(new URL('index.php', audit.base).href, { waitUntil: 'load' });
    return { ctx, page };
  };
  let { ctx, page } = await open({ reducedMotion: 'reduce' });
  const anims = await page.evaluate(() => document.getAnimations().filter(a => !(a.effect && a.effect.target && a.effect.target.closest('.pulse'))).length);
  check(anims === 0, 'motion reduced', `${anims} animations or transitions after load with reduced motion`);
  await ctx.close();

  ({ ctx, page } = await open({}));
  const box = await page.locator('.btn:visible').first().boundingBox();
  if (check(!!box, 'motion press', 'no visible .btn on the home page')) {
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await sleep(200); // past --dur-1
    const p = await page.evaluate(() => ({
      moved: [...document.querySelectorAll('.btn')].filter(b => { const s = getComputedStyle(b); return s.transform !== 'none' || s.filter !== 'none'; }).length,
      pressed: [...document.querySelectorAll('.btn:active')].map(b => getComputedStyle(b).boxShadow),
    }));
    await page.mouse.move(0, 0); // let go away from the button, so nothing is followed
    await page.mouse.up();
    check(p.pressed.length > 0, 'motion press', 'mouse down on the first .btn did not make it :active');
    check(p.pressed.every(s => s !== 'none'), 'motion press', 'a pressed .btn shows no press shade');
    check(p.moved === 0, 'motion press', `${p.moved} .btn with a transform or filter while one is pressed`);
  }
  await page.evaluate(() => { window.scrollTo(0, 0); window.__cls = 0; new PerformanceObserver(l => l.getEntries().forEach(e => { if (!e.hadRecentInput) window.__cls += e.value; })).observe({ type: 'layout-shift', buffered: true }); });
  for (let y = 0; y < 12; y++) { await page.mouse.wheel(0, 700); await sleep(120); }
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await sleep(600);
  const cls = await page.evaluate(() => window.__cls);
  check(cls === 0, 'motion cls', `layout shift ${cls} on the home page`);
  await ctx.close();
}

/**
 * Home sections (v3 Task 4): (a) the next button scrolls the track by one card (+-8 px), with the mouse and with Enter;
 * (b) prev is disabled at the start, next at the end; (c) when every card fits (one doctor), both buttons are hidden and
 * nothing throws; (d) Tab from the section heading reaches every card's action link, in order; (e) with reduced motion, and in
 * print, every .arrive item is fully visible at load, and with motion it settles at opacity 1 once scrolled in; (f) no heading
 * is .arrive; (g) a specialty tile fills with ink on hover and on keyboard focus, lifts 2 px, and the badge turns white.
 */
async function homeSections() {
  const url = new URL('index.php', audit.base).href;
  const open = async (extra, width = 900) => {
    const ctx = await audit.newContext({ lang: 'en', vp: 'desktop', js: true }, extra);
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.setViewportSize({ width, height: 800 });
    await page.goto(url, { waitUntil: 'load' });
    return { ctx, page, errors };
  };
  const settle = async page => { // the track has stopped moving
    await page.waitForFunction(() => {
      const t = document.querySelector('.carousel__track');
      const now = t.scrollLeft, last = window.__sl;
      window.__sl = now;
      return last === now;
    }, null, { polling: 120 });
    return page.evaluate(() => { window.__sl = undefined; return document.querySelector('.carousel__track').scrollLeft; });
  };

  let { ctx, page, errors } = await open({});
  const info = await page.evaluate(() => {
    const t = document.querySelector('.carousel__track');
    const li = t.children;
    return { n: li.length, step: li.length > 1 ? li[1].offsetLeft - li[0].offsetLeft : 0, over: t.scrollWidth > t.clientWidth + 1 };
  });
  if (check(info.n > 1 && info.over, 'carousel', `needs overflowing cards at 900 px: ${JSON.stringify(info)}`)) {
    const prev = page.locator('.carousel__prev'), next = page.locator('.carousel__next');
    check(await prev.isDisabled() && await next.isEnabled(), 'carousel ends', 'at the start prev should be disabled and next enabled');
    await next.click();
    let left = await settle(page);
    check(Math.abs(left - info.step) <= 8, 'carousel step', `next moved ${left}px, one card is ${info.step}px`);
    check(await prev.isEnabled(), 'carousel ends', 'prev stays disabled after moving on');
    await prev.focus();
    await page.keyboard.press('Enter');
    left = await settle(page);
    check(Math.abs(left) <= 8, 'carousel step', `prev with Enter left the track at ${left}px`);
    for (let i = 0; i < info.n + 1 && await next.isEnabled(); i++) { await next.click(); await settle(page); }
    check(await next.isDisabled() && await prev.isEnabled(), 'carousel ends', 'at the end next should be disabled and prev enabled');
    check(await page.evaluate(() => { const t = document.querySelector('.carousel__track'); return t.scrollLeft >= t.scrollWidth - t.clientWidth - 2; }), 'carousel ends', 'next went disabled before the last card');
    await page.evaluate(() => document.querySelector('.carousel__track').scrollTo(0, 0));
    await settle(page);

    // (d) Tab from the heading
    const want = await page.$$eval('.carousel__track .doc-tile__action', a => a.map(x => x.getAttribute('href')));
    await page.evaluate(() => { const h = document.getElementById('specialists-title'); h.tabIndex = -1; h.focus(); });
    const seen = [];
    for (let i = 0; i < want.length * 2 + 4; i++) {
      await page.keyboard.press('Tab');
      const a = await page.evaluate(() => document.activeElement.classList.contains('doc-tile__action') ? document.activeElement.getAttribute('href') : null);
      if (a) seen.push(a);
    }
    check(JSON.stringify(seen.slice(0, want.length)) === JSON.stringify(want), 'carousel tab', `Tab reached ${JSON.stringify(seen)}, wanted ${JSON.stringify(want)}`);
  }

  // (c) a single doctor: every card fits, both buttons go
  await page.evaluate(() => { const t = document.querySelector('.carousel__track'); while (t.children.length > 1) t.lastElementChild.remove(); window.dispatchEvent(new Event('resize')); });
  await page.waitForFunction(() => [...document.querySelectorAll('.carousel__prev, .carousel__next')].every(b => b.hidden && getComputedStyle(b).display === 'none'));
  check(errors.length === 0, 'carousel single', `script errors: ${errors.join('; ')}`);
  await ctx.close();

  // (g) the tile inverts
  ({ ctx, page } = await open({}));
  const tile = page.locator('.spec-tile').first();
  await tile.scrollIntoViewIfNeeded();
  const colours = await page.evaluate(() => { const p = document.createElement('i'); document.body.append(p); const c = v => { p.style.color = `var(${v})`; return getComputedStyle(p).color; }; const r = { ink: c('--ink'), paper: c('--paper') }; p.remove(); return r; });
  const read = () => tile.evaluate(t => ({ bg: getComputedStyle(t).backgroundColor, fg: getComputedStyle(t).color, badge: getComputedStyle(t.querySelector('.spec-tile__badge')).backgroundColor,
    icon: getComputedStyle(t.querySelector('.spec-tile__badge')).color, size: (b => `${b.width}x${b.height}`)(t.querySelector('.spec-tile__badge .icon').getBoundingClientRect()), ty: new DOMMatrix(getComputedStyle(t).transform).m42 }));
  await tile.hover();
  await page.waitForFunction(() => getComputedStyle(document.querySelector('.spec-tile')).transform.endsWith(', -2)') || getComputedStyle(document.querySelector('.spec-tile')).transform === 'matrix(1, 0, 0, 1, 0, -2)');
  await page.waitForTimeout(350);
  let r = await read();
  check(r.bg === colours.ink && r.fg === colours.paper && r.badge === colours.paper && r.icon === colours.ink && r.size === '24x24' && Math.abs(r.ty + 2) < 0.1, 'spec tile hover', `${JSON.stringify(r)} vs ${JSON.stringify(colours)}`);
  await page.mouse.move(0, 0);
  await page.waitForTimeout(350);
  await page.evaluate(() => document.querySelector('.spec-tile').focus());
  await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab'); // a keyboard focus, so :focus-visible matches
  await page.waitForTimeout(350);
  r = await read();
  check(r.bg === colours.ink && r.fg === colours.paper && r.badge === colours.paper, 'spec tile focus', `${JSON.stringify(r)}`);

  // the avatar tilts on keyboard focus of the Book link too
  await page.evaluate(() => document.activeElement && document.activeElement.blur());
  await page.locator('.carousel__track .doc-tile__action').first().scrollIntoViewIfNeeded();
  await page.keyboard.press('Tab'); // from the page start, tab until a Book link has focus
  for (let i = 0; i < 80 && !(await page.evaluate(() => document.activeElement.classList.contains('doc-tile__action'))); i++) await page.keyboard.press('Tab');
  await page.waitForTimeout(350);
  const tilt = await page.evaluate(() => getComputedStyle(document.activeElement.closest('.doc-tile').querySelector('.shield')).transform);
  check(tilt !== 'none', 'carousel focus tilt', `the avatar does not tilt when the Book link has focus (${tilt})`);
  await ctx.close();

  // without JavaScript the carousel buttons are not shown (they would do nothing)
  ctx = await audit.newContext({ lang: 'en', vp: 'desktop', js: false });
  page = await ctx.newPage();
  await page.setViewportSize({ width: 900, height: 800 });
  await page.goto(url, { waitUntil: 'load' });
  check(await page.locator('.carousel__prev, .carousel__next').evaluateAll(b => b.every(x => x.getClientRects().length === 0)), 'carousel no JS', 'prev/next are visible without JavaScript');
  await ctx.close();

  // (e)(f) arrival
  ({ ctx, page } = await open({ reducedMotion: 'reduce' }, 390));
  let arr = await page.evaluate(() => ({ n: document.querySelectorAll('.arrive').length, dim: [...document.querySelectorAll('.arrive')].filter(e => getComputedStyle(e).opacity !== '1').length,
    heads: document.querySelectorAll('h1.arrive, h2.arrive, h3.arrive, .arrive h1, .arrive h2').length }));
  check(arr.n > 0 && arr.dim === 0, 'arrive reduced', `${arr.dim} of ${arr.n} not fully visible with reduced motion`);
  check(arr.heads === 0, 'arrive headings', 'a heading is or sits inside an .arrive item');
  await ctx.close();

  ({ ctx, page } = await open({}, 390));
  await page.emulateMedia({ media: 'print' });
  arr = await page.evaluate(() => ({ n: document.querySelectorAll('.arrive').length, dim: [...document.querySelectorAll('.arrive')].filter(e => getComputedStyle(e).opacity !== '1').length }));
  check(arr.n > 0 && arr.dim === 0, 'arrive print', `${arr.dim} of ${arr.n} not fully visible in print`);
  await page.emulateMedia({ media: 'screen' });
  await ctx.close();

  ({ ctx, page } = await open({}, 390));
  const supported = await page.evaluate(() => CSS.supports('animation-timeline', 'view()'));
  if (supported) {
    const card = page.locator('.post-card.arrive').first();
    await card.scrollIntoViewIfNeeded();
    await page.mouse.wheel(0, 300);
    await page.waitForFunction(() => [...document.querySelectorAll('.arrive')].filter(e => { const b = e.getBoundingClientRect(); return b.top < innerHeight * .5 && b.bottom > 0; }).every(e => getComputedStyle(e).opacity === '1'), null, { timeout: 5000 });
    check(true, 'arrive motion', '');
  }
  await ctx.close();
  console.log('flow home sections');
}

/**
 * The live token board (signature Task 3): (a) it is the first section in <main> on the home page; (b) on the static
 * preview (tools/build-preview.php, no board_feed.php) the numbers roll in and land on their data-to with no console
 * error after 2 s; (c) with reduced motion every number shows its final value at once, with no rolling layer.
 */
async function tokenBoard() {
  const numbers = page => page.evaluate(() => [...document.querySelectorAll('.board .token-num')].map(n => ({ text: n.textContent, to: n.dataset.to, rolling: !!n.querySelector('.token-roll') })));
  const landed = list => list.every(n => n.text === n.to && !n.rolling);

  let ctx = await audit.newContext({ lang: 'en', vp: 'phone', js: true }, { reducedMotion: 'reduce' });
  let page = await ctx.newPage();
  await page.goto(new URL('index.php', audit.base).href, { waitUntil: 'domcontentloaded' });
  const first = await page.evaluate(() => { const s = document.querySelector('main section'); return s ? s.className : 'none'; });
  check(/(^|\s)board(\s|$)/.test(first), 'board first', `the first section in <main> is .${first}, not the board`);
  const still = await numbers(page);
  console.log(`board: ${still.length} token numbers`);
  check(landed(still), 'board reduced motion', `numbers not at their final value at once: ${JSON.stringify(still)}`);
  await ctx.close();

  const out = fs.mkdtempSync(path.join(require('os').tmpdir(), 'fc-preview-'));
  const { spawnSync, spawn } = require('child_process');
  const build = spawnSync('php', ['tools/build-preview.php', out], { cwd: path.join(__dirname, '..'), encoding: 'utf8' });
  if (!check(build.status === 0, 'board preview', `build-preview failed: ${build.stderr}`)) return;
  const port = 20000 + process.pid % 10000;
  const srv = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', out], { stdio: 'ignore' });
  try {
    await sleep(500);
    ctx = await audit.browser.newContext(viewport(390));
    page = await ctx.newPage();
    const w = audit.watch(page);
    await page.goto(`http://127.0.0.1:${port}/index.html`, { waitUntil: 'load' });
    await sleep(2000);
    for (const e of w.take()) fail('board preview', e);
    const rolled = await numbers(page);
    check(landed(rolled), 'board preview', `numbers did not land on data-to: ${JSON.stringify(rolled)}`);
    await ctx.close();
  } finally {
    srv.kill();
    fs.rmSync(out, { recursive: true, force: true });
  }
  console.log('flow token board');
}

/**
 * The doctors filter (signature Task 4) at 320 px: the list is a <ul> of rows (no .card) with no sideways scroll; typing
 * the last row's name moves that row up, and it slides there with a transform animation when motion is allowed and
 * with no animation at all under reduced motion.
 */
async function doctorsFlip() {
  for (const reduce of [false, true]) {
    const where = `doctors filter${reduce ? ' reduced motion' : ''}`;
    const ctx = await audit.browser.newContext({ ...viewport(320), reducedMotion: reduce ? 'reduce' : 'no-preference' });
    const page = await ctx.newPage();
    await page.goto(new URL('doctors.php', audit.base).href, { waitUntil: 'load' });
    const shape = await page.evaluate(() => {
      const ul = document.getElementById('doctors-list');
      return { tag: ul && ul.tagName, rows: ul ? ul.children.length : 0, nonLi: ul ? [...ul.children].filter(c => c.tagName !== 'LI').length : 0, cards: ul ? ul.querySelectorAll(':scope > .card').length : 0 };
    });
    check(shape.tag === 'UL' && shape.rows > 1 && shape.nonLi === 0 && shape.cards === 0, where, `the list is not a <ul> of rows: ${JSON.stringify(shape)}`);
    const o = await overflow(page);
    check(o.over <= 1, where, `scrolls sideways by ${o.over}px at 320: ${o.culprits.join(', ')}`);
    // Availability chip: "Next 7 days" shows only cards with an open day, and the address keeps the choice
    await page.locator('.dir-filters [data-when="week"]').click();
    const wk = await page.evaluate(() => [...document.querySelectorAll('#doctors-list > li:not([hidden])')].map(li => li.dataset.days));
    check(wk.length > 0 && wk.every(d => d !== ''), where, `"Next 7 days" shows a card with no open day: ${JSON.stringify(wk)}`);
    check(new URL(page.url()).searchParams.get('when') === 'week', where, 'address does not keep when=week');
    await page.locator('.dir-filters [data-when=""]').click();
    const last = page.locator('#doctors-list > li:visible').last();
    const name = (await last.getAttribute('data-name')) || '';
    const top0 = (await last.boundingBox()).y;
    await page.locator('#dir-q').fill(name);
    const got = await page.evaluate(n => {
      const row = [...document.querySelectorAll('#doctors-list > li')].find(li => li.dataset.name === n);
      const anims = row.getAnimations().map(a => a.effect.getKeyframes().map(k => k.transform || '').join(' '));
      const all = [...document.querySelectorAll('#doctors-list > li')].reduce((t, li) => t + li.getAnimations().length, 0);
      return { anims, all };
    }, name);
    await sleep(400); // past --dur-2
    const top1 = (await last.boundingBox()).y;
    check(top1 < top0 - 1, where, `typing "${name}" did not move its row up (${top0} -> ${top1})`);
    if (reduce) check(got.all === 0, where, `${got.all} row animations under reduced motion`);
    else check(got.anims.some(k => /translate\(/.test(k)), where, `the row moved without a transform animation: ${JSON.stringify(got.anims)}`);
    await ctx.close();
  }
  console.log('flow doctors filter');
}

/**
 * The sticky header (v3 Task 2): (a) scrolled to 200 px it is .is-compact, 64 px tall or less and position: sticky (Sinhala
 * at 320 px, English at 390 and 1280 px); (b) at 320 px in Sinhala the language switch and the menu button do not overlap
 * and sit inside the screen; (c) contact.php#form-contact stops below the header (scroll-padding-top); (d) under reduced
 * motion the header changes state with no transition. Each step waits for the state, never a fixed time.
 */
async function stickyHeader() {
  const settled = page => page.waitForFunction(() => document.querySelector('.site-header').getAnimations({ subtree: true }).length === 0);
  const state = page => page.evaluate(() => {
    const h = document.querySelector('.site-header');
    return { compact: h.classList.contains('is-compact'), height: h.getBoundingClientRect().height, bottom: h.getBoundingClientRect().bottom, position: getComputedStyle(h).position, anims: h.getAnimations({ subtree: true }).length };
  });
  for (const [width, lang, reduce] of [[320, 'si', false], [390, 'en', false], [1280, 'en', false], [390, 'en', true]]) {
    const where = `header ${lang} ${width}${reduce ? ' reduced motion' : ''}`;
    const ctx = await context(width, lang, { reducedMotion: reduce ? 'reduce' : 'no-preference' });
    const page = await ctx.newPage();
    page.setDefaultTimeout(5000);
    await page.goto(new URL('index.php', audit.base).href, { waitUntil: 'load' });
    if (width === 320) {
      const boxes = await page.evaluate(() => ['.lang-switch', '.menu-button'].map(s => { const r = document.querySelector(`.site-header ${s}`).getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, b: r.bottom }; }));
      const [a, b] = boxes;
      const overlap = a.l < b.r && b.l < a.r && a.t < b.b && b.t < a.b;
      check(!overlap && boxes.every(x => x.l >= 0 && x.r <= width), `${where} controls`, `language switch and menu button overlap or leave the screen: ${JSON.stringify(boxes)}`);
    }
    await page.evaluate(() => window.scrollTo(0, 200));
    const got = await page.waitForSelector('.site-header.is-compact').then(() => true, () => false);
    if (check(got, where, 'no .is-compact after scrolling to 200 px')) {
      if (reduce) {
        const s = await state(page);
        check(s.anims === 0 && s.height <= 64, where, `the header changed state with a transition: ${JSON.stringify(s)}`);
      }
      await settled(page);
      const s = await state(page);
      check(s.height <= 64 && s.position === 'sticky', where, `compact header is ${s.height} px tall and ${s.position}`);
    }
    await ctx.close();
  }
  const ctx = await context(390, 'en');
  const page = await ctx.newPage();
  page.setDefaultTimeout(5000);
  await page.goto(new URL('contact.php#form-contact', audit.base).href, { waitUntil: 'load' });
  await page.waitForSelector('.site-header.is-compact').catch(() => {});
  await settled(page);
  const s = await state(page);
  const top = await page.evaluate(() => document.getElementById('form-contact').getBoundingClientRect().top);
  check(top >= s.bottom - 0.5, 'header contact anchor', `#form-contact starts at ${top} px, under the header (bottom ${s.bottom} px)`);
  await ctx.close();
  console.log('flow sticky header');
}

/**
 * The home dial (v3 Task 3): (a) without JavaScript the arcs, OPD ring and hand are in the markup, the hand at the angle of the
 * time its own readout shows; (b) under reduced motion no animation runs on .dial and is-intro is never added; (c) with motion
 * the intro adds is-intro, then removes it once the hand has finished; (d) the aria-label is not empty in en and si.
 */
async function dialIntro() {
  const url = new URL('index.php', audit.base).href;
  const state = page => page.evaluate(() => {
    const d = document.querySelector('.dial');
    const hand = d.querySelector('.dial__hand');
    return { intro: d.classList.contains('is-intro'), anims: d.getAnimations({ subtree: true }).length, opd: !!d.querySelector('.dial__opd'),
      hand: hand ? hand.getAttribute('transform') : null, arcs: d.querySelectorAll('.dial__arc').length, label: d.querySelector('svg').getAttribute('aria-label') };
  });
  for (const lang of ['en', 'si']) {
    let ctx = await audit.newContext({ lang, vp: 'phone', js: false });
    let page = await ctx.newPage();
    await page.goto(url, { waitUntil: 'load' });
    let s = await state(page);
    check(s.opd && s.arcs > 0 && /^rotate\([\d.]+ 160 160\)$/.test(s.hand), `dial no JS ${lang}`, `final state missing: ${JSON.stringify(s)}`);
    check(s.label.trim() !== '', `dial label ${lang}`, 'empty aria-label');
    check(s.anims === 0 && !s.intro, `dial no JS ${lang}`, 'something runs without JavaScript');
    await ctx.close();

    ctx = await audit.newContext({ lang, vp: 'phone', js: true }, { reducedMotion: 'reduce' });
    page = await ctx.newPage();
    await page.addInitScript(() => { window.__intro = false; new MutationObserver(() => { if (document.querySelector('.dial.is-intro')) window.__intro = true; }).observe(document, { subtree: true, attributes: true, attributeFilter: ['class'] }); });
    await page.goto(url, { waitUntil: 'load' });
    s = await state(page);
    check(s.anims === 0 && !s.intro && !(await page.evaluate(() => window.__intro)), `dial reduced motion ${lang}`, `animation on the dial with reduced motion: ${JSON.stringify(s)}`);
    await ctx.close();
  }
  const ctx = await audit.newContext({ lang: 'en', vp: 'phone', js: true });
  const page = await ctx.newPage();
  await page.addInitScript(() => { window.__intro = false; new MutationObserver(() => { if (document.querySelector('.dial.is-intro')) window.__intro = true; }).observe(document, { subtree: true, attributes: true, attributeFilter: ['class'] }); });
  await page.goto(url, { waitUntil: 'load' });
  await page.waitForFunction(() => !document.querySelector('.dial.is-intro') && document.querySelector('.dial').getAnimations({ subtree: true }).length === 0);
  check(await page.evaluate(() => window.__intro), 'dial intro', 'is-intro was never added with motion allowed');
  const s = await state(page);
  check(/^rotate\([\d.]+ 160 160\)$/.test(s.hand), 'dial intro', `the hand ends at ${s.hand}`);
  await ctx.close();
  console.log('flow dial');
}

/**
 * The dial on the hospital's clock (v3 Task 3 fix): in a browser set to London and a fixed clock, the hand and readout follow
 * the data-tz zone (Colombo), not the visitor's; a page from another Colombo day hides them. No ticking is needed.
 */
async function dialClock() {
  const url = new URL('index.php', audit.base).href;
  const ctx = await audit.newContext({ lang: 'en', vp: 'phone', js: true }, { timezoneId: 'Europe/London', reducedMotion: 'reduce' });
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: 'load' });
  const date = await page.getAttribute('.dial', 'data-date');
  const at = async iso => {
    await page.clock.setFixedTime(new Date(iso));
    await page.reload({ waitUntil: 'load' });
    return page.evaluate(() => ({ hand: document.querySelector('.dial__hand').getAttribute('transform'), vis: document.querySelector('.dial__hand').getAttribute('visibility'), time: document.querySelector('.dial__time').textContent, tvis: document.querySelector('.dial__time').getAttribute('visibility') }));
  };
  let s = await at(`${date}T14:30:00+05:30`); // 09:00 in London
  check(s.hand === 'rotate(217.5 160 160)' && s.time === '2.30 pm' && !s.vis, 'dial clock', `Colombo 14:30 gave ${JSON.stringify(s)}`);
  s = await at(`${date}T00:05:00+05:30`);
  check(s.hand === 'rotate(1.25 160 160)' && s.time === '12.05 am', 'dial clock', `Colombo 00:05 gave ${JSON.stringify(s)}`);
  s = await at(new Date(new Date(`${date}T12:00:00+05:30`).getTime() + 86400000).toISOString());
  check(s.vis === 'hidden' && s.tvis === 'hidden', 'dial clock', `a page from another day still shows its hand: ${JSON.stringify(s)}`);
  await ctx.close();
  console.log('flow dial clock');
}

/**
 * Booking taps (signature Task 5) on a phone: (a) a date chip moves the strip's indicator (a transform change) and still
 * goes to that date; (b) "Places and fee" opens with a tap, Enter and Space; (c) Confirm booking turns busy (aria-busy,
 * disabled, the pulse dot) and posts once; (d) the summary bar slides in with translateY, and not at all under reduced
 * motion; (e) leaving the name empty shows the server's own message under it; (f) the token ticket flips its number in
 * once after booking (not on reload, not under reduced motion), its perforation is aria-hidden, and print shows the number.
 */
async function bookingTaps() {
  const where = 'booking taps';
  const watchBar = ctx => ctx.addInitScript(() => {
    window.__bar = [];
    document.addEventListener('transitionrun', e => {
      if (e.target.matches && e.target.matches('.bottom-bar--summary')) window.__bar.push(e.propertyName + ' ' + e.target.getAnimations().map(a => a.effect.getKeyframes().map(k => k.transform).join(' > ')).join(' | '));
    }, true);
  });
  // Every Web Animation on the ticket's flip halves is counted (window.__flips)
  const watchFlip = ctx => ctx.addInitScript(() => {
    window.__flips = 0;
    const animate = Element.prototype.animate;
    Element.prototype.animate = function () { if (this.closest('.token-flip')) window.__flips++; return animate.apply(this, arguments); };
  });
  // The ticket as it shows now: the real number, whether it is hidden, the flip layer, the decorative perforation
  const ticket = p => p.evaluate(() => {
    const n = document.querySelector('.ticket__number .token-num');
    const cs = n && getComputedStyle(n);
    return n && { text: n.firstChild.textContent.trim(), to: n.getAttribute('data-to'), flip: n.hasAttribute('data-flip'), color: cs.color,
      shown: cs.display !== 'none' && cs.visibility !== 'hidden' && n.getBoundingClientRect().height > 0, layer: !!document.querySelector('.token-flip'),
      flips: window.__flips, perf: document.querySelectorAll('.ticket__perf[aria-hidden="true"]').length === 1 };
  });
  const ctx = await audit.newContext({ lang: 'en', vp: 'phone', js: true });
  await watchBar(ctx);
  await watchFlip(ctx);
  const page = await ctx.newPage();
  page.setDefaultTimeout(15000);
  await page.goto(new URL('doctors.php', audit.base).href);
  const card = page.locator('.doc-card').filter({ has: page.locator('a.btn--red[href*="book.php"]') }).first();
  const id = new URL(await card.locator('.doc-tile__name a').getAttribute('href'), audit.base).searchParams.get('id');
  await page.goto(new URL(`book.php?doctor=${id}`, audit.base).href, { waitUntil: 'load' });

  // (a) the indicator slides to the tapped chip, and the link still goes there
  const chips = page.locator('.date-chips a.date-chip');
  if (check(await chips.count() > 1 && await page.locator('.date-chips__indicator').count() === 1, where, 'step 1 has no indicator or fewer than 2 dates')) {
    const before = await page.evaluate(() => {
      const strip = document.querySelector('.date-chips');
      strip.addEventListener('click', () => sessionStorage.setItem('chip-move', strip.querySelector('.date-chips__indicator').style.transform));
      return strip.querySelector('.date-chips__indicator').style.transform;
    });
    const second = chips.nth(1);
    const date = new URL(await second.getAttribute('href'), audit.base).searchParams.get('date');
    await Promise.all([page.waitForURL(u => u.href.includes(`date=${date}`)), second.click()]);
    const moved = await page.evaluate(() => sessionStorage.getItem('chip-move'));
    check(/translate/.test(before) && moved && moved !== before, where, `the indicator did not move: ${before} -> ${moved}`);
    check(await page.locator('.date-chips a.date-chip').nth(1).getAttribute('aria-current') === 'date', where, 'the tapped date is not chosen after the page loads');
    // Back from the back/forward cache (Playwright turns that cache off, so as in holdPosts: tap a date with its navigation held,
    // then the pageshow Back gives): the indicator and aria-current return to the day the page shows sessions for
    const back = await page.evaluate(() => {
      const strip = document.querySelector('.date-chips');
      const block = strip.querySelector('.date-chips__indicator');
      const at = block.style.transform;
      window.addEventListener('click', e => e.preventDefault(), { capture: true, once: true });
      strip.querySelector('a.date-chip').click();
      const tapped = strip.querySelector('a.date-chip').getAttribute('aria-current');
      window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
      const chosen = strip.querySelectorAll('[aria-current="date"]');
      return { tapped, at, now: block.style.transform, ok: chosen.length === 1 && chosen[0] === strip.querySelectorAll('a.date-chip')[1] };
    });
    check(back.tapped === 'date' && back.ok && back.now === back.at, where, `after Back the strip does not show the rendered date: ${JSON.stringify(back)}`);
  }

  // (b) the details toggle: tap, Enter, Space
  const slot = page.locator('.slot[data-expand]').first();
  const toggle = slot.locator('.slot__toggle');
  const more = slot.locator('.slot__more');
  const state = async () => [await toggle.getAttribute('aria-expanded'), await more.isVisible()].join(' ');
  check(await state() === 'false false', where, `details are not folded with JavaScript: ${await state()}`);
  await toggle.click();
  await sleep(300); // past --dur-2
  check(await state() === 'true true', where, `a tap on the toggle does not open the details: ${await state()}`);
  check(!/schedule=/.test(page.url()), where, 'the toggle tap went to step 2');
  await toggle.focus();
  await page.keyboard.press('Enter');
  await sleep(300);
  check(await state() === 'false false', where, `Enter does not close the details: ${await state()}`);
  await page.keyboard.press(' ');
  await sleep(300);
  check(await state() === 'true true', where, `Space does not open the details: ${await state()}`);

  // (d) and (e) on step 2
  await Promise.all([page.waitForURL(/book\.php\?schedule=/), slot.locator('.slot__book').click()]);
  await page.waitForLoadState('load');
  // The slide at page load can be missed on a slow runner (the first style pass can come before the transition is
  // watched for), so the bar is also hidden and shown again, the way it comes back after typing: that starts the
  // @starting-style transition on demand, and its transitionrun is awaited (up to 3 s) instead of sampled afterwards.
  const runs = (await page.evaluate(() => window.__bar)).concat(await page.evaluate(() => new Promise(done => {
    const bar = document.querySelector('.bottom-bar--summary');
    if (!bar) return done([]);
    const got = [];
    const timer = setTimeout(() => done(got), 3000);
    bar.addEventListener('transitionrun', e => {
      got.push(e.propertyName + ' ' + bar.getAnimations().map(a => a.effect.getKeyframes().map(k => k.transform).join(' > ')).join(' | '));
      clearTimeout(timer);
      done(got);
    });
    bar.style.display = 'none';
    void bar.offsetHeight; // the hidden state is computed before it shows again
    bar.style.display = '';
  })));
  check(runs.some(r => /^transform /.test(r) && /translateY|matrix/.test(r)), where, `the summary bar does not slide in with translateY: ${JSON.stringify(runs)}`);
  await page.locator('#f-patient_name').focus();
  await page.locator('#f-phone').focus();
  const err = await page.evaluate(() => { const e = document.getElementById('e-patient_name'); const f = document.getElementById('f-patient_name'); return { text: e && e.textContent, want: f.dataset.errorRequired, invalid: f.getAttribute('aria-invalid'), by: f.getAttribute('aria-describedby') }; });
  check(err.text === "Enter the patient's name." && err.text === err.want && err.invalid === 'true' && /e-patient_name/.test(err.by || ''), where, `leaving the name empty: ${JSON.stringify(err)}`);

  // (c) review, then Confirm booking: busy with the pulse dot, one post
  await page.locator('#f-patient_name').fill('Tap Patient');
  await page.locator('#f-phone').fill('07' + String(Date.now()).slice(-8));
  await page.locator('#f-agree').check();
  await Promise.all([page.waitForSelector('button[value="confirm"]'), page.locator('button[value="review"]').click()]);
  check(await page.locator('#e-patient_name').count() === 0, where, 'the name error stays after a good name');
  let posts = 0;
  page.on('request', r => { if (r.method() === 'POST' && r.isNavigationRequest()) posts++; });
  await page.evaluate(() => window.addEventListener('submit', e => {
    const b = e.submitter;
    setTimeout(() => {
      sessionStorage.setItem('confirm-busy', JSON.stringify({ busy: b.getAttribute('aria-busy'), disabled: b.disabled, pulse: !!b.querySelector('span.pulse[aria-hidden="true"]') }));
      b.click(); // a second press sends nothing
    }, 0);
  }));
  await Promise.all([page.waitForURL(/booking\.php\?ref=/), page.locator('button[value="confirm"]').click()]);
  const busy = JSON.parse(await page.evaluate(() => sessionStorage.getItem('confirm-busy')) || 'null');
  check(busy && busy.busy === 'true' && busy.disabled && busy.pulse, where, `Confirm booking while sending: ${JSON.stringify(busy)}`);
  check(posts === 1, where, `${posts} posts for one Confirm booking`);

  // (f) the token ticket: right after booking the number flips in once (two halves); a reload shows it at once; print shows it in ink
  let tk = await ticket(page);
  check(tk && tk.flip && tk.flips === 2 && tk.text === tk.to && tk.perf, where, `the new ticket did not flip in, or the perforation is not aria-hidden: ${JSON.stringify(tk)}`);
  await page.reload();
  tk = await ticket(page);
  check(tk && !tk.flip && tk.flips === 0 && !tk.layer && tk.shown && tk.color !== 'rgba(0, 0, 0, 0)', where, `a reload flips the number again or hides it: ${JSON.stringify(tk)}`);
  await page.emulateMedia({ media: 'print' });
  tk = await ticket(page);
  check(tk && tk.shown && tk.color === 'rgb(15, 37, 87)', where, `printing hides the number or leaves it amber on paper: ${JSON.stringify(tk)}`);
  await ctx.close();

  // (d) reduced motion: the bar is simply there
  const still = await audit.newContext({ lang: 'en', vp: 'phone', js: true }, { reducedMotion: 'reduce' });
  await watchBar(still);
  await watchFlip(still);
  const p2 = await still.newPage();
  await p2.goto(new URL(`book.php?doctor=${id}`, audit.base).href);
  await Promise.all([p2.waitForURL(/book\.php\?schedule=/), p2.locator('.slot[data-expand] .slot__book').first().click()]);
  await p2.waitForLoadState('load');
  const r2 = await p2.evaluate(() => ({ runs: window.__bar, anims: document.querySelector('.bottom-bar--summary').getAnimations().length }));
  check(r2.runs.length === 0 && r2.anims === 0, where, `the summary bar moves under reduced motion: ${JSON.stringify(r2)}`);
  // (f) a fresh booking under reduced motion: the number is there at once, no flip
  await p2.locator('#f-patient_name').fill('Still Patient');
  await p2.locator('#f-phone').fill('07' + String(Date.now() + 1).slice(-8));
  await p2.locator('#f-agree').check();
  await Promise.all([p2.waitForSelector('button[value="confirm"]'), p2.locator('button[value="review"]').click()]);
  await Promise.all([p2.waitForURL(/booking\.php\?ref=/), p2.locator('button[value="confirm"]').click()]);
  const tk2 = await ticket(p2);
  check(tk2 && tk2.flip && tk2.flips === 0 && !tk2.layer && tk2.shown && tk2.text === tk2.to && tk2.color !== 'rgba(0, 0, 0, 0)', where, `the ticket number is not shown at once under reduced motion: ${JSON.stringify(tk2)}`);
  await still.close();
  console.log('flow booking taps');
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

/** Public JS weight: site.js plus the inline scripts of the home and book pages, gzipped, under 25 KB */
async function jsWeight(list) {
  const zlib = require('zlib');
  const get = async u => (await fetch(new URL(u, audit.base))).text();
  const gz = t => zlib.gzipSync(t, { level: 9 }).length;
  const js = await get('assets/js/site.js');
  let inline = 0;
  for (const u of ['index.php', list.public.find(k => /^\/?book\.php/.test(k))]) {
    if (!u) { fail('weight js', 'no book.php page listed'); continue; }
    const html = await get(u.replace(/^\//, ''));
    inline = Math.max(inline, gz([...html.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/g)].map(m => m[1]).join('\n')));
  }
  const total = gz(js) + inline;
  check(total < 25 * 1024, 'weight js', `${total} bytes gzip (site.js ${gz(js)} + inline ${inline}), limit ${25 * 1024}`);
  console.log(`weight js ${(total / 1024).toFixed(1)} KB gzip`);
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
    if (ONLY.has('public')) await jsWeight(list);
    if (ONLY.has('flows') || ONLY.has('header')) try { await stickyHeader(); } catch (e) { fail('sticky header', `stopped: ${e.message.split('\n')[0]}`); }
    if (ONLY.has('flows')) {
      await flows();
      try { await motion(); } catch (e) { fail('motion', `stopped: ${e.message.split('\n')[0]}`); }
      try { await dialClock(); } catch (e) { fail('dial clock', `stopped: ${e.message.split('\n')[0]}`); }
      try { await dialIntro(); } catch (e) { fail('dial', `stopped: ${e.message.split('\n')[0]}`); }
      try { await homeSections(); } catch (e) { fail('home sections', `stopped: ${e.message.split('\n')[0]}`); }
      try { await tokenBoard(); } catch (e) { fail('token board', `stopped: ${e.message.split('\n')[0]}`); }
      try { await doctorsFlip(); } catch (e) { fail('doctors filter', `stopped: ${e.message.split('\n')[0]}`); }
      try { await bookingTaps(); } catch (e) { fail('booking taps', `stopped: ${e.message.split('\n')[0]}`); }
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
