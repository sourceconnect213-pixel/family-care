<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Page sweep (redesign Task 14): php tools/check-pages.php [--list]
 *
 * Builds a fresh sample site (temporary database, seed_sample_data(), FC_I18N_STRICT=1), starts `php -S` on it and
 * visits every public page (a fixed list plus every page linked from the pages it visits) in English and Sinhala
 * (?lang=si), every admin page as the main admin and every doctor-portal page as the demo doctor. A problem is:
 *   - an unexpected HTTP status;
 *   - "Warning:", "Notice:", "Fatal error" or "Deprecated:" in the body;
 *   - an i18n-missing marker (a t() key with no text);
 *   - an internal link (or image, script, stylesheet) that answers 404;
 *   - an <img> without alt;
 *   - on Sinhala pages, an English text from includes/lang/en.php of three or more words shown verbatim, unless
 *     si.php has the identical text (it is meant to stay English there).
 * One line per problem; exit code 1 when there is any. With --list it prints the addresses it visited as JSON
 * ({"public": [...], "admin": [...], "portal": [...]}) for tools/ui-check.js and checks nothing.
 */

$listOnly = in_array('--list', $argv, true);
$root = dirname(__DIR__);

$db = tempnam(sys_get_temp_dir(), 'fc-pages-') . '.sqlite';
putenv('FC_DB_PATH=' . $db);
putenv('FC_I18N_STRICT=1');
// The sweep is not a test file, but the test HTTP client and server starter are exactly what it needs
require $root . '/tests/lib/harness.php';
require $root . '/tests/lib/http.php';
require $root . '/includes/functions.php';
require $root . '/tools/lib/sample_data.php';
on_test_exit(function () use ($db) {
    foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
    @unlink(substr($db, 0, -7));
});
seed_sample_data(db());
$base = start_server();

$problems = [];
$problem = function (string $where, string $msg) use (&$problems, $listOnly) {
    if ($listOnly) return;
    $problems[] = "$where: $msg";
};

/* ---------------------------------------------------------------- addresses ---------------------------------------------------------------- */

/** Address relative to the site root ("doctor.php?id=3", "admin/index.php"), lang and fragment dropped; null if not a page here */
$key = function (string $href, string $from) use ($base): ?string {
    $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($href === '' || $href[0] === '#' || preg_match('/^(tel|mailto|javascript|data):/i', $href)) return null;
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href) || str_starts_with($href, '//')) {
        if (!str_starts_with($href, $base)) return null;
        $path = substr($href, strlen($base));
    } else {
        // Resolve against the directory of the page it was found on
        $dir = str_contains($from, '/') ? dirname(explode('?', $from)[0]) . '/' : '';
        $path = $dir . $href;
    }
    $path = preg_replace('/#.*$/', '', $path);
    [$p, $q] = array_pad(explode('?', $path, 2), 2, '');
    $parts = [];
    foreach (explode('/', $p) as $seg) {
        if ($seg === '..') array_pop($parts);
        elseif ($seg !== '.' && $seg !== '') $parts[] = $seg;
    }
    $p = implode('/', $parts);
    if ($p === '') $p = 'index.php';
    parse_str($q, $qs);
    unset($qs['lang']);
    return $p . ($qs ? '?' . http_build_query($qs, '', '&', PHP_QUERY_RFC3986) : '');
};
$area = fn(string $k): string => str_starts_with($k, 'admin/') ? 'admin' : (str_starts_with($k, 'portal/') ? 'portal' : 'public');
/** Address shape for the cap: "doctor.php|id" */
$shape = function (string $k): string {
    [$p, $q] = array_pad(explode('?', $k, 2), 2, '');
    parse_str($q, $qs);
    $names = array_keys($qs);
    sort($names);
    return $p . '|' . implode(',', $names);
};
/** Every doctor, department, page, article and filter; a few of each other shape (dates, schedules) */
$cap = function (string $sh, string $area): int {
    if ($area !== 'public') return 3;
    return in_array(explode('|', $sh)[1], ['', 'id', 'slug', 'specialty'], true) ? 500 : 4;
};
/** Never followed: signing out, file downloads, and pages that need a booking made in the same browser */
$skip = '~(^|/)(logout|download|ics)\.php|export=csv|^booking\.php~';

