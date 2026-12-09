# Care Hospital Redesign v3 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign every public page of Care Hospital with a new visual system and motion layer, open the home page with a server-rendered 24-hour dial, and replace initials avatars with cartoon doctor images that staff choose.

**Architecture:**
- The work stays in the existing PHP pages, `includes/` helpers and the three public stylesheets (`fc-base.css` for tokens, `fc-components.css`, `fc-pages.css`), plus `assets/js/site.js`.
- New server-side pieces:
  - migration v11 for `doctors.avatar`;
  - `shield()` rendering the cartoon;
  - `dial_svg()` for the home hero.
- Motion is CSS first (transitions, scroll-driven animations inside `@supports`). JS is used only for the dial intro, the carousel buttons and the sticky-header fallback.

**Tech Stack:** PHP 8, SQLite, vanilla CSS/JS, Playwright sweeps (`tools/ui-check.js`, `tools/interaction-audit.js`).

**Spec:** `docs/superpowers/specs/2026-12-07-care-hospital-redesign-v3-design.md`

## Global Constraints

- **Language:** bilingual en/si. Every new string goes in both `includes/lang/en.php` and `includes/lang/si.php` with matching placeholders.
- **Fonts:** Bricolage Grotesque is for English display text and digits only. Sinhala keeps `var(--font)`.
- **Motion timing:**
  - Motion tokens are `--dur-1/2/3` (120/200/320 ms) and `--ease-out`.
  - The dial intro may run up to 1200 ms total, once per page load.
  - Only the pulse dot loops.
- **Reduced motion:** the global rule (`animation: none !important; transition: none !important`) stays. JS animations check `matchMedia('(prefers-reduced-motion: reduce)')` using the existing helper in site.js.
- **Buttons and taps:**
  - No transform or filter on `.btn`; press feedback stays an inset shadow.
  - No cross-page View Transitions.
  - Nothing may delay or swallow a tap on Book, Confirm or Channel.
- **Visibility:** content is visible without JS, in print and where a feature is unsupported. Any reveal starts from the final visible state as the default.
- **Weight:** public JS stays under 25 KB gzip (the `jsWeight` check in ui-check). No phone image is over 200 KB.
- **No new dependencies.**
- **Unchanged behaviour:** the booking flow, the board feed, admin/portal behaviour and their markup hooks stay as they are, except where a task says otherwise. Existing tests pin them.
- **Sweeps:** every task runs `php tests/run.php`, `php tools/check-pages.php`, `node tools/ui-check.js` and `node tools/interaction-audit.js --fresh --axe`, all at 0 failures.
- **Repo hygiene:**
  - tests/ and tools/ PHP files keep the CLI guard on line 2;
  - never commit `uploads/site/*`, `tools/out`, `node_modules` or `.superpowers`.
- **Palette** (spec §6):
  - red `#D3121B`, ink `#0F2557`, night `#0A1A44`, amber `#FFC94A`, green `#0E7A4D`, paper `#FFFFFF`;
  - new `--mist: #F3F6FB`;
  - red only for Channel, Book and emergency.
- **Radii** (spec §6): `--r-panel: 28px` (dial, ticket, night bands), `--r-card: 18px`, `--r-pill: 999px`.
- **Type** (spec §6): h1 up to 72px desktop / 44px phone, h2 30–44px, headings tracked `-0.025em`, body 18px with line-height 1.5 and measure ≤ 40rem.
- **Anti-template rules:**
  - no ALL-CAPS eyebrows, no single-word colour accents in headlines, no stat counters, no decorative gradient washes;
  - only grouped items (tiles, doctor cards, service rows, post cards) animate on scroll;
  - headings and text blocks never animate on scroll.

## Review Focus

1. **A day with no specialist sessions, or the preview's fixed clock.** The dial must still render the OPD ring and hand, with a label that says no specialist sessions today, never a broken or empty SVG (Task 3 test).
2. **A session crossing midnight, or one ending exactly at 24:00.** Its arc must not draw backwards or around the whole ring (Task 3 test).
3. **An unknown `avatar` value in the database.** This can come from an older row, a manual edit or a crafted POST. `shield()` must fall back to `coat`, and admin must refuse the value with a field error (Task 1 test).
4. **The carousel with keyboard only and with one doctor.** Tab must reach every card's links. The prev/next buttons must be disabled at the ends, and hidden when everything fits (Task 4 ui-check).
5. **The sticky header on Sinhala pages at 320px.** It must not overlap or clip the language switch or the menu button, and anchor links (`#form-…`, `#menu`) must not land under it (Task 2 ui-check, with `scroll-margin-top`).

