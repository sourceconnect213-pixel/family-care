<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Sinhala specialty names (Task 12): the department editor saves name_si; Sinhala pages show it, English pages and
// an empty name_si show the English name.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$c = new Client($base);
$login = $c->get('admin/login.php');
$c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);

$dentalId = (int)db()->query("SELECT id FROM specialties WHERE name = 'Dental Surgeon'")->fetchColumn();
$siDental = 'දන්ත ශල්‍ය';

function save_si(Client $c, int $id, string $si): Response
{
    $page = $c->get('admin/specialty_edit.php?id=' . $id);
    return $c->post('admin/specialty_edit.php', ['csrf' => $page->csrf(), 'id' => (string)$id, 'name_si' => $si,
        'description' => 'd', 'intro' => '', 'highlights' => '', 'phone' => '', 'hours' => '', 'location' => '']);
}

test('migration v8 pre-fills the four named specialties', function () {
    $got = db()->query("SELECT name, name_si FROM specialties WHERE name IN ('OPD','Ultrasound Scan','Obstetrician & Gynaecologist','Dental Surgeon') ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
    assert_same('OPD', $got['OPD']);
    assert_same('අල්ට්‍රා සවුන්ඩ් ස්කෑන්', $got['Ultrasound Scan']);
    assert_same('ප්‍රසව හා නාරිවේද', $got['Obstetrician & Gynaecologist']);
    assert_same('දන්ත ශල්‍ය', $got['Dental Surgeon']);
});

test('the department editor saves the Sinhala name, on an lang="si" field', function () use ($c, $dentalId) {
    $page = $c->get('admin/specialty_edit.php?id=' . $dentalId);
    assert_contains($page->body, 'name="name_si" lang="si"');
    $r = save_si($c, $dentalId, '  දන්ත වෛද්‍ය  ');
    assert_same(302, $r->code);
    assert_same('දන්ත වෛද්‍ය', db()->query("SELECT name_si FROM specialties WHERE id = $dentalId")->fetchColumn());
    assert_contains($c->get('admin/specialty_edit.php?id=' . $dentalId)->body, 'value="දන්ත වෛද්‍ය"');
});

test('in Sinhala the home services list, doctor cards and department heading show the Sinhala name; English shows English', function () use ($base, $dentalId) {
    $v = new Client($base);
    $home = $v->get('index.php?lang=si')->body;
    assert_contains($home, 'දන්ත වෛද්‍ය');
    assert_not_contains($home, '>Dental Surgeon<');
    $dept = $v->get('specialty.php?id=' . $dentalId . '&lang=si')->body;
    assert_true((bool)preg_match('~<h1[^>]*>\s*දන්ත වෛද්‍ය\s*</h1>~u', $dept), 'department heading');
    assert_contains($dept, 'දන්ත වෛද්‍ය');
    $docs = $v->get('doctors.php?lang=si')->body;
    assert_contains($docs, 'දන්ත වෛද්‍ය');
    $en = $v->get('specialty.php?id=' . $dentalId . '&lang=en')->body;
    assert_true((bool)preg_match('~<h1[^>]*>\s*Dental Surgeon\s*</h1>~', $en), 'English heading');
});

test('with name_si empty the Sinhala pages show the English name', function () use ($c, $base, $dentalId) {
    save_si($c, $dentalId, '');
    assert_same(null, db()->query("SELECT name_si FROM specialties WHERE id = $dentalId")->fetchColumn());
    $v = new Client($base);
    assert_true((bool)preg_match('~<h1[^>]*>\s*Dental Surgeon\s*</h1>~', $v->get('specialty.php?id=' . $dentalId . '&lang=si')->body), 'heading');
    assert_contains($v->get('index.php?lang=si')->body, 'Dental Surgeon');
    assert_contains($v->get('doctors.php?lang=si')->body, 'Dental Surgeon');
});
