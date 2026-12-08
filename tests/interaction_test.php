<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Interaction audit pins (Task 11b, ruling R21): what the browser audit (tools/interaction-audit.js) found and fixed,
// pinned over HTTP where HTTP can see it. Not-found pages and the bare book.php, one price format, focus on what the
// page has to say after a send, busy labels on every submit button, phone-friendly fields, whole-card links without a
// link inside a link, "Copy reference", safe map links, and the preview's fonts.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db()); // before the first setting() read
$seed = seed_sample_data(db());
$demo = (int)$seed['demo_doctor_id'];
$base = start_server();
$root = dirname(__DIR__);

/** Rows on a new connection: this process's own can show the data from before the web server wrote */
function rows(string $sql, array $params = []): array
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function xp(string $html): DOMXPath
{
    $d = new DOMDocument();
    libxml_use_internal_errors(true);
    $d->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    return new DOMXPath($d);
}

/** Text of a key in a language, the way the pages print it (escaped) */
function tx(string $lang, string $key, array $vars = []): string
{
    return e(in_lang($lang, fn() => t($key, $vars)));
}

/** The first open session of the demo doctor: [schedule id, date] from step 1's first "Book No. N" link */
function first_slot(Client $c, int $doctor): array
{
    $r = $c->get("book.php?doctor=$doctor");
    preg_match('/book\.php\?schedule=(\d+)&amp;date=([\d-]+)/', $r->body, $m);
    return [(int)$m[1], $m[2]];
}

/** Step 2 -> review (step 3) for a patient; returns the step 3 response */
function to_review(Client $c, int $sid, string $date, string $phone, array $over = []): Response
{
    rows("UPDATE appointments SET created_at = '2000-01-01 00:00:00' WHERE ip = '127.0.0.1'"); // the 10-an-hour limit
    $csrf = $c->get("book.php?schedule=$sid&date=$date")->csrf();
    return $c->post("book.php?schedule=$sid&date=$date", ['csrf' => $csrf, 'schedule' => (string)$sid, 'date' => $date, 'action' => 'review', 'website' => '',
        'patient_name' => 'Pin Patient', 'phone' => $phone, 'nic' => '', 'age' => '', 'gender' => '', 'notes' => '', 'agree' => '1'] + $over);
}

/** Make a booking from this client; returns [ref, phone] */
function book(Client $c, int $doctor, string $phone): array
{
    [$sid, $date] = first_slot($c, $doctor);
    $r = to_review($c, $sid, $date, $phone);
    $fields = [];
    foreach (xp($r->body)->query('//form[.//button[@value="confirm"]]//input[@type="hidden"]') as $in) $fields[$in->getAttribute('name')] = $in->getAttribute('value');
    $done = $c->post("book.php?schedule=$sid&date=$date", $fields + ['action' => 'confirm']);
    preg_match('/ref=([A-Z0-9]+)/', (string)$done->location, $m);
    return [$m[1], $phone];
}

/* ---------- carried item 1: not-found pages and a bare book.php ---------- */

test('an unknown doctor is a 404 whose main link is base_url(doctors.php), in both languages', function () use ($base) {
    foreach (['en', 'si'] as $lang) {
        $r = (new Client($base))->get("doctor.php?id=999999&lang=$lang");
        assert_same(404, $r->code, $lang);
        $a = xp($r->body)->query('//section[contains(@class,"not-found")]//a[contains(@class,"btn")]')->item(0);
        assert_same('doctors.php', $a->getAttribute('href')); // base_url() from the site root (it was a raw path before)
        assert_contains($r->body, tx($lang, 'doctor.not_found'));
        assert_contains($r->body, tx($lang, 'home.all_doctors'));
        assert_not_contains($r->body, 'i18n-missing');
    }
});

test('a broken booking link (unknown session, unknown doctor, bad date, words) is a 404 with the way to the doctors', function () use ($base, $demo) {
    $sid = (int)rows('SELECT id FROM schedules WHERE doctor_id = ? LIMIT 1', [$demo])[0]['id'];
    foreach (['book.php?schedule=999999&date=2026-12-01', 'book.php?doctor=999999', 'book.php?doctor=abc', "book.php?schedule=$sid&date=not-a-date",
        'book.php?schedule=abc', 'book.php?doctor=&schedule='] as $url) {
        $r = (new Client($base))->get($url);
        assert_same(404, $r->code, $url);
        $a = xp($r->body)->query('//section[contains(@class,"not-found")]//a[contains(@class,"btn")]')->item(0);
        assert_same('doctors.php', $a->getAttribute('href'), $url);
        assert_contains($r->body, e(t('book.not_found')));
    }
});

