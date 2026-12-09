# Care Hospital: signature design and motion

Date: 2026-12-06. Builds on `2026-11-29-redesign-design.md`, whose §4 tokens, §8 admin and §10 quality bar stay binding unless this document changes them, and on `2026-12-06-next-level-design.md`.

## 1. Intent

The owner looked at the preview on a phone and said: *"It looks a bit AI-slop. No interactions, motions or animations. It isn't a next-level doctor channelling site. Make it perfect."* They also said: *"It's not F Care Hospital, it's Care Hospital."*

What they want is a site that feels made for this hospital and alive in the hand. Every page should make channelling a doctor feel quick and certain. It must not look like a template that any clinic could wear.

- **Who it serves:** patients and their families in Kelaniya, mostly on mid-range Android phones and often on slow mobile data. Many are older, and many read Sinhala first. Each visit is one of two jobs: find a doctor's session and get a number, or call in an emergency.
- **What makes it this hospital's:** channelling in Sri Lanka runs on numbers. You book "No. 7" and watch the clinic call "No. 4… No. 5…". The site's signature is that number: a live token board on the home page, and a booking that ends in a token ticket.

## 2. Goals, non-goals, anti-goals

**Goals**
1. **One visual identity**, recognisably Care Hospital's. It uses the logo's red cross and blue, and a token motif that runs from the home page board to the booking ticket.
2. **Motion that answers people.**
   - Pressing, opening, choosing a date or a slot, and confirming all show what changed.
   - There is one orchestrated moment on the home page: the token board rolling in.
3. **A booking flow that feels like a modern channelling app:**
   - a date strip with a sliding selection;
   - session slots that expand in place;
   - a sticky summary that slides up;
   - a confirmation that prints a token ticket, with the number flipping in.
4. **Doctor list:** instant filtering with the cards moving into place. Each doctor card shows today's state: "Now seeing No. 12", "Starts 4.00 pm" or "Fully booked".
5. **The name is Care Hospital** everywhere a visitor or staff member can see it (§6).
6. **The components behind it come from 21st.dev.** Their code is taken as the reference and ported to the site's own PHP and plain JavaScript (§5, "C").

**Non-goals**
- No change to booking rules, roles, the admin's logic, the database model, or SMS.
- No new pages.
- No React or Node at runtime, and no build step on the hosting.

**Anti-goals: this fails even if it "works" when**
- It looks like the generic AI kit:
  - a fade-up on every section;
  - every block an identical rounded card with the same grey shadow;
  - ALL-CAPS eyebrow labels, gradient washes, "→" glued to buttons, or "A · B · C" meta strings.
- A tap is lost or delayed because of an animation. This happened before with cross-page View Transitions, which are therefore still banned.
- Motion makes a cheap phone stutter, or plays for someone who asked for reduced motion.
- Text gets smaller or contrast gets lower than the §4 tokens. Sinhala gets cramped.
- A page needs JavaScript to show its content or to book.

## 3. Constraints

- **Stack:** PHP 8 + SQLite/MySQL on cPanel, with vanilla CSS/JS. The existing `assets/css/fc-base.css`, `fc-components.css`, `fc-pages.css` and `assets/js/site.js` are extended, not replaced. The static preview (`tools/build-preview.php`) must keep working.
- **Weight:**
  - public JS stays under 25 KB gzip in total;
  - at most one new web font family (WOFF2, subset, `display=swap`);
  - no new image weight above the 200 KB-per-image gate;
  - no animation library.
- **Motion rules:**
  - Only `transform` and `opacity` are animated, apart from the FLIP list.
  - Durations are 120–320 ms; nothing loops forever except the "live" pulse dot.
  - `prefers-reduced-motion: reduce` gets instant state changes.
  - No transform ever goes on a `.btn` or on any element that contains a stretched-link tap cover (the `.slot__book::after` rules in `assets/css/fc-components.css` ~60 and `fc-pages.css` ~408). Press feedback uses colour, shadow and an inner highlight instead.
- **Quality bar** (§10 of the redesign spec): 44px taps; no colour-only status; contrast AA; no sideways scroll at 320px; works in Sinhala; content visible without JS and in print. All existing test and sweep tools stay green.

## 4. Visual identity

**Colour.** The current palette stays; it is the logo's. Its use becomes more deliberate:

| name | hex | use |
| --- | --- | --- |
| ink | #0F2557 | text, headers |
| paper | #FFFFFF | page |
| wash | #EEF3FB | quiet panels only (no gradient washes) |
| care red | #D3121B | "Channel a doctor", Book and emergency only |
| night | #0A1A44 | token board, ticket stub |
| token amber | #FFC94A | live token numbers on night only |
| green | #0E7A4D | "Now seeing" / open state, always with text |

**Type.**
- **Body:** Atkinson Hyperlegible Next stays. It was chosen for low-vision readers, and that is this audience.
- **New display face for English headings and token numerals:** **Bricolage Grotesque** (variable, OFL, subset to Latin plus digits). It has a printed, slightly condensed character that suits numbered tokens and doesn't read as a default SaaS face.
- **Sinhala headings:** Noto Sans Sinhala at weight 700, as now.
- **Token numbers:** Bricolage at weight 800, with tabular figures.
- **Headings:** set tighter, with real hierarchy:
  - h1: 40 → 64px on desktop;
  - one size step between h2 and h3, not three similar sizes.
- **Removed:** the label-above-heading pattern.

**Shape and depth.**
- Radius follows hierarchy: panels 20px, cards 16px, chips and inputs 12px, and the token ticket gets perforated edges instead of a radius.
- Shadows are used only on things that float: the sticky bar, the menu sheet and the ticket. Lists of doctors and services become rows with dividers, not a wall of cards.

**Layout sketches (phone first).**

```
HOME (phone)                         DOCTOR CARD (list row)
┌──────────────────────────┐         ┌──────────────────────────────┐
│ [logo] Care Hospital  සිං ☰│         │ (photo) Dr. Pradeep          │
├──────────────────────────┤         │         Gynaecologist        │
│ Channel your doctor      │         │ ● Now seeing No. 12   [Book] │
│ in Kelaniya.             │         └──────────────────────────────┘
│ [ Search doctor or spec ]│
│ ┌──── TODAY ───────────┐ │         BOOKING
│ │ Dr. Krishanthan  NOW │ │         ┌──────────────────────────────┐
│ │      No. ⟦12⟧  of 30 │ │  ← rolls │ Mon Tue [Wed] Thu Fri  ⟶    │ ← indicator slides
│ │ Dr. Pradeep   4.00pm │ │         │ ▸ 4.00 pm  12 left   [Pick]  │ ← expands in place
│ │ OPD          24 hours│ │         │ ▸ 7.00 pm  Full              │
│ └──────────────────────┘ │         ├──────────────────────────────┤
│ Specialists ───────────  │         │ Dr. Pradeep · Wed 4.00 pm  ▲ │ ← sticky summary
│ rows…                    │         └──────────────────────────────┘
├──────────────────────────┤
│[Channel a doctor][Call ]│         CONFIRMATION: token ticket
└──────────────────────────┘         ┌────────────┬─────────────────┐
                                     │ Your number│ Dr. Pradeep     │
                                     │   ⟦ 07 ⟧   │ Wed 9 Dec 4 pm  │
                                     │            │ Ref FC-AB12     │
                                     └─ ─ ─ ─ ─ ─ ┴─ ─ ─ ─ ─ ─ ─ ─ ─┘
```

The home hero leads with the live token board, not a photo with a headline. The hero photo, where the owner uploads one, moves to the About band.

## 5. Approaches (owner's choice: all three combined)

I offered three ways:
- **A:** add motion and interactions to the current design;
- **B:** a new visual identity plus a motion system;
- **C:** rebuild in React to use 21st.dev components directly.

The owner chose **"A, B and C combined"**. This is how each one is used:

- **B is the frame:** the identity in §4 and the signature token motif.
- **A fills every page:** press, hover, open and close states; the menu sheet; accordions; the search filter; form feedback.
- **C supplies the components.** Fetch the 21st.dev components' code and port it to plain JS and CSS on the site's tokens, keeping their structure and behaviour. React itself is not shipped: the hosting is cPanel PHP, patients are on slow phones, and the booking and Sinhala work would have to be redone.
  - 21st.dev references to fetch and port:
    - Booking Calendar (id 47780): keyboard-navigable grid, slot radio group, animated selection;
    - Meeting Booking Calendar (id 38035): perforated "booked" ticket;
    - a number ticker/odometer;
    - an animated list filter;
    - a sticky bottom sheet.
  - The builder may swap these for closer matches found with `mcp__21st__search`.
  - Every 21st.dev component used is credited by URL in a comment and in the PR.

