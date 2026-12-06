# Care Hospital Signature Design Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rename the site to Care Hospital and give it a distinct identity: a token motif carried by a live token board, row-based lists, motion that answers taps, and a token-ticket booking. Add photos and videos that staff manage themselves.

**Architecture:** Extend the existing PHP pages, `assets/css/fc-*.css` and `assets/js/site.js`. No framework and no build step. Ideas from 21st.dev components are ported by hand to vanilla JS/CSS on the site's tokens. Two DB migrations: v9 for the name, v10 for the `media` table.

**Tech Stack:** PHP 8 + PDO (SQLite or MySQL), vanilla CSS/JS, the test harness `php tests/run.php [filter]`, and the sweeps `php tools/check-pages.php`, `node tools/ui-check.js` and `node tools/interaction-audit.js --fresh --axe`.

**Spec:** `docs/superpowers/specs/2026-12-06-care-hospital-signature-design.md` (§11 builder answers and §12 photos and videos addendum). It builds on `docs/superpowers/specs/2026-11-29-redesign-design.md` §4, §8 and §10.

## Global Constraints

- **Name:** "Care Hospital" in all visitor- and staff-facing text. Never "F Care". The logo image is unchanged and its alt text is "Care Hospital". The SMS sender ID value is left as stored.
- **Banned:** React and Node at runtime, any animation library, cross-page View Transitions, and a `transform` on `.btn` or on any element containing a stretched-link tap cover (`.slot__book::after`).
- **Public JS weight:** `site.js` plus any new public JS and inline scripts must be under **25 KB gzip** in total. `admin.js` is excluded.
- **Fonts:** at most one new family, **Bricolage Grotesque**, self-hosted as WOFF2 (Latin plus digits subset, weights 700–800), with `OFL-Bricolage.txt` alongside. `fc-digits`, Atkinson and Noto Sans Sinhala are unchanged.
- **Motion:**
  - Animate only `transform` and `opacity`. The exceptions are the FLIP list (transform) and the accordion height.
  - Durations are 120–320 ms. Tokens: `--dur-1: 120ms; --dur-2: 200ms; --dur-3: 320ms; --ease-out: cubic-bezier(.2,.8,.2,1)`.
  - Nothing loops except the live pulse dot.
  - `prefers-reduced-motion: reduce` makes every change instant.
- **No generic tells:** no fade-up on sections (the scroll reveal is removed), no ALL-CAPS eyebrow labels, no "→" glued to buttons, no "A · B · C" meta strings, and no gradient washes.
- **Quality bar (§10):**
  - 44px taps; status never shown by colour alone; WCAG AA contrast; no sideways scroll at 320px;
  - Sinhala line-height of at least 1.6;
  - all content visible and booking working without JS; prints cleanly.
- **Images:** every image is 200 KB or less. Video bytes never load until the person taps.
- **Every new user-visible string** gets English and Sinhala in `includes/lang/en.php` and `si.php`.
- **Hygiene:**
  - tests/ and tools/ PHP files keep the CLI guard on line 2;
  - commits end with the two trailer lines given in the dispatch;
  - never commit `.superpowers`, `tools/out`, `node_modules` or `uploads/site/*`.
- **21st.dev:**
  - Fetch with `mcp__21st__get_component` when available. Port the structure and behaviour, never the visual style.
  - Credit each one with a one-line comment: `// adapted from 21st.dev: <url>`.
  - If the tool is unavailable or out of quota, implement from the spec's description and say so in the report.

## Review Focus

1. **Board with no desk data:** a running clinic where nobody has marked Completed must show "In session", never "Seen up to No. 0" (Task 3 test).
2. **Board refresh on the static preview:** with no `board_feed.php`, the JS stops after one failed fetch. No error is shown, and the server-rendered numbers stay (Task 3 ui-check).
3. **Booking double-tap:** the progress state on Confirm must not submit twice or break the single-use token. A second POST with the same token still shows the existing "already used" path (Task 5 test).
4. **Video link input:** a URL outside the allow-list (`youtube.com`, `youtu.be`, `m.youtube.com`, `facebook.com`, `fb.watch`), a `javascript:` URL, or a YouTube URL with no id must be rejected with a field error and nothing stored (Task 8 test).
5. **Uploaded video spoofing:** a `.mp4` whose MIME type is not `video/mp4` or `video/webm`, or a file over the limit, must be refused, and the temporary file must not be kept (Task 8 test).