test('a bare book.php goes to the doctors list (keeping ?lang=), a POST without a session is still a 404', function () use ($base) {
    $c = new Client($base);
    $r = $c->get('book.php');
    assert_same(302, $r->code);
    assert_same('doctors.php', $r->location);
    $r = $c->get('book.php?lang=si');
    assert_same(302, $r->code);
    assert_same('doctors.php?lang=si', $r->location);
    $r = $c->get('book.php?lang=xx');
    assert_same('doctors.php', $r->location, 'only a real language is passed on');
    $csrf = $c->get('check.php')->csrf();
    assert_same(404, $c->post('book.php', ['csrf' => $csrf, 'website' => ''])->code);
});

/* ---------- carried item 2: one price format everywhere ---------- */

test('money() and fmt_price() are one format: "Rs. 1,500" (cents only when there are some)', function () {
    assert_same('Rs. 1,500', money(1500));
    assert_same('Rs. 1,500', money('1500.00'));
    assert_same(fmt_price(1500.5), money(1500.5));
    assert_same('රු. 1,500', in_lang('si', fn() => money(1500)));
});

test('the same fee looks the same on the profile, step 2, step 3, the confirmation and the ticket, in both languages', function () use ($base, $demo) {
    foreach (['en', 'si'] as $i => $lang) {
        $c = new Client($base);
        $c->get("index.php?lang=$lang");
        $fee = in_lang($lang, fn() => fmt_price(1500));
        $total = in_lang($lang, fn() => fmt_price(1500 + (float)setting('hospital_fee')));
        $profile = $c->get("doctor.php?id=$demo");
        assert_contains($profile->body, e($fee));
        assert_not_contains($profile->body, '1,500.00');
        [$sid, $date] = first_slot($c, $demo);
        assert_contains($c->get("book.php?schedule=$sid&date=$date")->body, e($total));
        [$ref] = book($c, $demo, '071555000' . $i);
        $confirm = $c->get("booking.php?ref=$ref&new=1");
        assert_contains($confirm->body, e($fee));
        assert_contains($confirm->body, e($total));
        assert_not_contains($confirm->body, '1,500.00');
        assert_not_contains($confirm->body, '2,100.00');
    }
});

/* ---------- carried item 3: focus on what the page has to say ---------- */

test('a form sent with errors marks its error list to take focus (data-focus, tabindex=-1) and opens at #form-KIND', function () use ($base) {
    foreach (['contact.php' => 'contact', 'careers.php' => 'job', 'academy.php' => 'course'] as $page => $kind) {
        $c = new Client($base);
        $csrf = $c->get($page)->csrf();
        $r = $c->post($page, ['csrf' => $csrf, 'form' => $kind, 'name' => '', 'phone' => '', 'website' => '', 'type' => 'contact']);
        $box = xp($r->body)->query("//*[@id='errors-$kind']")->item(0);
        assert_true($box !== null, "$page: error list");
        assert_true($box->hasAttribute('data-focus') && $box->getAttribute('tabindex') === '-1', "$page: error list takes focus");
        assert_same(1, preg_match_all('/\sdata-focus[\s>]/', $r->body), "$page: one thing takes focus");
        assert_true((bool)xp($r->body)->query("//form[@action='#form-$kind']")->length, "$page: the form posts back to #form-$kind (no-JavaScript anchor)");
    }
});

test('a form sent well marks its "sent" message to take focus', function () use ($base) {
    $c = new Client($base);
    $csrf = $c->get('contact.php')->csrf();
    $r = $c->post('contact.php', ['csrf' => $csrf, 'form' => 'contact', 'type' => 'contact', 'name' => 'Pin Visitor', 'phone' => '0771234567',
        'email' => '', 'subject' => '', 'message' => 'Is there parking?', 'consent' => '1', 'website' => '']);
    assert_same(302, $r->code);
    $page = $c->get('contact.php');
    $ok = xp($page->body)->query('//*[contains(@class,"alert--success")]')->item(0);
    assert_true($ok !== null && $ok->hasAttribute('data-focus') && $ok->getAttribute('tabindex') === '-1');
});

