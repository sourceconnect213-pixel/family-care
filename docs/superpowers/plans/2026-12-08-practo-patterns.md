# Practo Patterns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Fill the patient-facing gaps found on practo.com (doctor details, profile sections, directory filters, FAQ, home tiles, how-it-works) inside Care Hospital's existing v3 design.

**Architecture:** One migration (v14) adds four optional doctor columns. Existing pages render the new fields only when they are filled. The directory filter grows in PHP (`filter_doctors`) and in the matching JS filter in site.js.

**Tech Stack:** PHP 8 + SQLite/MySQL, vanilla CSS/JS, the custom test runner `php tests/run.php`, Playwright sweeps.

**Spec:** docs/superpowers/specs/2026-12-08-practo-patterns-design.md

## Global Constraints
- **Language:** en and si for every new string, in `includes/lang/en.php` and `includes/lang/si.php`, with matching placeholders. Add new keys after the existing ones.
- **Escaping:** all output through `e()`. Admin POSTs check CSRF and `require_admin()`; portal POSTs check CSRF and the doctor session (follow the existing code).
- **Visual:**
  - Tokens are `--r-card`, `--r-pill`, `--mist` and `--shadow-raise` (interactive cards only).
  - No transform or filter on `.btn`.
  - Red only for Book, Channel and emergency.
  - No ALL-CAPS eyebrows, gradient washes, '→' on buttons or middle-dot meta strings.
- **Motion:**
  - The global reduced-motion rule stays.
  - Pages work without JS.
  - Public JS stays under 25 KB gzip.
  - No new dependencies.
- **Unchanged:**
  - The booking flow (book.php, booking.php), its hooks, and the existing ui-check flows.
  - Nothing claims "verified", and no Practo text, colour, logo or name is used.
- **Optional data:** every new doctor field is optional, and an empty field renders nothing (no label, no "0 years").
- **Sweeps:** `php tests/run.php`, `php tools/check-pages.php`, `node tools/ui-check.js` and `node tools/interaction-audit.js --fresh --axe`, all at 0 failures. Run them one at a time.
- **Repo hygiene:**
  - tests/ and tools/ PHP files keep the CLI guard on line 2.
  - Never commit `.superpowers`, `.claude`, `tools/out`, `node_modules` or `uploads/*`.
  - Sample values go only in `tools/lib/sample_data.php` (scratch DBs), never in a migration.

## Review Focus
1. **Doctors with no new data:** the profile and card look exactly as they do today. There are no empty headings and no "0 years experience".
2. **Experience given as text or as a negative number in Admin:** it is rejected with a flash error. Experience must be an integer from 0 to 70, or empty.
3. **"Tomorrow" and "Next 7 days" near midnight:** they are computed on the hospital clock (`$now`). The JS filter and the PHP filter agree.
4. **The FAQ fee range:**
   - it uses only active doctors with a fee above 0;
   - with no fees, that question is left out;
   - with a single fee, it reads "Rs N", not a range.
5. **Long services lists:** they wrap at 320px in Sinhala.

---

### Task 1: Doctor details (DB v14, Admin, portal, profile)

**Files:**
- Modify:
  - `includes/db.php` (`db_migrate_v14`, schema version 14, fresh-install schema)
  - `admin/doctor_edit.php`
  - `portal/profile.php`
  - `doctor.php`
  - `includes/lang/en.php`
  - `includes/lang/si.php`
  - `assets/css/fc-pages.css`
  - `tools/lib/sample_data.php`
- Test: `tests/migration_test.php` (pin version 14, plus any other version pins the grep finds), `tests/doctor_page_test.php`, and the existing admin/portal tests.

**Interfaces:**
- Produces:
  - the columns `doctors.experience_years INT NULL`, `doctors.reg_no VARCHAR(30) NULL`, `doctors.services TEXT NULL` and `doctors.education TEXT NULL`;
  - `doctor_lines(?string $text): array`, which splits on newlines, trims each line, drops empty lines and returns at most 30 lines.