---

### Task 1: Rename to Care Hospital

**Files:**
- Modify: `includes/db.php` (seed text, new `db_migrate_v9`, version dispatch)
- Modify: `includes/lang/en.php`, `includes/lang/si.php`, `includes/ui.php` (doc comment, board title key text)
- Modify: page titles and meta in `includes/header.php`
- Modify: any file found by `grep -rnI "F Care" --include=*.php --include=*.js --include=*.css .` (excluding `docs/`, `tools/out`, `node_modules`), and `README.md`, `docs/deploy/cloudflare.md`, `docs/business/2026-12-06-fcare-business-report.md` (visible name only)
- Test: `tests/migration_test.php`, `tests/quality_test.php`

**Interfaces:**
- Produces: `db_migrate_v9(PDO $pdo): void`; schema_version becomes `'9'`.

- [ ] **Step 1: Write the failing tests**
  - In `tests/migration_test.php`, add `test('v9 renames F Care Hospital to Care Hospital', …)`:
    - Set the settings `hospital_name='F Care Hospital'` and `tagline='Visit F Care today'`.
    - Insert a page whose body contains `F Care Hospital looks after`.
    - Run `db_migrate_v9(db())`.
    - Assert `setting('hospital_name') === 'Care Hospital'`, that the page body contains `Care Hospital looks after`, that no settings value contains `F Care`, and that `schema_version` is `'9'`.
    - Assert a hospital name the owner edited, for example `'City Care'`, is left unchanged.
  - In `tests/quality_test.php`, add `test('no "F Care" in visitor-facing output', …)`:
    - Render `index.php`, `doctors.php`, `contact.php`, `academy.php` and `si/index.php` through the existing `tests/lib/http.php` server.
    - `assert_not_contains($html, 'F Care')`.
    - Assert `<title>` contains `Care Hospital`.
- [ ] **Step 2: Run** `php tests/run.php migration` and `php tests/run.php quality`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement**
  - `db_migrate_v9`: follow `db_migrate_v5`. Replace `F Care Hospital` with `Care Hospital`, then `F Care` with `Care Hospital`, in `settings.svalue`, pages (title, summary, body), posts (title, summary, body), `courses.description`, specialties (description, intro) and `translations` (value column). Don't touch `sms_sender_id`. Set version 9.
  - Change the seed text and lang strings directly. For the Sinhala name, read the current form in `si.php` and drop the "F" part. The board title "Today at F Care" becomes "Today at Care Hospital", with the Sinhala equivalent.
  - Logo `alt` becomes "Care Hospital".
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `php tools/check-pages.php` (0 problems).
- [ ] **Step 5: Commit** with the message "feat: the hospital is Care Hospital (migration v9)".

### Task 2: Design foundation: display font, type scale, motion tokens, press states, scroll reveal removed

**Files:**
- Create: `assets/fonts/bricolage-700.woff2`, `assets/fonts/bricolage-800.woff2`, `assets/fonts/OFL-Bricolage.txt`
- Modify: `assets/css/fc-base.css` (tokens, `@font-face`, heading rules; delete the reveal block at ~142-144)
- Modify: `assets/css/fc-components.css` (button press and focus states, the menu sheet on phones)
- Modify: `assets/js/site.js` (delete the reveal section at ~384-403); `index.php`, `doctors.php`, `services.php`, `news.php` (remove `data-reveal`)
- Modify: `tests/interaction_test.php` (replace the reveal test), `tools/ui-check.js` (replace `motion()` checks at ~157 and ~250-275), `tools/interaction-audit.js` (~298 and ~1100 reveal references)

**Interfaces:**
- Produces:
  - the CSS custom properties `--font-display`, `--dur-1`, `--dur-2`, `--dur-3` and `--ease-out`, plus the h1/h2/h3 scale;
  - `.is-pressed` is not needed; press feedback is `:active`.