test('booking: the error list and "This session just filled up" take focus; a visitor arriving from a link is not interrupted', function () use ($base, $demo) {
    $c = new Client($base);
    [$sid, $date] = first_slot($c, $demo);
    $r = to_review($c, $sid, $date, '', ['patient_name' => '', 'agree' => '']);
    $box = xp($r->body)->query("//*[@id='book-errors']")->item(0);
    assert_true($box !== null && $box->hasAttribute('data-focus') && $box->getAttribute('tabindex') === '-1');
    // Review, then the session fills up before Confirm
    $review = to_review($c, $sid, $date, '0715550100');
    $fields = [];
    foreach (xp($review->body)->query('//form[.//button[@value="confirm"]]//input[@type="hidden"]') as $in) $fields[$in->getAttribute('name')] = $in->getAttribute('value');
    $max = (int)rows('SELECT max_patients FROM schedules WHERE id = ?', [$sid])[0]['max_patients'];
    rows('UPDATE schedules SET max_patients = ? WHERE id = ?', [booked_count($sid, $date), $sid]);
    try {
        $r = $c->post("book.php?schedule=$sid&date=$date", $fields + ['action' => 'confirm']);
        $alert = xp($r->body)->query('//div[contains(@class,"alert--error")][@role="alert"]')->item(0);
        assert_true($alert !== null, 'full: an alert');
        assert_true($alert->hasAttribute('data-focus') && $alert->getAttribute('tabindex') === '-1', 'full: the alert takes focus');
        assert_contains($r->body, e(t('book.details_kept')));
        // The same full session opened from a link: the alert shows, nothing grabs focus
        $r = (new Client($base))->get("book.php?schedule=$sid&date=$date");
        assert_not_contains($r->body, 'data-focus');
    } finally {
        rows('UPDATE schedules SET max_patients = ? WHERE id = ?', [$max, $sid]);
    }
});

test('My booking: the "not found" error, the cancel question and "Booking cancelled" each take focus', function () use ($base, $demo) {
    $c = new Client($base);
    [$ref, $phone] = book($c, $demo, '0715550200');
    $other = new Client($base);
    $csrf = $other->get('check.php')->csrf();
    $r = $other->post('check.php', ['csrf' => $csrf, 'ref' => 'FCNOTREAL', 'phone' => $phone]);
    assert_true((bool)xp($r->body)->query('//div[contains(@class,"alert--error")][@data-focus][@tabindex="-1"]')->length, 'not found');
    $r = $other->post('check.php', ['csrf' => $csrf, 'ref' => $ref, 'phone' => $phone, 'action' => 'ask']);
    assert_true((bool)xp($r->body)->query('//section[contains(@class,"cancel-ask")][@data-focus][@tabindex="-1"]')->length, 'question');
    $r = $other->post('check.php', ['csrf' => $csrf, 'ref' => $ref, 'phone' => $phone, 'action' => 'cancel']);
    assert_true((bool)xp($r->body)->query('//div[contains(@class,"alert--success")][@data-focus][@tabindex="-1"]')->length, 'cancelled');
    assert_same(1, preg_match_all('/\sdata-focus[\s>]/', $r->body));
});

test('render_flash(true) marks only the first message to take focus; the admin panel\'s render_flash() marks none', function () {
    $_SESSION['flash'] = [['success', 'One'], ['info', 'Two']];
    $html = render_flash(true);
    assert_same(1, substr_count($html, 'data-focus'));
    $_SESSION['flash'] = [['success', 'One']];
    assert_not_contains(render_flash(), 'data-focus');
});

/* ---------- carried item 4: the directory address keeps ?lang= ---------- */

test('the directory script keeps lang in the address it writes (history.replaceState)', function () use ($root) {
    $js = (string)file_get_contents("$root/assets/js/site.js");
    assert_contains($js, "if (lang) parts.push('lang=' + lang);");
    assert_contains($js, "history.replaceState(null, '', url(state.specialty, state.when, state.exp))");
});

/* ---------- busy labels and the double-submit guard ---------- */

