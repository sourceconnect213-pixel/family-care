# F Care Hospital website: full UI/UX redesign

Date: 2026-11-29 · Status: **approved by the owner on 2026-11-29**

## 1. Intent

F Care Hospital, Kelaniya wants the whole website redesigned, starting from the user experience: the public site, the admin panel and the doctor portal. The owner asked for every part to be redone and for **no mistakes**.

Who it is for and why it matters:

- **Patients and families in and around Kelaniya, of every age.** Most use phones, often outdoors and on slow connections; many read Sinhala more comfortably than English; older patients need large text and large buttons.
- They come for four things: **find or channel a doctor**, **know which OPD doctor is on duty now**, **call in an emergency**, and **check their booking**. Everything else (services, health checks, IHT Academy, news, careers) is secondary.
- **Front-desk staff, the main admin and doctors** use the admin panel and the doctor portal daily, often on a tablet or phone at the counter.

What is wrong today (measured on a 390 px phone, 2026-11-29):

- The home page is about 10 screens long; who is on duty and how to book are not on the first screen.
- Booking takes 4–5 separate pages (specialty → list → doctor → session → form).
- 24 links on the home page are shorter than 32 px (hard to tap); the doctors page has 62 text elements under 14 px.
- English only.
- The look is a generic navy corporate template; it does not feel calm or clinical.

**Success:** a patient on a phone can see who is on OPD duty and start channelling a doctor from the first screen, in Sinhala or English, and finish a booking in one flow; staff can check patients in quickly on a tablet; every page passes the quality checks in §10 in both languages and at every screen size.

## 2. Goals, non-goals, anti-goals

**Goals**

1. New visual identity, *Direction A with B's board* (§4), applied to every public page, the admin panel and the doctor portal.
2. Phone-first information architecture: the four patient jobs on the first screen.
3. Booking as one guided flow.
4. Sinhala / English language switch for the public site.
5. Accessible to WCAG 2.2 AA; comfortable for older patients.
6. No regressions: every existing feature, URL, setting, form and database record keeps working.

**Non-goals**

- No new back-end features (payments, SMS changes, new roles). Existing features are re-presented, not redesigned in function.
- No change of hosting model or technology (stays PHP 8 + SQLite/MySQL on ordinary cPanel hosting, no build step).
- No Tamil translation in this project (the language system must allow adding it later).
- The admin panel and doctor portal stay English only.

**Anti-goals (would make it a failure even if it "works")**

- Wrong or awkward Sinhala that patients notice. Every Sinhala string is marked for review by the hospital before launch.
- Inventing facts. Remove the placeholder "15+ years" number and similar claims; show only real data (doctor counts, 24-hour OPD).
- A dark, heavy or cluttered site. Only one dark element (the board, §4.4).
- Anything that breaks booking or loses data, including during the database upgrade.
- Pages that need JavaScript to work. Core flows (find a doctor, book, cancel, forms) must work without JavaScript; JavaScript only enhances.

## 3. Constraints

- PHP 8.1+, SQLite by default (MySQL optional), shared hosting, **no build step** (no Node, no bundler). Plain CSS and small vanilla JavaScript files.
- Existing URLs must keep working (they may already be shared): `index.php`, `doctors.php`, `doctor.php?id=`, `book.php?schedule=&date=`, `booking.php?ref=`, `check.php`, `opd.php`, `specialty.php?id=`, `services.php`, `health-checks.php`, `careers.php`, `contact.php`, `academy.php`, `page.php?slug=`, `news.php`, `post.php?id=`, `timetable.php`, `/admin/*`, `/portal/*`.
- Database changes must be additive migrations (next is version 8) that keep all data.
- The github.io preview builder (`tools/build-preview.php`) and its GitHub Actions workflow must keep working, and should publish both languages.
- Fonts from Google Fonts with `display=swap`; the site must stay readable if fonts fail to load.
- Pages must stay light: no photos are bundled (the hospital uploads its own); no web-font weights beyond those used.

## 4. Visual design (chosen: Direction A with B's board)

### 4.1 Colour

| Token | Hex | Use |
|---|---|---|
| `--paper` | #FFFFFF | page background |
| `--wash` | #EEF3FB | soft sections, hero background fade |
| `--ink` | #0F2557 | text, headings, primary dark buttons (from the logo's navy) |
| `--muted` | #4F5D7A | secondary text (contrast ≥ 7:1 on white) |
| `--line` | #D8E0EE | borders, dividers |
| `--red` | #D3121B | **only** for "Channel a doctor"/"Book" actions and emergency (from the logo's red; white text on it ≥ 4.5:1) |
| `--green` | #0E7A4D | "open / on duty / numbers free" status |
| `--night` | #0A1A44 | the board only (§4.4) |
| `--amber` | #FFC94A | times on the board only |
| IHT sub-brand | #262F8F → #1A7FD4 | IHT Academy page and band only (from the IHT logo) |