- [ ] **Step 1: Write the failing tests**
  - In `tests/interaction_test.php`, add `test('foundation: display font, motion tokens, no scroll reveal', …)`. Read `fc-base.css` and assert it contains:
    - `font-family: "Bricolage Grotesque"`;
    - `--font-display:`;
    - `--dur-2: 200ms`;
    - `--ease-out: cubic-bezier(.2,.8,.2,1)`;
    - `@media (prefers-reduced-motion: reduce)`.
  - In the same test, assert that `fc-base.css`, `fc-pages.css` and `site.js` contain no `data-reveal` or `js-reveal`, and that `grep` over the public `*.php` files finds no `data-reveal`.
  - Add `test('no transform on buttons', …)`. Parse `fc-components.css` and `fc-pages.css` and assert no rule whose selector contains `.btn` declares `transform` (regex over rule blocks).
  - In `tools/ui-check.js`, replace the reveal checks with `motion()`:
    - (a) with reduced motion emulated, `document.getAnimations().length === 0` after load, outside `.board` pulse dots;
    - (b) every `.btn` has computed `transform === 'none'` while `:active` (simulate it with `page.mouse.down()` on the first `.btn`).
- [ ] **Step 2: Run** `php tests/run.php interaction`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - **Fonts:** get the WOFF2 files from the npm package `@fontsource/bricolage-grotesque` (the latin subset, weights 700 and 800) and its OFL licence.
  - **Font and heading rules:**
    - `--font-display: "Bricolage Grotesque", var(--font)` is used by `h1, h2, .board__title, .ticket__number strong, .token-num` in English only.
    - `:lang(si)` headings keep `var(--font)`.
  - **Type scale:**
    - `--t-h1: clamp(2.5rem, 1.6rem + 3.6vw, 4rem)`;
    - `--t-h2: clamp(1.75rem, 1.35rem + 1.6vw, 2.5rem)`;
    - h3 stays `--t-h3`;
    - English headings use `letter-spacing: -0.02em`.
  - **Press state** on `.btn:active`: a darker background (`color-mix(in srgb, currentColor 12%, transparent)` inset box-shadow for line buttons; filter `brightness(.92)` for solid buttons), transition `var(--dur-1)`.
  - **Menu sheet below 64rem:** it slides up from the bottom (`translateY(100%)` → `0`, `var(--dur-3) var(--ease-out)`) when `.is-open`. The `:target` no-JS path is unchanged.
  - **Global reduced-motion rule:** `*, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }`.
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `node tools/ui-check.js` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: display type, motion tokens and press states; drop the scroll reveal".

### Task 3: Live token board on the home page

**Files:**
- Modify: `includes/functions.php` (add `session_seen_up_to`)
- Modify: `includes/ui.php` (`board_html`, `board_tag`: data keys, new state, roll markup)
- Create: `board_feed.php` (public JSON)
- Modify: `index.php` (the board leads the hero; the hero photo moves to the About band)
- Modify: `assets/css/fc-pages.css` (board restyle), `assets/js/site.js` (roll-in plus refresh)
- Modify: lang files (`board.seen_up_to`, `board.seen_label`)
- Modify: `tools/build-preview.php` (do not build `board_feed.php`)
- Test: `tests/board_test.php`; `tools/ui-check.js`

**Interfaces:**
- Consumes: `today_board()`, `board_html()`, `board_tag()`, `sessions_on()` (existing).
- Produces:
  - `session_seen_up_to(int $scheduleId, string $date): ?int`. It returns the highest `number` with status `completed` for that session, treating `no_show` numbers below it as passed. It returns null when there is none.
  - Each board row gets `data-key="<schedule_id>-<Y-m-d>"`. Its tag element gets `data-tag`.
  - `board_feed.php` returns `{"rows":{"<key>":{"tag":"<board_tag html>"}},"at":"<ISO time>"}` with `Cache-Control: public, max-age=30`. It never includes patient data.
  - Numbers that should roll use `<span class="token-num" data-to="12">12</span>`.