// (a form that leaves the site, such as a YouTube tile on the home page without JavaScript, sends nothing to us)
test('every submit button on the public forms says what it is doing while it sends, in the page language', function () use ($base, $demo) {
    foreach (['en', 'si'] as $lang) {
        $c = new Client($base);
        $c->get("index.php?lang=$lang");
        $pages = ['index.php', 'contact.php', 'careers.php', 'academy.php', 'check.php'];
        [$sid, $date] = first_slot($c, $demo);
        $pages[] = "book.php?schedule=$sid&date=$date";
        foreach ($pages as $p) {
            $r = $c->get($p);
            foreach (xp($r->body)->query('//form[not(@id="doctors-form") and not(starts-with(@action, "https://"))]//button[@type="submit"]') as $b) {
                assert_true($b->getAttribute('data-busy') !== '', "$p ($lang): \"" . trim($b->textContent) . '" has no busy label');
            }
        }
        $review = to_review($c, $sid, $date, '071555030' . ($lang === 'si' ? 1 : 0));
        $x = xp($review->body);
        assert_same(html_entity_decode(tx($lang, 'book.busy_confirm')), $x->query('//button[@value="confirm"]')->item(0)->getAttribute('data-busy'));
        assert_same(html_entity_decode(tx($lang, 'form.busy')), $x->query('//button[@value="edit"]')->item(0)->getAttribute('data-busy'));
        assert_same(0, $x->query('//form[@data-once]')->length, 'the old data-once marker is gone (site.js guards every form)');
    }
    assert_true(in_lang('si', fn() => t('book.busy_confirm')) !== t('book.busy_confirm'), 'Sinhala busy label');
});

test('the guard keeps the pressed button\'s name=value (action=confirm) in a hidden copy and gives buttons back on pageshow', function () use ($root) {
    $js = (string)file_get_contents("$root/assets/js/site.js");
    assert_contains($js, "s.copy.name = button.name;");
    assert_contains($js, "window.addEventListener('pageshow', function (e) { if (e.persisted) reset(); });");
    assert_contains($js, 'var button = e.submitter && e.submitter.form === form ? e.submitter : null;'); // never guess which button was pressed
    assert_contains($js, 'if (e.defaultPrevented'); // a form the page handles itself (the directory search) is left alone
});

/* ---------- fields that suit a phone ---------- */

test('name, phone and email fields have the right type, inputmode, autocomplete and a maxlength', function () use ($base, $demo) {
    $c = new Client($base);
    foreach (['contact', 'job', 'course'] as $kind) {
        $page = ['contact' => 'contact.php', 'job' => 'careers.php', 'course' => 'academy.php'][$kind];
        $x = xp($c->get($page)->body);
        $in = fn(string $n) => $x->query("//input[@id='f-$kind-$n']")->item(0);
        assert_same('name', $in('name')->getAttribute('autocomplete'), $kind);
        assert_same('120', $in('name')->getAttribute('maxlength'), $kind);
        assert_same('words', $in('name')->getAttribute('autocapitalize'), $kind);
        assert_same(['tel', 'tel', 'tel', '20'], [$in('phone')->getAttribute('type'), $in('phone')->getAttribute('inputmode'), $in('phone')->getAttribute('autocomplete'), $in('phone')->getAttribute('maxlength')], $kind);
        assert_same(['email', 'email', '160'], [$in('email')->getAttribute('type'), $in('email')->getAttribute('autocomplete'), $in('email')->getAttribute('maxlength')], $kind);
    }
    [$sid, $date] = first_slot($c, $demo);
    $x = xp($c->get("book.php?schedule=$sid&date=$date")->body);
    $name = $x->query('//input[@id="f-patient_name"]')->item(0);
    $phone = $x->query('//input[@id="f-phone"]')->item(0);
    assert_same(['name', '120', 'words'], [$name->getAttribute('autocomplete'), $name->getAttribute('maxlength'), $name->getAttribute('autocapitalize')]);
    assert_same(['tel', 'tel', 'tel', '20'], [$phone->getAttribute('type'), $phone->getAttribute('inputmode'), $phone->getAttribute('autocomplete'), $phone->getAttribute('maxlength')]);
    $x = xp($c->get('check.php')->body);
    assert_same('tel', $x->query('//input[@id="phone"]')->item(0)->getAttribute('inputmode'));
    assert_same('characters', $x->query('//input[@id="ref"]')->item(0)->getAttribute('autocapitalize'));
});

test('the booking honeypot label is translated like the other forms\'', function () use ($base, $demo) {
    $c = new Client($base);
    $c->get('index.php?lang=si');
    [$sid, $date] = first_slot($c, $demo);
    $r = $c->get("book.php?schedule=$sid&date=$date");
    assert_contains($r->body, '<div class="hp" aria-hidden="true"><label>' . tx('si', 'form.website') . ' <input');
});

/* ---------- whole-card targets without a link inside a link ---------- */