### 4.2 Type

- **Atkinson Hyperlegible Next** (Braille Institute; designed for low vision) for all Latin text, weights 400/700/800.
- **Noto Sans Sinhala** 400/600/700 for Sinhala.
- **Zero must render without a slash.** Atkinson's slashed zero looks odd in times and prices. The builder checks for an OpenType alternate; if there is none, digits come from Noto Sans via a `unicode-range` `@font-face` placed first in the stack.
- Base size 18 px on public pages (never below 16 px for any text a patient must read), line-height 1.5 (1.6 for Sinhala). Headings 800 weight, tight tracking. Admin and portal base 16 px.
- Sentence case everywhere; no all-caps labels; no eyebrow labels.

### 4.3 Shape, space and controls

- 4/8 px spacing grid. Radii: 12 px for inputs and small controls, 16 px for buttons and cards, 20 px for panels.
- Every tap target is at least 44 × 44 px (primary actions 56–64 px tall on phones).
- Borders instead of shadows; at most one soft shadow, on the board.
- Visible focus ring (3 px, `--ink` or white on dark), `prefers-reduced-motion` respected; the only automatic motion is the "on duty" pulse dot.
- One inline-SVG icon set (stroke icons: calendar, phone, search, chevron, menu, close, check, clock, map pin), no icon fonts or emoji.
- **Shield shape** from the logo is the recurring motif: doctor avatars (initials or photo) and the OPD badge.

### 4.4 The board (signature element, from Direction B)

A dark navy panel titled "Today at F Care" listing, in time order: the OPD doctor on duty now ("On duty"), the next OPD shift ("Next"), tonight's night duty ("Tonight"), and today's specialist clinics with a white "Book No. N" button (or "Full" / "Not in"). Times in amber, large and tabular.

- Home page: right-hand column of the hero on desktop; on phones, directly after the hero actions.
- After the last clinic of the day, show tomorrow's clinics and say so.
- It is the only dark element on the public site.

### 4.5 Layout sketches

Phone, home (first screen):

```
[shield] F Care Hospital         [සිංහල] [≡]
        Kelaniya
─────────────────────────────────────────────
A doctor is here for you, day and night.
Walk in to our OPD any time, or book a…
[🔍 Search a doctor or specialty   ][Search]
[▣ Channel a doctor  ›  (red, 64px)        ]
[My booking        ][Health checks         ]
[☎ Emergency, 24 hours  +94 …  (red line)  ]
┌ Today at F Care ─────────── (navy board) ┐
│ NOW     Dr. N.P. Wijesundara   On duty   │
│ 4.00 pm Dr. Pradeep            Book No.4 │
│ 5.00 pm Dr. V.P. Gamage        Next      │
└──────────────────────────────────────────┘
```

Desktop, home:

```
[logo] Doctors  OPD  Services  Health checks  IHT Academy  Contact   [සිංහල] [Channel a doctor]
┌────────────── hero (wash) ──────────────────────────────────────────────────┐
│ A doctor is here for you,       │  ┌ Today at F Care (board) ───────────┐   │
│ day and night.                  │  │ NOW / 4.00 pm / 5.00 pm / 9.00 pm  │   │
│ [search]                        │  └────────────────────────────────────┘   │
│ [Channel a doctor (wide, red)]  │                                           │
│ [My booking][Health checks]     │                                           │
│ [Emergency]                     │                                           │
└─────────────────────────────────────────────────────────────────────────────┘
Our specialists (2-col cards with next session + Book) · Services · Health checks · IHT band · Find us
```

## 5. Information architecture and navigation

- **Header (desktop):** logo, then Doctors, OPD, Services, Health checks, IHT Academy, Contact; language switch; red "Channel a doctor" button. One row only (the current two-row header goes).
- **Header (phone):** logo, language switch, menu button. The menu is a full-screen sheet listing the main pages, then secondary pages (About us, Laboratory, Pharmacy, Facilities, Timetable, Health tips, Careers, My booking), then the emergency number.
- **Sticky bottom bar (phone only):** "Channel a doctor" and "Emergency call". Content gets bottom padding so nothing is hidden behind it.
- **Footer:** phone numbers, address and opening hours, the page links, the IHT line, and staff/doctor sign-in links.
- Breadcrumbs stay on inner pages (smaller, single line, horizontally scrollable on phones).

