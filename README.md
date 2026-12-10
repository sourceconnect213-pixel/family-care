# Care Hospital, Kelaniya: website and doctor channelling

A dynamic website for Care Hospital, Kelaniya. Patients can:

- browse doctors by specialty
- see each doctor's weekly timetable and open dates for the next 30 days
- book an appointment number online, with an estimated time and the fees to pay at the counter
- check or cancel their booking using the reference number and their mobile number

Staff use an **admin panel** at `/admin` to:

- see today's sessions, how full each one is, and the latest bookings (dashboard)
- manage appointments: filter by date, doctor or status; search by name, phone, NIC or reference; mark patients Arrived, Completed, Cancelled or No show
- add walk-in and phone bookings (the front desk can still book after online booking closes)
- print the patient list for each session, or download appointments as a CSV file (opens in Excel)
- add and edit doctors (photo, specialty, qualifications, fee) and their weekly sessions (day, time, maximum patients, minutes per patient, room)
- mark a doctor on leave for a date range, for all sessions or one session; online booking closes for those dates
- edit specialties, hospital details (phone, address, opening hours, hospital charge, booking window) and staff accounts

The **public website** has a two-row header with large "Channel your doctor" and call buttons, a home page with a photo hero and the live channelling board, an A–Z services panel (medical and general services), a numbers strip, an About section, feature cards (Laboratory, Cosmetics), health tips and news with YouTube videos, a hotline band in the footer, and floating Emergency and Channelling buttons. All of it is edited in the admin panel under **Website**: home page text, photos and numbers; pages (About us, Laboratory, Cosmetics, Facilities, Careers, or new ones); health tips and news; and general services.

**Doctors and the OPD.** Doctors are either *channelling* doctors (patients book a numbered appointment online) or *walk-in OPD* doctors (no booking: the site shows their duty times). The OPD page shows who is on duty right now and a colour-coded weekly roster (day, evening and night shifts). Night shifts are entered with an end time earlier than the start (for example 9.00 pm to 6.00 am) and run into the next morning. The home page board always shows the OPD doctor on duty and today's specialist clinics.

**Department pages.** Every specialty with doctors gets a page with an introduction, "what we offer", its doctors and their next open session, and contact details (phone, hours, location). Edit them in Admin → Departments.

**Careers and contact.** A Careers page with vacancies and an application form that accepts a CV (PDF or Word); and a Contact page with a question/feedback form and an optional embedded Google Map. Every form needs the visitor's consent, is protected against spam, and lands in **Admin → Inbox**, where staff mark messages *new*, *in progress* or *done*, download CVs and export to CSV. If SMS is on, the official number gets a text for each new message.

