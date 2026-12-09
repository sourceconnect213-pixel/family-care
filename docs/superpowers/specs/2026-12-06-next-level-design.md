# F Care Hospital: next level (Phase 2, motion, business report, Cloudflare, media)

Date: 2026-12-06 · Status: **owner approved the order on 2026-12-06 and asked for it to be carried through to the end without further questions** ("karagena iwara wela kiyanna"). Builds on the approved redesign spec `2026-11-29-redesign-design.md` (§4 visual system, §8 admin/portal, §8a photos, §10 quality bar), which stays binding.

## 1. Intent

The owner wants the whole F Care Hospital (Kelaniya) website taken to the next level using every installed skill and tool, with no mistakes, and put online on Cloudflare. It must stay F Care Hospital: its own name, blue and red, its own design system. No other brand's look is copied.

## 2. Parts, in the owner's approved order

1. **Admin panel and doctor portal redesign (Phase 2)** — exactly as spec §8: same design system and tokens (`assets/css/fc-base.css`), Atkinson Hyperlegible Next type (same font link as the public header), slim top bar + collapsible left menu that becomes a sheet on phones/tablets, dashboard "Today" with per-session patient list and one-tap **Arrived / Completed / No show** buttons, tables that stack into cards under 760 px, one consistent form style with inline errors and a sticky save bar on long forms, doctor portal phone-first "My patients today" with large numbers and status buttons, login/setup/password restyled. English only. All permissions, roles, actions, URLs and POST fields stay exactly as they are.
2. **Public site motion and polish** — calm, clinical motion only: cross-document View Transitions between pages (CSS `@view-transition { navigation: auto; }`, progressive), sections and cards fade/rise in once as they enter the viewport (IntersectionObserver in `site.js`, content visible without JS), gentle hover/press lift on cards and buttons, the existing on-duty pulse kept. Everything is off under `prefers-reduced-motion: reduce`. No video, no parallax, no autoplaying carousels, no layout shift, no new dependency. Ideas may come from the MotionSites free library and `awesome-design-md` references, rebuilt in F Care's own style.
3. **Business report (Founder skills)** — run founder-cfo (unit economics of this project and of a repeatable "hospital website" offer for the owner's web business), founder-competitors and founder-pricing; write the result to `docs/business/2026-12-06-fcare-business-report.md` in plain English with a short Sinhala summary. Numbers trace to the invoice (LKR 72,000; LKR 20,000 owner share; LKR 5,000 friend's share; hosting/domain from the earlier budget) and to cited public prices. The report is not part of the website.
4. **Go live on Cloudflare (".dev for now")** — the owner chose a free Cloudflare `*.pages.dev` address for now. Cloudflare Pages serves static files only, so what goes there is the static bilingual preview build (`tools/build-preview.php`, same output as github.io, with its existing preview banner: booking/admin don't run there). Project name `fcare-hospital` (→ `fcare-hospital.pages.dev`, or the nearest free name). Deployed from CI on every push to the branch alongside github.io, gated on the `checks` job, if a Cloudflare API token can be provided as a repository secret; otherwise deployed directly from this environment. Plus a go-live kit `docs/deploy/cloudflare.md`: when the owner buys a domain and PHP hosting, how to upload (excluding tests/, tools/, docs/, .github/), point DNS through Cloudflare, SSL Full (strict), cache rules for `/assets/*`, a rate-limit rule on `book.php`/forms, and the admin setup steps.
5. **Images (and a video) with ElevenLabs** — after everything above passes, generate the site's photos with ElevenLabs: a home photo, an about photo, a banner per department, health-check and academy images, and generic article images. Rules: realistic, calm, Sri Lankan hospital setting, no text in the image, no logos of other organisations, no faces presented as F Care's named doctors (doctor photos stay the real ones the hospital uploads; initials-in-shield fallback stays). Saved as optimised JPEG/WebP through the existing photo pipeline sizes (1600 px and 600 px), with real alt text, as **sample content** in `tools/lib/sample_data.php` and the preview build only, so the live database is never overwritten and the hospital can replace each one in the admin. One short (≤5 s) muted hero loop may be generated only if it can be shown without hurting the quality bar: desktop ≥1024 px only, poster image first, not loaded under `prefers-reduced-motion` or Save-Data, never on phones; otherwise skipped. Credits are the owner's: one generation per image, no repeated retries.

## 3. Goals / anti-goals

- Goal: every page (public, admin, portal) passes spec §10 in both languages where they apply; the CI `checks` job stays green.
- Anti-goals: slower pages on phones; motion that distracts sick or elderly patients; any change to booking rules, roles or data; AI images that pretend to show real F Care staff; secrets in git.

## 4. Approaches considered

- **Cloudflare:** (a) Cloudflare in front of cPanel PHP hosting — chosen as the real go-live (kit written now, executed when domain + hosting are bought); (b) static copy on Pages — chosen for "now" (`.pages.dev`); (c) rewrite for Workers + D1 — rejected: weeks of rewrite, high bug risk.
- **Admin redesign:** (a) restyle on the shared tokens and keep markup/URLs (chosen: smallest change, no behaviour risk); (b) rebuild pages from scratch (rejected: risk to permissions and forms).
- **Motion:** (a) CSS + a few lines of JS, progressive (chosen); (b) an animation library or video backgrounds (rejected: weight, slow connections).
- **MotionSites:** no plan on the account → ideas only, free.

## 5. Left to the builder

Exact CSS, breakpoints within the spec, which admin forms count as "long" (≥8 fields), the motion durations (150–300 ms, ease-out), the ElevenLabs model and prompts within §2.5's rules, the Cloudflare deploy mechanism.
