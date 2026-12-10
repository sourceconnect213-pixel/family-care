<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Builds a read-only preview of the website (public pages, admin panel and doctor portal)
 * as plain HTML files, for GitHub Pages or any static host.
 *
 *   php tools/build-preview.php [output-dir]
 *
 * It runs the real PHP site on a temporary database filled with sample data, saves every
 * page, and rewrites links so they work without PHP. Forms don't save anything in the preview.
 */

$root = realpath(__DIR__ . '/..');
$out = rtrim($argv[1] ?? $root . '/_site', '/');
$tmp = sys_get_temp_dir() . '/fc-preview-' . getmypid();
@mkdir($tmp, 0777, true);
$dbPath = "$tmp/preview.sqlite";
putenv("FC_DB_PATH=$dbPath");
date_default_timezone_set('Asia/Colombo');

/* ---------- 1. sample data ---------- */
require $root . '/includes/functions.php';
require $root . '/tools/lib/sample_data.php';
$pdo = db();
$seed = seed_sample_data($pdo);
$demoId = $seed['demo_doctor_id'];
// SMS stays switched off while building, so no real message can ever be sent

/* ---------- 2. run the real site ---------- */
$port = 18080 + getmypid() % 1000;
$server = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, getenv() + ['FC_DB_PATH' => $dbPath]);
usleep(800000);
$base = "http://127.0.0.1:$port/";

