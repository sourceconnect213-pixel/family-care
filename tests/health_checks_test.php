<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Health checks: migration v13, the admin page (CSRF, validation) and the public page (tags, search, empty state, si).
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db());
$seed = seed_sample_data(db());
seed_sample_packages(db());
$base = start_server();
$pub = new Client($base);
$admin = new Client($base);
$admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);

function pkg_post(Client $c, array $f, ?string $csrf = null): Response
{
    return $c->post('admin/packages.php', ['csrf' => $csrf ?? $c->get('admin/packages.php')->csrf()] + $f);
}
$good = ['action' => 'save', 'name' => 'Test Check', 'price' => '3000', 'tests' => "Test A\nTest B\n\nTest C", 'note' => 'n', 'report_hours' => '12', 'tag' => 'heart', 'sort_order' => '9', 'active' => '1'];
$count = fn() => (int)db()->query('SELECT COUNT(*) FROM packages')->fetchColumn();

test('migration v13 adds report_hours and tag; six sample packages seed', function () {
    assert_same((string)DB_SCHEMA_VERSION, setting('schema_version'));
    db()->query('SELECT report_hours, tag FROM packages')->fetchAll();
    assert_same(6, (int)db()->query('SELECT COUNT(*) FROM packages')->fetchColumn());
});

test('admin: add needs CSRF and a main-admin session', function () use ($admin, $pub, $good, $count) {
    $n = $count();
    assert_same(400, pkg_post($admin, $good, 'bad')->code);
    assert_same($n, $count());
    assert_same(302, $pub->get('admin/packages.php')->code);
});

test('admin: add, edit and delete a package', function () use ($admin, $good, $count) {
    $n = $count();
    assert_same(302, pkg_post($admin, $good)->code);
    assert_same($n + 1, $count());
    $row = db()->query("SELECT * FROM packages WHERE name = 'Test Check'")->fetch();
    assert_same(12, (int)$row['report_hours']);
    assert_same('heart', $row['tag']);
    pkg_post($admin, ['id' => $row['id'], 'name' => 'Renamed', 'price' => '3500.50', 'report_hours' => '', 'tag' => ''] + $good);
    $row = db()->query('SELECT * FROM packages WHERE id = ' . (int)$row['id'])->fetch();
    assert_same('Renamed', $row['name']);
    assert_true($row['report_hours'] === null && $row['tag'] === null, 'empty becomes null');
    pkg_post($admin, ['action' => 'delete', 'id' => $row['id']]);
    assert_same($n, $count());
});

test('admin: validation refuses a missing name, a negative price, a bad tag and bad report hours', function () use ($admin, $good, $count) {
    $n = $count();
    foreach ([['name' => ' '], ['price' => '-1'], ['price' => 'abc'], ['tag' => 'nope'], ['report_hours' => '0'], ['report_hours' => '721'], ['report_hours' => 'x']] as $bad) {
        $r = pkg_post($admin, $bad + $good);
        assert_same(302, $r->code);
        assert_same($n, $count(), json_encode($bad));
    }
});

test('public page lists active packages only, with tests, report time and actions', function () use ($pub) {
    db()->exec("INSERT INTO packages (name, price, tests, active) VALUES ('Hidden Check', 1, 'X', 0)");
    $b = $pub->get('health-checks.php')->body;
    assert_contains($b, 'Full Body Check');
    assert_contains($b, 'Rs. 9,500');
    assert_contains($b, '7 tests included');
    assert_contains($b, 'Report in 24 hours');
    assert_contains($b, 'href="tel:');
    assert_contains($b, 'reports.php');
    assert_not_contains($b, 'Hidden Check');
    assert_not_contains($b, '<s>');
});

test('a package with no report time shows no badge', function () use ($pub) {
    db()->exec("INSERT INTO packages (name, price, tests, active, sort_order) VALUES ('No Hours Check', 100, 'Only test', 1, 99)");
    $b = $pub->get('health-checks.php?q=No+Hours')->body;
    assert_contains($b, 'No Hours Check');
    assert_not_contains($b, 'Report in');
    assert_contains($b, '1 test included');
});