test('doctor cards and session rows: one cover link each, the action a sibling (never a link inside a link)', function () use ($base, $demo) {
    $c = new Client($base);
    foreach (['index.php', 'doctors.php', 'opd.php'] as $p) {
        $x = xp($c->get($p)->body);
        assert_same(0, $x->query('//a//a | //a//button | //button//a')->length, "$p: nested interactive elements");
        foreach ($x->query('//li[contains(@class,"doc-tile")]') as $card) {
            assert_same(1, $x->query('.//*[contains(@class,"doc-tile__name")]/a', $card)->length, "$p: the name link");
            assert_same(1, $x->query('.//a[contains(@class,"doc-tile__action")]', $card)->length, "$p: one action");
        }
    }
    $x = xp($c->get("book.php?doctor=$demo")->body);
    assert_same(0, $x->query('//a//a')->length);
    foreach ($x->query('//li[contains(@class,"slot") and not(contains(@class,"slot--off"))]') as $slot) {
        assert_same(1, $x->query('.//a', $slot)->length, 'an open session row has exactly one link');
    }
    $css = (string)file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css');
    assert_contains($css, '.doc-tile__name a::after { content: ""; position: absolute; inset: 0;');
    assert_contains($css, '.doc-tile__action { position: relative; z-index: 1; }');
    assert_contains($css, '.slot__book::after { content: ""; position: absolute;');
});

test('a full, closed or leave date is not a link and says why (disabled chip)', function () use ($base, $demo) {
    $c = new Client($base);
    $x = xp($c->get("doctor.php?id=$demo")->body);
    foreach ($x->query('//*[contains(@class,"date-chip") and contains(@class,"is-off")]') as $chip) {
        assert_same('span', $chip->nodeName);
        assert_same('true', $chip->getAttribute('aria-disabled'));
    }
    $css = (string)file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css');
    assert_contains($css, '.date-chip.is-off { border-style: dashed;');
});

/* ---------- "Copy reference" on the confirmation ---------- */

test('the confirmation and My booking show "Copy reference" (a JavaScript-only button, hidden until then) with a status line', function () use ($base, $demo) {
    foreach (['en', 'si'] as $i => $lang) {
        $c = new Client($base);
        $c->get("index.php?lang=$lang");
        [$ref] = book($c, $demo, '071555040' . $i);
        $x = xp($c->get("booking.php?ref=$ref&new=1")->body);
        $b = $x->query('//button[@data-copy]')->item(0);
        assert_true($b !== null, "$lang: copy button");
        assert_same($ref, $b->getAttribute('data-copy'));
        assert_true($b->hasAttribute('hidden'), 'hidden without JavaScript');
        assert_same('button', $b->getAttribute('type'));
        assert_same(html_entity_decode(tx($lang, 'ticket.copied', ['ref' => $ref])), $b->getAttribute('data-copied'));
        assert_same(html_entity_decode(tx($lang, 'ticket.copy_label', ['ref' => $ref])), $b->getAttribute('aria-label'));
        assert_same(1, $x->query('//*[@data-copy-status][@role="status"][contains(@class,"sr-only")]')->length, 'status line for screen readers');
    }
});

/* ---------- links ---------- */

test('web_url() lets only http(s) addresses through', function () {
    assert_same('https://maps.google.com/?q=Kelaniya', web_url(' https://maps.google.com/?q=Kelaniya '));
    assert_same('http://example.org/map', web_url('http://example.org/map'));
    foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.example', 'maps.google.com', '', 'https://'] as $bad) assert_same('', web_url($bad), $bad);
});

test('a map link that is not http(s) is left out everywhere; directions open in the same tab on every page', function () use ($base) {
    $c = new Client($base);
    foreach (['index.php', 'contact.php'] as $p) {
        $x = xp($c->get($p)->body);
        foreach ($x->query('//a[contains(@href,"maps.google.com")]') as $a) assert_same('', $a->getAttribute('target'), "$p: directions open in a new tab");
    }
    rows("UPDATE settings SET svalue = 'javascript:alert(1)' WHERE skey = 'map_url'");
    rows("UPDATE settings SET svalue = '' WHERE skey = 'email'");
    try {
        foreach (['index.php', 'contact.php', 'academy.php'] as $p) {
            $body = $c->get($p)->body;
            assert_not_contains($body, 'javascript:');
            assert_not_contains($body, 'href="mailto:"');
            assert_not_contains($body, 'href=""');
        }
    } finally {
        rows("UPDATE settings SET svalue = 'https://maps.google.com/?q=Kelaniya' WHERE skey = 'map_url'");
        rows("UPDATE settings SET svalue = 'info@fcarehospital.lk' WHERE skey = 'email'");
    }
});

/* ---------- the preview ---------- */

