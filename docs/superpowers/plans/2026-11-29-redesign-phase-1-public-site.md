# Redesign phase 1: public site — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild every public page of the F Care Hospital site on the new "Direction A with B's board" design system, with a one-flow booking, a Sinhala/English switch (reviewable by the main admin), photo slots that work with and without photos, and automated checks that prove nothing broke.

**Architecture:** Plain PHP templates (no build step) over the existing `includes/functions.php` data layer. New focused includes: `i18n.php` (language and translations), `ui.php` (icons, shield, board, step indicator), `images.php` (resized photo variants). New CSS split into tokens/base, components and pages. A tiny PHP test runner (`tests/`) runs each test file in its own process against a fresh SQLite database; `tools/check-pages.php` sweeps every page server-side (also in CI); `tools/ui-check.js` sweeps in a real browser (Playwright + axe-core).

**Tech Stack:** PHP 8.1+, SQLite (MySQL optional), vanilla CSS and JS, Google Fonts (Atkinson Hyperlegible Next, Noto Sans Sinhala) plus a self-hosted Inter digits subset, Playwright (preinstalled) and axe-core for browser checks, GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-11-29-redesign-design.md` (approved 2026-11-29). Phase 2 (admin panel and doctor portal, spec §8) gets its own plan after this one ships.

## Global Constraints

- PHP 8.1+, no Composer, no Node in production, no build step. Node is used only by `tools/ui-check.js` in the build environment.
- Every existing URL keeps working: `index.php`, `doctors.php`, `doctor.php?id=`, `book.php?schedule=&date=`, `booking.php?ref=`, `check.php`, `opd.php`, `specialty.php?id=`, `services.php`, `health-checks.php`, `careers.php`, `contact.php`, `academy.php`, `page.php?slug=`, `news.php`, `post.php?id=`, `timetable.php`, `/admin/*`, `/portal/*`.
- Database changes are one additive migration, **version 8**, in `includes/db.php`, keeping all data.
- Colours exactly: `--paper #FFFFFF`, `--wash #EEF3FB`, `--ink #0F2557`, `--muted #4F5D7A`, `--line #D8E0EE`, `--red #D3121B`, `--green #0E7A4D`, `--night #0A1A44`, `--amber #FFC94A`; IHT `#262F8F → #1A7FD4` on IHT surfaces only. Red only for channel/book actions and emergency.
- Type: Atkinson Hyperlegible Next 400/700/800, Noto Sans Sinhala 400/600/700, digits from self-hosted Inter subset (plain zero). Base 18 px public; no patient-facing text under 16 px; line-height 1.5 (1.6 Sinhala).
- Spacing grid 4/8 px; radii 12 (inputs, small controls), 16 (buttons, cards), 20 (panels); borders over shadows; one soft shadow, on the board only.
- Tap targets ≥ 44 × 44 px (primary actions 56–64 px tall on phones); visible 3 px focus ring; `prefers-reduced-motion` respected; the only automatic motion is the on-duty pulse dot.
- Copy: sentence case, no all-caps labels, no eyebrow labels, no emoji, no `→` in links, buttons name their action ("Confirm booking", not "Submit"); errors say what happened and how to fix it.
- Core flows (find a doctor, book, cancel, every form, the menu) work with JavaScript off.
- Every public interface string goes through `t()`; Sinhala strings are reviewed by the main admin in Admin → Translations. Admin panel and doctor portal stay English.
- No invented facts: the "15+ years" placeholder is removed; show only real data.
- No stock photos; photo slots look finished with and without a photo.

## Review Focus

1. **Long Sinhala text and long names on narrow phones (320 px):** must wrap, never cause sideways scrolling. Pinned by the 320 px viewport in Task 14's browser sweep and `overflow-wrap: anywhere` on content blocks in Task 4.
2. **The chosen session fills or closes between "Review" and "Confirm booking":** the patient sees a clear error on the details step with their details kept, and a link back to choosing a time; nothing is booked. Test in Task 9.
3. **Admin-entered content with very long words or URLs (doctor bios, articles):** must wrap inside cards. Sample data (Task 1) includes a 70-character URL in a bio and an article; Task 14 catches overflow.
4. **Night shifts across midnight on the board:** at 00:30 the night doctor from the previous evening is "Now". Test in Task 6.
5. **A Sinhala key with no Sinhala text yet:** shows the English text, never an empty string or the key. Test in Task 3.

---

## File map

| File | Responsibility |
|---|---|
| `tests/run.php`, `tests/lib/harness.php`, `tests/lib/http.php` | Test runner, assertions, PHP dev-server + HTTP client helpers |
| `tests/*_test.php` | One file per area (i18n, images, board, doctors, booking, pages, translations) |
| `tools/lib/sample_data.php` | Sample data seeding shared by tests, `check-pages.php` and `build-preview.php` |
| `includes/i18n.php` | Language detection, `t()`, plurals, localised dates/times, DB overrides |
| `includes/lang/en.php`, `includes/lang/si.php` | Interface strings (key → text) |
| `includes/ui.php` | `icon()`, `shield()`, `today_board()`, `step_indicator()`, `filter_doctors()` |
| `includes/images.php` | Photo upload with resized variants, `photo_url()` |
| `assets/fonts/fc-digits-{400,700,800}.woff2`, `assets/fonts/OFL-Inter.txt` | Inter digits subset and its licence |
| `assets/css/fc-base.css`, `fc-components.css`, `fc-pages.css` | Tokens and base; components; page layouts (replace `assets/css/style.css`) |
| `assets/js/site.js` | Menu sheet, instant doctor filter, booking summary bar (all progressive enhancement) |
| `includes/header.php`, `includes/footer.php` and every public page | Rewritten templates |
| `book.php`, `ics.php` | One-flow booking (choose time → details → review → confirm), calendar download |
| `admin/translations.php` | Main-admin Sinhala review and corrections |
| `tools/check-pages.php`, `tools/ui-check.js`, `tools/package.json` | Server sweep (also CI) and browser sweep |
| `.github/workflows/preview.yml` | Adds a `checks` job |

---

### Task 1: Test harness and shared sample data

**Files:**
- Create: `tests/run.php`, `tests/lib/harness.php`, `tests/lib/http.php`, `tests/harness_test.php`, `tools/lib/sample_data.php`
- Modify: `tools/build-preview.php` (use `seed_sample_data()` instead of its inline section 1)

**Interfaces:**
- Produces: `test(string $name, callable $fn): void`; `assert_same(mixed $expected, mixed $actual, string $msg = ''): void`; `assert_true(bool $cond, string $msg = '')`; `assert_contains(string $haystack, string $needle)`; `assert_not_contains(string $haystack, string $needle)`.
- Produces: `start_server(): string` (starts `php -S` on a free port with this process's `FC_DB_PATH`, `FC_I18N_STRICT=1`, returns base URL, stops on shutdown); `class Client { function get(string $path): Response; function post(string $path, array $fields, array $files = []): Response; }` with a cookie jar and no automatic redirects; `class Response { int $code; string $body; array $headers; ?string $location; function csrf(): string; }`.
- Produces: `seed_sample_data(PDO $pdo): array` returning `['demo_doctor_id' => int, 'admin' => ['main','preview-only'], 'staff' => ['desk','preview-only'], 'doctor' => ['demo','preview-only']]`. Seeds exactly what `build-preview.php` seeds today (main + staff admin, demo doctor with daily 16:00–19:00 sessions, sample bookings, inbox messages, SMS log) **plus** a doctor bio and an article body each containing a 70-character URL (Review Focus 3).

- [ ] **Step 1:** Write `tests/harness_test.php` with three tests: a passing `assert_same(2, 1 + 1)`; `start_server()` then `(new Client($base))->get('index.php')->code === 200`; and `seed_sample_data(db())` returns an int `demo_doctor_id` that `get_doctor()` finds.
- [ ] **Step 2:** Run `php tests/run.php harness` — expected FAIL (runner missing).
- [ ] **Step 3:** Implement the runner: `php tests/run.php [filter]` runs every `tests/*_test.php` whose name contains the filter, each in its own `php` process with `FC_DB_PATH` set to a fresh temp file; prints `PASS`/`FAIL name: message` per test and a summary; exit code 1 on any failure. Implement the helpers and `seed_sample_data()` (moved from `build-preview.php`).
- [ ] **Step 4:** Run `php tests/run.php` — expected: `3 passed, 0 failed`. Run `php tools/build-preview.php /tmp/fc-site` — expected: `Preview built … (122 pages)`.
- [ ] **Step 5:** Commit: `test: add PHP test runner and shared sample data`.

### Task 1b: Pin existing behaviour with regression tests

Before any template changes, turn the checks run by hand in earlier work into permanent tests, so the redesign cannot silently break them.

**Files:**
- Create: `tests/regression_booking_test.php`, `tests/regression_roles_test.php`, `tests/regression_forms_test.php`, `tests/regression_upgrade_test.php`

**Interfaces:**
- Consumes: Task 1 helpers, `seed_sample_data()`.

- [ ] **Step 1:** Write the tests against today's behaviour (all must pass **before** the redesign starts):
  - booking: 32 simultaneous `book_appointment()` calls (separate `php` processes) on a 25-place session → exactly 25 bookings numbered 1–25; online booking with ref + phone check and cancel via `check.php`; a walk-in doctor's session is refused; wrong phone on `check.php` shows "No booking matches…".
  - roles: staff is redirected from `settings.php`, `sms.php`, `doctor_accounts.php`, `translations.php` once it exists (skip until Task 13); staff cannot add accounts, change a doctor login or delete a doctor; the last main admin cannot be demoted; "Create logins for all doctors" makes one slip per active doctor without a login and stores no plain password (search the DB file for the slip passwords); a doctor signing in with a temporary password is sent to `password.php` from every portal page until they change it.
  - forms: contact without consent → consent error; feedback stored as `feedback`; health check request stored with the package name; job with a real PDF stored, a PHP file renamed `.pdf` rejected with "Upload your CV as a PDF or Word document."; spam trap redirects home without storing.
  - upgrade: databases built with migrations 1…N (N = 1…7) then upgraded keep their bookings, admins (existing admins become main) and doctor usernames.
- [ ] **Step 2:** Run `php tests/run.php regression` — expected all PASS on the current code (these pin behaviour; they are not red-first).
- [ ] **Step 3:** Commit: `test: pin existing booking, roles, forms and upgrade behaviour`.

### Task 2: Database version 8 and photo variants

**Files:**
- Modify: `includes/db.php` (add `db_migrate_v8`), `includes/functions.php` (`save_site_image`, `site_image_url`, doctor photo saving now delegate to `images.php`), `admin/doctor_edit.php`, `portal/profile.php`, `admin/content.php` (alt-text fields)
- Create: `includes/images.php`, `tests/images_test.php`, `tests/migration_test.php`

**Interfaces:**
- Produces (v8 schema): table `translations (tkey VARCHAR(100) PRIMARY KEY, si TEXT NULL, reviewed INT NOT NULL DEFAULT 0, updated_at VARCHAR(19))`; column `specialties.name_si`; settings `hero_image_alt`, `about_image_alt` (empty strings).
- `$dir` is `'site'` (`uploads/site`) or `'doctors'` (`uploads/doctors`).
- Produces: `save_photo(array $file, string $dir, ?string $replace, int $maxWidth): array` → `[?string $name, ?string $error]`, storing `<name>.<ext>` (≤ `$maxWidth` px wide) and `<name>_600.<ext>` (≤ 600 px); `photo_url(?string $name, string $dir, bool $card = false): ?string`; `delete_photo(?string $name, string $dir): void` (removes both files). Site photos use max 1600, doctor photos max 800. Existing photos without a `_600` file fall back to the full file.

- [ ] **Step 1:** Write `tests/migration_test.php`: on a fresh DB `setting('schema_version') === '8'`, `translations` exists, `specialties` has `name_si`; and an upgrade test that builds a v7 database by running migrations 1–7 only (call the v1–v7 functions directly), inserts a booking, then runs `db_migrate()` and asserts the booking is still there and the version is 8.
- [ ] **Step 2:** Write `tests/images_test.php`: a 3000×1500 JPEG made with GD saved via `save_photo(..., 1600)` produces a 1600×800 main file and a 600×300 `_600` file; a PNG keeps PNG; a text file named `.jpg` returns the error "Photo must be a JPG, PNG or WebP image."; `delete_photo` removes both files; `photo_url($name, 'site', true)` ends with `_600.jpg`.
- [ ] **Step 3:** Run `php tests/run.php "migration|images"` — expected FAIL.
- [ ] **Step 4:** Implement `db_migrate_v8` and `includes/images.php` (GD `imagescale`, keep aspect, keep PNG transparency, WebP if `imagewebp` exists). Switch every existing upload path (home photos, page/course/post images, department banners, doctor photos in admin and portal) to `save_photo`/`photo_url`/`delete_photo`. Add "Photo description (for people using screen readers)" inputs for the home and About photos in `admin/content.php`, saved to `hero_image_alt`/`about_image_alt`.
- [ ] **Step 5:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 6:** Commit: `feat: add database version 8 and resized photo variants`.

### Task 3: Language layer

**Files:**
- Create: `includes/i18n.php`, `includes/lang/en.php`, `includes/lang/si.php`, `tests/i18n_test.php`
- Modify: `includes/functions.php` (require `i18n.php`; make `fmt_date()`/`fmt_time()` language-aware; add `spec_name()`)

**Interfaces:**
- Produces: `current_lang(): string` — `'si'` or `'en'`: from `$_GET['lang']` (valid values only; sets cookie `lang` for one year, `path=/`, `SameSite=Lax`), else `$_COOKIE['lang']`, else `'en'`; always `'en'` when `FC_AREA` is defined as `'admin'` or `'portal'` (set at the top of `admin/_layout.php` and `portal/_layout.php`).
- Produces: `t(string $key, array $vars = []): string` — replaces `{name}` placeholders with the given values as plain text (it does not HTML-escape; templates wrap output in `e()` as they do today); Sinhala lookup order: DB override (`translations.si` not null) → `si.php` → `en.php`; unknown key: returns the key and, when `getenv('FC_I18N_STRICT') === '1'`, also appends `<!--i18n-missing:KEY-->` once per request to an output buffer callback.
- Produces: `tn(string $key, int $n, array $vars = []): string` — uses `KEY_one` when `$n === 1`, else `KEY_other`; `{n}` is available.
- Produces: `lang_url(string $lang): string` — the current path and query string with `lang` set (other parameters kept, POST requests link to the same URL as GET).
- Produces: `spec_name(array $specialty): string` — `name_si` when Sinhala and non-empty, else `name`.
- Changes: `fmt_date(string $ymd, string $format = 'l, j F Y')` maps `l D F M` to `day_N`, `day_short_N`, `month_N`, `month_short_N` keys in Sinhala; `fmt_time(string $hhmm)` returns `4.00 pm` in English and `ප.ව. 4.00` / `පෙ.ව. 9.00` in Sinhala (`am`/`pm` keys).
- Key naming: `area.thing` (e.g. `nav.doctors`, `home.h1`, `book.confirm`, `form.err.phone`, `status.full`). `en.php` is the source of truth for the list of keys.

- [ ] **Step 1:** Write `tests/i18n_test.php`: default is English; `?lang=si` makes `current_lang()` `'si'` and emits a `Set-Cookie: lang=si` header with `Max-Age=31536000; Path=/; SameSite=Lax` (check via `start_server()` + `Client`); a second request with only the cookie is Sinhala; `?lang=xx` is ignored; `t('nav.doctors')` is `"Doctors"` / `"වෛද්‍යවරුන්"`; a key present in `en.php` but absent from `si.php` returns the English text in Sinhala (Review Focus 5); a DB override in `translations` wins; `tn('doctors.count', 1)` → `"1 doctor"` and `tn('doctors.count', 3)` → `"3 doctors"`; `fmt_time('16:00')` → `"4.00 pm"` and in Sinhala `"ප.ව. 4.00"`; `fmt_date('2026-12-01', 'l, j F')` in Sinhala → `"අඟහරුවාදා, 1 දෙසැම්බර්"`; `lang_url('si')` on `/book.php?schedule=3&date=2026-12-01` keeps both parameters; an unknown key in strict mode returns the key and the page contains `<!--i18n-missing:` .
- [ ] **Step 2:** Run `php tests/run.php i18n` — expected FAIL.
- [ ] **Step 3:** Implement `includes/i18n.php` and seed `en.php`/`si.php` with navigation, dates (`day_0`…`day_6`, `day_short_0`…, `month_1`…`month_12`, `month_short_1`…), `am`/`pm`, and status words. `si.php` starts with a comment: "Sinhala written by the developer; the main admin reviews and corrects it in Admin → Translations."
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: add Sinhala/English language layer`.

### Task 4: Design system: fonts, CSS and UI helpers

**Files:**
- Create: `assets/fonts/fc-digits-400.woff2`, `fc-digits-700.woff2`, `fc-digits-800.woff2`, `assets/fonts/OFL-Inter.txt`, `assets/css/fc-base.css`, `assets/css/fc-components.css`, `assets/css/fc-pages.css` (empty shell), `includes/ui.php`, `tests/ui_test.php`
- Delete (at the end of Task 11, once no page links it): `assets/css/style.css`

**Interfaces:**
- Produces CSS custom properties: the Global Constraints colours, `--font: "FC Digits", "Atkinson Hyperlegible Next", "Noto Sans Sinhala", system-ui, sans-serif`, `--r-sm: 12px`, `--r-md: 16px`, `--r-lg: 20px`, `--s1…--s8` (4…64 px).
- Produces CSS components (class names later tasks use): `.btn` with `.btn--red` `.btn--ink` `.btn--line` `.btn--lg` (64 px) `.btn--sm` (44 px); `.field`, `.field__error`, `.field-row`; `.card`; `.chip` (`.is-on`); `.shield` (sizes `--s`); `.board` (`.board__row`, `.board__time`, `.board__tag--now|--next|--tonight|--book|--full|--off`); `.alert--error|--success|--info`; `.steps` (numbered step indicator); `.sheet` (full-screen menu); `.bottom-bar`; `.wrap`, `.section`, `.section--wash`; `.prose` (`overflow-wrap: anywhere`).
- Produces PHP: `icon(string $name, string $label = ''): string` (inline SVG; names: `calendar phone search chevron menu close check clock pin`; decorative unless `$label` given); `shield(array $doctor, string $size = 'md'): string` (photo via `photo_url(..., card: true)` or initials; replaces `doctor_avatar()`, which becomes a thin alias); `step_indicator(int $current): string` (steps `book.step1` Choose a time, `book.step2` Your details, `book.step3` Confirm; `aria-current="step"`).

- [ ] **Step 1:** Download the Inter digits subsets: `curl "https://fonts.googleapis.com/css2?family=Inter:wght@400;700;800&text=0123456789&display=swap"` with a desktop browser User-Agent, take the three `woff2` URLs from the response, save them as the three files above; add the SIL Open Font License text for Inter. In `fc-base.css` declare `@font-face { font-family: "FC Digits"; src: url(../fonts/fc-digits-400.woff2) format("woff2"); font-weight: 400; unicode-range: U+0030-0039; font-display: swap; }` and the 700/800 equivalents.
- [ ] **Step 2:** Write `tests/ui_test.php`: `icon('phone')` contains `<svg` and `aria-hidden="true"`; `icon('phone', 'Call')` contains `role="img"` and `aria-label="Call"`; `shield($doctorWithoutPhoto)` contains the initials; `step_indicator(2)` contains three `<li>` and exactly one `aria-current="step"`; an unknown icon name throws `InvalidArgumentException`.
- [ ] **Step 3:** Run `php tests/run.php ui` — expected FAIL.
- [ ] **Step 4:** Implement `includes/ui.php` and the two CSS files per the spec (§4.1–4.3). Check the digits: render `10.00 Rs. 4,500` in a scratch page with Playwright and confirm the zeros have no slash.
- [ ] **Step 5:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 6:** Commit: `feat: add redesign fonts, design system CSS and UI helpers`.

### Task 5: Header, menu sheet, footer and bottom bar

**Files:**
- Modify: `includes/header.php`, `includes/footer.php`, `assets/js/site.js`, `assets/css/fc-components.css`, `includes/lang/*.php`
- Create: `tests/layout_test.php`

**Interfaces:**
- Consumes: `t()`, `lang_url()`, `icon()`, CSS components from Task 4.
- Produces: header/footer used by every public page; `$active` keys `home doctors opd services health academy contact`; the menu button is a link to `#menu` that opens the `.sheet` with `:target` (works without JS); JS upgrades it to a toggle with `aria-expanded` and focus trapping, closes on Escape.

- [ ] **Step 1:** Write `tests/layout_test.php` (HTTP): the home page in English has nav links to `doctors.php`, `opd.php`, `services.php`, `health-checks.php`, `academy.php`, `contact.php`, a link with `lang=si` labelled `සිංහල`, a red "Channel a doctor" link to `doctors.php`, `<html lang="en">`, `hreflang="si"` alternate, the emergency number from settings, and an element `id="menu"`; in Sinhala `<html lang="si">` and the language link reads `English`; the footer contains `admin/login.php` and `portal/login.php`.
- [ ] **Step 2:** Run `php tests/run.php layout` — expected FAIL.
- [ ] **Step 3:** Rebuild header (one row, spec §5), menu sheet (main pages, secondary pages, emergency number), footer (phones, address, hours, page links, IHT line, sign-in links) and phone-only bottom bar ("Channel a doctor", "Emergency call"; content gets matching bottom padding). Link the three new CSS files; stop linking `style.css`.
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass. Screenshot the header and open menu at 390 and 1440 px, both languages, and compare with spec §4.5.
- [ ] **Step 5:** Commit: `feat: rebuild header, menu, footer and bottom bar`.

### Task 6: Home page and the "Today at F Care" board

**Files:**
- Modify: `index.php`, `includes/ui.php`, `assets/css/fc-pages.css`, `includes/lang/*.php`, `includes/post_card.php`
- Create: `tests/board_test.php`

**Interfaces:**
- Produces: `today_board(?int $now = null): array` → `['clinic_date' => 'Y-m-d', 'clinics_tomorrow' => bool, 'rows' => list<array{kind: 'now'|'next'|'tonight'|'clinic', time: ?string /*H:i*/, schedule: array, date: string, state: string, next: ?int}>]`. Order: every walk-in shift on duty at `$now` (`kind 'now'`, `time null`); the first walk-in shift starting later today (`'next'`); a walk-in overnight shift starting later today, if not already `'next'` (`'tonight'`); then channelling sessions on `clinic_date` that have not ended (`'clinic'`), by start time. When no clinic remains today, `clinic_date` is tomorrow and `clinics_tomorrow` is true. Shifts on leave are left out.

- [ ] **Step 1:** Write `tests/board_test.php` using the real seeded doctors (v4 data) and the demo doctor: Monday 2026-11-30 10:00 → first row `now` Dr. K.K.W. Perera, a `next` row for Dr. V.P. Gamage at 17:00, a `tonight` row for Dr. N.P. Wijesundara at 21:00; Monday 00:30 → `now` is Dr. Chinthaka Vipulanga (Sunday's night shift, Review Focus 4); Thursday 2026-12-03 10:00 → no `now` row; at 20:00 with no clinic left → `clinics_tomorrow` true; a leave entry for Dr. Gamage on that Monday removes his row.
- [ ] **Step 2:** Run `php tests/run.php board` — expected FAIL.
- [ ] **Step 3:** Implement `today_board()` on top of `sessions_on()`, `session_start_ts()`, `session_end_ts()`.
- [ ] **Step 4:** Rebuild `index.php` per spec §4.4–4.5 and §6: hero (`home.h1` "A doctor is here for you, day and night.", lead, search form to `doctors.php?q=`, actions), board (desktop right column; phone after the actions; heading `board.title` "Today at F Care"; "Tomorrow's clinics" note when `clinics_tomorrow`), home photo slot (§8a), our specialists (cards: `shield()`, specialty, next session or "Call to book", Book button), services as two plain lists (medical via `spec_name()`, general), health checks teaser (cheapest active package price), IHT band, About (photo or logo panel), latest three tips, Find us. Real numbers only (doctors, specialties, 24-hour OPD); the "15+ years" setting is no longer shown.
- [ ] **Step 5:** Run `php tests/run.php` — expected all pass. Screenshot home at 390/1440 in both languages; compare with spec and the approved mockups.
- [ ] **Step 6:** Commit: `feat: redesign home page with today board`.

### Task 7: Doctors directory

**Files:**
- Modify: `doctors.php`, `includes/doctor_card.php`, `includes/ui.php`, `assets/js/site.js`, `assets/css/fc-pages.css`, `includes/lang/*.php`
- Create: `tests/doctors_test.php`

**Interfaces:**
- Produces: `filter_doctors(array $doctors, string $q, ?int $specialtyId, bool $today, ?int $now = null): array` — `$q` matches doctor name or `spec_name()` case-insensitively; `$today` keeps doctors with a walk-in shift today or a channelling session today that has not ended. Each card carries `data-name`, `data-spec`, `data-today="1|0"` for the JS filter.

- [ ] **Step 1:** Write `tests/doctors_test.php`: `q=pradeep` → only Dr. Pradeep; `q=dental` → Dr. Kaushalya (and the demo doctor); Sinhala `q` matching a `name_si` works; `today` on Thursday 10:00 excludes Dr. K.K.W. Perera; HTTP `doctors.php?q=gamage` (no JS) lists only Dr. V.P. Gamage; an empty result shows "No doctors match" with a "Show all doctors" link.
- [ ] **Step 2:** Run `php tests/run.php doctors` — expected FAIL.
- [ ] **Step 3:** Implement `filter_doctors()`, the page (search box, specialty chips as links, "Available today" chip, cards with next session / "Call to book" / "Walk in to the OPD"), and the JS instant filter that updates the result count with `aria-live="polite"`.
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: redesign doctors directory with search and filters`.

### Task 8: Doctor profile

**Files:**
- Modify: `doctor.php`, `assets/css/fc-pages.css`, `includes/lang/*.php`
- Create: `tests/doctor_page_test.php`

**Interfaces:**
- Consumes: `upcoming_sessions()`, `shield()`, `t()`, `fmt_date()`.
- Produces: date chips linking to `book.php?doctor=ID&date=Y-m-d`; up to 14 days shown, then "See more dates" (`?more=1`) up to the booking window.

- [ ] **Step 1:** Write `tests/doctor_page_test.php` (HTTP): the demo doctor's page links to `book.php?doctor=<id>&date=` for today or tomorrow; shows at most 14 date chips without `more=1` and more with it; a walk-in doctor shows "No booking needed" and links to `opd.php`; a doctor with no sessions shows the phone number and "Call to book"; fee 0 shows "Ask at the counter for fees"; an unknown id returns 404.
- [ ] **Step 2:** Run `php tests/run.php doctor_page` — expected FAIL.
- [ ] **Step 3:** Rebuild the page per spec §6.
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: redesign doctor profile with date chips`.

### Task 9: One-flow booking, confirmation, calendar and My booking

**Files:**
- Modify: `book.php`, `booking.php`, `check.php`, `includes/appointment_ticket.php`, `assets/js/site.js`, `assets/css/fc-pages.css`, `includes/lang/*.php`, `includes/functions.php` (`validate_patient()` messages via `t()`)
- Create: `ics.php`, `tests/booking_test.php`

**Interfaces:**
- Produces: `book.php?doctor=ID[&date=Y-m-d]` = step 1 (dates with open sessions, then sessions on the chosen date, default the first open date); `book.php?schedule=S&date=D` = step 2 (details form, `action=review`); POST `action=review` with valid input renders step 3 (summary: doctor, date, session, number, estimated time, fees; hidden fields; "Confirm booking" posts `action=confirm`; "Edit details" posts back to step 2 with the values); POST `action=confirm` re-validates and calls `book_appointment()`, then redirects to `booking.php?ref=…&new=1`. A POST with no `action` is treated as `review`.
- Produces: `ics.php?ref=REF` — only for refs in `$_SESSION['my_refs']` (else redirect to `check.php`); `Content-Type: text/calendar; charset=utf-8`; `DTSTART;TZID=Asia/Colombo` at the estimated time, `DTEND` +30 min, `SUMMARY` "Appointment No. N, DOCTOR", `LOCATION` hospital address, text escaped per RFC 5545.

- [ ] **Step 1:** Write `tests/booking_test.php` (HTTP): step 1 for the demo doctor lists sessions; step 2 shows `step_indicator(2)`; POST `review` with valid data creates **no** appointment and shows "Confirm booking"; POST `review` with phone `123` shows the phone error and keeps the name; POST `confirm` creates exactly one appointment and redirects to `booking.php`; a tampered hidden `date` on confirm is re-checked (invalid date → error, nothing booked); filling the session to `max_patients` between review and confirm shows "This session just filled up…" on step 2 with details kept and a link to step 1, nothing booked (Review Focus 2); a walk-in doctor's schedule returns the walk-in message; the old one-step POST to `book.php?schedule=&date=` with `agree=1` and no `action` lands on review, not booked; `ics.php` returns a valid VCALENDAR for the new ref and redirects for an unknown ref; the existing race test (32 simultaneous `book_appointment()` calls on a 25-place session → exactly 25 bookings, numbers 1–25) still passes; cancel in `check.php` still works with ref + phone.
- [ ] **Step 2:** Run `php tests/run.php booking` — expected FAIL.
- [ ] **Step 3:** Implement the flow, the phone summary bar (`.bottom-bar` variant showing doctor, date and number; hidden when the details form is focused on small screens), the confirmation page (large number, reference, estimated time, fees, "Add to calendar", "Print or save as PDF"), `ics.php`, and the restyled My booking page. All copy through `t()`.
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: one-flow booking with review step and calendar download`.

### Task 10: OPD, department and timetable pages

**Files:**
- Modify: `specialty.php`, `opd.php`, `timetable.php`, `assets/css/fc-pages.css`, `includes/lang/*.php`
- Create: `tests/opd_test.php`

- [ ] **Step 1:** Write `tests/opd_test.php` (HTTP): `opd.php` shows an "On duty now" or "No OPD doctor on duty right now" card, the weekly roster with all seven days starting with today on phones (`data-today` order attribute), and "No booking needed"; a department page lists its doctors with next session and the contact card; a department with a banner photo renders it with `alt=""` and a dark gradient class; `timetable.php` renders a day-by-day list (`.tt-days`) as well as the wide table (`.tt-table`), with CSS showing the right one per width.
- [ ] **Step 2:** Run `php tests/run.php opd` — expected FAIL.
- [ ] **Step 3:** Rebuild the three pages per spec §6.
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: redesign OPD, department and timetable pages`.

### Task 11: Remaining public pages and forms

**Files:**
- Modify: `services.php`, `health-checks.php`, `careers.php`, `contact.php`, `academy.php`, `page.php`, `news.php`, `post.php`, `includes/not_found.php`, `includes/forms.php` (labels, errors, consent via `t()`), `includes/post_card.php`, `assets/css/fc-pages.css`, `includes/lang/*.php`
- Delete: `assets/css/style.css`
- Create: `tests/pages_test.php`

- [ ] **Step 1:** Write `tests/pages_test.php` (HTTP): each page returns 200 in both languages; each form still stores its enquiry (contact, feedback, health check, job with PDF, course) and rejects missing consent with the translated message; the IHT page uses the IHT colour class; `post.php` with a YouTube link embeds `youtube-nocookie.com`; unknown `page.php?slug=` and `post.php?id=` return 404 with the new 404 layout; no page links `assets/css/style.css`.
- [ ] **Step 2:** Run `php tests/run.php pages` — expected FAIL.
- [ ] **Step 3:** Rebuild the pages on the new system; photos per spec §8a (course, article, page banner).
- [ ] **Step 4:** Run `php tests/run.php` — expected all pass.
- [ ] **Step 5:** Commit: `feat: redesign remaining public pages and forms`.

### Task 12: Sinhala names for specialties

**Files:**
- Modify: `admin/specialties.php`, `admin/specialty_edit.php`, `includes/lang/si.php`
- Create: `tests/specialty_si_test.php`

- [ ] **Step 1:** Write `tests/specialty_si_test.php`: the department page editor saves `name_si`; in Sinhala the home services list, doctor cards and department heading show it; with `name_si` empty they show the English name.
- [ ] **Step 2:** Run — expected FAIL. **Step 3:** Add a "Sinhala name" field. Prefill the four seeded specialties in migration v8 only where `name_si` is empty: OPD → `OPD`, Ultrasound Scan → `අල්ට්‍රා සවුන්ඩ් ස්කෑන්`, Obstetrician & Gynaecologist → `ප්‍රසව හා නාරිවේද`, Dental Surgeon → `දන්ත ශල්‍ය`. **Step 4:** Run `php tests/run.php` — all pass. **Step 5:** Commit: `feat: Sinhala specialty names`.

### Task 13: Admin Translations page

**Files:**
- Create: `admin/translations.php`, `tests/translations_test.php`
- Modify: `admin/_layout.php` (Settings group: "Translations", main admin only)

**Interfaces:**
- Consumes: `translations` table (Task 2), `en.php`/`si.php` (Task 3), `require_main()`.
- Produces: a table of every `en.php` key: key, English, current Sinhala (override or default), status "Not reviewed" / "Reviewed" / "Changed"; search box (`q` matches key, English or Sinhala); filter "Not reviewed only"; per row: save (stores `si`, `reviewed=1`), "Mark as reviewed" (stores `reviewed=1`, `si` unchanged), "Reset to default" (deletes the row). Shows "N of M texts reviewed".

- [ ] **Step 1:** Write `tests/translations_test.php` (HTTP): staff is redirected with "Only the main admin can open that page."; the main admin sees `nav.doctors`; saving a new Sinhala value changes the public Sinhala page; "Reset to default" restores the file text; the reviewed counter goes up; HTML in a saved value is shown escaped on the public page; CSRF is required.
- [ ] **Step 2:** Run — expected FAIL. **Step 3:** Implement. **Step 4:** Run `php tests/run.php` — all pass. **Step 5:** Commit: `feat: admin translations page for Sinhala review`.

### Task 14: Automated quality sweeps and CI

**Files:**
- Create: `tools/check-pages.php`, `tools/ui-check.js`, `tools/package.json` (devDependency `axe-core`), `tools/.gitignore` (`node_modules/`, `out/`)
- Modify: `.github/workflows/preview.yml` (job `checks`: setup-php 8.3 with `pdo_sqlite, gd, curl, mbstring`; `php tests/run.php`; `php tools/check-pages.php`), `README.md` (how to run the checks)

**Interfaces:**
- Produces: `php tools/check-pages.php [--list]` — fresh DB with `seed_sample_data()`, `FC_I18N_STRICT=1`; visits every public page (fixed list plus links found on pages) in English and `?lang=si`, every admin page as the main admin, every portal page as the demo doctor; fails on: unexpected status, `Warning:|Notice:|Fatal error|Deprecated:` in the body, `i18n-missing`, internal links returning 404, `<img>` without `alt`, and (Sinhala pages) any `en.php` value of three or more words appearing verbatim unless it is identical in `si.php`. `--list` prints the URL list as JSON for `ui-check.js`. Exit code 1 on failure with one line per problem.
- Produces: `node tools/ui-check.js` — starts the PHP server like `check-pages.php`, then for public pages at 320/390/768/1280/1440 px (both languages) and admin/portal pages at 390/1440 px: fails on horizontal overflow, axe-core `serious`/`critical` violations (tags `wcag2a wcag2aa wcag21aa wcag22aa`), public links/buttons/inputs under 44 × 44 px (links inside `p` or `li` running text excepted), missing focus ring (focus each control and compare outline); with JavaScript disabled, completes a booking, a doctor search and opens the menu; saves screenshots of every public page at 390 and 1440 in both languages to `tools/out/`.

- [ ] **Step 1:** Implement `check-pages.php`; run it — fix every reported problem in the templates and strings until it exits 0.
- [ ] **Step 2:** `cd tools && npm install`; implement `ui-check.js`; run it — fix every reported problem until it exits 0.
- [ ] **Step 3:** Review every screenshot in `tools/out/` against the spec (§4–§6, §8a) and the approved mockups; fix and re-run both sweeps.
- [ ] **Step 4:** Add the CI job; push; confirm the `checks` job passes on GitHub.
- [ ] **Step 5:** Commit: `test: add page and browser quality sweeps, run checks in CI`.

### Task 15: Preview in both languages and finish

**Files:**
- Modify: `tools/build-preview.php` (pages also built with `?lang=si` into `si/`; language links map between `x.html` and `si/x.html`; admin and portal stay English), `README.md` (redesign, languages, Translations page, photos)

- [ ] **Step 1:** Extend the preview builder; build it; assert zero unmapped `.php` links, zero `127.0.0.1` addresses, and that `si/index.html` has `<html lang="si">` and links back to `../index.html`.
- [ ] **Step 2:** Run the full verification: `php tests/run.php`, `php tools/check-pages.php`, `node tools/ui-check.js`, the preview build, and the database upgrade test from every earlier version (1–7) — all must pass; paste the summaries into the pull request.
- [ ] **Step 3:** Commit: `feat: build the github.io preview in English and Sinhala`; push; open the draft pull request with the verification summaries and screenshots.
