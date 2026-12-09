# F Care next level — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign the admin panel and doctor portal, add calm motion to the public site, write the business report, put the site on Cloudflare Pages (`*.pages.dev`) with a go-live kit, then add ElevenLabs images as replaceable sample content.

**Architecture:** Admin/portal keep every URL, form field and permission; only `admin/_layout.php`, `portal/_layout.php`, `assets/css/admin.css` and page markup classes change, rebuilt on the public tokens in `assets/css/fc-base.css`. Motion is progressive CSS plus a few lines in `assets/js/site.js`. Deploy reuses `tools/build-preview.php` output.

**Tech Stack:** PHP 8 + PDO SQLite, vanilla CSS/JS, PHP test harness (`tests/run.php`), Playwright sweeps (`tools/check-pages.php`, `tools/ui-check.js`, `tools/interaction-audit.js`), GitHub Actions (`.github/workflows/preview.yml`), Cloudflare API, ElevenLabs MCP.

**Spec:** `docs/superpowers/specs/2026-12-06-next-level-design.md` (builds on `docs/superpowers/specs/2026-11-29-redesign-design.md` §4, §8, §8a, §10).

## Global Constraints

- Same tokens as the public site: use `var(--ink)`, `var(--wash)`, `var(--red)`, `var(--line)`, `--s1…--s8`, `--r-sm/md/lg`, `--tap` 44px, `--tap-md` 56px; `--red` only for primary/danger actions (spec §4.1, ruling R12: errors use `--ink` + icon + border).
- Font: Atkinson Hyperlegible Next via the same Google Fonts link as `includes/header.php`; admin is English only (`current_lang()` already forces 'en').
- Admin/portal: every URL, GET/POST field name, CSRF check, role check (`require_main()`, `ADMIN_ROLES`, main-only menu items) and redirect stays exactly as it is. No new permissions.
- Tables stack into cards under 760px; nothing scrolls sideways at 320/390px.
- Motion: 150–300ms ease-out; none under `prefers-reduced-motion: reduce`; content fully visible without JS; no new dependency; no video on the public site.
- No secrets in git; tests/ and tools/ keep their CLI guard (line 2) and deny-all .htaccess.
- Every commit ends with the session attribution lines.

## Review Focus

1. A status button pressed on a stale page for a cancelled booking must not change it (portal already refuses via `status <> 'cancelled'`; dashboard hides buttons for cancelled rows) → Task 2 test.
2. Staff signed in must still not see or reach main-only items in the new menu sheet → Task 1 test.
3. Long names (40+ chars, Sinhala patient names) in stacked cards at 320px must wrap, not overflow → Task 1 sweep (ui-check at 320px covers admin pages).
4. With JavaScript off the admin menu must still open and every status change still works (plain forms) → Task 1 / Task 2 tests.
5. If IntersectionObserver is missing or JS fails, public content must still be visible (reveal only hides after JS adds a class) → Task 4 test.

---

### Task 1: Admin & portal shell, styles, tables and forms

**Files:**
- Modify: `admin/_layout.php`, `portal/_layout.php`, `assets/css/admin.css` (rewrite on tokens; link `fc-base.css` before it), every `admin/*.php` / `portal/*.php` table (add `data-label` to `<td>`), long forms (≥8 fields: add `class="form--sticky"` save bar), `admin/login.php`, `admin/setup.php`, `portal/login.php`, `portal/password.php`
- Test: `tests/admin_ui_test.php`

**Interfaces:**
- Produces: layout markup `header.topbar` (hospital name, signed-in name + role, "View website", sign-out form), `nav#admin-menu` toggled by `<a href="#admin-menu" class="menu-btn" aria-controls="admin-menu" aria-expanded="false">` (works via `:target` without JS; `site`-style JS sets aria-expanded/Escape), classes `.table--stack` (td `data-label`), `.form--sticky`, `.btn`, `.btn--red`, `.btn--line` shared with Task 2/3.