- [ ] **Step 1: Write the failing tests** in `tests/board_test.php`:
  - `test('seen up to: highest completed number, null with no desk data', …)`:
    - Book Nos. 1–4 on the demo session for today and mark 1 and 2 `completed` and 3 `no_show`. Assert `session_seen_up_to($id, $today) === 2`.
    - Mark 4 `completed` and assert it returns `4`.
    - With all four `booked`, assert `null`.
  - `test('board: running clinic shows Seen up to No. N, or In session when nobody was marked', …)`. Fix the time inside the demo session with `at('… 17:00')`.
    - Assert the row's tag contains `Seen up to No. 2` (en).
    - Run with no completed rows and assert the tag says `In session` and contains no `No. 0`.
  - `test('board rows carry data-key and the feed returns tags without patient data', …)`:
    - Assert `data-key="<id>-<date>"` is in the board HTML.
    - Fetch `board_feed.php` through the test server. Assert JSON with a `rows` object whose keys match the board, a `Cache-Control` header containing `max-age=30`, and no patient name or phone from the bookings.
  - **ui-check:**
    - (a) The home `.board` is the first section in `<main>`.
    - (b) On the static preview (no `board_feed.php`), after 2 s there are no console errors and the `.token-num` texts equal their `data-to`.
    - (c) With reduced motion, `.token-num` shows the final value at once.
- [ ] **Step 2: Run** `php tests/run.php board`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - In `board_tag`, the `default` branch for a started clinic: if `session_seen_up_to()` is not null, show `t('board.seen_up_to', ['n' => …])` (en `Seen up to No. {n}`, si `අංක {n} දක්වා බලා අවසන්`) with a green dot and the text. Otherwise keep `board.in_session`.
  - Board look: a night panel; a large Bricolage time or number column; rows separated by hairlines, not cards; amber only for numbers.
  - **JS roll-in:** on load, if the board is in view and motion is allowed, roll each `.token-num` from 0 to `data-to` once over `var(--dur-3)`×2, digit by digit with `translateY`. This is a port of a 21st.dev number ticker; search with `mcp__21st__search` "number ticker odometer" and pick a well-used one.
  - **Refresh:** every 60 s while `document.visibilityState === 'visible'`, fetch `board_feed.php?lang=<html lang>`, replace changed `[data-tag]` elements by key, and flip changed numbers. After the first non-OK or failed fetch, stop for good.
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `node tools/ui-check.js` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: live token board leads the home page".

### Task 4: Doctor rows with today's state, FLIP filtering, and rows for specialists and services

**Files:**
- Modify: `includes/doctor_card.php`, `doctors.php`, `index.php` (specialists and services blocks), `services.php`
- Modify: `assets/css/fc-pages.css`, `assets/js/site.js` (the doctors filter at ~138-215)
- Modify: lang files (`doctors.today_seen`, `doctors.today_starts`, `doctors.today_full`)
- Test: `tests/doctors_test.php`; `tools/ui-check.js`

**Interfaces:**
- Consumes: `session_seen_up_to()` (Task 3), `sessions_on()`.
- Produces: `doctor_today_state(int $doctorId, int $now): ?array` in `includes/functions.php`. It returns `['state' => 'seen'|'starts'|'full'|'finished', 'n' => ?int, 'time' => ?string]` for today's first clinic session that has not ended, or null.

- [ ] **Step 1: Write the failing tests** in `tests/doctors_test.php`:
  - `test('doctor today state', …)`, at fixed times with `at()`:
    - before the demo session: `['state' => 'starts', 'time' => '16:00']`;
    - during it, with No. 1 completed: `seen` with `n` 1;
    - after it ends: null.
  - `test('doctor row shows today state text', …)`: the rendered `doctors.php` row for the demo doctor contains `Starts 4.00 pm` (or the seen or full text).
  - **ui-check:** typing in the doctors search reorders the list. Elements get a transform animation when motion is allowed and none under reduced motion. The list stays a `<ul>` of rows with no sideways scroll at 320px.
- [ ] **Step 2: Run** `php tests/run.php doctors`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - **Doctor rows:**
    - Rows, not cards: the photo (or initials) on the left, name and specialty in the middle, then the state line, with the Book or Call action on the right on wide screens and below on phones. Hairline dividers.
    - The state uses a dot plus text: green for "seen", ink for "starts", muted for "full".
  - **FLIP filtering:**
    - Record each visible row's top before filtering, apply the filter, then animate `translateY(delta)` → 0 over `var(--dur-2)`.
    - Rows that appear fade in with opacity only.
    - Port from a 21st.dev "animated list filter / layout animation" result.
  - **Home specialists and services:** they become rows with the same pattern, so there is no identical-card wall.
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `node tools/ui-check.js` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: doctor rows with today's state and a filter that moves rows into place".

