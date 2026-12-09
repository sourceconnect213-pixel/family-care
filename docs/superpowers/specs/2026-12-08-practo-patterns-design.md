# Practo patterns for Care Hospital (2026-12-08)

## Intent
The owner asked for the site to work "like practo.com", with Care Hospital's own details and no mistakes. Practo is
another company's brand, so we take **patterns only**: layout order, the fields a patient looks for, and the filters.
We copy none of its text, colours, logo, illustrations or names, and nothing that would make a patient think this is Practo.
Research: Practo's home page, two specialty listings, a doctor profile, /tests and /consult (read as text. A bot check
blocked browser screenshots, and we did not get around it).

## What exists already (no change)
- Hero search and the specialty grid.
- Doctor cards with the next date and sort (soonest, fee, name), plus Book, Call and Directions.
- Health checks with need chips and report times, lab reports by number and phone, Change date, Call me back.
- A multi-column footer.

## Goals (the gaps a patient would notice)
1. **Doctor details Practo shows that we can't yet store.** Add the following:
   - years of experience;
   - SLMC registration number;
   - services/treatments (one per line);
   - education (one per line).

   Staff edit them in Admin and the doctor edits them in the portal. Every field is optional, and **nothing shows until
   it is filled**. We never claim "verified": the profile shows the registration number as a plain fact.
2. **Doctor profile:**
   - the header gives qualifications, then "N years experience", then the registration number;
   - an in-page section bar (About, Timings, Services, Education), showing only the sections that have content;
   - Timings lists each weekday with its sessions, and two sessions on one day show side by side as split shifts;
   - Services show as chips and Education as a list.
3. **Doctors directory:**
   - a result count heading ("N doctors");
   - availability chips: Today, Tomorrow, Next 7 days;
   - an experience filter (5+, 10+, 15+ years), shown only when at least one doctor has experience filled in;
   - on each card, "N years experience" and "Rs N consultation fee" lines, each shown only when it has a value;
   - an FAQ block under the list. Its answers come from real data: the fee range of active doctors, how to book, walk-in OPD, and how to change a booking.
4. **Home:** add Health checks and Lab report tiles to the action tiles next to the board. Each tile has an icon, a title and a one-line benefit.
5. **Health checks:** a three-step "How it works" strip: choose a check, visit or call to book, then get the report online with your report number.

## Non-goals and anti-goals
- No cart, payments, app download, video consult, ads, ratings or patient stories (there is no review system),
  home sample collection, or city/locality pages.
- No Practo copy, colours, logo or names. No "verified" badge we cannot back up.
- No change to the booking flow or its hooks.

## Constraints
Keep the existing global constraints of the v3 plan:
- en and si for every string;
- e() on output;
- reduced motion respected;
- no transform on .btn;
- red only for Book, Channel and emergency;
- tokens --r-card, --r-pill and --mist;
- JS under 25 KB gzip;
- pages work without JS;
- all four sweeps at 0.

## Approaches
- **Chosen:** add the Practo patterns to the existing v3 design. It is small, keeps the brand, and reuses tested code.
- **Rejected: a pixel copy of Practo.** It uses another company's brand and could confuse patients.
- **Rejected: a full rewrite to Practo's layout.** It throws away tested work for no patient gain.

## Left to the builder
Exact markup, class names, the FAQ wording, and where the filters sit on a phone (a chip row that scrolls is fine).