- [ ] **Step 1:** Write `tests/admin_ui_test.php` (HTTP, sample data): as main admin `index.php` contains `fc-base.css`, `Atkinson+Hyperlegible+Next`, `id="admin-menu"`, `href="#admin-menu"`, `translations.php`; as staff `desk` the page contains `id="admin-menu"` but not `translations.php`/`settings.php`/`sms.php`; `appointments.php` table cells carry `data-label=`; `portal/index.php` as doctor `demo` contains `fc-base.css` and `id="admin-menu"`; login page renders with `fc-base.css`.
- [ ] **Step 2:** Run `php tests/run.php admin_ui` — FAIL.
- [ ] **Step 3:** Implement the shell and CSS (spec §8 layout: slim top bar; left menu ≥1024px, collapsible; sheet below 1024px; tables stack <760px; inline field errors; sticky save bar on long forms; login/setup/password centred card). Reuse `assets/js/site.js` menu behaviour if it fits; otherwise ≤30 lines in a new `assets/js/admin.js`.
- [ ] **Step 4:** Run `php tests/run.php` (all pass, baseline 284), `php tools/check-pages.php`, `node tools/ui-check.js` (admin/portal at 390/1440 and 320 for overflow; axe clean). Fix until 0 failures. Look at the admin/portal screenshots in `tools/out/`.
- [ ] **Step 5:** Commit `feat: admin panel and doctor portal on the new design system`.

### Task 2: Dashboard "Today" check-in

**Files:**
- Modify: `admin/index.php`
- Test: `tests/admin_today_test.php`

**Interfaces:**
- Consumes: `sessions_on(string $date)`, existing `admin/appointments.php` POST (`action=status`, `id`, `status`, CSRF, `back`) — the buttons post there unchanged, with `back` = `index.php?schedule=<id>`.
- Produces: `index.php?schedule=<id>` shows that session's patients (number, name, phone, status badge) with three buttons `name="status" value="arrived|completed|no_show"`; cancelled rows show no buttons. Without `schedule`, the first session that is open/now is selected.

- [ ] **Step 1:** Write `tests/admin_today_test.php`: dashboard for a seeded session lists its patients and three status buttons per non-cancelled row; posting `status=arrived` with the token from that page changes the row to Arrived and redirects to `index.php?schedule=<id>`; a cancelled row has no buttons and a forged POST `status=arrived` for it leaves it cancelled (Review Focus 1); staff can use it; inbox count still shown.
- [ ] **Step 2:** Run — FAIL. **Step 3:** Implement. **Step 4:** `php tests/run.php` all pass; sweeps 0 failures. **Step 5:** Commit `feat: one-tap check-in on the admin Today view`.

### Task 3: Doctor portal "My patients today"

**Files:**
- Modify: `portal/index.php`, `portal/timetable.php`, `portal/profile.php`
- Test: extend `tests/admin_ui_test.php` (portal section)

**Interfaces:**
- Consumes: existing portal POST (`status` ∈ `DOCTOR_STATUSES`, `id`, `date`, CSRF) — replace the select with one button per status (`name="status" value=…`), same fields.

- [ ] **Step 1:** Test: today's list shows large queue numbers and one button per `DOCTOR_STATUSES` value per non-cancelled row; pressing Arrived updates it; another doctor's appointment id is not changed.
- [ ] **Step 2:** Run — FAIL. **Step 3:** Implement phone-first (today first, then upcoming days). **Step 4:** all tests + sweeps pass. **Step 5:** Commit `feat: phone-first doctor portal`.

### Task 4: Public motion and polish

**Files:**
- Modify: `assets/css/fc-base.css` or `fc-components.css` (motion rules), `assets/js/site.js` (reveal)
- Test: extend `tests/interaction_test.php` (source pins) and `tools/ui-check.js` (behaviour)