function fetch(string $url, ?string $jar = null, array $post = null): string
{
    global $base;
    $ch = curl_init($base . $url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30]);
    if ($jar) curl_setopt_array($ch, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
    $html = (string)curl_exec($ch);
    if (curl_getinfo($ch, CURLINFO_HTTP_CODE) >= 400) fwrite(STDERR, "Warning: $url returned " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . "\n");
    curl_close($ch);
    return $html;
}
function csrf_from(string $html): string
{
    return preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

/* ---------- 3. URL mapping: PHP address → static file ---------- */
function map_url(string $path): ?string
{
    $q = [];
    [$file, $query] = array_pad(explode('?', $path, 2), 2, '');
    [$query, $hash] = array_pad(explode('#', $query, 2), 2, '');
    if (str_contains($file, '#')) [$file, $hash] = explode('#', $file, 2);
    parse_str(html_entity_decode($query), $q);
    $h = $hash !== '' ? "#$hash" : '';
    $spec = (int)($q['specialty'] ?? 0);
    $map = [
        ''                       => 'index.html',
        'index.php'              => 'index.html',
        'doctors.php'            => $spec ? "doctors-$spec.html" : 'doctors.html',
        'doctor.php'             => 'doctor-' . (int)($q['id'] ?? 0) . '.html',
        'timetable.php'          => $spec ? "timetable-$spec.html" : 'timetable.html',
        'book.php'               => 'book-preview.html',
        'booking.php'            => 'booking-preview.html',
        'ics.php'                => 'booking-preview.ics',
        'check.php'              => 'check.html',
        'reports.php'            => 'reports.html',
        'account.php'            => 'account.html',
        'health-checks.php'      => isset($q['tag']) ? 'health-checks-' . preg_replace('/[^a-z]/', '', (string)$q['tag']) . '.html' : 'health-checks.html',
        'opd.php'                => 'opd.html',
        'specialty.php'          => 'dept-' . (int)($q['id'] ?? 0) . '.html',
        'careers.php'            => 'careers.html',
        'callback.php'           => 'index.html', // the strip's form: the preview alert stops the submit, the action only has to resolve
        'gallery.php'            => 'gallery.html',
        'contact.php'            => 'contact.html',
        'academy.php'            => 'academy.html',
        'admin/inbox.php'        => isset($q['id']) ? 'admin/inbox-' . (int)$q['id'] . '.html' : 'admin/inbox.html',
        'admin/download.php'     => 'admin/inbox.html',
        'admin/vacancies.php'    => isset($q['new']) || isset($q['id']) ? 'admin/vacancy-new.html' : 'admin/vacancies.html',
        'admin/courses.php'      => isset($q['id']) ? 'admin/course-' . (int)$q['id'] . '.html' : (isset($q['new']) ? 'admin/course-new.html' : 'admin/courses.html'),
        'admin/specialty_edit.php' => 'admin/dept-' . (int)($q['id'] ?? 0) . '.html',
        'admin/doctor_accounts.php' => 'admin/doctor-logins.html',
        'admin/lab_reports.php'  => 'admin/lab_reports.html',
        'admin/packages.php'     => 'admin/packages.html',
        'admin/reception.php'    => 'admin/reception.html',
        'admin/walkin.php'       => 'admin/walkin.html',
        'admin/testimonials.php' => isset($q['id']) ? 'admin/review-' . (int)$q['id'] . '.html' : (isset($q['new']) ? 'admin/review-new.html' : 'admin/testimonials.html'),
        'admin/day.php'          => 'admin/day.html',
        'admin/lab_orders.php'   => 'admin/lab_orders.html',
        'admin/lab_tests.php'    => 'admin/lab_tests.html',
        'admin/patient.php'      => 'admin/patient-' . (int)($q['id'] ?? 0) . '.html',
        'admin/invoice.php'      => 'admin/invoice-' . (int)($q['id'] ?? 0) . (isset($q['print']) ? '-print' : '') . '.html',
        'admin/slip.php'         => 'admin/slip-' . (int)($q['appointment'] ?? 0) . '.html',
        'admin/media.php'        => isset($q['new']) || isset($q['id']) ? 'admin/media-new.html' : 'admin/media.html',
        'portal/profile.php'     => 'portal/profile.html',
        'services.php'           => 'services.html',
        'news.php'               => 'news.html',
        'post.php'               => 'post-' . (int)($q['id'] ?? 0) . '.html',
        'page.php'               => 'page-' . preg_replace('/[^a-z0-9-]/', '', (string)($q['slug'] ?? '')) . '.html',
        'admin/content.php'      => 'admin/content.html',
        'admin/services.php'     => 'admin/services.html',
        'admin/pages.php'        => isset($q['id']) ? 'admin/page-' . (int)$q['id'] . '.html' : (isset($q['new']) ? 'admin/page-new.html' : 'admin/pages.html'),
        'admin/posts.php'        => isset($q['id']) ? 'admin/post-' . (int)$q['id'] . '.html' : (isset($q['new']) ? 'admin/post-new.html' : 'admin/posts.html'),
        'admin/'                 => 'admin/index.html',
        'admin/index.php'        => 'admin/index.html',
        'admin/login.php'        => 'admin/login.html',
        'admin/setup.php'        => 'admin/login.html',
        'admin/logout.php'       => 'admin/login.html',
        'admin/appointments.php' => 'admin/appointments.html',
        'admin/print.php'        => 'admin/print.html',
        'admin/doctors.php'      => 'admin/doctors.html',
        'admin/doctor_edit.php'  => isset($q['id']) ? 'admin/doctor-' . (int)$q['id'] . '.html' : 'admin/doctor-new.html',
        'admin/leaves.php'       => 'admin/leaves.html',
        'admin/specialties.php'  => 'admin/specialties.html',
        'admin/settings.php'     => 'admin/settings.html',
        'admin/translations.php' => 'admin/translations.html',
        'admin/sms.php'          => 'admin/sms.html',
        'admin/account.php'      => 'admin/account.html',
        'admin/manual.php'       => 'admin/manual.html',
        'admin/editor.php'       => 'admin/editor.html',
        'portal/'                => 'portal/index.html',
        'portal/index.php'       => 'portal/index.html',
        'portal/login.php'       => 'portal/login.html',
        'portal/logout.php'      => 'portal/login.html',
        'portal/timetable.php'   => 'portal/timetable.html',
        'portal/password.php'    => 'portal/password.html',
        'portal/register.php'    => 'portal/register.html',
    ];
    return isset($map[$file]) ? $map[$file] . $h : null;
}

/** Turn a link found on page $pageDir ('' or 'admin' or 'portal') into a root path */
function resolve(string $href, string $pageDir): string
{
    $parts = $pageDir === '' ? [] : [$pageDir];
    if ($href === '' || $href[0] === '?') return implode('/', $parts) . '/' . ($pageDir === '' ? 'index.php' : 'index.php') . $href;
    foreach (explode('/', $href) as $seg) {
        if ($seg === '..') array_pop($parts);
        elseif ($seg !== '.') $parts[] = $seg;
    }
    return implode('/', $parts);
}

function relative(string $target, string $pageDir): string
{
    return ($pageDir === '' ? '' : '../') . $target;
}

// {ROOT}: from the page to its own language's site root ('' in en/ and si/, '../' in admin/ and portal/);
// {BASE}: from the page to the English root (where admin/ and portal/ live); {LANG}: the page's language code
// The visible note is for admin/ and portal/ only (they need its links); every page gets the form script below
$bannerNote = <<<HTML
<div class="fc-preview" role="note" lang="{LANG}">
  <span><strong>{LABEL}</strong> {NOTE}</span>
  <span><a href="{ROOT}index.html">{WEBSITE}</a> <a href="{BASE}admin/index.html">{ADMIN}</a> <a href="{BASE}portal/index.html">{PORTAL}</a></span>
</div>
<style>
.fc-preview{position:fixed;left:12px;right:12px;bottom:12px;z-index:9999;background:#06164A;color:#fff;font:15px/1.4 "Source Sans 3",system-ui,sans-serif;padding:10px 14px;border-radius:8px;border-left:5px solid #E30613;display:flex;flex-wrap:wrap;gap:6px 16px;align-items:center;justify-content:space-between;box-shadow:0 10px 30px rgba(0,0,0,.25)}
.fc-preview a{color:#fff;margin-left:12px} body,body.has-bottom-bar{padding-bottom:84px} body.admin .side{padding-bottom:84px}
@media print{.fc-preview{display:none}}
/* The public pages' phone bottom bar (about 88px) is fixed to the bottom edge below 64rem, so the note sits above it there and the page pads for both */
@media (max-width:63.99rem){body.has-bottom-bar .fc-preview{bottom:calc(96px + env(safe-area-inset-bottom))}body.has-bottom-bar{padding-bottom:calc(96px + 90px + env(safe-area-inset-bottom))}}
@media (max-width:700px){.fc-preview{left:8px;right:8px;font-size:13px;padding:8px 10px}body{padding-bottom:150px}body.has-bottom-bar{padding-bottom:calc(96px + 150px + env(safe-area-inset-bottom))}}
</style>
HTML;
$banner = <<<HTML
<script>
document.addEventListener('submit', function (e) {
  var f = e.target, root = '{ROOT}';
  e.preventDefault();
  var spec = f.querySelector('select[name=specialty]');
  if (spec && f.method.toLowerCase() === 'get') {
    var page = /timetable/.test(location.pathname) ? 'timetable' : 'doctors';
    location.href = root + page + (spec.value ? '-' + spec.value : '') + '.html'; return;
  }
  if (f.querySelector('input[name=password]') && !f.querySelector('input[name=current]') && /\/admin\//.test(location.pathname)) { location.href = root + 'admin/index.html'; return; }
  if (f.querySelector('input[name=password]') && !f.querySelector('input[name=current]') && /\/portal\//.test(location.pathname)) { location.href = root + 'portal/index.html'; return; }
  if (f.querySelector('input[name=schedule]') && f.querySelector('input[name=patient_name]') && !/\/admin\//.test(location.pathname)) { location.href = root + 'booking-preview.html'; return; }
  alert({ALERT});
}, true);
window.fcPreviewChange = function (el) { var f = el.form; if (f.requestSubmit) f.requestSubmit(); else f.dispatchEvent(new Event('submit', {cancelable: true})); };
</script>
HTML;

/**
 * Where a link goes, as seen from the saved page. $mapped is a root path of the English preview ('doctors.html',
 * 'admin/index.html#x'). Public pages and files keep to the language of the link ($toLang); admin and portal pages
 * exist only in English. $outDir is the folder the saved page lives in ('', 'si', 'admin', 'portal').
 */
function preview_link(string $mapped, string $outDir, string $toLang): string
{
    $english = str_starts_with($mapped, 'admin/') || str_starts_with($mapped, 'portal/');
    $dest = ($toLang === 'si' && !$english ? 'si/' : '') . $mapped;
    if ($outDir === '') return $dest;
    return str_starts_with($dest, $outDir . '/') ? substr($dest, strlen($outDir) + 1) : '../' . $dest;
}

/** Saves one page. $lang 'si' saves it under si/ (fetched with ?lang=si); admin and portal pages are always English. */
function save_page(string $html, string $target, string $lang = 'en'): void
{
    global $out, $banner, $bannerNote, $base;
    $phpDir = dirname($target) === '.' ? '' : dirname($target); // the folder the PHP page lives in, links resolve from here
    $outDir = $lang === 'si' ? 'si' : $phpDir;
    $html = preg_replace_callback('/\b(href|action)="([^"]*)"/', function ($m) use ($phpDir, $outDir, $lang) {
        $url = html_entity_decode($m[2]);
        if (preg_match('#^(https?:|mailto:|tel:|\#|data:)#', $url) || str_contains($url, 'assets/') || str_contains($url, 'uploads/')) return $m[0];
        $mapped = map_url(resolve($url, $phpDir));
        if ($mapped === null) return $m[0];
        // the language switch (lang_url) says which language it leads to; every other link keeps this page's language
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        $toLang = ($q['lang'] ?? '') === 'si' ? 'si' : (($q['lang'] ?? '') === 'en' ? 'en' : $lang);
        return $m[1] . '="' . htmlspecialchars(preview_link($mapped, $outDir, $toLang), ENT_QUOTES) . '"';
    }, $html);
    if ($outDir === 'si') { // files shared by every page sit in the English root, one level up
        $html = preg_replace('#\b(href|src|srcset|poster|data-src)="(assets/|uploads/)#', '$1="../$2', $html);
        $html = preg_replace_callback('#\bsrcset="([^"]*)"#', fn($m) => 'srcset="' . preg_replace('#(^|,\s*)(?=uploads/)#', '$1../', $m[1]) . '"', $html); // every candidate in a srcset, not just the first
        $html = preg_replace('#url\((["\']?)(assets/|uploads/)#', 'url($1../$2', $html);
    }
    $html = str_replace('onchange="this.form.submit()"', 'onchange="fcPreviewChange(this)"', $html);
    $html = preg_replace('/ data-feed="[^"]*"/', '', $html); // board_feed.php is not built: the board keeps its build-time numbers and never polls
    $html = preg_replace('/<form(?![^>]*novalidate)/', '<form novalidate', $html); // let the preview handle every button
    $html = str_replace($base, 'https://your-website/', $html); // full addresses (e.g. the doctor portal link) shouldn't show the build server
    if ($target === 'reports.html') { // a lab report cannot be downloaded from a static preview
        $html = preg_replace('#</h1>#', '</h1><p class="alert alert--info" role="note">' . htmlspecialchars(in_lang($lang, fn() => t('preview.reports'))) . '</p>', $html, 1);
    }
    if ($target === 'admin/editor.html') { // the visual editor needs the live website: the preview shows the home page and says so
        $html = preg_replace('#\bsrc="[^"]*fc_edit=1[^"]*"#', 'src="../index.html"', $html);
        $html = preg_replace('#</h1>#', '</h1><p class="alert alert--info" role="note">The visual editor works on the live website only. Here it shows the home page, and nothing can be changed.</p>', $html, 1);
    }
    $html = preg_replace('#<meta name="robots"[^>]*>#', '', $html);
    $html = str_replace('</head>', '<meta name="robots" content="noindex, nofollow">' . "\n</head>", $html);
    $note = in_lang($lang, fn() => [t('preview.label'), t('preview.note'), t('preview.website'), t('preview.admin'), t('preview.portal'), t('preview.alert')]);
    $public = in_array($outDir, ['', 'si'], true);
    $banner2 = strtr(($public ? '' : $bannerNote) . $banner, [
        '{ROOT}' => $outDir === 'admin' || $outDir === 'portal' ? '../' : '',
        '{BASE}' => $outDir === '' ? '' : '../',
        '{LANG}' => $lang,
        '{LABEL}' => htmlspecialchars($note[0]), '{NOTE}' => htmlspecialchars($note[1]),
        '{WEBSITE}' => htmlspecialchars($note[2]), '{ADMIN}' => htmlspecialchars($note[3]), '{PORTAL}' => htmlspecialchars($note[4]),
        '{ALERT}' => json_encode($note[5], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
    ]);
    $html = preg_replace('#<body([^>]*)>#', '<body$1>' . str_replace('$', '\$', $banner2), $html, 1);
    $file = $outDir === 'si' ? "si/$target" : $target;
    @mkdir(dirname("$out/$file"), 0777, true);
    file_put_contents("$out/$file", $html);
}

/* ---------- 4. crawl ---------- */
@mkdir($out, 0777, true);
$docIds = array_map(fn($d) => (int)$d['id'], doctors());
$specIds = array_map(fn($s) => (int)$s['id'], specialties());

/** The calendar file's event id ends in the build server's address; the preview must not carry it */
function ics_clean(string $ics): string
{
    return preg_replace('/127\.0\.0\.1(:\d+)?/', 'preview.invalid', $ics);
}

/** Fetches a public page; Sinhala pages come from the same site with ?lang=si */
function fetch_lang(string $url, string $lang, ?string $jar = null): string
{
    return fetch($lang === 'si' ? $url . (str_contains($url, '?') ? '&' : '?') . 'lang=si' : $url, $jar);
}

// Every public page is built twice: English at the root, Sinhala under si/ (admin and portal stay English)
foreach (['en', 'si'] as $lang) {
    foreach (['index.php', 'doctors.php', 'timetable.php', 'check.php', 'reports.php', 'account.php', 'health-checks.php', 'opd.php', 'careers.php', 'gallery.php', 'contact.php', 'academy.php'] as $p) save_page(fetch_lang($p, $lang), map_url($p), $lang);
    foreach (PACKAGE_TAGS as $tg) save_page(fetch_lang("health-checks.php?tag=$tg", $lang), "health-checks-$tg.html", $lang);
    foreach (specialties_in_use() as $sp) save_page(fetch_lang('specialty.php?id=' . (int)$sp['id'], $lang), 'dept-' . (int)$sp['id'] . '.html', $lang);
    foreach ($specIds as $s) {
        save_page(fetch_lang("doctors.php?specialty=$s", $lang), "doctors-$s.html", $lang);
        save_page(fetch_lang("timetable.php?specialty=$s", $lang), "timetable-$s.html", $lang);
    }
    foreach ($docIds as $id) save_page(fetch_lang("doctor.php?id=$id", $lang), "doctor-$id.html", $lang);
    foreach (['services.php', 'news.php'] as $p) save_page(fetch_lang($p, $lang), map_url($p), $lang);
    foreach (pages() as $pg) save_page(fetch_lang('page.php?slug=' . urlencode($pg['slug']), $lang), map_url('page.php?slug=' . $pg['slug']), $lang);
    $postIds = array_map(fn($p) => (int)$p['id'], posts());
    foreach ($postIds as $id) save_page(fetch_lang("post.php?id=$id", $lang), "post-$id.html", $lang);
}

// Sample booking (demo doctor): step 2 is the preview's book page; review, then confirm with the single-use token
$patientJar = "$tmp/patient.txt";
$stepOne = fetch('book.php?doctor=' . $demoId, $patientJar);
if (preg_match('/book\.php\?schedule=(\d+)&amp;date=([\d-]+)/', $stepOne, $m)) {
    $bookHtml = fetch("book.php?schedule={$m[1]}&date={$m[2]}", $patientJar);
    save_page($bookHtml, 'book-preview.html');
    $patient = ['csrf' => csrf_from($bookHtml), 'schedule' => $m[1], 'date' => $m[2],
        'patient_name' => 'Nimali Perera', 'phone' => '0712345678', 'age' => '34', 'gender' => 'female', 'agree' => '1'];
    $review = fetch('book.php', $patientJar, $patient + ['action' => 'review']);
    if (preg_match('/name="token" value="([a-f0-9]+)"/', $review, $tok)) {
        fetch('book.php', $patientJar, $patient + ['nic' => '', 'notes' => '', 'token' => $tok[1], 'action' => 'confirm']);
    }
    $ref = $pdo->query("SELECT ref FROM appointments ORDER BY id DESC LIMIT 1")->fetchColumn();
    save_page(fetch("booking.php?ref=$ref&new=1", $patientJar), 'booking-preview.html');
    file_put_contents("$out/booking-preview.ics", ics_clean(fetch("ics.php?ref=$ref", $patientJar))); // "Add to calendar" on the sample booking
    // the same pages in Sinhala (?lang=si also switches the cookie in this jar, which nothing after this point uses)
    save_page(fetch("book.php?schedule={$m[1]}&date={$m[2]}&lang=si", $patientJar), 'book-preview.html', 'si');
    save_page(fetch("booking.php?ref=$ref&new=1&lang=si", $patientJar), 'booking-preview.html', 'si');
    @mkdir("$out/si", 0777, true);
    file_put_contents("$out/si/booking-preview.ics", ics_clean(fetch("ics.php?ref=$ref&lang=si", $patientJar)));
}

// Admin panel
$adminJar = "$tmp/admin.txt";
$login = fetch('admin/login.php', $adminJar);
save_page($login, 'admin/login.html');
fetch('admin/login.php', $adminJar, ['csrf' => csrf_from($login), 'username' => 'admin', 'password' => 'preview-only']);
foreach (['index', 'appointments', 'doctors', 'leaves', 'specialties', 'settings', 'translations', 'account', 'inbox', 'vacancies', 'courses', 'media', 'lab_reports', 'packages', 'reception', 'walkin', 'day', 'lab_orders', 'lab_tests', 'testimonials', 'manual', 'editor'] as $p) save_page(fetch("admin/$p.php", $adminJar), "admin/$p.html");
foreach ($docIds as $id) save_page(fetch("admin/doctor_edit.php?id=$id", $adminJar), "admin/doctor-$id.html");
save_page(fetch('admin/doctor_edit.php', $adminJar), 'admin/doctor-new.html');
foreach (['content', 'services', 'pages', 'posts'] as $p) save_page(fetch("admin/$p.php", $adminJar), "admin/$p.html");
foreach (db()->query('SELECT id FROM pages')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/pages.php?id=$id", $adminJar), "admin/page-$id.html");
foreach (db()->query('SELECT id FROM posts')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/posts.php?id=$id", $adminJar), "admin/post-$id.html");
save_page(fetch('admin/pages.php?new=1', $adminJar), 'admin/page-new.html');
save_page(fetch('admin/posts.php?new=1', $adminJar), 'admin/post-new.html');
foreach ($pdo->query('SELECT id FROM enquiries')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/inbox.php?id=$id", $adminJar), "admin/inbox-$id.html");
foreach ($pdo->query('SELECT id FROM courses')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/courses.php?id=$id", $adminJar), "admin/course-$id.html");
foreach ($pdo->query('SELECT id FROM specialties')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/specialty_edit.php?id=$id", $adminJar), "admin/dept-$id.html");
save_page(fetch('admin/doctor_accounts.php', $adminJar), 'admin/doctor-logins.html');
save_page(fetch('admin/testimonials.php?new=1', $adminJar), 'admin/review-new.html');
foreach ($pdo->query('SELECT id FROM testimonials')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/testimonials.php?id=$id", $adminJar), "admin/review-$id.html");
// Front desk: every patient, invoice (screen and A5 print) and doctor slip the sample booking made
foreach ($pdo->query('SELECT id FROM patients')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/patient.php?id=$id", $adminJar), "admin/patient-$id.html");
foreach ($pdo->query('SELECT id FROM invoices')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    save_page(fetch("admin/invoice.php?id=$id", $adminJar), "admin/invoice-$id.html");
    save_page(fetch("admin/invoice.php?id=$id&print=1", $adminJar), "admin/invoice-$id-print.html");
}
foreach ($pdo->query('SELECT appointment_id FROM invoices WHERE appointment_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) save_page(fetch("admin/slip.php?appointment=$id", $adminJar), "admin/slip-$id.html");
save_page(fetch('admin/vacancies.php?new=1', $adminJar), 'admin/vacancy-new.html');
save_page(fetch('admin/media.php?new=1', $adminJar), 'admin/media-new.html');
save_page(fetch('admin/courses.php?new=1', $adminJar), 'admin/course-new.html');
save_page(fetch('admin/print.php?date=' . date('Y-m-d', strtotime('+1 day')), $adminJar), 'admin/print.html');

// Doctor portal (doctor B)
$docJar = "$tmp/doctor.txt";
$login = fetch('portal/login.php', $docJar);
save_page($login, 'portal/login.html');
save_page(fetch('portal/register.php', "$tmp/register.txt"), 'portal/register.html');
fetch('portal/login.php', $docJar, ['csrf' => csrf_from($login), 'username' => 'demo', 'password' => 'preview-only']);
// signing in opens the patient list, which marks bookings as seen; reset some so "New" shows
$pdo->exec('UPDATE appointments SET seen_by_doctor = 0 WHERE doctor_id = ' . $demoId . ' AND id % 3 <> 0');
foreach (['index', 'timetable', 'password', 'profile'] as $p) save_page(fetch("portal/$p.php", $docJar), "portal/$p.html");

// Show the SMS page as if a provider were set up (no bookings happen after this point)
$pdo->exec("UPDATE settings SET svalue = 'notify_lk' WHERE skey = 'sms_provider'");
save_page(fetch('admin/sms.php', $adminJar), 'admin/sms.html');

/* ---------- 5. assets ---------- */
function copy_or_die(string $from, string $to): void
{
    if (!copy($from, $to)) { fwrite(STDERR, "build-preview: could not copy $from to $to\n"); exit(1); }
}
/** Copy a folder with its sub-folders (assets/img/avatars) */
function copy_tree(string $from, string $to): void
{
    @mkdir($to, 0777, true);
    foreach (glob("$from/*") as $f) is_dir($f) ? copy_tree($f, "$to/" . basename($f)) : copy_or_die($f, "$to/" . basename($f));
}
foreach (['assets/css', 'assets/js', 'assets/img', 'assets/fonts'] as $d) { // fonts: the self-hosted digits (fc-base.css)
    copy_tree("$root/$d", "$out/$d");
}
file_put_contents("$out/.nojekyll", '');
file_put_contents("$out/robots.txt", "User-agent: *\nDisallow: /\n");

proc_terminate($server);
array_map('unlink', glob("$tmp/*"));
@rmdir($tmp);
echo 'Preview built in ' . $out . ' (' . (count(glob("$out/*.html")) + count(glob("$out/*/*.html"))) . " pages)\n";