## 6. Name change: Care Hospital

- Visible text everywhere becomes "Care Hospital": settings, seed, lang files (en and si), page titles, meta and Open Graph, the preview banner text, admin, SMS text and README.
- A database migration replaces "F Care Hospital" with "Care Hospital", following `db_migrate_v5`. Bare "F Care", as in "Today at F Care", becomes "Care Hospital". The SMS sender ID "FCare" is left for the owner, because it must match what the provider approved.
- The Sinhala name follows the same change. The builder confirms the current Sinhala form in `si.php` and drops the "F".
- The logo image stays as it is: it is the owner's artwork. Its alt text says "Care Hospital".
- **Left as is:**
  - the Cloudflare project and URL `fcare-hospital.pages.dev`, since renaming it means a new project; noted for the owner;
  - the git repo name;
  - docs that record history.
  The business report and the go-live kit update their visible name.

## 7. The signature features

1. **Home token board**, in place of today's "Today at F Care" panel:
   - Live rows per doctor session today: name, specialty, state.
   - State is one of: Now seeing No. N (green dot plus text), Starts 4.00 pm, Fully booked, or Finished.
   - On load, the numbers roll from 0 to their value once; this is the one orchestrated moment.
   - The board refreshes its numbers every 60 s while visible (using the existing data on the page or a small JSON endpoint; the builder chooses). Changed numbers flip.
   - Without JS, it shows the same numbers as static text.
2. **Doctor list:**
   - The search filters as you type, and the list re-orders with FLIP.
   - Each row shows today's state as in the board.
   - Pressing Book goes to the doctor's sessions.
3. **Booking:**
   - The date strip has a sliding indicator.
   - Session slots expand in place to show seats left and the fee.
   - The sticky summary bar slides up when a slot is picked.
   - Form fields validate inline with gentle shake-free feedback.
   - The confirm button shows progress, and then:
4. **Token ticket** confirmation:
   - a perforated ticket;
   - the number flips in once;
   - "Add to calendar" and "My booking" sit underneath.
   - It prints cleanly as a ticket.
5. **Everywhere:**
   - press states on buttons;
   - a menu sheet that slides from the bottom on phones;
   - accordions that animate their height;
   - a language switch that keeps scroll position;
   - a skeleton shimmer only where content truly loads late (the board refresh).
6. **Removed:** the reveal-on-scroll fade on every section, which is the generic AI tell.

## 8. Decided by the owner

- All three approaches combined.
- The name is Care Hospital.
- (Earlier) No pharmacy (cosmetics instead), no health checks, no placeholder contacts.

## 9. My calls, open for the owner to correct

- The new display face is Bricolage Grotesque.
- The token board replaces the photo hero.
- Lists become rows, not cards.
- The scroll reveal is removed.
- No page transitions across pages (taps were lost before).
- The pages.dev URL keeps its name.

## 10. Left to the builder

- Exact durations and easings within §3.
- File split between the CSS files.
- Whether the board refresh reads a JSON endpoint or re-fetches the page fragment.
- Which 21st.dev matches to fetch beyond the two named.
- Test design. Every new behaviour gets a test in `tests/` or a check in `tools/ui-check.js` / `tools/interaction-audit.js`, including:
  - reduced motion;
  - no transform on `.btn`;
  - the JS weight budget;
  - no "F Care" text left in visitor-facing output.

## 11. Builder-check answers (my calls unless marked)

1. **Where the board's number comes from.** No schema change. The desk already marks patients Arrived / Completed / No-show on the admin Today screen.
   - For a session that is running, the board shows **"Seen up to No. N"**, where N is the highest `completed` number. A no-show counts as passed.
   - If nothing is marked yet, the board keeps today's "In session" state.
   - It never claims more than the desk recorded. "Now seeing" wording is dropped, because it would be a fake claim if staff don't mark patients.
2. **Board states.** All existing states and behaviours stay, restyled: On duty, Next, Tonight, the "Book No. N" link, Full, Not in (leave), Closed, In session, the Tomorrow group, and the 24-hour OPD / night duty rows.
   - The only new state is "Seen up to No. N".
   - `tests/board_test.php` and the Sinhala strings stay valid; new strings get en + si.