**Interfaces:**
- Produces: `@view-transition { navigation: auto; }`; elements with `[data-reveal]` (section heads, cards) get `.is-in` when they enter the viewport; `html.js-reveal` is set by site.js only when IntersectionObserver exists; CSS hides `[data-reveal]` only under `html.js-reveal`; everything inside `@media (prefers-reduced-motion: no-preference)`.

- [ ] **Step 1:** Tests: CSS contains `@view-transition` inside a no-preference media query; `[data-reveal]` hiding rule is scoped to `.js-reveal`; ui-check: with reduced motion emulated no element has a running animation/transition on load; with JS disabled every `[data-reveal]` element is visible (opacity 1) (Review Focus 5); no layout shift (CLS 0 on home).
- [ ] **Step 2:** Run — FAIL. **Step 3:** Implement (hover/press lift ≤2px on cards/buttons; keep on-duty pulse). **Step 4:** tests + all sweeps + interaction audit pass. **Step 5:** Commit `feat: calm motion on the public site`.

### Task 5: Business report

**Files:**
- Create: `docs/business/2026-12-06-fcare-business-report.md`

- [ ] **Step 1:** Run the founder-cfo method (and its `unit_economics.py`) on: invoice LKR 72,000 (advance 36,000 / final 36,000); owner share 20,000; friend's share 5,000; hosting 2GB LKR 2,750/yr and .lk domain LKR 5,000/yr (or .com ~3,700); Claude Max LKR 37,968/month; SMS off. Then the repeatable offer "hospital/clinic website" for the owner's web business.
- [ ] **Step 2:** founder-competitors (Sri Lankan web agencies selling hospital/clinic sites, cited) and founder-pricing (recommended price ladder for the next hospital site).
- [ ] **Step 3:** Write the report (English, plus a short Sinhala summary at the top); every number traces to an input or a link. Commit `docs: business report for the F Care project`.

### Task 6: Cloudflare Pages deploy and go-live kit

**Files:**
- Modify: `.github/workflows/preview.yml` (Cloudflare Pages deploy step after build, gated like deploy on `checks`, only if secret `CLOUDFLARE_API_TOKEN` exists), `README.md`
- Create: `docs/deploy/cloudflare.md`

- [ ] **Step 1:** Create Pages project `fcare-hospital` (production branch `claude/adoring-newton-cvee8p`) via the Cloudflare API; record the real `*.pages.dev` address.
- [ ] **Step 2:** First deployment of the built preview (`php tools/build-preview.php _site`) — via CI with the token secret, or directly from this environment; verify the deployment status is success via the API and that `index.html` and `si/index.html` are present.
- [ ] **Step 3:** Write `docs/deploy/cloudflare.md` (spec §2.4 go-live kit). README link. Commit `chore: deploy the preview to Cloudflare Pages and add the go-live kit`.

### Task 7: ElevenLabs images as sample content

**Files:**
- Create: `assets/sample/*.jpg` (optimised), Modify: `tools/lib/sample_data.php` (copies them through `save_photo()` into the temp DB's uploads for sample/preview only), `tools/build-preview.php` (copy `uploads/` produced for the preview), Test: extend `tests/preview_test.php`

- [ ] **Step 1:** Generate with ElevenLabs (one call per image, spec §2.5 rules): home photo, about photo, one banner per seeded department (4), health checks, academy, 2 article images. Save, check each by eye, reject any with text/logos/odd anatomy (regenerate only those, once).
- [ ] **Step 2:** Test: the built preview's `index.html` contains the home photo `<img` with non-empty `alt`; every `uploads/` file referenced exists in `_site`; live DB code paths untouched (seed only runs on scratch DBs).
- [ ] **Step 3:** Implement; optional ≤5s hero loop only under the spec §2.5 conditions, otherwise skip and say so. **Step 4:** all tests + sweeps pass; Lighthouse-style check: home on 390px loads no image over 200 KB. **Step 5:** Commit `feat: sample photos for the preview`.