---

### Task 1: Cartoon doctor avatars

**Files:**
- Modify:
  - `includes/db.php` (add `db_migrate_v11`, register it after v10)
  - `includes/ui.php:41-57` (`shield()`)
  - `admin/doctor_edit.php`
  - `portal/profile.php`
  - `includes/lang/en.php`, `includes/lang/si.php`
  - `assets/css/fc-components.css` (`.shield--cartoon`)
  - `assets/css/admin.css` (the picker)
- Uses existing: `assets/img/avatars/doctor-{male,female,coat}.webp` (already committed)
- Test: `tests/migration_test.php`, `tests/ui_test.php`, `tests/regression_roles_test.php` (or the existing admin doctor test file)

**Interfaces:**
- Produces:
  - `const DOCTOR_AVATARS = ['male', 'female', 'coat'];` in `includes/ui.php`
  - `shield(array $doctor, string $size = 'md'): string` (unchanged signature)
  - `doctor_avatar_url(array $doctor): string`, which returns the photo URL or `assets/img/avatars/doctor-<avatar>.webp` via `base_url()`

- [ ] **Step 1: Write the failing tests**
  - In `tests/migration_test.php`, `test('v11 adds doctors.avatar defaulting to coat', …)`: after migrating, `pragma table_info(doctors)` has `avatar` with default `'coat'`, and every existing row reads `coat`.
  - In `tests/ui_test.php`, `test('shield: photo wins, else the chosen cartoon, unknown falls back to coat', …)`:
    - a doctor with a photo gives `shield--photo`;
    - `['avatar'=>'female']` gives an `<img` whose `src` ends in `avatars/doctor-female.webp`, with `alt=""` and class `shield--cartoon`;
    - `['avatar'=>'robot']` gives `doctor-coat.webp`;
    - no output contains `shield--initials`.
  - Admin test: posting `avatar=female` to `admin/doctor_edit.php` stores `female`. Posting `avatar=robot` shows a field error and stores nothing. Portal `profile.php` gets the same pair.
- [ ] **Step 2: Run** `php tests/run.php migration` and `php tests/run.php ui`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - `db_migrate_v11(PDO $pdo): void`: `ALTER TABLE doctors ADD COLUMN avatar TEXT NOT NULL DEFAULT 'coat'`. Follow v10's pattern and the schema-version bump.
  - `shield()`: drop the initials branch and render the cartoon `<img>` with `loading="lazy" decoding="async" width/height`. Keep `initials()`, which username generation uses.
  - Admin and portal: a fieldset titled en "Picture when there is no photo", si "ඡායාරූපයක් නැති විට පෙන්වන රූපය". It has three radios, each with its image and a label: en "Male doctor" / "Female doctor" / "White coat", si "පිරිමි වෛද්‍යවරයා" / "කාන්තා වෛද්‍යවරිය" / "සුදු කබාය". Validate with `in_array($v, DOCTOR_AVATARS, true)`.
  - Seed and fixtures: all doctors stay `coat`. Guess no gender.
- [ ] **Step 4: Run all sweeps.** Expected: 0 failures. Update any test that pinned `shield--initials` to the cartoon.
- [ ] **Step 5: Commit** "feat: cartoon doctor pictures instead of initials, chosen in admin".

### Task 2: Visual system and shell (tokens, type, header, footer)

**Files:**
- Modify:
  - `assets/css/fc-base.css` (tokens, type scale)
  - `assets/css/fc-components.css` (buttons, chips, cards, header, footer, bottom bar, menu sheet)
  - `includes/header.php`
  - `includes/footer.php`
  - `assets/js/site.js` (sticky fallback)
- Test: `tests/layout_test.php`, `tools/ui-check.js`

**Interfaces:**
- Produces:
  - tokens `--mist`, `--r-panel`, `--r-card`, `--r-pill`, `--shadow-raise` (a two-layer shadow tinted with `--ink`);
  - the `.site-header.is-compact` state;
  - a `<div class="header-sentinel" aria-hidden="true">` placed right after the header;
  - section modifiers `.section--mist` and `.section--night` (replacing `.section--wash`; keep `.section--wash` as an alias until Task 6 removes its last use).

