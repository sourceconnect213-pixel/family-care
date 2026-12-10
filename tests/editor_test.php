<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Visual editor (admin/editor.php, includes/editor.php): main admin only; visitors never get edit marks; texts
// saved in English and Sinhala without touching each other; {placeholders} kept; hospital details editable.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
const MARKS = '/[\x{2062}\x{2063}\x{2064}]/u';

function editor_client(string $base, array $cred): Client
{
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    return $c;
}

function editor_csrf(Client $c): string
{
    $page = $c->get('admin/editor.php');
    assert_same(200, $page->code, 'editor opens');
    preg_match('/data-csrf="([a-f0-9]+)"/', $page->body, $m);
    return $m[1] ?? '';
}

function editor_save(Client $c, array $data): array
{
    $r = $c->post('admin/editor.php', ['csrf' => editor_csrf($c), 'action' => 'save'] + $data);
    return json_decode($r->body, true) ?? ['raw' => $r->body];
}

test('visitors never get edit marks, even when asking for edit mode', function () use ($base) {
    $r = (new Client($base))->get('index.php?fc_edit=1');
    assert_same(200, $r->code);
    assert_true(!preg_match(MARKS, $r->body), 'no marks');
    assert_not_contains($r->body, 'fc-edit-data');
});

test('staff (not main admin) cannot open the editor or save a text', function () use ($base, $seed) {
    $staff = editor_client($base, $seed['staff']);
    $r = $staff->get('admin/editor.php');
    assert_same(302, $r->code);
    $page = $staff->get('admin/index.php');
    $r = $staff->post('admin/editor.php', ['csrf' => $page->csrf(), 'action' => 'save', 'type' => 't', 'key' => 'home.h1', 'en' => 'Hacked']);
    assert_same(302, $r->code, 'sent away');
    assert_not_contains((new Client($base))->get('index.php')->body, 'Hacked');
    // staff do not get marks either, even with the flag in the URL
    assert_true(!preg_match(MARKS, $staff->get('index.php?fc_edit=1')->body));
});

test('the main admin\'s preview is marked and lists its texts; the same page outside the frame is clean', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    editor_csrf($main); // opening the editor turns edit mode on for this session
    $framed = $main->get('index.php?lang=en&fc_edit=1')->body;
    assert_true((bool)preg_match(MARKS, $framed), 'marked');
    assert_contains($framed, 'id="fc-edit-data"');
    assert_contains($framed, 'editor-frame.js');
    assert_contains($framed, '"k":"home.h1"');
    assert_true(!preg_match(MARKS, $main->get('index.php?lang=en')->body), 'a normal visit by the admin is clean');
    assert_true(!preg_match(MARKS, $main->get('board_feed.php?fc_edit=1')->body), 'the live feed is never marked');
});

test('saving English and Sinhala changes the live site; the original text comes back with empty values', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    $res = editor_save($main, ['type' => 't', 'key' => 'home.h1', 'en' => 'Care for every family', 'si' => 'සෑම පවුලකටම සත්කාර']);
    assert_same(true, $res['ok'] ?? null, json_encode($res));
    $visitor = new Client($base);
    assert_contains($visitor->get('index.php?lang=en')->body, 'Care for every family');
    assert_contains($visitor->get('index.php?lang=si')->body, 'සෑම පවුලකටම සත්කාර');
    $res = editor_save($main, ['type' => 't', 'key' => 'home.h1', 'en' => '', 'si' => '']);
    assert_same(true, $res['ok'] ?? null);
    $en = i18n_catalog('en')['home.h1'];
    assert_contains((new Client($base))->get('index.php?lang=en')->body, e($en));
});

test('a text with a {placeholder} is refused when the placeholder is removed', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    $key = null;
    foreach (i18n_catalog('en') as $k => $v) if (str_contains($v, '{town}')) { $key = $k; break; }
    assert_true($key !== null, 'a text with {town} exists');
    $res = editor_save($main, ['type' => 't', 'key' => $key, 'en' => 'No town here', 'si' => '']);
    assert_same(false, $res['ok'] ?? null);
    assert_contains($res['error'] ?? '', '{town}');
    $res = editor_save($main, ['type' => 't', 'key' => $key, 'en' => 'Services in {town}', 'si' => '']);
    assert_same(true, $res['ok'] ?? null, 'kept placeholder saves');
});

test('Translations (Sinhala) and the editor (English) do not wipe each other', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    editor_save($main, ['type' => 't', 'key' => 'nav.contact', 'en' => 'Get in touch', 'si' => '']);
    $page = $main->get('admin/translations.php');
    $main->post('admin/translations.php', ['csrf' => $page->csrf(), 'action' => 'save', 'tkey' => 'nav.contact', 'si' => 'අමතන්න']);
    $visitor = new Client($base);
    assert_contains($visitor->get('index.php?lang=en')->body, 'Get in touch');
    assert_contains($visitor->get('index.php?lang=si')->body, 'අමතන්න');
    $main->post('admin/translations.php', ['csrf' => $main->get('admin/translations.php')->csrf(), 'action' => 'reset', 'tkey' => 'nav.contact']);
    assert_contains((new Client($base))->get('index.php?lang=en')->body, 'Get in touch', 'resetting Sinhala keeps the English change');
});

test('hospital details (name, address) are edited as text; an empty hospital name is refused', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    assert_same(false, editor_save($main, ['type' => 's', 'key' => 'hospital_name', 'en' => ''])['ok'] ?? null);
    assert_same(true, editor_save($main, ['type' => 's', 'key' => 'address', 'en' => "No. 1, Main Street\nKelaniya"])['ok'] ?? null);
    assert_contains((new Client($base))->get('contact.php')->body, 'No. 1, Main Street');
    assert_same(false, editor_save($main, ['type' => 's', 'key' => 'phone', 'en' => '000'])['ok'] ?? null, 'phone is not a text setting');
});

test('a booking form sent from the preview is not marked (POST is never in edit mode)', function () use ($base, $seed) {
    $main = editor_client($base, $seed['admin']);
    editor_csrf($main);
    $page = $main->get('contact.php?fc_edit=1');
    $r = $main->post('contact.php?fc_edit=1', ['csrf' => $page->csrf()]);
    assert_true(!preg_match(MARKS, $r->body), 'the reply to a sent form has no marks');
});