### Task 5: Booking: sliding date strip, slots that expand, sliding summary bar, inline checks, confirm progress

**Files:**
- Modify: `book.php` (date chips ~97-108, slots ~110-125, form ~230-260, summary bar ~224)
- Modify: `assets/css/fc-pages.css`, `assets/js/site.js`
- Test: `tests/booking_test.php`, `tests/regression_booking_test.php`; `tools/ui-check.js`, `tools/interaction-audit.js`

**Interfaces:**
- Consumes: the existing booking POST and its single-use token (unchanged).
- Produces: markup hooks `.date-chips[data-indicator]`, `.slot[data-expand]` with a `<button class="slot__toggle" aria-expanded aria-controls>`, `.slot__more`, and `form[data-progress]`.

- [ ] **Step 1: Write the failing tests**
  - In `tests/booking_test.php`, `test('slots: details are in the HTML for no-JS, with a toggle button', …)`: the `book.php?doctor=<demo>&date=<d>` HTML contains `.slot__more` with the seats-left text and the fee, plus a `slot__toggle` with `aria-expanded="false"`.
  - In `tests/regression_booking_test.php`, `test('a second POST with the same token still takes the used-token path', …)`. Post the confirm form twice with the same token and assert the second response is the existing "already used" or redirect path, and that only one appointment row exists.
  - **ui-check / audit:**
    - (a) Tapping a date chip moves `.date-chips__indicator` (a transform change) and navigates as before.
    - (b) Tapping `.slot__toggle` sets `aria-expanded="true"` and shows `.slot__more`. Enter and Space work.
    - (c) On submit, the confirm button gets `aria-busy="true"` and `disabled`, and the form posts once.
    - (d) The summary bar animates in with `translateY`, and not at all under reduced motion.
    - (e) An empty required field on blur shows its `.field__error` with the same text the server uses.
- [ ] **Step 2: Run** `php tests/run.php booking`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - **Date strip indicator:** a single absolutely positioned element behind the active chip, moved with `transform: translateX()` and its width set. Navigation stays a normal link. Port the selection behaviour from 21st.dev Booking Calendar id **47780**, keeping the existing date-chip strip; no month grid.
  - **Slots:** without JS, `.slot__more` is visible. JS collapses the extra details and wires the toggle; the height animates over `var(--dur-2)`. The Book link stays in the always-visible part.
  - **Confirm:** on `submit`, set `disabled` and `aria-busy` and show a small spinner inside the button (a CSS border spinner, no transform on `.btn`; the spinner is a child `span`).
  - **Inline checks:** on `blur`, required, tel pattern and length checks use the error strings already printed server-side, passed via `data-error-*` attributes.
- [ ] **Step 4: Run** `php tests/run.php` (all pass), `node tools/ui-check.js` and `node tools/interaction-audit.js --fresh` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: booking that answers each tap: date strip, expanding slots, progress".

### Task 6: Token ticket confirmation

**Files:**
- Modify: `includes/appointment_ticket.php`, `booking.php`, `assets/css/fc-pages.css` (ticket and print), `assets/js/site.js`
- Test: `tests/booking_test.php`; `tools/ui-check.js`

**Interfaces:**
- Consumes: `.token-num` roll and flip from Task 3.
- Produces: `.ticket` with perforation edges. The number `<strong class="token-num" data-to="N">N</strong>` flips in only when the page is `booking.php` reached right after booking (the existing confirmation redirect).

- [ ] **Step 1: Write the failing tests**
  - In `tests/booking_test.php`, `test('ticket: number as plain text, add-to-calendar and my booking links', …)`. The confirmation HTML contains:
    - `class="ticket`;
    - the number as text;
    - a link to `ics.php?ref=`;
    - a link to `check.php`.
  - **ui-check:**
    - Print emulation shows the ticket with no hidden number.
    - Reduced motion shows the number at once.
    - The perforation is decorative (`aria-hidden`).
