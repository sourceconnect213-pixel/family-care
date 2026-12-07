# Care Hospital: full UI/UX redesign with motion, and cartoon doctor avatars (v3)

**Date:** 2026-12-07
**Branch:** `claude/adoring-newton-cvee8p`
**Owner's request:** "thawa animate wena ewa motions site ekama full ui ux redesign ekak ona, e wagema doctorslage profile image ekata cv kiyla nathuwa cartoon wage doctor image ekak danna, no mistakes."

In English: more animation and motion, and a full UI/UX redesign of the whole public site. Doctors without a photo get a cartoon doctor image instead of initials such as "CV". No mistakes, delivered on the live .dev link.

The owner said to skip questions and go with my proposal. Every choice below is my call, unless it is marked as the owner's.

## 1. Intent

The site works, but the owner sees it as plain and template-like. They want it to feel like a confident, modern doctor-channelling site that moves when you use it.

Patients are mostly on phones. They come to:
1. find a doctor or specialty;
2. see who is here today;
3. book a numbered appointment;
4. walk in to the 24-hour OPD.

The redesign must make those four jobs faster and more pleasant, never slower.

## 2. Goals

- **New look on every public page.** A new visual system for layout, type scale, colour use, cards and section rhythm, applied to every public page: home, doctors, doctor, specialty, services, OPD, timetable, careers, academy, contact, news, post, page, gallery, check, book and booking.
- **One signature moment: the 24-hour dial.** The home hero opens with a dial of today at Care Hospital, drawn from real data:
  - the OPD ring runs all 24 hours;
  - each specialist session is an arc;
  - a hand points to "now".

  On page load the hand sweeps to the current time and the arcs draw in, once. This is the one orchestrated, non-user-triggered moment.
- **Motion that answers the patient** everywhere:
  - press and hover states;
  - avatar reactions;
  - the header compacting on scroll;
  - content arriving as you scroll (CSS scroll-driven only);
  - a horizontal doctor carousel with snap;
  - the existing booking, ticket, accordion and board motion, kept.
- **Cartoon doctor avatars.** A doctor with no photo shows a cartoon illustration in the shield shape: male, female, or a neutral white-coat-and-stethoscope image. Staff pick which one per doctor in admin. An uploaded photo always wins.

## 3. Non-goals

- No change to booking logic, tokens, the board feed, admin and portal flows, SMS or data.
- No new JavaScript framework and no new dependencies.
- No admin or portal redesign. Their screens only get the avatar choice.

## 4. Anti-goals (a failure even if it works)

- A tap on Book, Confirm or Channel that is missed or delayed because of an animation. This is why there are no cross-page View Transitions: Chromium drops taps during the fade, as found earlier.
- Anything moving for a visitor who asks for reduced motion. The global rule, `animation: none !important; transition: none !important`, stays.
- Content hidden when JavaScript fails, when printed, or before an animation runs. Every reveal starts from a visible state where the feature is unsupported.
- A slower phone. Public JS stays under 25 KB gzip, no image on a phone over 200 KB, and the dial is server-rendered SVG with no chart library.
- The generic template look:
  - fade-and-slide on every section;
  - identical cards everywhere;
  - ALL-CAPS eyebrows;
  - stat counters;
  - gradient washes as decoration.
- A wrong-gender avatar shown as fact. The default is the neutral coat until staff choose.

## 5. Constraints (carried from earlier specs)

- PHP 8 + SQLite, vanilla CSS and JS, bilingual en/si. Every new string has both languages.
- Bricolage Grotesque is used for English display text and digits only. Sinhala keeps Noto Sans Sinhala.
- Motion tokens are `--dur-1/2/3` (120/200/320 ms) and `--ease-out`. The dial intro may run up to 1200 ms total, once per page load.
- No transform or filter on `.btn`, because of the `.slot__book::after` tap cover. Press feedback stays inset-shadow.
- Only the pulse dot loops.
- Every sweep stays green:
  - `php tests/run.php`
  - `php tools/check-pages.php`
  - `node tools/ui-check.js`
  - `node tools/interaction-audit.js --fresh --axe`
- The static preview (github.io and pages.dev) must build and look right.

## 6. Visual system (my calls)

### Colour
Keep the hospital's own colours, taken from the logo: red `#D3121B`, ink `#0F2557`, night `#0A1A44`, amber `#FFC94A`, green `#0E7A4D`.

The change is in how they are used:
- **Surfaces** move from flat white and `#EEF3FB` wash to a calmer two-tone. Paper is `#FFFFFF`, and a new **mist** `#F3F6FB` is used for page bands.
- **Night** sections frame the two places that are about time: the dial hero and the 24-hour OPD band.
- Red stays only for Channel, Book and emergency.

### Type
Same families. The scale is bolder for display: h1 is up to 72 px on desktop and 44 px on phones, h2 is 30–44 px. Headlines are set tight (`-0.025em`).

Body text stays 18 px with a 1.5 line height and a measure of 40rem or less.

The type itself does the work, with no single-word colour accents. Big numbers, such as times on the dial, tokens and session counts, use Bricolage digits.

### Shape
Three radii with meaning:
- 28 px for top-level panels (dial, ticket, night bands);
- 18 px for cards;
- 999 px for chips and buttons.

Shadows are used only on raised interactive cards, two-layer and tinted ink (not grey).

### Layout
Phone-first single column. At 64rem and up, a 12-column grid with left-aligned text, and a centred layout only for the dial.