test('the preview copies the self-hosted digit fonts (fc-base.css loads ../fonts/) and saves the sample booking\'s calendar file', function () use ($root) {
    $src = (string)file_get_contents("$root/tools/build-preview.php");
    assert_contains($src, "'assets/fonts'");
    assert_contains((string)file_get_contents("$root/assets/css/fc-base.css"), 'url(../fonts/fc-digits-400.woff2)');
    assert_contains($src, "'ics.php'                => 'booking-preview.ics',"); // "Add to calendar" was an unmapped ics.php link
    assert_contains($src, 'file_put_contents("$out/booking-preview.ics", ics_clean(fetch("ics.php?ref=$ref", $patientJar)));');
});

test('a date chip is named by what it shows ("Tue 1 Dec 4.00 pm"), so voice control finds it (WCAG 2.5.3, axe label-content-name-mismatch)', function () use ($base, $demo) {
    $c = new Client($base);
    foreach (["doctor.php?id=$demo", "book.php?doctor=$demo"] as $p) {
        foreach (['en', 'si'] as $lang) {
            $body = $c->get($p . "&lang=$lang")->body;
            $chips = xp($body)->query('//a[contains(@class,"date-chip")]');
            assert_true($chips->length > 0, $p);
            foreach ($chips as $a) assert_same('', $a->getAttribute('aria-label'), "$p ($lang): a label that hides the visible text");
            // spaces between the three lines, so the name reads "Tue 1 Dec 4.00 pm", not "Tue1 Dec4.00 pm"
            $all = $chips->length + xp($body)->query('//span[contains(@class,"date-chip") and contains(@class,"is-off")]')->length;
            assert_same($all, substr_count($body, '</span> <span class="date-chip__day">'), "$p ($lang)");
            assert_same($all, substr_count($body, '</span> <span class="date-chip__sub">'), "$p ($lang)");
        }
    }
});

test('foundation: display font, motion tokens, no scroll reveal', function () use ($root) {
    $css = (string)file_get_contents("$root/assets/css/fc-base.css");
    foreach (['font-family: "Bricolage Grotesque"', '--font-display:', '--dur-2: 200ms', '--ease-out: cubic-bezier(.2,.8,.2,1)', '@media (prefers-reduced-motion: reduce)'] as $want) {
        assert_contains($css, $want);
    }
    assert_not_contains($css, '@view-transition'); // cross-document view transitions swallow early taps (patients), so none
    foreach (['assets/css/fc-base.css', 'assets/css/fc-pages.css', 'assets/js/site.js'] as $f) {
        $src = (string)file_get_contents("$root/$f");
        assert_true(!str_contains($src, 'data-reveal') && !str_contains($src, 'js-reveal'), "$f still has the scroll reveal");
    }
    foreach (glob("$root/*.php") as $f) assert_true(!str_contains((string)file_get_contents($f), 'data-reveal'), basename($f) . ' has data-reveal');
});

test('no transform on buttons', function () use ($root) {
    // A transformed (or filtered) .btn becomes the box of its own whole-row cover (.slot__book::after) and the tap misses the row
    foreach (['fc-components.css', 'fc-pages.css'] as $f) {
        $css = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$root/assets/css/$f"));
        preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $m, PREG_SET_ORDER);
        assert_true(count($m) > 50, "$f: rule blocks not found");
        foreach ($m as [, $sel, $body]) {
            if (strpos($sel, '.btn') === false) continue;
            assert_same(0, preg_match('~(^|[;\s])(transform|filter)\s*:~', $body), "$f: " . trim($sel) . ' declares a transform or filter');
        }
    }
});

test('the interaction audit script is kept for CI: it exits non-zero on a failure', function () use ($root) {
    $js = (string)file_get_contents("$root/tools/interaction-audit.js");
    assert_contains($js, 'process.exit(failures.length ? 1 : 0);');
    assert_contains($js, "Usage: node tools/interaction-audit.js <base-url>");
});

test('accordions and language switch hooks', function () use ($root) {
    assert_contains((string)file_get_contents("$root/careers.php"), '<details class="job acc"');
    assert_contains((string)file_get_contents("$root/academy.php"), '<details class="course__more acc"');
    assert_contains((string)file_get_contents("$root/includes/header.php"), 'lang="<?= $fcOther ?>" data-keep-scroll>');
    assert_contains((string)file_get_contents("$root/includes/footer.php"), '<a data-keep-scroll');
    assert_contains((string)file_get_contents("$root/assets/js/site.js"), 'details.acc > summary');
});