- [ ] **Step 1: Write the failing checks**
  - layout_test: the header HTML contains `header-sentinel`.
  - ui-check:
    - (a) after `scrollTo(0, 200)` the header has `is-compact`, its height is ≤ 64px, and `position` is `sticky`;
    - (b) at 320px on `si/index` the language switch and the menu button bounding boxes don't overlap and sit inside the viewport;
    - (c) after navigating to `contact.php#form-contact`, the form's top is below the header's bottom (`scroll-margin-top`);
    - (d) under reduced motion the header changes state with no transition.
- [ ] **Step 2: Run** them. Expected: FAIL.
- [ ] **Step 3: Implement**
  - The spec §6 tokens and type scale.
  - The header becomes `position: sticky; top: 0`. The compact state comes from an IntersectionObserver on the sentinel toggling `is-compact`. CSS animates height and shadow over `--dur-2`.
  - Set `html { scroll-padding-top: <compact header height> }`.
  - Restyle cards (`--r-card`, `--shadow-raise` only on interactive cards), chips (pill), the footer (night) and the bottom bar.
  - Page-load intro on the home page only: the h1 lines fade and rise 12px, staggered by 60ms, using CSS `@keyframes` gated by `prefers-reduced-motion: no-preference`. They run once and end visible.
- [ ] **Step 4: Run all sweeps.** Expected: 0 failures.
- [ ] **Step 5: Commit** "feat: new visual system, sticky compact header, new footer".

### Task 3: The 24-hour dial (home hero)

**Files:**
- Create: `includes/dial.php`
- Modify:
  - `index.php` (hero section)
  - `assets/css/fc-pages.css`
  - `assets/js/site.js` (intro)
  - lang files
  - `tools/build-preview.php` (only if it needs to know about the dial; check first)
- Test: `tests/dial_test.php` (new, with the CLI guard on line 2), `tools/ui-check.js`

**Interfaces:**
- Consumes:
  - `today_board(?int $now = null): array` (includes/ui.php)
  - the schedules data that `today_board()` and `doctors_available_today()` already read
- Produces:
  - `dial_data(int $now): array`, returning `['now' => 'H:i', 'opd' => bool, 'sessions' => [['doctor' => string, 'from' => 'H:i', 'to' => 'H:i'], …], 'count' => int]`. Sessions are today's specialist sessions in start order; `count` is the number of distinct doctors today.
  - `dial_svg(array $data): string`, a self-contained `<svg viewBox="0 0 320 320" role="img" aria-label="…">`.
  - `dial_angle(string $hm): float`, where degrees clockwise from top = minutes / 1440 × 360.

- [ ] **Step 1: Write the failing tests** in `tests/dial_test.php`:
  - `dial_angle('00:00') == 0.0`, `dial_angle('06:00') == 90.0`, `dial_angle('18:30') == 277.5`.
  - `dial_svg` of a day with OPD and sessions 16:00–20:00 and 17:00–19:00:
    - contains 2 elements with class `dial__arc`;
    - contains 1 `dial__opd` and 1 `dial__hand`;
    - the hand has `transform="rotate(<angle> 160 160)"` for the given now;
    - the `aria-label` names both times in the site's time format.
  - Review Focus 1: a day with no sessions renders `dial__opd` and `dial__hand`, 0 arcs, and an aria-label containing the "no specialist sessions today" string.
  - Review Focus 2: a session `22:00–24:00` produces an arc whose sweep is 30°. A session whose `to` is earlier than `from` (crossing midnight) is clipped at 24:00 and never sweeps more than the minutes it covers.
- [ ] **Step 2: Run** `php tests/run.php dial`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - SVG geometry:
    - outer ring radius 140 with hour ticks every hour and labels at 00, 06, 12 and 18;
    - OPD ring radius 128, green, a full circle when `opd` is true;
    - session arcs on radius 108 in amber, using `<path d="M … A …">` with the large-arc flag set when the sweep is over 180°;
    - a hand from the centre to radius 120;
    - a centre readout with the time now (Bricolage digits) and "N doctors today" (en "{n} doctors today", si "අද වෛද්‍යවරුන් {n}").
  - Final positions are the markup default.
  - Intro in site.js: when motion is allowed, add `is-intro` to `.dial`:
    - CSS sets arcs `stroke-dasharray/dashoffset` to drawn-out and transitions them in over 900ms, staggered 80ms via `--i`;
    - the hand animates from `rotate(0)` to its angle over 1200ms with `--ease-out` (Web Animations API on the hand group);
    - remove `is-intro` when done.
  - Hero layout: night panel (`--r-panel`). On desktop, text and search on the left and the dial on the right. On phones, the dial goes below the search at max 320px.
  - The board follows directly after the hero.
