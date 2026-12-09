# Cloudflare: the preview now, the real site later

## 1. Now: the free preview on `fcare-hospital.pages.dev`

There are two copies of the read-only preview, built by `php tools/build-preview.php _site`:

- **github.io**, which the `deploy` job in `.github/workflows/preview.yml` publishes on every push;
- **Cloudflare Pages**, project `fcare-hospital`, at <https://fcare-hospital.pages.dev>.

Both show the whole site in English and Sinhala, using sample data and the preview banner. Booking, sign-in and admin don't run on the preview. Cloudflare Pages serves plain files only, and the real site needs PHP.

### How the Cloudflare copy is updated

- **Today (already live):** the Pages project runs one small `_worker.js`. For every visit it fetches the same page from the github.io preview and passes it on, so `fcare-hospital.pages.dev` always shows the latest published preview, with nothing to redeploy. It only accepts GET/HEAD and marks every page `noindex`. It was set up through the Cloudflare API on 2026-12-06. Its source is kept in `docs/deploy/pages-worker.js`.
- **Optional: a full copy on Cloudflare.** This keeps the preview working even if github.io is down. Add a repository secret `CLOUDFLARE_API_TOKEN` (Cloudflare → My Profile → API Tokens → Create Token → custom token with **Account → Cloudflare Pages → Edit**; GitHub → repository Settings → Secrets and variables → Actions → New repository secret). From then on, the `cloudflare` job in the workflow uploads the built files to Pages on every push, after the `checks` job passes, and replaces the `_worker.js`. If the token can see more than one Cloudflare account, also add a repository *variable* `CLOUDFLARE_ACCOUNT_ID`. Without the secret, the job does nothing and still shows green.
- **By hand:** on a computer signed in with `npx wrangler@4 login`, run:
  ```bash
  php tools/build-preview.php _site
  ```
  ```bash
  npx wrangler@4 pages deploy _site --project-name=fcare-hospital --branch=main
  ```

The token is a password: never put it in a file in this repository.

## 2. Later: the real site with a domain, PHP hosting and Cloudflare in front

Buy a domain and a PHP hosting plan first. The earlier budget was 2 GB cPanel hosting for LKR 2,750 a year and a `.lk` domain for LKR 5,000 a year. Then:

1. **Upload the site** to the hosting, following README → "Put it online (cPanel)".
   - Do **not** upload `tests/`, `tools/`, `docs/` or `.github/`.
   - Make `data/`, `uploads/doctors/`, `uploads/site/` (photos, videos and posters) and `uploads/private/` writable. Video uploads are limited to the lower of 25 MB and PHP's `upload_max_filesize`; raise `upload_max_filesize` and `post_max_size` in cPanel's MultiPHP INI Editor if you want the full 25 MB.
   - Open `https://your-domain/admin/` once to create the main admin account.
2. **Add the domain to Cloudflare** (Free plan): Cloudflare dashboard → Add a domain. Cloudflare reads the existing DNS records; check that the `A` record for the domain and the `www` `CNAME` point to the hosting server's IP. That IP is in cPanel, under "Shared IP Address".
   - Turn the orange cloud (Proxied) **on** for the website records.
   - Leave mail records (`MX`, `mail`) and `cpanel`/`webmail` records **grey** (DNS only).
3. **Change the nameservers** at the domain registrar to the two Cloudflare gives you. For `.lk`, use the LK Domain Registry or your reseller. This can take up to a day.
4. **SSL/TLS → Overview → Full (strict).**
   - Before switching, make sure the hosting has a valid certificate: cPanel → SSL/TLS Status → run AutoSSL. Otherwise use a free Cloudflare Origin Certificate installed in cPanel.
   - Then go to SSL/TLS → Edge Certificates and turn on **Always Use HTTPS** and **Automatic HTTPS Rewrites**.
5. **Caching.** Rules → Cache Rules → Create rule "Static files":
   - **Match:** URI Path starts with `/assets/` **or** `/uploads/`.
   - **Settings:** Eligible for cache, Edge TTL 1 month, Browser TTL 1 week.
   - CSS and JS links already carry `?v=` version numbers, so a change shows at once.
   - **Do not** cache anything else. Pages show live session times and the booking state.
6. **Rate limit the forms.** Security → WAF → Rate limiting rules → Create rule:
   - **Match:** URI Path is in `/book.php`, `/contact.php`, `/careers.php`, `/admin/login.php`, `/portal/login.php`, and Request Method equals `POST`.
   - **Rate (Free plan):** 5 requests per 10 seconds per IP. **Action:** Block for 10 seconds. The Free plan allows one rule, and only a 10-second period and a 10-second block. It slows a script down but does not stop a slow one.
   - Longer windows (for example 10 requests per minute, blocked for 10 minutes) need a paid plan.
   - The site has its own checks too: the single-use booking token and admin sign-in throttling.
7. **Protect the back office (optional, free).** Zero Trust → Access → Applications → Self-hosted, covering `your-domain/admin/*`.
   - Allow only the staff emails, so the admin sign-in page isn't public.
   - Leave `/portal/*` open, because doctors sign in from their phones.
8. **Check it.**
   - Open the site on a phone in both languages.
   - Book a test appointment, then cancel it in the admin.
   - Confirm `https://your-domain/data/family_care.sqlite` returns 403. The `.htaccess` blocks it.
   - Confirm `https://your-domain/tests/run.php` returns 403 or 404.
9. **SMS.** Only once the hospital has an SMS account: admin → SMS messages → enter the provider details and the official number, then press "Send a test SMS". SMS stays off until then.

Never commit to this repository: hosting passwords, the SMS API key, or a Cloudflare token.