test('tag chips filter, and search matches names and tests', function () use ($pub) {
    $b = $pub->get('health-checks.php?tag=diabetes')->body;
    assert_contains($b, 'Diabetes Care Check');
    assert_not_contains($b, 'Heart Health Check');
    assert_contains($b, 'health-checks.php?tag=heart"');
    $b = $pub->get('health-checks.php?q=pap+smear')->body;
    assert_contains($b, 'Women&#039;s Health Check');
    assert_not_contains($b, 'Heart Health Check');
    $b = $pub->get('health-checks.php?tag=bogus')->body; // an unknown tag is ignored
    assert_contains($b, 'Heart Health Check');
});

test('no match shows the empty state with a Show all link', function () use ($pub) {
    $b = $pub->get('health-checks.php?tag=heart&q=zzzz')->body;
    assert_contains($b, 'No health checks match');
    assert_contains($b, 'Show all');
    assert_not_contains($b, 'Heart Health Check');
});

test('en and si strings exist for every key the page uses', function () {
    $keys = ['nav.health', 'health.title', 'health.lead', 'health.search_label', 'health.search_hint', 'health.search', 'health.filters', 'health.all',
        'health.call', 'health.report_link', 'health.empty', 'health.empty_hint', 'health.show_all', 'health.tests_one', 'health.tests_other',
        'health.report_one', 'health.report_other', 'health.soon', 'health.soon_nophone', 'health.count_one', 'health.count_other'];
    foreach (PACKAGE_TAGS as $t) $keys[] = "health.tag_$t";
    $en = require dirname(__DIR__) . '/includes/lang/en.php';
    $si = require dirname(__DIR__) . '/includes/lang/si.php';
    foreach ($keys as $k) {
        assert_true(isset($en[$k]) && $en[$k] !== '', "en $k");
        assert_true(isset($si[$k]) && $si[$k] !== '' && $si[$k] !== $en[$k], "si $k");
    }
});

test('the Sinhala page renders with the Sinhala title', function () use ($pub) {
    $si = require dirname(__DIR__) . '/includes/lang/si.php';
    assert_contains($pub->get('health-checks.php?lang=si')->body, htmlspecialchars($si['health.title'], ENT_QUOTES));
});

test('LIKE wildcards in the search are plain characters', function () use ($base) {
    $pub = new Client($base); // the shared client now holds the si cookie
    foreach (['%', '_'] as $q) assert_contains($pub->get('health-checks.php?q=' . urlencode($q))->body, 'No health checks match');
});

test('admin refuses prices that are not plain money amounts', function () use ($admin, $good, $count) {
    $n = $count();
    foreach (['1e999', '1e3', '123456789', '1.234'] as $price) {
        pkg_post($admin, ['price' => $price] + $good);
        assert_same($n, $count(), $price);
    }
});

test('with no packages at all the page says they are coming soon, without search, chips or count', function () use ($base) {
    $pub = new Client($base);
    db()->exec('DELETE FROM packages');
    $b = $pub->get('health-checks.php')->body;
    assert_contains($b, 'coming soon');
    assert_not_contains($b, 'type="search"');
    assert_not_contains($b, 'class="chip"');
    assert_not_contains($b, '0 health checks');
    assert_not_contains($b, 'No health checks match');
});

test('the three How it works steps show as an ordered list, with step 3 linking to reports.php, in both states and both languages', function () use ($base) {
    $lang_as = function (string $l) { $_GET = ['lang' => $l]; $_COOKIE = []; i18n_reset(); };
    $check = function (string $b, string $l) {
        $d = new DOMDocument();
        libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="utf-8"?>' . $b);
        $x = new DOMXPath($d);
        $li = $x->query('//ol[contains(@class, "hc-steps")]/li');
        assert_same(3, $li->length, "$l steps");
        foreach ([1, 2, 3] as $i) assert_contains($li->item($i - 1)->textContent, t("health.step$i"));
        assert_same('reports.php', $x->query('.//a', $li->item(2))->item(0)->getAttribute('href'));
        assert_contains($b, htmlspecialchars(t('health.how'), ENT_QUOTES));
    };
    foreach (['en', 'si'] as $l) { $lang_as($l); $check((new Client($base))->get("health-checks.php?lang=$l")->body, "$l list"); }
    db()->exec('DELETE FROM packages');
    foreach (['en', 'si'] as $l) {
        $lang_as($l);
        $b = (new Client($base))->get("health-checks.php?lang=$l")->body;
        assert_not_contains($b, 'type="search"');
        $check($b, "$l soon");
    }
});