- [ ] **Step 4: Run all sweeps.** Add these ui-checks:
  - without JS, the dial and hand are present at the final angle;
  - under reduced motion, no animation runs on `.dial`;
  - the dial's `aria-label` is non-empty in en and si.
- [ ] **Step 5: Commit** "feat: home opens with a live 24-hour dial of today".

### Task 4: Home sections (specialty tiles, doctor carousel, OPD band, rhythm, scroll arrival)

**Files:**
- Modify:
  - `index.php`
  - `includes/doctor_card.php`, or create `includes/doctor_tile.php` for the carousel card if the row markup can't serve both (directory rows stay until Task 5)
  - `assets/css/fc-pages.css`, `assets/css/fc-components.css`
  - `assets/js/site.js` (carousel buttons)
  - lang files
- Test: `tests/layout_test.php` or `tests/pages_test.php`, `tools/ui-check.js`

**Interfaces:**
- Consumes:
  - `shield()` (Task 1)
  - `doctor_today_state(int $doctorId, int $now): ?array` (returns `['state'=>'seen'|'starts'|'in_session'|'full','n'=>?int,'time'=>?string]`)
  - tokens from Task 2
- Produces:
  - `.carousel[data-carousel]` > `.carousel__track` (scroll-snap) > `.doc-tile` items, plus `button.carousel__prev/.carousel__next` with `aria-controls`;
  - `.spec-tile` grid;
  - the CSS class `.arrive` for grouped items that animate on scroll.

- [ ] **Step 1: Write the failing tests**
  - PHP: the home HTML has `class="carousel"` containing one `doc-tile` per active channelling doctor, and a `spec-tile` per specialty that has at least one active doctor, each with its doctor count text.
  - ui-check:
    - (a) clicking `.carousel__next` scrolls the track by one tile width, ±8px;
    - (b) at the start `.carousel__prev` is `disabled`, and at the end `.carousel__next` is `disabled`;
    - (c) when all tiles fit, both buttons are hidden;
    - (d) tabbing from the section heading reaches every tile's Book link in order;
    - (e) under reduced motion, or without `animation-timeline` support, every `.arrive` element has computed opacity 1 at load;
    - (f) no heading has the class `arrive`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** in the spec §7 order:
  1. hero
  2. board
  3. specialty tiles
  4. doctor carousel
  5. 24-hour OPD band (night), with "OPD open 24 hours", today's duty doctor from the board's OPD row, and the walk-in note
  6. services
  7. IHT
  8. about
  9. photos & videos
  10. tips
  11. find us

  Details:
  - **Carousel:**
    - CSS `scroll-snap-type: x mandatory` with `overscroll-behavior-x: contain`;
    - each tile has a large avatar (`shield(..., 'lg')`), name, specialty, a state line from `doctor_today_state`, and a Book link (`.btn--red`);
    - hovering or focusing the tile tilts its avatar by 4° and lifts it 2px over `--dur-2` (the avatar wrapper, never `.btn`);
    - JS: the buttons call `track.scrollBy({left: ±tileWidth, behavior: smooth|auto by motion})`, and a scroll listener updates `disabled`.
  - **Specialty tiles:** card hover lift of 2px and an inset press, linking to `specialty.php?id=`.
  - **`.arrive`:**
    ```css
    @supports (animation-timeline: view()) { @media (prefers-reduced-motion: no-preference) {
      .arrive { animation: fc-arrive linear both; animation-timeline: view(); animation-range: entry 0% entry 40%; } } }
    @keyframes fc-arrive { from { opacity: .001; transform: translateY(16px); } }
    ```
    Apply it only to spec tiles, doc tiles, service rows and post cards.
  - New strings: en "Channel by specialty", si "විශේෂඥතාව අනුව චැනල් කරන්න"; en "Our doctors", si "අපගේ වෛද්‍යවරු"; en "All doctors", si "සියලුම වෛද්‍යවරු"; en "{n} doctors", si "වෛද්‍යවරුන් {n}"; carousel buttons en "Previous doctors" / "Next doctors", si "පෙර වෛද්‍යවරු" / "ඊළඟ වෛද්‍යවරු". Reuse existing keys where they already exist.
- [ ] **Step 4: Run all sweeps.**
- [ ] **Step 5: Commit** "feat: home redesign with specialty tiles, doctor carousel and the OPD band".

### Task 5: Doctors directory cards and the doctor profile