## 6. Pages

Every page is rebuilt on the new design system. Behaviour notes:

| Page | What changes |
|---|---|
| Home | Hero (headline, lead, search, four actions), board, "Our specialists" (cards with next session and Book), services (medical and general as two simple lists, no A–Z tabs), health checks teaser (cheapest price), IHT band, short About, latest 3 health tips, Find us. Numbers strip only with real values (doctors, specialties, 24-hour OPD); no invented "years". |
| Doctors | One search box plus specialty chips and an "Available today" chip. Works without JavaScript (server-side filter via query string); with JavaScript it filters instantly. Cards show next session or "Call to book" or "Walk-in OPD". |
| Doctor profile | Shield avatar, name, specialty, qualifications, fee line; next open sessions as date chips (up to 14 days, "See more dates"); weekly times; About. Walk-in doctors show duty times and "No booking needed". |
| **Booking** | One guided flow with a numbered step indicator (a real sequence: 1 Choose a time, 2 Your details, 3 Confirm): `book.php?doctor=ID` shows step 1 (date chips, then sessions for the chosen date); choosing a session goes to step 2 (the existing `book.php?schedule=&date=` URL); a final review step shows number, estimated time and fees before "Confirm booking". On phones a compact summary bar stays on screen. Existing URLs keep working. |
| Confirmation | Large appointment number, reference, estimated time, fees, print, and "Add to calendar" (an .ics download; a small addition, builder's call). |
| My booking | Same check/cancel logic; clearer result card and cancel confirmation. |
| OPD | "On duty now" card, next shift, weekly roster (today first on phones), location and "no booking needed". |
| Department | Intro, what we offer, doctors with next session, contact card. |
| Services, Health checks, Careers, Contact, IHT Academy, Pages, News, Article, Timetable, 404 | Restyled on the new system; behaviour unchanged. Timetable becomes a day-by-day list on phones instead of a wide table. |

## 7. Sinhala / English

- A small translation layer: `t('key')` reads `includes/lang/en.php` or `includes/lang/si.php`. Every fixed public-site text goes through it (menus, buttons, labels, form errors, status words, dates and times).
- The language comes from `?lang=si|en`, then a `lang` cookie (1 year), then English. The switch keeps the current page and query string. `<html lang>` is set; `hreflang` alternates are added.
- Dates and times in Sinhala use Sinhala month and day names and "පෙ.ව." / "ප.ව." for am/pm.
- **Content entered in the admin panel** (page text, doctor bios, articles, packages, courses, services) is shown as entered, in one language. *Builder's call, recorded here:* specialty names get an optional Sinhala name field (`name_si`), because they appear on almost every page; other content stays single-language in this project.
- Doctor names stay as entered (English).
- Every Sinhala string is written by the builder. **The main admin reviews and corrects them** in a new admin page, *Translations* (main admin only): a searchable list of every interface text showing the English, the current Sinhala, and a field to change it. Corrections are stored in the database (`translations` table, key → Sinhala) and override the built-in Sinhala file; a "Reset to default" action removes an override. Keys the main admin has not yet looked at are marked "Not reviewed" so review progress is visible.
- SMS texts stay as they are (English) in this project.

## 8. Admin panel and doctor portal

Same design system (16 px base, same colours, type, controls), English only.

- **Admin layout:** slim top bar (hospital name, signed-in person and role, "View website", sign out) plus a left menu with the existing groups (Patients, Website, Settings) that can collapse; on phones and tablets the menu becomes a sheet. Main-admin-only items stay hidden from staff.
- **Dashboard → "Today":** today's sessions with booked/max, and for the selected session the patient list with one-tap **Arrived** / **Completed** / **No show** buttons (big, tablet-friendly), plus the inbox count and quick links.
- **Tables:** become stacked cards under 760 px. Forms: one consistent field style, inline errors, sticky save bar on long forms.
- **Doctor portal:** phone-first "My patients today" list with large numbers and status buttons, then upcoming days; profile and timetable restyled.
- Login, setup and password pages restyled to match.
- All permissions, roles and actions stay exactly as they are.

## 8a. Photos

The hospital has real photos and will add them through the admin panel. Every photo slot must look finished both **with** a photo and **without** one:

| Slot | Where it is set | With a photo | Without |
|---|---|---|---|
| Home photo (`hero_image`) | Admin → Home page | Shown as a large rounded image below the hero actions on phones and below the board on desktop, with alt text from a new "Photo description" field | Hidden; layout closes up |
| About photo (`about_image`) | Admin → Home page | Beside the About text | Logo on a soft wash panel |
| Department banner | Admin → Departments | Banner at the top of the department page with a dark gradient for legible text | Plain wash header |
| Doctor photo | Admin → Doctors / doctor's My profile | Inside the shield shape | Initials in the shield |
| Course photo | Admin → IHT Academy | Top of the course card | Card without image |
| Article photo | Admin → Health tips & news | Card and article image | Navy card with shield mark |

Uploaded photos are resized on upload to at most 1600 px wide (and a 600 px version for cards) so phones on slow connections load them quickly; GD is already used by the site. Every photo gets alt text (from its description field, or empty `alt` when purely decorative).

## 9. Approaches considered

**Visual direction** (owner chose the third):

1. *A, light and calm*: easiest to read, gentle; risk of feeling plain.
2. *B, live hospital board*: bold, shows the 24-hour hospital; dark screens are harder to read outdoors.
3. **A with B's board (chosen):** A's calm, legible pages with B's board as the single striking element.

**How to build it** (one sensible way):

1. **Redesign within the current PHP site (chosen):** new design system (CSS), rewritten page templates, a translation layer and a new booking flow, keeping every URL, feature and record. Fits the hosting, needs no build step, keeps the preview builder working.
2. *Rebuild the front end in a JavaScript framework*: rejected, because it needs a build step and Node hosting, loads slower on budget phones, and breaks the no-JavaScript requirement and the preview builder.
3. *Reskin only (colours and fonts)*: rejected, because it would not fix the long home page, the 5-page booking, small tap targets or the missing Sinhala.

## 10. Quality bar ("no mistakes")

Nothing ships until all of these pass, in both languages where they apply:

1. **Automated page sweep** (scripts in `tools/`): every public, admin and portal page at 390, 768, 1280 and 1440 px wide returns 200 (or the expected 302/404), produces no PHP warnings or notices, has no horizontal scrolling, has no broken internal links, and has no images without `alt`.
2. **Accessibility:** axe-core reports no serious or critical issues on every page; every button and link has an accessible name; colour contrast passes AA; keyboard-only use reaches every action with a visible focus ring.
3. **Tap targets:** every link and button on public pages is at least 44 × 44 px (inline text links in paragraphs excepted).
4. **Functional tests** (all existing ones kept and re-run): booking (including the 32-people-at-once race test), cancel, walk-in refusal, all forms (validation, consent, spam trap, CV rejection), roles (staff blocked), doctor login slips and forced password change, OPD duty at fixed times including night shifts, and the database upgrade from every previous version.
5. **Language checks:** no English left on Sinhala pages except names and admin-entered content; no missing translation keys (the script fails on a missing key); Sinhala text wraps without overflow.
6. **Visual review:** screenshots of every page at phone and desktop size in both languages, reviewed against this document before the pull request is marked ready.
7. **No-JavaScript check:** booking, doctor search, forms and the menu work with JavaScript turned off.
8. **Preview:** the github.io preview builds with both languages and no unmapped links.

Where checks run: the server-side checks (status codes, PHP warnings, broken internal links, missing translation keys) also run in GitHub Actions on every push. The browser checks (overflow, axe-core, tap targets, screenshots, no-JavaScript) run in the build environment before each pull request is marked ready, with results summarised in the pull request.

## 11. Delivery

Two phases, each its own pull request, each passing §10 before review:

1. **Public site**: design system, header/footer, every public page, booking flow, Sinhala/English, the admin Translations page and photo handling (§8a) needed to run it, preview builder update.
2. **Admin panel and doctor portal**: same design system, "Today" check-in view, responsive tables and forms.

## 12. Left to the builder

Exact copy (within the voice: plain, kind, specific), icon drawings, spacing details, breakpoints beyond those listed, the internal structure of the CSS and templates, and the translation-file layout, provided §10 passes.

## 13. Calls made by the builder (owner may change)

- Sinhala / English switch for the public site; admin panel and doctor portal English only.
- Specialty names get an optional Sinhala name; other admin-entered content stays single-language.
- The "15+ years" placeholder is removed; only real numbers are shown.
- The services A–Z tabs on the home page become two simple lists.
- "Add to calendar" on the confirmation page.

## 14. Owner's answers (2026-11-29)

1. Sinhala wording is checked by **the main admin**, through the Translations page (§7).
2. The hospital **has real photos** and will add them through the admin panel (§8a). No stock photos are used.
3. The owner asked for every installed skill to be used and for no mistakes; §10 is the bar.