- [ ] **Step 2: Run** `php tests/run.php booking`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - Perforated stub divider: CSS radial-gradient notches at the stub join, and a dashed rule.
  - Night stub with an amber Bricolage number.
  - Flip in once: two halves with `rotateX`, over `var(--dur-3)`.
  - Port the ticket structure from 21st.dev Meeting Booking Calendar id **38035**, keeping the site's ticket content.
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `node tools/ui-check.js` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: the booking ends in a token ticket".

### Task 7: Interactions everywhere: accordions, language switch scroll, hover and focus polish

**Files:**
- Modify: `careers.php`, `academy.php` (their `<details>`), `assets/css/fc-components.css`, `assets/js/site.js`, `includes/header.php` (lang switch hook)
- Test: `tests/interaction_test.php`; `tools/interaction-audit.js`

**Interfaces:**
- Produces: `details.acc` with an animated open and close; `a.lang-switch[data-keep-scroll]`.

- [ ] **Step 1: Write the failing tests**
  - In `tests/interaction_test.php`, `test('accordions and language switch hooks', …)`: the careers and academy HTML have `<details class="acc`, and the header's lang switch has `data-keep-scroll`.
  - **interaction-audit:**
    - Opening an `.acc` animates its height and ends at `open`; under reduced motion it is instant.
    - On the home page, scroll to 50%, tap the lang switch, and assert the si page loads with `scrollY / scrollHeight` within 5% of the en ratio.
- [ ] **Step 2: Run** `php tests/run.php interaction`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - **Accordion:** intercept the summary click, measure, animate the content height from 0 to `scrollHeight` (`var(--dur-2)`), then set `open`. Closing does the reverse. Without JS it is a native `<details>`.
  - **Lang switch:** on click, store the ratio in `sessionStorage.fcScroll`. On load, if it is set and the URL has no hash, scroll to it and clear it.
  - **Focus rings:** a visible 3px ring using `--ink` (or white on night) on all interactive elements. Link hover underline offset transition.
- [ ] **Step 4: Run** `php tests/run.php` (all pass) and `node tools/interaction-audit.js --fresh` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: animated accordions, language switch keeps your place".

### Task 8: Photos and videos (admin, gallery page, home band)

**Files:**
- Modify: `includes/db.php` (`db_migrate_v10`: the `media` table)
- Create: `includes/media.php`, `admin/media.php`, `gallery.php`
- Modify:
  - `admin/_layout.php` (menu entry for main and staff);
  - `includes/header.php` and `includes/footer.php` (link);
  - `index.php` (home band);
  - `assets/css/fc-pages.css`, `assets/js/site.js` (lightbox, lite video);
  - lang files;
  - `tools/lib/sample_data.php`, `tools/build-preview.php`, `tools/check-pages.php`, `tools/interaction-audit.js`;
  - `uploads/.htaccess` (check it, and extend it to allow `.mp4`/`.webm` as static files with no script execution).
- Test: create `tests/media_test.php`; `tests/migration_test.php`

**Interfaces:**
- Produces:
  - Table `media(id, kind TEXT CHECK kind IN ('photo','video_file','video_link'), title, caption, file, poster, url, video_id, on_home INT, published INT, sort_order INT, created_at)`.
  - `media_parse_link(string $url): ?array` returns `['host' => 'youtube'|'facebook', 'id' => string, 'url' => string]`, or null.
  - `media_items(bool $homeOnly = false): array` returns published items in order.
  - `media_video_limit(): int` returns the bytes `min(25*1024*1024, ini upload_max_filesize)`.
  - `media_save_video(array $file): array` returns `['ok' => bool, 'name' => ?string, 'error' => ?string]`.
  - `media_poster_url(array $item): ?string`.