**Files:**
- Modify:
  - `doctors.php`
  - `includes/doctor_card.php` (row → card)
  - `doctor.php`
  - `specialty.php`, `opd.php` (wherever they include doctor_card)
  - `assets/css/fc-pages.css`
  - `assets/js/site.js`: only if the Task-4 FLIP filter code needs selector updates
- Test: `tests/doctors_test.php`, `tests/doctor_page_test.php`, `tests/opd_test.php`, `tools/ui-check.js`

**Interfaces:**
- Consumes: `shield()`, `doctor_today_state()`, the existing filter's markup hooks (keep its data attributes), and Task 4's `.arrive`.
- Produces: `.doc-card` (the directory card) and `.doc-hero` (the profile header band).

- [ ] **Step 1: Update and add tests.**
  - The directory shows one `doc-card` per doctor, each with the cartoon or photo, name, specialty, today's state line and Book link.
  - The filter still hides and shows cards, and the FLIP check in ui-check passes against `.doc-card`.
  - The profile has `doc-hero` with an `lg` shield, h1 name, specialty, qualifications and fee, then the sessions list where each row has a Book link to `book.php?doctor=…&date=…`.
  - Keep every existing assertion about state lines and Next lines; only change selectors.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement**
  - Directory grid: 1 column on phones, 2 from 40rem, 3 from 64rem.
  - Cards use `--r-card`, a hover lift and the avatar tilt (same rule as Task 4, shared CSS).
  - Profile: a mist band, avatar 240px on desktop and 160px on phones, and sessions as day rows.
  - Specialty and OPD pages reuse `.doc-card`.
- [ ] **Step 4: Run all sweeps.**
- [ ] **Step 5: Commit** "feat: doctor cards and a new doctor profile".

### Task 6: Every other public page in the new system

**Files:**
- Modify:
  - `services.php`, `timetable.php`, `careers.php`, `academy.php`, `contact.php`, `news.php`, `post.php`, `page.php`, `gallery.php`, `check.php`, `book.php`, `booking.php`
  - `assets/css/fc-pages.css`, `assets/css/fc-components.css`
- Test: `tools/ui-check.js`, `tools/check-pages.php`, and the existing page tests

**Interfaces:**
- Consumes: Task 2 tokens and section modifiers, `.arrive`, `.doc-card`.
- Produces: no remaining use of `.section--wash` (remove the alias); no remaining `shield--initials` CSS.

- [ ] **Step 1: Add the ui-check.** On every public page in en and si at 390px, at least one `.section--mist` or `.section--night` exists or the page is a form flow, and no element uses a `border-radius` outside {0, 8px for inputs, 18px, 28px, 999px} (a whitelist check on cards, panels and chips). Run it. Expected: FAIL on the old pages.
- [ ] **Step 2: Implement**
  - Apply the page header pattern: breadcrumb, h1, lead on mist.
  - Section rhythm, card and chip styles, and `.arrive` on grouped lists only (vacancies, courses, news cards, gallery tiles, service rows).
  - **Book and booking:** tokens and spacing only. Their markup hooks (`.date-chips[data-indicator]`, `.slot[data-expand]`, `form[data-progress]`, `.ticket`, `.token-num`) and motion are unchanged; their existing ui-check flows must pass untouched.
- [ ] **Step 3: Run all sweeps.**
- [ ] **Step 4: Commit** "feat: every public page in the new design".

### Task 7: Motion audit, weight, preview and docs

**Files:**
- Modify:
  - `tools/interaction-audit.js` (only if new motion needs allow-listing: scroll-driven `.arrive`, the dial intro)
  - `tools/ui-check.js`
  - `README.md` (a short "Design" note and "Doctor pictures" admin note)
- Test: all sweeps

- [ ] **Step 1: Verify the motion inventory under reduced motion.** It is: dial intro, header compact, `.arrive`, avatar tilt, tile lift, carousel smooth scroll, the h1 intro, plus the earlier ones (board roll, FLIP, date strip, slots, summary bar, ticket flip, accordions, pulse). Each must be off or instant, with the pulse as the only loop. Add any missing audit assertion.
- [ ] **Step 2: Check weight.** `jsWeight` is under 25KB, and the three avatar files are each under 10KB.
- [ ] **Step 3: Build the preview into a fresh directory.** Grep it for `shield--initials` (expect none) and `F Care` (expect only the SMS sender field), and confirm that `assets/img/avatars/*.webp` are copied.
- [ ] **Step 4: Add the README notes:** where staff choose a doctor's picture, and that an uploaded photo replaces the cartoon.
- [ ] **Step 5: Run all sweeps and commit** "chore: motion audit, weight and docs for redesign v3".