/* ---------------------------------------------------------------- checks ---------------------------------------------------------------- */

// English texts of three or more words that should not appear on a Sinhala page
$en = require $root . '/includes/lang/en.php';
$si = require $root . '/includes/lang/si.php';
$english = [];
foreach ($en as $k => $text) {
    if (($si[$k] ?? null) === $text) continue; // meant to stay the same in Sinhala
    foreach (preg_split('/\{[a-z_]+\}/', $text) as $part) {
        $part = trim($part, " \t\n.,:;!?()");
        if (count(preg_split('/\s+/u', $part, -1, PREG_SPLIT_NO_EMPTY)) >= 3) $english[htmlspecialchars($part, ENT_QUOTES, 'UTF-8')] = $k;
    }
}

// Content entered in the admin panel is shown as entered, in one language (spec §7): it is taken out of a Sinhala page
// before the English check, so a service with an English name is not reported as an untranslated string
$content = [];
foreach (['services', 'posts', 'pages', 'courses', 'vacancies', 'packages', 'doctors', 'specialties', 'settings', 'media'] as $table) {
    foreach (db()->query("SELECT * FROM $table") as $row) {
        foreach ($row as $v) {
            if (!is_string($v) || !preg_match('/\s/', $v)) continue;
            foreach (preg_split('/\R+/', $v) as $line) {
                $line = trim($line);
                if (mb_strlen($line) >= 8) $content[] = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
            }
        }
    }
}
usort($content, fn($a, $b) => strlen($b) <=> strlen($a)); // longest first, so a part never hides its whole

$linksToCheck = []; // internal address (path?query, may be an asset) => where it was seen
$checkBody = function (string $where, Response $r, string $lang, string $k) use ($problem, $english, $content, &$linksToCheck, $key) {
    if (preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r->body, $m)) $problem($where, "PHP \"{$m[1]}\" in the page");
    if (preg_match_all('/<!--i18n-missing:([^>]*)-->/', $r->body, $m)) $problem($where, 'missing translation for ' . implode(', ', array_unique($m[1])));
    if (preg_match_all('/<img\b(?![^>]*\balt=)[^>]*>/i', $r->body, $m)) {
        foreach ($m[0] as $tag) $problem($where, 'image without alt: ' . substr($tag, 0, 120));
    }
    if ($lang === 'si') {
        $text = str_replace($content, '', preg_replace('~<(script|style)\b.*?</\1>~is', '', $r->body));
        foreach ($english as $phrase => $tkey) {
            if (str_contains($text, $phrase)) $problem($where, "English text \"" . html_entity_decode($phrase) . "\" ($tkey) on a Sinhala page");
        }
    }
    preg_match_all('/\b(?:href|src)="([^"]*)"/i', $r->body, $m);
    foreach ($m[1] as $href) {
        $t = $key($href, $k);
        if ($t !== null && !isset($linksToCheck[$t])) $linksToCheck[$t] = $where;
    }
};

/* ---------------------------------------------------------------- crawl ---------------------------------------------------------------- */

/**
 * Visit addresses breadth first, from $start; follows links in $wantArea only.
 * $expect: address => status for the fixed list (a redirect or a 404 page on purpose)
 * @return string[] the addresses visited
 */
$crawl = function (Client $c, string $wantArea, array $start, string $lang, array $expect = []) use ($key, $area, $shape, $cap, $skip, $problem, $checkBody): array {
    $seen = [];
    $perShape = [];
    $queue = [];
    $add = function (string $k) use (&$seen, &$perShape, &$queue, $area, $shape, $cap, $skip, $wantArea) {
        if (isset($seen[$k]) || $area($k) !== $wantArea || preg_match($skip, $k) || !str_contains(explode('?', $k)[0], '.php')) return;
        $sh = $shape($k);
        if (($perShape[$sh] ?? 0) >= $cap($sh, $wantArea)) return;
        $perShape[$sh] = ($perShape[$sh] ?? 0) + 1;
        $seen[$k] = true;
        $queue[] = $k;
    };
    foreach ($start as $k) $add($k);
    $visited = [];
    while ($queue) {
        $k = array_shift($queue);
        $url = $lang === 'si' ? $k . (str_contains($k, '?') ? '&' : '?') . 'lang=si' : $k;
        $where = "[$lang] $k";
        $r = $c->get($url);
        $want = $expect[$k] ?? 200;
        if ($r->code !== $want) {
            $problem($where, "HTTP {$r->code}, expected $want" . ($r->location ? " (to {$r->location})" : ''));
            if ($r->code >= 300 && $r->code < 400) continue;
        }
        $visited[] = $k;
        $checkBody($where, $r, $lang, $k);
        if ($r->code !== 200) continue;
        preg_match_all('/<a\b[^>]*\bhref="([^"]*)"/i', $r->body, $m);
        foreach ($m[1] as $href) {
            $t = $key($href, $k);
            if ($t !== null) $add($t);
        }
    }
    return $visited;
};