Sections alternate paper and mist. Night is used only for the two time sections.

## 7. Home page, top to bottom

1. **Header.**
   - The logo and name, the language switch and the menu.
   - On scroll past 48 px, the header becomes sticky and compact: 64 px high with a soft bottom shadow. This uses a CSS scroll-driven animation where supported, and a class toggled by an IntersectionObserver sentinel otherwise.
   - Sticky means the language switch is always reachable.
2. **Hero, on night.**
   - Left on desktop, top on phone: h1 "A doctor is here for you, day and night." (existing copy), the lead line, and the doctor and specialty search.
   - Right on desktop, below on phone: **the 24-hour dial**.
     - SVG, server-rendered from `today_board()` and the day's schedules.
     - A ring marked 00–24. The OPD band runs a full circle in green.
     - Each specialist session that has a schedule today is an arc in amber on an inner track.
     - A white hand at the current time.
     - A centre readout: the time now and "N doctors today".
     - Labels are text in the SVG, with `role="img"` and an `aria-label` summary such as "Today: OPD open all day; 3 specialist sessions, 4.00 pm to 8.00 pm".
     - Each arc is also listed in the board below, so no information lives only in the drawing.
   - **Intro (once):** arcs draw with `stroke-dashoffset` over 900 ms, staggered by 80 ms. The hand rotates from 0 to now over 1200 ms with `--ease-out`. Under reduced motion, without JS, or in print, the final state shows at once. The final state is the markup's default, and JS adds an `is-intro` class only when motion is allowed.
3. **Today board** (existing, restyled). It sits directly under the hero and carries the live numbers.
4. **Channel by specialty:** a grid of specialty tiles, each with an icon, the name and "N doctors". The tile lifts 2 px on hover and presses on tap. This is a card, not `.btn`, so a transform is allowed.
5. **Our doctors:** a horizontal carousel with scroll-snap.
   - Each card shows the large avatar (photo or cartoon), the name, the specialty, today's state from `doctor_today_state()`, and a Book link.
   - Prev and next buttons appear on desktop; phones swipe.
   - The avatar reacts on hover or focus: a 4° tilt and a small lift over `--dur-2`.
   - "All doctors" links to doctors.php.
6. **24-hour OPD band, on night:** big "OPD open 24 hours", today's duty doctor, and the walk-in note.
7. **Services:** a compact list in two columns on desktop.
8. **IHT Academy band** (existing gradient, restyled).
9. **About**, with its photo.
10. **Photos & videos** band (existing).
11. **Health tips** (existing post cards, restyled).
12. **Find us**, then the footer.

**Scroll arrival:** only items in groups (specialty tiles, doctor cards, service rows, post cards) arrive as you scroll:
- opacity from 0.001 to 1, and a translate of 16 px;
- driven by CSS `animation-timeline: view()` inside `@supports (animation-timeline: view())` and `prefers-reduced-motion: no-preference`;
- headings and text blocks never animate;
- unsupported browsers show everything at once, with no JS involved.

## 8. Other pages

- **Doctors directory:** cards in a grid (one column on phone, three on desktop) with the large avatar, name, specialty, qualifications line, today's state, next session and Book. The existing filter, including its FLIP slide, stays and works on the cards.
- **Doctor profile:**
  - a header band on mist with the large avatar (240 px on desktop), name, specialty, qualifications and fee;
  - the sessions list as day rows with time and seats left, each with Book;
  - the bio.
- **Specialty, OPD, timetable, services:** the new section rhythm, and the doctor cards reused.
- **Careers, academy, contact, news, post, page, gallery, check:** new tokens, typography and card styles. Their existing accordions and forms keep their behaviour.
- **Book and booking (ticket):** new tokens only. The flow, markup hooks and motion from the previous pass stay exactly as they are. Their tests pin them.

## 9. Cartoon avatars

- **Assets:** three 480×480 WebP files, each under 10 KB, made with ElevenLabs for this site:
  - `assets/img/avatars/doctor-male.webp`
  - `assets/img/avatars/doctor-female.webp`
  - `assets/img/avatars/doctor-coat.webp`
- **Data:** migration v11 adds `doctors.avatar TEXT NOT NULL DEFAULT 'coat'`, with values `male|female|coat`.
- **Admin:**
  - the doctor edit form gets "Picture when there is no photo" with three radio buttons, each showing its image;
  - the doctor portal's My profile gets the same choice;
  - the value is validated against the three choices.
- **Rendering:** `shield()` in includes/ui.php uses the photo if present, otherwise `<img src="assets/img/avatars/doctor-<avatar>.webp" alt="">` with the class `shield--cartoon`. The initials branch goes. `initials()` stays, because username generation uses it.
- **Seed data:** all doctors default to `coat`. No gender is guessed from a name. The owner sets each doctor in admin; the report will ask them.

## 10. Testing

Each task adds the tests its brief names. Across the whole change:
- the PHP suite stays green, with tests for v11, `shield()`'s three branches and the admin validation;
- ui-check covers:
  - the dial: final state without JS, and correct hand angle for a fixed clock;
  - the sticky header;
  - the carousel: keyboard reachable, buttons scroll by one card;
  - the reduced-motion freeze;
- interaction-audit with `--axe` stays at 0.

## 11. Left to the builder

- Exact spacing values within the token scale.
- The icon set for specialty tiles: reuse `icon()` names where they exist, and add simple 24 px stroke SVG icons in the same style where they don't.
- The breakpoint at which the carousel shows prev and next buttons.