- [ ] **Step 1: Write the failing tests.**
  - The migration adds the 4 columns, is idempotent, and leaves the version at 14.
  - The profile of a doctor with all fields shows:
    - "12 years experience" (en);
    - "SLMC Reg. No. 12345";
    - a section bar with links to `#about`, `#timings`, `#services` and `#education`;
    - the service chips;
    - the education list items.
  - The profile of a doctor with no new fields shows none of those labels, and shows no section link for an empty section.
  - Admin rejects `experience_years` values of `-1`, `abc` and `71`, and accepts empty, `0` and `70`.
  - The portal saves services and education.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Implement.**
  - **Migration:** `db_migrate_v14` uses `db_add_column` for the four columns.
  - **Admin:**
    - experience is an integer 0-70 or empty, otherwise flash "Experience must be 0 to 70 years, or empty.";
    - reg_no is at most 30 characters;
    - services and education are textareas of at most 3000 characters each.
  - **Portal:** the same four fields, with the same limits.
  - **Profile header:** after qualifications, add the line `tn('doctor.experience', n)` (en "{n} year experience" / "{n} years experience") and the line `t('doctor.reg_no', ['no'=>…])` (en "SLMC Reg. No. {no}").
  - **Section bar:** a `<nav>` of in-page links, in the order About (bio), Timings (weekly sessions), Services, Education. It shows only the sections that have content, and is sticky under the header on wide screens only.
  - **Timings:** one row per weekday that has sessions, with the sessions joined side by side, e.g. "Mon 9.00 am to 12.00 pm, 4.00 pm to 8.00 pm". Use the existing time formatting helpers.
  - **Services:** `.chip`-style list items, with no links.
  - **Education:** a plain `<ul>`.
  - **Sample data:** fill some sample doctors with all four fields, so the preview shows them.
- [ ] **Step 4: Run all sweeps.**
- [ ] **Step 5: Commit** "feat: doctor experience, registration, services and education".

### Task 2: Directory filters, card lines and FAQ

**Files:**
- Modify:
  - `doctors.php`
  - `includes/functions.php` (`filter_doctors`)
  - `includes/doctor_card.php`
  - `assets/js/site.js` (the directory filter)
  - `includes/lang/*.php`
  - `assets/css/fc-pages.css`
- Test: `tests/doctors_test.php` and `tools/ui-check.js` (doctors filter flow).

**Interfaces:**
- Consumes: Task 1's `experience_years` column.
- Produces: `filter_doctors(array $doctors, string $q, ?int $specialtyId, string $when, ?int $minExp, ?int $now = null)`.
  - `$when` is one of `''`, `'today'`, `'tomorrow'` or `'week'`. The old `today=1` URL maps to `'today'`, so shared links keep working.
  - Update every caller.

- [ ] **Step 1: Write the failing tests.**
  - `when=tomorrow` keeps only doctors with an open session on the next hospital-calendar day.
  - `when=week` keeps only doctors with an open session within the next 7 days, today included.
  - `exp=10` keeps only doctors with `experience_years >= 10`.
  - The experience chips are absent when no active doctor has experience filled in.
  - The heading reads "{n} doctors" / "{n} doctor" (`tn`).
  - A card shows "Rs 2,500 consultation fee" when the fee is above 0, using the site's existing money format, and "N years experience" when it is set.
  - FAQ:
    - the fee answer gives the min-max of active fees above 0, or a single value;
    - the fee question is absent when there are no fees;
    - the FAQ is a `<details>` list.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Implement.**
  - **Chips:** availability chips All / Today / Tomorrow / Next 7 days (one choice, links that work without JS), then the experience chips Any / 5+ / 10+ / 15+.
  - **JS:** filters instantly with data attributes on the cards: `data-days` (a space-separated list of day offsets 0-6 with open sessions) and `data-exp`. Its rules must match PHP.
  - **Sort:** the existing sort stays.
  - **FAQ:** four questions, using `<details class="acc">` as on Careers:
    1. How do I channel a doctor?
    2. What is the consultation fee? (data-driven)
    3. Can I walk in without an appointment? (the 24-hour OPD)
    4. How do I change my booking date? (My booking)
- [ ] **Step 4: Run all sweeps.**
- [ ] **Step 5: Commit** "feat: doctors directory availability and experience filters, fee line, FAQ".

### Task 3: Home service tiles and health checks "How it works"

**Files:**
- Modify:
  - `index.php` (`.home-actions`)
  - `health-checks.php`
  - `includes/lang/*.php`
  - `assets/css/fc-pages.css`
- Test: `tests/pages_test.php` (or the home test) and `tests/health_checks_test.php`.

- [ ] **Step 1: Write the failing tests.**
  - The home action tiles include "Health checks" (link to health-checks.php) and "Get your lab report" (link to reports.php), each with an icon and a one-line sub-text.
  - The health checks page shows a three-step ordered list:
    1. Choose a check.
    2. Call or visit to book.
    3. Get your report online with your report number.

    Step 3 links to reports.php.
  - The steps also appear in the "coming soon" state.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Implement.**
  - **Tiles:** keep the existing Channel (red), My booking and Emergency tiles, and add the two new tiles in the same style. Use icons from `includes/ui.php` (add one only if none fits).
  - **Steps:** an `<ol>` with numbered circles, since this content really is a sequence.
- [ ] **Step 4: Run all sweeps.**
- [ ] **Step 5: Commit** "feat: home service tiles and how health checks work".
