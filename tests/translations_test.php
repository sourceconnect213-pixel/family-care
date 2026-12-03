<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Admin -> Translations (Task 13): main admin only; saving changes the public Sinhala page; reset restores the file text.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$fileSi = i18n_catalog('si')['nav.doctors'];

function tr_login(string $base, array $cred): Client
{
    $c = new Client($base);
    $c->post('admin/login.php', ['csrf' => $c->get('admin/login.php')->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    return $c;
}

/** Post one of the row actions for a key */
function tr_post(Client $c, string $action, string $key, string $si = ''): Response
{
    $page = $c->get('admin/translations.php');
    return $c->post('admin/translations.php', ['csrf' => $page->csrf(), 'action' => $action, 'tkey' => $key, 'si' => $si]);
}

function tr_public(string $base): string
{
    return (new Client($base))->get('index.php?lang=si')->body;
}

function tr_reviewed(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM translations WHERE reviewed = 1')->fetchColumn();
}

test('staff are sent away from the translations page', function () use ($base, $seed) {
    $staff = tr_login($base, $seed['staff']);
    $r = $staff->get('admin/translations.php');
    assert_same(302, $r->code);
    assert_contains($staff->get('admin/index.php')->body, 'Only the main admin can open that page.');
});

test('the main admin sees the keys, English text, Sinhala text and the counter', function () use ($base, $seed, $fileSi) {
    $c = tr_login($base, $seed['admin']);
    $r = $c->get('admin/translations.php');
    assert_same(200, $r->code);
    assert_contains($r->body, 'nav.doctors');
    assert_contains($r->body, 'lang="si"');
    assert_contains($r->body, $fileSi);
    assert_contains($r->body, 'Not reviewed');
    assert_true((bool)preg_match('~0 of \d+ texts reviewed~', $r->body), 'counter');
    assert_contains($r->body, 'Translations');
});

test('saving a Sinhala value changes the public Sinhala page and counts as reviewed', function () use ($base, $seed, $fileSi) {
    $c = tr_login($base, $seed['admin']);
    assert_contains(tr_public($base), $fileSi);
    $r = tr_post($c, 'save', 'nav.doctors', "  \u{0DC0}\u{0DD9}\u{0DAF}\u{0DCA}\u{0DBA}\u{0DC0}\u{0DBB}\u{0DD4}  XYZ ");
    assert_same(302, $r->code);
    assert_contains(tr_public($base), 'XYZ');
    assert_same(1, tr_reviewed());
    assert_true((bool)preg_match('~1 of \d+ texts reviewed~', $c->get('admin/translations.php')->body), 'counter went up');
    assert_contains($c->get('admin/translations.php')->body, 'Changed');
});

test('search and the not-reviewed filter narrow the list', function () use ($base, $seed) {
    $c = tr_login($base, $seed['admin']);
    $body = $c->get('admin/translations.php?q=XYZ')->body;
    assert_contains($body, 'nav.doctors');
    assert_not_contains($body, 'nav.contact');
    $body = $c->get('admin/translations.php?unreviewed=1')->body;
    assert_not_contains($body, 'name="tkey" value="nav.doctors"');
    assert_contains($body, 'name="tkey" value="nav.contact"');
    assert_contains($c->get('admin/translations.php?q=nav.doctors')->body, 'name="tkey" value="nav.doctors"');
});

test('Mark as reviewed keeps the Sinhala text', function () use ($base, $seed) {
    $c = tr_login($base, $seed['admin']);
    tr_post($c, 'review', 'nav.contact');
    assert_same(2, tr_reviewed());
    $row = db()->query("SELECT si, reviewed FROM translations WHERE tkey = 'nav.contact'")->fetch();
    assert_same(null, $row['si']);
    assert_same(1, (int)$row['reviewed']);
    assert_contains(tr_public($base), i18n_catalog('si')['nav.contact']);
});

test('Reset to default restores the file text and removes the row', function () use ($base, $seed, $fileSi) {
    $c = tr_login($base, $seed['admin']);
    tr_post($c, 'reset', 'nav.doctors');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM translations WHERE tkey = 'nav.doctors'")->fetchColumn());
    $body = tr_public($base);
    assert_contains($body, $fileSi);
    assert_not_contains($body, 'XYZ');
});

test('HTML in a saved value is shown escaped on the public page', function () use ($base, $seed) {
    $c = tr_login($base, $seed['admin']);
    tr_post($c, 'save', 'nav.doctors', '<script>alert(1)</script>');
    $body = tr_public($base);
    assert_not_contains($body, '<script>alert(1)</script>');
    assert_contains($body, '&lt;script&gt;alert(1)&lt;/script&gt;');
    assert_contains($c->get('admin/translations.php')->body, '&lt;script&gt;alert(1)&lt;/script&gt;');
    tr_post($c, 'reset', 'nav.doctors');
});

test('unknown keys are refused and CSRF is required', function () use ($base, $seed) {
    $c = tr_login($base, $seed['admin']);
    tr_post($c, 'save', 'no.such.key', 'x');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM translations WHERE tkey = 'no.such.key'")->fetchColumn());
    $before = tr_reviewed();
    $r = $c->post('admin/translations.php', ['action' => 'save', 'tkey' => 'nav.home', 'si' => 'NOCSRF']);
    assert_true($r->code !== 200 || !str_contains(tr_public($base), 'NOCSRF'), 'no csrf');
    assert_not_contains(tr_public($base), 'NOCSRF');
    assert_same($before, tr_reviewed());
    $r = $c->post('admin/translations.php', ['csrf' => 'bad', 'action' => 'save', 'tkey' => 'nav.home', 'si' => 'NOCSRF']);
    assert_not_contains(tr_public($base), 'NOCSRF');
});

test('a Sinhala value that drops a {placeholder} of the English text is refused with a clear error', function () use ($base, $seed) {
    $c = tr_login($base, $seed['admin']);
    $before = tr_reviewed();
    // footer.iht: 'The {academy} trains nurses, carers and health workers at {hospital}.'
    $r = tr_post($c, 'save', 'footer.iht', '{academy} DROPPED');
    assert_same(302, $r->code);
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM translations WHERE tkey = 'footer.iht'")->fetchColumn(), 'nothing saved');
    assert_same($before, tr_reviewed());
    $page = $c->get('admin/translations.php')->body;
    assert_contains($page, 'Not saved: the Sinhala text for footer.iht must keep {hospital}');
    assert_not_contains(tr_public($base), 'DROPPED');
    // Every placeholder kept, in any order: saved
    tr_post($c, 'save', 'footer.iht', '{hospital} KEPT {academy}');
    assert_contains(tr_public($base), 'KEPT');
    tr_post($c, 'reset', 'footer.iht');
});

test('Mark as reviewed twice in the same second keeps one row (MySQL reports 0 changed rows the second time)', function () use ($base, $seed) {
    $now = date('Y-m-d H:i:s');
    i18n_mark_reviewed(db(), 'nav.home', $now);
    i18n_mark_reviewed(db(), 'nav.home', $now); // identical values: an UPDATE changes nothing here
    $rows = db()->query("SELECT si, reviewed FROM translations WHERE tkey = 'nav.home'")->fetchAll();
    assert_same(1, count($rows));
    assert_same(1, (int)$rows[0]['reviewed']);
    assert_same(null, $rows[0]['si']);
    // a saved Sinhala text keeps its value when marked again
    db()->prepare("UPDATE translations SET si = 'X', reviewed = 0 WHERE tkey = 'nav.home'")->execute();
    i18n_mark_reviewed(db(), 'nav.home', $now);
    $row = db()->query("SELECT si, reviewed FROM translations WHERE tkey = 'nav.home'")->fetch();
    assert_same(['X', 1], [$row['si'], (int)$row['reviewed']]);
    // and through the page, twice in a row
    $c = tr_login($base, $seed['admin']);
    assert_same(302, tr_post($c, 'review', 'nav.news')->code);
    assert_same(302, tr_post($c, 'review', 'nav.news')->code);
    assert_same(1, (int)db()->query("SELECT COUNT(*) FROM translations WHERE tkey = 'nav.news' AND reviewed = 1")->fetchColumn());
    db()->exec("DELETE FROM translations WHERE tkey IN ('nav.home', 'nav.news')");
});