- [ ] **Step 1: Write the failing tests** in `tests/media_test.php`:
  - `test('link parser accepts YouTube and Facebook only', …)`:
    - `https://www.youtube.com/watch?v=dQw4w9WgXcQ`, `https://youtu.be/dQw4w9WgXcQ` and `https://m.youtube.com/watch?v=dQw4w9WgXcQ` all give id `dQw4w9WgXcQ`.
    - `https://www.facebook.com/watch/?v=123` gives host `facebook`.
    - `javascript:alert(1)`, `https://evil.com/watch?v=x`, `https://youtube.com/watch` (no id) and `https://youtube.com.evil.com/…` all give null.
  - `test('uploaded video: MIME and size checks, temp file not kept', …)`:
    - A fake `.mp4` containing text gives `ok=false` with an error.
    - A file reported over the limit gives `ok=false`.
    - Assert nothing new is in `SITE_UPLOAD_DIR`.
  - `test('admin media: staff can add a video link, CSRF required, bad link shows field error', …)`. Use the admin test login helpers already used in `tests/admin_ui_test.php`:
    - a POST without CSRF is rejected;
    - a bad link gives a field error and no row;
    - a good link gives a row.
  - `test('gallery: published items only, video players not loaded until tap', …)`:
    - `gallery.php` lists published items;
    - it contains no `<iframe` and no `<video src=` before interaction;
    - a link item renders a button with `data-video-id`.
  - `test('home band only when items are ticked', …)`: no band when none are ticked; at most 6 items when there are more.
  - In `tests/migration_test.php`, `test('v10 creates media', …)`.
- [ ] **Step 2: Run** `php tests/run.php media`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - **Photos** go through `save_photo($file, 'site', null, 1600)`.
  - **Videos:** check `finfo` MIME (`video/mp4`, `video/webm`) and the extension, and use `move_uploaded_file` to a random `bin2hex(random_bytes(10))` name. A poster is required for a video file.
  - **Admin list:** order with up/down buttons (POST), delete with confirm. The help text recommends a YouTube link for patients on mobile data and shows `media_video_limit()` in MB.
  - **Gallery:**
    - A grid of posters (posters ≤ 200 KB through `save_photo`).
    - **Photo lightbox:** a `<dialog>` with focus trap; Escape and back close it; focus returns to the item.
    - **YouTube:** the poster `https://i.ytimg.com/vi/<id>/hqdefault.jpg` with `loading="lazy"`. On tap, it swaps in an iframe to `https://www.youtube-nocookie.com/embed/<id>?autoplay=1`.
    - **Facebook:** a placeholder poster; tapping opens the video URL in a new tab.
    - **Uploaded file:** `<video controls playsinline preload="none" poster>`.
  - **Home band:**
    - title "Photos & videos" / "ඡායාරූප සහ වීඩියෝ";
    - a scroll-snap strip on phones and a 3-column grid at 64rem and up;
    - a link to the gallery.
  - **Sample data:** scratch DBs get 4 photo items from `assets/sample` and one `video_link` placeholder (`https://youtu.be/aqz-KE-bpKQ`). Never in live databases.
- [ ] **Step 4: Run** `php tests/run.php` (all pass), `php tools/check-pages.php` (0 problems), `php tools/build-preview.php <scratch dir>` (exit 0) and `node tools/ui-check.js` (0 failures).
- [ ] **Step 5: Commit** with the message "feat: photos and videos the hospital can add".

### Task 9: Weight budget, preview and docs

**Files:**
- Modify: `tools/ui-check.js` (JS budget check), `tools/build-preview.php` (gallery pages, media copies, board feed excluded), `README.md` ("Photos & videos" admin section), `docs/deploy/cloudflare.md` (writable `uploads/site/` already covers media; note the upload limit)
- Test: `tools/ui-check.js`

- [ ] **Step 1: Write the failing check.** In `tools/ui-check.js`, add `check(gzipBytes(publicJs) < 25*1024, 'weight js', …)`. It gzips `assets/js/site.js` and the inline `<script>` text of the home and book pages. Also add `check` that no image request on any page is over 200 KB (the gate already exists; extend it to the gallery).
- [ ] **Step 2: Run** `node tools/ui-check.js`. Expected: PASS, or FAIL with the size if over. If over, simplify the ports until it passes.
- [ ] **Step 3: Implement the preview and docs updates.**
- [ ] **Step 4: Run every sweep:**
  - `php tests/run.php`: all pass;
  - `php tools/check-pages.php`: 0;
  - `node tools/ui-check.js`: 0;
  - `node tools/interaction-audit.js --fresh --axe`: 0;
  - grep the built preview for `F Care`: none outside `admin/` sender ID fields.
- [ ] **Step 5: Commit** with the message "chore: JS budget check, preview and docs for Care Hospital".