3. **"of 30" and "12 left".** "of 30" is `max_patients`; "12 left" is `max_patients` minus active bookings, the same count the booking page uses. Numbers are called in order, which is how channelling works.
4. **Refresh endpoint.**
   - A small public JSON endpoint is fine if it returns only what the board already shows: session id, state key, seen-up-to number and seats left. No patient data.
   - It is cache-safe for 30 s and polled every 60 s only while the page is visible.
   - On the static preview and Cloudflare Pages, there is no endpoint. The board shows the build-time numbers and stops polling quietly after the first failed fetch.
5. **JS budget.** 25 KB gzip covers site.js plus any new public JS and inline scripts; admin.js is excluded. If the ports don't fit, simplify them, for example by using the existing date strip instead of a month grid.
6. **Fonts.**
   - Bricolage Grotesque is the one new family, self-hosted as WOFF2 (Latin plus digits subset, weights about 700–800) with its OFL licence file.
   - `fc-digits` stays for body digits; Atkinson and Noto Sinhala keep loading as today.
7. **Paths.** Fixed in §3.
8. **Session-based states.** "Starts at", "Finished" and "Seen up to" apply to scheduled clinic sessions. OPD on-duty rows keep their current states. Overnight sessions use the existing `is_overnight` / `session_start_ts` logic.
9. **Ticket.**
   - The number flips in from blank once. No JS and print show the plain number.
   - "Add to calendar" is `ics.php` and "My booking" is `check.php`.
10. **Language switch.** It stays a normal link. Before it navigates, it saves the scroll position as a fraction of the page height in sessionStorage, and the other language's page restores it on load. No in-place swap.

## 12. Addendum (owner, on approving): photos and videos the hospital can add

The owner approved the design and asked that **photos and videos can be added**. Staff should be able to put the hospital's own photos and videos on the site, without a developer.

- **Admin → "Photos & videos"** (main admin and staff), for adding, editing, ordering and deleting items. Each item has:
  - a kind: photo, an uploaded video, or a video link;
  - a title and a caption (en; si through the existing Translations page);
  - an "On the home page" tick;
  - published on/off.
- **Photo items** go through the existing `save_photo()` pipeline: resized, with the `_600` variant, under `uploads/site/`.
- **Video items:**
  - **Video link** (recommended in the admin help text, best for patients on mobile data): a YouTube or Facebook video URL. It is validated against an allow-list of those hosts and stored as the video id or URL. The public page shows a lightweight poster with a play button (the YouTube thumbnail, or a placeholder for Facebook) and loads the real player only when tapped, from `youtube-nocookie.com`.
  - **Uploaded video:** MP4 (H.264) or WebM only, checked by MIME and extension, with a size limit of 25 MB or the server's `upload_max_filesize`, whichever is lower; the admin shows the effective limit. A poster photo is required, through `save_photo()`. Files are stored with random names under `uploads/site/`. Uploaded videos play with `preload="none"`, controls and `playsinline`, and never autoplay.
- **Public "Photos & videos" page** (`gallery.php`, en and si, in the "Hospital" footer column and the menu sheet):
  - a grid of posters;
  - a photo opens in an accessible lightbox (Escape and back close it, focus is trapped and returned);
  - a video plays inline.
  - Without JS, links go to the full image or to the video page or file.
- **Home page:** if any item is ticked for the home page, a "Photos & videos" band shows up to 6 of them. It is a horizontal scroll strip on phones and a grid on desktop, and links to the full page. With no items, the band is not shown.
- **Data:** a new `media` table, created in a new migration that bumps `schema_version` and follows the `db_add_column` / IF NOT EXISTS pattern. Sample data on scratch DBs adds a few items using the existing `assets/sample` photos and one YouTube-style link placeholder, which is never seeded into live databases.
- **Build and preview:** `tools/build-preview.php` builds the gallery pages and copies the sample media.
- **Limits:**
  - the 200 KB image gate applies to posters;
  - nothing on the home page loads video bytes until tapped;
  - uploads keep the existing safety checks: CSRF, main/staff role checks, re-encoding of images, and no execution in `uploads/`. The existing `.htaccess` is checked to make sure it covers `.mp4` and `.webm` as static files only.
- **Non-goal:** no live streaming and no video editing.