// Public pages: every address in the plan's "every existing URL keeps working" list, then whatever they link to
$fixed = ['index.php', 'doctors.php', 'opd.php', 'timetable.php', 'services.php', 'careers.php', 'gallery.php',
    'contact.php', 'academy.php', 'news.php', 'check.php', 'reports.php', 'account.php', 'health-checks.php', 'health-checks.php?tag=heart&q=zzzz', 'doctors.php?today=1', 'doctor.php?id=999999',
    'specialty.php?id=999999', 'post.php?id=999999', 'page.php?slug=no-such-page', 'book.php'];
$expect = ['doctor.php?id=999999' => 404, 'specialty.php?id=999999' => 404, 'post.php?id=999999' => 404,
    'page.php?slug=no-such-page' => 404, 'book.php' => 302];
$public = [];
foreach (['en', 'si'] as $lang) {
    $visited = $crawl(new Client($base), 'public', $fixed, $lang, $expect);
    foreach ($visited as $k) if (!isset($expect[$k])) $public[$k] = true;
}
$public = array_keys($public);

// Admin panel, signed in as the main admin
$admin = new Client($base);
$r = $admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => 'admin', 'password' => 'preview-only']);
if ($r->code !== 302) $problem('[admin] login', "HTTP {$r->code}: the main admin could not sign in");
$adminPages = $crawl($admin, 'admin', ['admin/index.php'], 'en');

// Doctor portal, signed in as the demo doctor (a first sign-in may ask for a new password)
$portal = new Client($base);
$r = $portal->post('portal/login.php', ['csrf' => $portal->get('portal/login.php')->csrf(), 'username' => 'demo', 'password' => 'preview-only']);
if ($r->code !== 302) $problem('[portal] login', "HTTP {$r->code}: the demo doctor could not sign in");
$portalPages = $crawl($portal, 'portal', ['portal/index.php', 'portal/timetable.php', 'portal/profile.php', 'portal/password.php'], 'en');

if ($listOnly) {
    echo json_encode(['public' => $public, 'admin' => $adminPages, 'portal' => $portalPages], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

// Every internal link and asset answers something other than 404 (pages the crawl capped or skipped included)
$probe = new Client($base);
$visitedAll = array_flip(array_merge($public, $adminPages, $portalPages));
foreach ($linksToCheck as $t => $where) {
    if (isset($visitedAll[$t]) || isset($expect[$t]) || preg_match('~(^|/)logout\.php~', $t)) continue;
    $c = $area($t) === 'admin' ? $admin : ($area($t) === 'portal' ? $portal : $probe);
    $r = $c->get($t);
    if ($r->code === 404) $problem($where, "link to $t answers 404");
}

// A floor, so a sweep that silently visits nothing cannot pass
$n = count($public);
if ($n < 25) $problem('sweep', "only $n public pages were found (expected at least 25)");
if (count($adminPages) < 15) $problem('sweep', 'only ' . count($adminPages) . ' admin pages were visited (expected at least 15)');
if (count($portalPages) < 3) $problem('sweep', 'only ' . count($portalPages) . ' portal pages were visited (expected at least 3)');

foreach ($problems as $p) echo $p, "\n";
printf("%d public pages x 2 languages, %d admin pages, %d portal pages, %d links checked: %d problems\n",
    count($public), count($adminPages), count($portalPages), count($linksToCheck), count($problems));
exit($problems ? 1 : 0);