**IHT Training.** The Institute of Health & Technology (the hospital's training arm) has its own page in the IHT colours: courses by level (diploma, certificate, short course) with duration, intake and fee, an application form, and IHT news. It is also linked from the header, the home page and the footer. Edit it in Admin → IHT Training.

**Who signs in where.**

| Account | Where | Sees and does |
|---|---|---|
| **Development team** | `/admin` | Full access, like the main admin; only a development team account can make another one |
| **Main admin** | `/admin` | Everything: all appointments, front desk, lab, inbox, doctors and sessions, website content, **staff accounts**, **doctor logins**, hospital settings and SMS |
| **Reception** | `/admin` | Front desk only: Reception, patient profiles, invoices, doctor slips, day totals, appointments, lab orders |
| **Lab & nurses** | `/admin` | Lab only: lab orders, lab test prices, uploading lab reports |
| **Staff** | `/admin` | Appointments, inbox, doctors' sessions and leave, website content. Not staff accounts, doctor logins, settings or SMS |
| **Doctor** | `/portal` | Their own appointments, timetable and leave; their name, post, photo, qualifications and FAQ |
| **Patient** | `/account.php` | Their appointments (date, doctor, token, price), bills (paid and to pay) and lab reports |

The first account, created at `/admin/` on a new site, is the main admin. The main admin adds staff accounts in Admin → Staff accounts, and sets up every doctor's username and password in Admin → **Doctor logins**, which also shows each doctor's upcoming bookings and last sign-in. There is always at least one main admin.

**Setting up doctors' logins.** Every doctor already has a username (for example `dr.gamage`). In Admin → Doctor logins, the main admin presses **Create logins for all doctors without one**: each doctor gets a temporary password on a printable slip (shown once only; passwords are never stored in readable form). At first sign-in the doctor must choose their own password. If a slip is lost, press **New temporary password** for that doctor.

Each **doctor gets their own login** at `/portal`. There they see only their own patients: new bookings are highlighted, with a 14-day overview, each session's patient list (number, estimated time, age, phone, note) and their timetable and leave. They can mark patients Arrived, Completed or No show, and change their password. The admin sets up each doctor's username and password on the doctor's page in the admin panel.

**SMS messages** (Admin → SMS messages), sent through a Sri Lankan SMS gateway (Notify.lk or Text.lk) under the hospital's sender ID:

- the patient gets a confirmation (number, estimated time, reference) and a message if the booking is cancelled
- the hospital's official number gets an alert every time a doctor is channelled or a booking is cancelled; doctors' personal numbers are never used
- every message is logged with whether it was sent, and there is a "Send a test SMS" button

**Online channelling.** A booking made on the website costs one price, **Rs. 5,000** (Admin → Hospital settings → online channelling price), which covers the consultation and the medicine. It is paid at the reception counter, in cash or by online transfer; there is no video call and no card payment on the website. The confirmation SMS gives the date, doctor, token number and amount.

**Front desk (Admin → Reception).** Type a phone number, name or patient number to bring up a registered patient: details, past visits, invoices and payments, and what they still owe. Every booking (online or at the desk) registers the patient by phone and makes a **channelling invoice** (number `C-yymmdd-001`) with date, token, patient name, age and phone, doctor, booking time and print time. Tick **Loyalty** for 10% off (Admin → Hospital settings) and the invoice updates. Take full or part payments, cash or online, and correct a payment if needed. Invoices print on **A5**. The **doctor slip** (A5) carries patient, doctor and token, with space for the doctor to write medicines and lab tests; the patient brings it back to reception.

**Lab.** Reception or the lab ticks the tests on the patient's profile; that makes a separate **lab invoice** (`L-yymmdd-001`, A5). The lab uploads the report against that invoice, with the referring doctor's name. The report opens for the patient (in My account or Lab reports) **only when the lab invoice is fully paid**. Admin → Day totals shows patients, new patients, channelling and lab billed, cash and online collected, for any date, with a CSV download.

**Patient accounts.** Patients sign in at `/account.php` (or from the band on the home page) with their name and mobile number; a 6-digit code (5 minutes, 5 tries) comes as a **normal SMS** through the SMS gateway in Admin → SMS messages. If you prefer WhatsApp, choose it in Admin → Hospital settings → "Patient sign-in codes go by" and fill in the Meta WhatsApp Cloud API details (access token, phone number ID, an approved *authentication* template); if WhatsApp fails, the code still goes by SMS. Codes are stored hashed and never written to the SMS log. Patients can also reach the hospital on WhatsApp **070 299 1777** (floating button, contact page).

**Patient sign-in with Firebase (optional).** Instead of the hospital's own code, Google's Firebase Authentication can send and check the SMS code. It is off by default; with it off, or in a browser without JavaScript, or if Firebase fails before sending, sign-in works exactly as above. To switch it on:

1. In the [Firebase console](https://console.firebase.google.com/) create a project (or use an existing one) and add a **Web app** to it.
2. Authentication → Sign-in method: enable **Phone**.
3. Authentication → Settings → Authorized domains: add `carehospitalkelaniya.com` (and `www.carehospitalkelaniya.com` if the site answers there).
4. From the web app's config (`firebaseConfig`), copy `apiKey`, `projectId` and `authDomain` into Admin → Hospital settings → the Firebase fields, and set "Patient sign-in with Firebase" to On. The API key is public by design (it goes to the browser); access is limited by the authorized domains.

The sign-in page then loads the Firebase JS SDK (pinned version, from `www.gstatic.com`, on that page only) with an invisible reCAPTCHA. After the patient types the code, the browser sends Firebase's ID token to the site, which checks it against Google's public certificates (signature, expiry, project, issuer) and that it is for the number typed, then signs the patient in the usual way. Google's certificates are cached in `data/firebase-certs.json`. **Cost:** Firebase phone sign-in is billed per SMS on the Blaze (pay-as-you-go) plan, at Google's rate for Sri Lanka, with a daily SMS quota per project; set a budget alert in Google Cloud and, if you like, restrict SMS regions to Sri Lanka (Authentication → Settings → SMS region policy).

**Patient reviews.** Admin → Patient reviews holds the quotes for the home page slider "What our patients say" (arrows, dots, a new review every 6 seconds with a Pause button). Add only real reviews, with the patient's permission. A review can be English-only, Sinhala-only or both, and can be linked to a doctor so it also shows on that doctor's page. With no reviews the section is hidden.

**Doctors' own accounts.** A doctor can ask for a login at `/portal/register.php`. The request stays switched off and hidden from the website until the main admin approves it in Admin → Doctor logins (a note appears on the dashboard).

Colours come from the logo: navy blue `#0B2265` and red `#E30613`.

## Requirements

- PHP 8.1 or newer with `pdo_sqlite` (standard on most cPanel hosting) and `gd`
- Apache (the included `.htaccess` files protect the database and `uploads/private/`, which holds CVs and patient lab reports). On any other server (nginx, for example) you must deny `data/` and `uploads/private/` yourself, or the files can be downloaded. nginx example:

```
location ~ ^/(data|uploads/private)/ { deny all; }
```

No database server is needed: data is stored in `data/family_care.sqlite`, created automatically on first visit. The live site uses Supabase (PostgreSQL) instead: see [Database: Supabase](#database-supabase). MySQL also works: to use it, set `DB_DRIVER` to `mysql` in `includes/config.php`, fill in the connection details and create an empty database. The tables are created for you.

## Database: Supabase

The live database is the Supabase project `zjdovqayygfnovjvylmr` (Mumbai). The website's tables are in a private schema, `care`, that the Supabase web API does not serve, so the public API keys cannot read patient data.

- **Who can read the data:** only the `care_app` database role, which owns the tables. `anon`, `authenticated` and `service_role` have no access to the schema. Row Level Security is on for every table with no policies, so any other role that ever gets access still sees no rows. The PHP code checks who may see what (admin roles, doctors see only their own patients, patients only their own records).
- **Connect the website:** copy `includes/config.local.example.php` to `includes/config.local.php` on the server and put in the `care_app` password. The hosting needs PHP with `pdo_pgsql` and must allow outgoing connections to port 5432. Never put the password in `includes/config.php` or in git.
- **Move a SQLite database across:** `php tools/sqlite-to-pgsql.php data/family_care.sqlite care > import.sql` writes one transaction that empties the `care` tables, copies every row (parents before children) and resets the id counters. Run it as `care_app`. The source must already be at the current schema version: open the site once on it first.
- **Tests:** `php tests/run.php` uses SQLite. To run the same tests on PostgreSQL, set `FC_DB_DRIVER=pgsql` and `FC_DB_HOST`/`FC_DB_PORT`/`FC_DB_USER`/`FC_DB_PASS` to a **local** server: each test file gets its own throw-away schema, and the runner refuses any host that is not on this machine.
- **Back-ups:** Supabase keeps daily back-ups on paid plans. On the free plan, export regularly (Supabase → Database → Backups, or `pg_dump --schema=care`).

## File storage: Cloudflare R2

Uploaded files (doctor and website photos, videos, CVs from Careers, patient lab reports) are kept in `uploads/` on the server. That stays the default. Optionally they can live in a Cloudflare R2 bucket instead, so they survive a move to new hosting and do not fill the hosting disk. R2 is switched on only by settings in `includes/config.local.php` (never in the database or the admin panel); with `R2_BUCKET` missing or empty everything works from `uploads/` exactly as before. R2 is not enabled on the hospital's Cloudflare account yet.

1. **Turn R2 on:** Cloudflare dashboard → R2 Object Storage → enable it (Cloudflare asks for a payment method even for the free tier).
2. **Create the bucket**, for example `care-hospital-uploads`. Leave **Public access** off (no r2.dev address).
3. **Create an API token:** R2 → Manage R2 API Tokens → Create API token, permission **Object Read & Write**, applied to **this bucket only** (not all buckets, never Admin). Copy the Access Key ID and Secret Access Key (shown once), and note the Account ID.
4. **Fill in `includes/config.local.php`** (see the commented lines in `includes/config.local.example.php`): `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`. Never commit that file.
5. **Copy the existing files across** before switching over (see below), then upload a test photo in Admin and download a lab report to check.

How it works: the files keep the same names as keys (`doctors/abc.jpg`, `site/abc.jpg`, `private/abc.pdf`), so the database does not change. Photos are still checked and resized on the server first, then uploaded. Requests are signed (AWS Signature V4) by `includes/s3.php`; `includes/storage.php` is the one place that decides between disk and R2.

- **Photos and videos** are served by `media.php?f=site/abc.jpg`, which fetches them from the bucket with long browser caching. Optionally, give the bucket a **custom domain** (R2 → bucket → Settings → Custom Domains) and set `R2_PUBLIC_URL` to it, so images load straight from Cloudflare. A custom domain makes **every** object in that bucket public, so then also create a second bucket with no public access for private files and set `R2_PRIVATE_BUCKET` (give the token access to both buckets). Without `R2_PRIVATE_BUCKET` the site refuses to store CVs and lab reports rather than put them in a public bucket.
- **CVs and lab reports stay private:** never make `private/` (or the private bucket) public, never give it a custom domain or r2.dev address. They are only ever sent by `admin/download.php`, `reports.php` and `account.php` after the usual checks (staff sign-in, report number and phone, patient account and paid invoice); `media.php` refuses them.
- **Moving existing files:** `php tools/upload-to-r2.php` lists what it would copy from `uploads/` (a dry run, nothing changes); `php tools/upload-to-r2.php --apply` copies every file the bucket does not have yet, and can be run again safely. It never deletes local files: keep `uploads/` (and back it up) until the site has worked on R2 for a while. Like every tool it runs only from the command line and answers 404 on the web.
- **Back-ups:** R2 keeps one copy of each file. Copy the bucket regularly (for example with `rclone`), or keep `uploads/` as well.
- **Tests:** R2 cannot be tested live yet; `tests/storage_test.php` checks the signing against AWS's published examples and runs uploads, downloads, deletes, `media.php` and the copy tool against a fake S3 server.

## Hosting on Vercel

The site also runs on [Vercel](https://vercel.com) as one serverless PHP function (the community runtime
`vercel-php@0.7.4`, PHP 8.3), with the database on Supabase. `vercel.json` sends `/assets/…` straight to Vercel's CDN
and every other address to `api/index.php`, which runs the page the address names (`/` → `index.php`, `/admin/` →
`admin/index.php`) and answers 404 for everything else (`includes/`, `data/`, `tests/`, `tools/`, `uploads/`, hidden
files, `..`). `.vercelignore` keeps tests, tools, documents and local data out of the deployment.

1. Vercel → Add New → Project → import this GitHub repository. Framework preset: **Other**; no build command, no output directory.
2. Settings → Environment Variables (Production, and Preview if you use it):

   | Name | Value |
   |---|---|
   | `FC_DB_DRIVER` | `pgsql` |
   | `FC_DB_HOST` | the Supabase pooler host (Supabase → Connect), e.g. `aws-0-ap-south-1.pooler.supabase.com` |
   | `FC_DB_PORT` | `5432` (session pooler) or `6543` (transaction pooler, see below) |
   | `FC_DB_NAME` | `postgres` |
   | `FC_DB_USER` | `care_app.<project ref>` (the app role, never `postgres`) |
   | `FC_DB_PASS` | the care_app password — mark it **Sensitive** |
   | `FC_DB_SCHEMA` | `care` |
   | `FC_DB_SSLMODE` | `require` |
   | `FC_DB_EMULATE_PREPARES` | optional, `1` with the transaction pooler (port 6543): no server-side prepared statements |
   | `FC_DB_ROLE_DEFAULTS` | optional, `1` together with the one above once the role has its defaults: `ALTER ROLE care_app SET search_path = care; ALTER ROLE care_app SET timezone = 'Asia/Colombo';` (the site then skips its per-connection `SET`s, which a transaction pooler cannot keep) |

   With `FC_DB_DRIVER` set, `includes/config.local.php` is never read. Vercel sets `VERCEL=1` itself; that switches on
   the two points below.
3. Deploy, then Settings → Domains → add `carehospitalkelaniya.com` (and `www.`) and set the DNS records Vercel shows.
4. Vercel's free Hobby plan is for non-commercial use only: a hospital website needs the **Pro** plan.

What is different on Vercel (the disk there is read-only and every request may run on a fresh instance):

- **Sessions** are kept in the database (table `sessions`; `FC_SESSIONS=db` or `files` chooses explicitly elsewhere).
- **Uploaded files** (photos, videos, CVs, lab reports) are kept in the database (table `files`; `FC_STORAGE=db`,
  `local` or `r2` chooses explicitly). Photos and videos are sent by `media.php` with year-long caching, so Vercel's CDN
  serves them after the first visit; CVs and lab reports only through the pages that check who is asking.
- **Uploads are limited to 4 MB** (Vercel refuses requests over 4.5 MB); the forms say so. Put longer videos on YouTube.
- Vercel's PHP has no GD, so photos are stored as uploaded (checked, camera metadata such as GPS removed from JPEGs,
  not resized). Resize large photos before uploading them.
- Cache files (Google's sign-in certificates) go to the temp directory instead of `data/`.

Back-ups: everything — content, bookings, sessions and uploaded files — is in the Supabase database, so Supabase's
daily back-ups (Pro: point-in-time recovery) cover the whole site; keep an occasional `pg_dump` of the `care` schema of
your own as well. Locally, `php -S 127.0.0.1:8123 api/index.php` runs the site the way Vercel does.

## Put it online (cPanel)

1. Upload the website files to `public_html` (or a sub-folder). Do **not** upload `tests/`, `tools/`, `docs/` or `.github/`: they are for development and checks only. (If `tests/`, `tools/` or `docs/` are uploaded by mistake they are still blocked: each has a deny-all `.htaccess`, and every test and tool script answers 404 unless run from the command line. `.github/` holds no PHP.)
2. Make sure `data/`, `uploads/doctors/`, `uploads/site/` and `uploads/private/` are writable by PHP (permissions 755 or 775).
3. Open `https://your-domain/admin/` and create the **main admin** account. That setup page only works once.
4. In **Hospital settings**, replace the placeholder phone numbers, email, address and Google Maps link.
5. In **SMS messages**, choose the provider, enter the API details and sender ID from your SMS account, and the hospital's official number. Press "Send a test SMS".
6. In **Doctors & sessions**, replace the six sample doctors with the real doctors and their sessions. Delete or hide the samples.

## Run it on your computer

```bash
php -S localhost:8080
```

Then open http://localhost:8080, http://localhost:8080/admin and http://localhost:8080/portal.

## The redesign, two languages and photos

The public site was redesigned in phase 1: a white and royal-blue look, red used only for channelling and emergency actions, a mobile-first layout with a phone and tablet bottom bar (a red "Emergency call" button, shown only once an emergency number is entered in Admin → Hospital settings, and an outlined "Channel a doctor" button; on wider screens the header carries both instead), and a home page built around the live channelling board. The admin panel and doctor portal keep their own look and are always in English.

**Two languages.** Every public page is in English and Sinhala. The language switch in the header (`?lang=si` or `?lang=en`) remembers the visitor's choice in a cookie. English text lives in `includes/lang/en.php` (the list of keys); Sinhala is in `includes/lang/si.php`; anything missing in Sinhala falls back to English. SMS messages are always English.

**Admin → Settings → Translations.** The main admin reviews the Sinhala wording here: search for a text, edit the Sinhala, and mark it reviewed (or filter to what is not yet reviewed). Edits are saved in the database and override `si.php` without a code change. Keep every `{placeholder}` (for example `{ref}` or `{n}`) exactly as in English, because the site fills those in; a translation that drops or renames one is rejected. Specialty names in Sinhala are edited in Admin → Specialties.

**Photos.** There is no stock photography in the code. Add real photos through the admin panel: the home page and About photos in Admin → Website → Home page (with alternative text), a doctor's photo in Admin → Doctors (or by the doctor in the portal profile). Uploads are checked as real images and kept in `uploads/` (not in git). Until a photo is added the site shows a cartoon picture (see Doctor pictures).

**Doctor pictures.** A doctor without a photo shows a cartoon picture: male, female or white coat. Staff choose it in Admin → Doctors & sessions → the doctor, and the doctor can choose it in Portal → My profile. Everyone starts on the white coat; no gender is ever guessed from a name. An uploaded photo always replaces the cartoon.

**More patient pages.**

- **Lab reports** (`reports.php`): staff upload a report in Admin → Lab reports; the patient gets a report number and downloads the file with that number and their phone number.
- **Health checks** (`health-checks.php`): packages are managed in Admin → Health checks; the page says "coming soon" until any are added.
- **Change date** in My booking (`booking.php`): a patient moves a booking to another date; the new booking is made and the old one cancelled together.
- **Call me back**: a strip above the footer on public pages; the number lands in Admin → Inbox as a "Call back" and, if SMS is on, the official number gets a text.

**Photos & videos.** Admin → Photos & videos lets staff add three kinds of item, which appear on the Photos & videos page (and the home page when "On the home page" is ticked): a photo, a video file, or a YouTube or Facebook link. Links are accepted only from youtube.com, youtu.be, m.youtube.com, facebook.com (also m.facebook.com and web.facebook.com, and the share links its Share button copies) and fb.watch. A video file is limited to the lower of 25 MB and the server's `upload_max_filesize` (the form shows the actual limit), and needs a poster picture. A YouTube tile's thumbnail image loads from `i.ytimg.com` when the page opens; the YouTube player itself loads only when someone taps the tile. Photos, posters and uploaded video files are kept in `uploads/site/` (not in git), so back that folder up too.

## Checks

Every push runs these in GitHub Actions (job `checks` in `.github/workflows/preview.yml`); the preview is only published when they all pass. To run them yourself (PHP 8.1+ with pdo_sqlite, gd, curl and mbstring):

```bash
php tests/run.php                 # unit and HTTP tests, each file on its own temporary database; includes the preview build
                                  # and the database upgrade from every earlier version (1 to 7)
php tools/check-pages.php         # every page in English and Sinhala, admin and portal: status, PHP warnings,
                                  # missing translations, broken links, images without alt, English left on Sinhala pages
```

The browser sweeps need Node, Playwright with its Chromium (`npm install --no-save playwright && npx playwright install chromium` in `tools/`, or a global install) and axe-core (`cd tools && npm install`):

```bash
node tools/ui-check.js                          # 320 to 1440 px: sideways scrolling, axe (WCAG 2.2 AA), 44 px tap
                                                # targets, focus ring, menu, no-JavaScript booking; screenshots in tools/out/
node tools/interaction-audit.js --fresh --axe   # every link, button and form, page by page, with and without JavaScript
```

Each sweep builds its own fresh sample site on a temporary database (the real `data/` database is never touched) and exits with code 1 and one line per problem. Node is only used for these checks; the website itself needs only PHP.

## Online preview (github.io)

`tools/build-preview.php` builds a read-only copy of the whole site (public pages, admin panel and doctor portal) with sample data, as plain HTML. The public pages are built in both languages: English at the root (`index.html`) and Sinhala under `si/` (`si/index.html`); the language switch jumps between the two, and the admin panel and doctor portal exist only in English. Nothing typed into the preview is saved. The GitHub Actions workflow `.github/workflows/preview.yml` publishes it to GitHub Pages on every push and once a day.

One-time setup: on GitHub open the repository's **Settings → Pages**, and under "Build and deployment" set **Source** to **GitHub Actions**. On a free GitHub account the repository must be public for Pages to work. The preview address will be `https://<github-username>.github.io/<repository-name>/`.

The same preview is also on Cloudflare Pages at <https://fcare-hospital.pages.dev>; how it updates, and the steps to put the real site behind Cloudflare once a domain and PHP hosting are bought, are in [docs/deploy/cloudflare.md](docs/deploy/cloudflare.md).

To build it yourself: `php tools/build-preview.php _site`, then open `_site/index.html` (or `_site/si/index.html`). `tests/preview_test.php` builds it and checks that no `.php` link or build-server address is left and that the Sinhala pages stay inside `si/`.

## How appointment numbers work

Each weekly session has a maximum number of patients and minutes per patient. Patients get the next number in order. The estimated time is the session start plus `(number − 1) × minutes per patient`. Bookings are locked while a number is being given out, so two patients can never get the same number, and a session never goes over its maximum. Cancelled numbers are not reused, so numbers on printed lists stay stable.

Online booking closes 30 minutes before a session starts (change this in settings).

## Security

- Doctors can only see and update their own patients, and can't open the admin panel.
- The SMS API key is never shown again after it is saved.
- Admin and doctor passwords are hashed; sign-in is limited to 5 failed tries per IP address per 15 minutes; sessions time out after 2 hours idle.
- Every form is protected against cross-site request forgery.
- All database queries use prepared statements, and all output is escaped.
- Uploaded photos are checked as real images and renamed; scripts can't run from the uploads folder.
- Online bookings are limited to 3 per phone number per session and 10 per device per hour, with a hidden spam trap.
- Use HTTPS on the live site (free with cPanel AutoSSL / Let's Encrypt).

## Files

```
index.php, doctors.php, doctor.php, timetable.php   public pages
services.php, page.php, news.php, post.php          services, information pages, health tips
opd.php, specialty.php                              OPD duty roster, department pages
careers.php, contact.php                             forms that go to Admin → Inbox
callback.php                                        the call-me-back strip (saves to Admin → Inbox)
reports.php                                         patients download lab reports
health-checks.php                                   health check packages
academy.php                                         IHT Training courses and applications
book.php, booking.php, check.php                    booking, confirmation, check/cancel
account.php                                         patient account: SMS/WhatsApp or Firebase code sign-in, appointments, bills, reports
includes/firebase.php, assets/js/account-firebase.js  optional Firebase phone sign-in (ID token check, browser side)
admin/reception.php, patient.php, invoice.php,      front desk: lookup, patient profile, invoices (A5),
admin/slip.php, day.php                               doctor slip (A5), day totals
admin/lab_orders.php, lab_tests.php                 lab invoices and test prices
includes/frontdesk.php, includes/whatsapp.php       patients, invoices, payments, lab gate; WhatsApp Cloud API
admin/                                              admin panel
portal/                                             doctor login area
tools/build-preview.php                             builds the github.io preview
tools/check-pages.php, tools/ui-check.js,           quality sweeps (see Checks); tools/package.json is for
tools/interaction-audit.js                            these only (axe-core), never needed on the server
tests/                                              tests: php tests/run.php
includes/                                           config, database, shared functions and templates
assets/                                             CSS, JS, logo
data/                                               SQLite database (not in git)
uploads/doctors/, uploads/site/                     doctor and website photos (not in git)
uploads/private/                                    CVs sent through Careers and patient lab reports: blocked from the web, staff download CVs in the Inbox
includes/storage.php, includes/s3.php               uploaded files on disk (default) or in Cloudflare R2 (see File storage)
media.php                                           photos and videos from R2 when the bucket has no public domain
tools/upload-to-r2.php                              copies uploads/ to the R2 bucket (dry run unless --apply)
```

## Back-ups

With SQLite: download `data/family_care.sqlite` and the `uploads/` folder regularly. That is the whole database. With Supabase: export the `care` schema (see [Database: Supabase](#database-supabase)) and download `uploads/`.
