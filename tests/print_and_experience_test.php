<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// A5 prints and experience: the lab invoice prints on its own sheet with only the lab tests, "Issued by" (saved per
// staff member, set on My account or next to the Print button, CSRF-protected), doctor experience (0–70, empty saves
// NULL) and the hospital's years of experience on the home page.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$demoId = (int)$seed['demo_doctor_id'];

db()->prepare('INSERT INTO admins (username, name, password_hash, created_at, role) VALUES (?,?,?,?,?)')
    ->execute(['desk2', 'Front desk login', password_hash('preview-only', PASSWORD_DEFAULT), date('Y-m-d H:i:s'), 'reception']);
$deskId = (int)db()->query("SELECT id FROM admins WHERE username = 'desk2'")->fetchColumn();

/** A fresh-connection read: the web server writes the same database */
function val(string $sql, array $params = []): mixed
{
    $pdo = db_connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_NUM)[0][0] ?? null;
}

function login_as(string $base, string $area, string $user): Client
{
    $c = new Client($base);
    $r = $c->post("$area/login.php", ['csrf' => $c->get("$area/login.php")->csrf(), 'username' => $user, 'password' => 'preview-only']);
    assert_same(302, $r->code, "sign in as $user");
    return $c;
}

/** The text of the A5 footer (Printed … · Issued by …) */
function a5_foot(string $html): string
{
    return preg_match('#<footer class="foot">(.*?)</footer>#s', $html, $m) ? html_entity_decode(strip_tags($m[1]), ENT_QUOTES) : '';
}

// One patient with a channelling invoice and, separately, a lab invoice
$patient = find_or_create_patient(['name' => 'Print Patient', 'phone' => '0781234500', 'age' => 52]);
$channelId = create_invoice('channel', (int)$patient['id'], [['description' => 'Doctor fee: Dr. Channel Only', 'price' => 2500], ['description' => 'Hospital charge', 'price' => 400]], ['doctor_id' => $demoId]);
db()->exec("INSERT INTO lab_tests (name, price, active, sort_order) VALUES ('Print test FBC', 900, 1, 1), ('Print test lipids', 350, 1, 2)");
$testIds = array_map('intval', db()->query("SELECT id FROM lab_tests WHERE name IN ('Print test FBC', 'Print test lipids')")->fetchAll(PDO::FETCH_COLUMN));
$labId = create_lab_invoice((int)$patient['id'], $testIds, $demoId, null);

/* ---------- 2. the lab invoice prints on its own ---------- */

test('a lab invoice is its own L- invoice holding only the lab tests', function () use ($labId, $channelId) {
    assert_true(is_int($labId), 'lab invoice made');
    $inv = get_invoice($labId);
    assert_same('lab', $inv['kind']);
    assert_true(str_starts_with($inv['invoice_no'], 'L-'), $inv['invoice_no']);
    assert_same(['Print test FBC', 'Print test lipids'], (function ($d) { sort($d); return $d; })(array_column(invoice_items($labId), 'description')));
    assert_same(2, count(invoice_items($channelId)), 'the channelling invoice keeps its own items');
});

test('the lab print is an A5 "Lab invoice" with the lab tests only: no channelling items, token or channelling note', function () use ($base, $labId) {
    $desk = login_as($base, 'admin', 'desk2');
    $r = $desk->get("admin/invoice.php?id=$labId&print=1");
    assert_same(200, $r->code);
    assert_contains($r->body, '<h2>Lab invoice</h2>');
    assert_contains($r->body, 'size: A5');
    assert_contains($r->body, 'Print test FBC');
    assert_contains($r->body, 'Print test lipids');
    assert_contains($r->body, 'Rs. 1,250');
    foreach (['Doctor fee', 'Hospital charge', 'Channelling invoice', 'class="token"', 'Online channelling'] as $x) assert_not_contains($r->body, $x);
});

test('the channelling print has none of the lab tests', function () use ($base, $channelId) {
    $r = login_as($base, 'admin', 'desk2')->get("admin/invoice.php?id=$channelId&print=1");
    assert_contains($r->body, 'Channelling invoice');
    assert_contains($r->body, 'Doctor fee: Dr. Channel Only');
    foreach (['Print test FBC', 'Print test lipids', '<h2>Lab invoice</h2>'] as $x) assert_not_contains($r->body, $x);
});

test('"Print lab invoice" buttons: the lab invoice page, the patient profile, lab orders and reception', function () use ($base, $labId, $patient) {
    $desk = login_as($base, 'admin', 'desk2');
    $print = "invoice.php?id=$labId&amp;print=1";
    assert_contains($desk->get("admin/invoice.php?id=$labId")->body, 'Print lab invoice (A5)');
    $profile = $desk->get('admin/patient.php?id=' . (int)$patient['id'])->body;
    assert_contains($profile, $print . '">Print lab invoice</a>');
    assert_contains($desk->get('admin/lab_orders.php')->body, $print . '">Print lab invoice</a>');
    assert_contains($desk->get('admin/reception.php?q=0781234500')->body, $print . '">Print lab invoice</a>');
});

test('making a lab invoice from the patient profile goes to that lab invoice, with its own print button', function () use ($base, $patient, $testIds) {
    $desk = login_as($base, 'admin', 'desk2');
    $pid = (int)$patient['id'];
    $page = $desk->get("admin/patient.php?id=$pid");
    $r = $desk->post('admin/patient.php', ['csrf' => $page->csrf(), 'id' => $pid, 'action' => 'lab', 'tests' => [$testIds[0]], 'doctor_id' => '']);
    assert_same(302, $r->code);
    assert_true((bool)preg_match('/^invoice\.php\?id=(\d+)$/', (string)$r->location, $m), (string)$r->location);
    assert_same('lab', val('SELECT kind FROM invoices WHERE id = ?', [(int)$m[1]]));
    assert_contains($desk->get('admin/' . $r->location)->body, 'Print lab invoice (A5)');
});

/* ---------- 3. Issued by ---------- */

test('prints say "Issued by" the account name until a print name is saved, never "by Main admin" style text', function () use ($base, $labId) {
    $foot = a5_foot(login_as($base, 'admin', 'desk2')->get("admin/invoice.php?id=$labId&print=1")->body);
    assert_contains($foot, 'Issued by Front desk login');
});

test('My account saves the print name (CSRF needed); empty goes back to the account name', function () use ($base, $deskId, $labId) {
    $desk = login_as($base, 'admin', 'desk2');
    $page = $desk->get('admin/account.php');
    assert_contains($page->body, 'name="print_name"');
    assert_same(400, $desk->post('admin/account.php', ['csrf' => 'bad', 'action' => 'print_name', 'print_name' => 'Nope'])->code);
    assert_same(null, val('SELECT print_name FROM admins WHERE id = ?', [$deskId]));
    assert_same(302, $desk->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'print_name', 'print_name' => '  Kumari   Perera '])->code);
    assert_same('Kumari Perera', val('SELECT print_name FROM admins WHERE id = ?', [$deskId]));
    assert_contains(a5_foot($desk->get("admin/invoice.php?id=$labId&print=1")->body), 'Issued by Kumari Perera');
    assert_contains($desk->get("admin/invoice.php?id=$labId")->body, 'value="Kumari Perera"');
    $desk->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'print_name', 'print_name' => '']);
    assert_same(null, val('SELECT print_name FROM admins WHERE id = ?', [$deskId]));
});

test('the "Issued by" box next to Print saves the name and opens the print with &by=, escaped and cut to 60 characters', function () use ($base, $deskId, $labId) {
    $desk = login_as($base, 'admin', 'desk2');
    $page = $desk->get("admin/invoice.php?id=$labId");
    assert_same(400, $desk->post('admin/invoice.php', ['csrf' => 'bad', 'id' => $labId, 'action' => 'issuer', 'by' => 'X'])->code);
    $r = $desk->post('admin/invoice.php', ['csrf' => $page->csrf(), 'id' => $labId, 'action' => 'issuer', 'by' => 'Nimali <b>S</b>']);
    assert_same(302, $r->code);
    assert_same("invoice.php?id=$labId&print=1&by=" . rawurlencode('Nimali <b>S</b>'), $r->location);
    assert_same('Nimali <b>S</b>', val('SELECT print_name FROM admins WHERE id = ?', [$deskId]));
    $print = $desk->get('admin/' . $r->location)->body;
    assert_contains($print, 'Issued by Nimali &lt;b&gt;S&lt;/b&gt;');
    assert_not_contains($print, '<b>S</b>');
    // the print page's own bar has the box too, filled in
    assert_contains($print, 'name="by"');
    // a long ?by= is cut to 60 characters
    $long = str_repeat('A', 80);
    assert_contains(a5_foot($desk->get("admin/invoice.php?id=$labId&print=1&by=$long")->body), 'Issued by ' . str_repeat('A', 60));
    assert_not_contains(a5_foot($desk->get("admin/invoice.php?id=$labId&print=1&by=$long")->body), str_repeat('A', 61));
});

test('the doctor slip says "Issued by" and its box saves the name too', function () use ($base, $deskId) {
    $apptId = (int)val('SELECT id FROM appointments ORDER BY id LIMIT 1');
    assert_true($apptId > 0, 'a sample appointment');
    $desk = login_as($base, 'admin', 'desk2');
    $slip = $desk->get("admin/slip.php?appointment=$apptId&print=1");
    assert_same(200, $slip->code);
    assert_contains(a5_foot($slip->body), 'Issued by Nimali <b>S</b>');
    $r = $desk->post("admin/slip.php?appointment=$apptId&print=1", ['csrf' => $slip->csrf(), 'action' => 'issuer', 'by' => 'Dilani']);
    assert_same(302, $r->code);
    assert_same("slip.php?appointment=$apptId&print=1&by=Dilani", $r->location);
    assert_same('Dilani', val('SELECT print_name FROM admins WHERE id = ?', [$deskId]));
    assert_contains(a5_foot($desk->get('admin/' . $r->location)->body), 'Issued by Dilani');
});

test('prints open in the same tab (a new tab can land in another, signed-out browser) and Back goes to a real page', function () use ($base, $labId) {
    $desk = login_as($base, 'admin', 'desk2');
    $apptId = (int)val('SELECT appointment_id FROM invoices WHERE appointment_id IS NOT NULL ORDER BY id LIMIT 1');
    $invId = (int)val('SELECT id FROM invoices WHERE appointment_id = ?', [$apptId]);
    $pid = (int)val('SELECT patient_id FROM invoices WHERE id = ?', [$invId]);
    $pages = ["admin/invoice.php?id=$invId", "admin/invoice.php?id=$labId", "admin/patient.php?id=$pid", 'admin/reception.php', 'admin/lab_orders.php', 'admin/appointments.php?date=' . val('SELECT appt_date FROM appointments WHERE id = ?', [$apptId])];
    foreach ($pages as $page) {
        $body = $desk->get($page)->body;
        assert_same(0, preg_match('#<(a|form)\b[^>]*(slip|invoice|print)\.php[^>]*target="_blank"|<form[^>]*target="_blank"[^>]*>\s*<input type="hidden" name="csrf"[^>]*>\s*<input type="hidden" name="action" value="issuer"#', $body), "no print opens a new tab on $page");
    }
    assert_contains($desk->get("admin/invoice.php?id=$invId&print=1")->body, '<a href="invoice.php?id=' . $invId . '">Back</a>');
    $slip = $desk->get("admin/slip.php?appointment=$apptId&print=1")->body;
    assert_contains($slip, '<a href="invoice.php?id=' . $invId . '">Back</a>');
    assert_not_contains($slip, 'javascript:history.back()');
});

test('each visit has Print invoice and Doctor slip buttons, at reception and on the patient profile', function () use ($base) {
    $desk = login_as($base, 'admin', 'desk2');
    $apptId = (int)val("SELECT appointment_id FROM invoices WHERE appointment_id IS NOT NULL AND status <> 'void' ORDER BY id LIMIT 1");
    $invId = (int)val('SELECT id FROM invoices WHERE appointment_id = ?', [$apptId]);
    $pid = (int)val('SELECT patient_id FROM invoices WHERE id = ?', [$invId]);
    $phone = (string)val('SELECT phone FROM patients WHERE id = ?', [$pid]);
    foreach (['admin/reception.php?q=' . rawurlencode($phone), "admin/patient.php?id=$pid"] as $page) {
        $body = $desk->get($page)->body;
        assert_contains($body, 'class="btn btn--ghost btn--small" href="invoice.php?id=' . $invId . '&amp;print=1">Print invoice</a>');
        assert_contains($body, 'class="btn btn--ghost btn--small" href="slip.php?appointment=' . $apptId . '&amp;print=1">Doctor slip</a>');
    }
});

test('the doctor slip has room for the medicine only: no lab tests area', function () {
    $desk = login_as($GLOBALS['base'], 'admin', 'desk2');
    $apptId = (int)val('SELECT id FROM appointments ORDER BY id LIMIT 1');
    $article = preg_match('#<article class="a5">(.*?)</article>#s', $desk->get("admin/slip.php?appointment=$apptId&print=1")->body, $m) ? $m[1] : '';
    assert_contains($article, 'Rx · Medicine');
    assert_not_contains($article, 'box--lab');
    assert_same(0, preg_match('/lab test/i', strip_tags($article)), 'no "lab tests" on the slip');
});

test('database sessions last as long as the 2-hour idle sign-out, and a redirect saves the session first', function () {
    $code = 'require "includes/session_db.php"; session_db_register(); echo ini_get("session.gc_maxlifetime");';
    $out = shell_exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && php -d session.gc_maxlifetime=1440 -r ' . escapeshellarg('function db(){} ' . $code) . ' 2>&1');
    assert_same('7200', trim((string)$out));
    $src = file_get_contents(dirname(__DIR__) . '/includes/functions.php');
    assert_true((bool)preg_match('/function redirect\(string \$url\): never\s*\{[^}]*session_write_close\(\);\s*header\(\'Location: /s', $src), 'redirect() writes the session before the Location header');
});

test('clean_print_name keeps Sinhala (with its joiner), drops control characters and line breaks', function () {
    assert_same('ශ්‍රීමතී පෙරේරා', clean_print_name("ශ්‍රීමතී\n\x07 පෙරේරා "));
    assert_same(60, mb_strlen(clean_print_name(str_repeat('නි', 50))));
    assert_same('', clean_print_name("  \t "));
});

/* ---------- 4. years of experience ---------- */

test('doctor experience: 0–70 saves, empty saves NULL and hides the line, and it shows on the profile and card', function () use ($base, $seed, $demoId) {
    $admin = login_as($base, 'admin', $seed['admin'][0]);
    $save = function (string $exp) use ($admin, $demoId) {
        $page = $admin->get("admin/doctor_edit.php?id=$demoId");
        return $admin->post('admin/doctor_edit.php', ['csrf' => $page->csrf(), 'action' => 'save', 'id' => (string)$demoId, 'name' => 'Demo doctor (preview only)',
            'fee' => '1500', 'active' => '1', 'booking_mode' => 'channel', 'experience_years' => $exp]);
    };
    assert_same(302, $save('23')->code);
    assert_same('23', (string)val('SELECT experience_years FROM doctors WHERE id = ?', [$demoId]));
    $web = new Client($base);
    assert_contains($web->get("doctor.php?id=$demoId")->body, '23 years experience');
    assert_contains($web->get('doctors.php')->body, '23 years experience');
    assert_same(200, $save('71')->code);
    assert_same('23', (string)val('SELECT experience_years FROM doctors WHERE id = ?', [$demoId]));
    assert_same(302, $save('')->code);
    assert_same(null, val('SELECT experience_years FROM doctors WHERE id = ?', [$demoId]));
    assert_not_contains($web->get("doctor.php?id=$demoId")->body, 'years experience');
});

test('portal: the doctor sets and clears their own experience', function () use ($base, $seed, $demoId) {
    $p = login_as($base, 'portal', $seed['doctor'][0]);
    $page = $p->get('portal/profile.php');
    assert_same(302, $p->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio', 'experience_years' => '14'])->code);
    assert_same('14', (string)val('SELECT experience_years FROM doctors WHERE id = ?', [$demoId]));
    assert_same(302, $p->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio', 'experience_years' => ''])->code);
    assert_same(null, val('SELECT experience_years FROM doctors WHERE id = ?', [$demoId]));
});

test('hospital years of experience: worked out from founded_year, or the number set in Hospital settings', function () use ($base, $seed) {
    $now = strtotime('2026-06-01 10:00');
    assert_same(40, experience_years_from('', '1986', $now));
    assert_same(45, experience_years_from('45', '1986', $now));
    assert_same(40, experience_years_from('abc', '1986', $now));
    assert_same(0, experience_years_from('', '', $now));
    assert_same(0, experience_years_from('', '2030', $now));

    $admin = login_as($base, 'admin', $seed['admin'][0]);
    $form = $admin->get('admin/settings.php');
    assert_contains($form->body, 'name="experience_years_hospital"');
    $fields = [];
    preg_match_all('/<(?:input|textarea|select)[^>]*name="([a-z_]+)"/', $form->body, $m);
    foreach (array_unique($m[1]) as $k) if ($k !== 'csrf') $fields[$k] = setting($k);
    $fields['otp_channel'] = setting('otp_channel', 'sms');
    $fields['firebase_enabled'] = setting('firebase_enabled', '0');
    $fields['wa_token'] = '';
    $post = fn(string $v) => $admin->post('admin/settings.php', ['csrf' => $form->csrf(), 'experience_years_hospital' => $v] + $fields);
    assert_same(302, $post('45')->code);
    assert_same('45', val("SELECT svalue FROM settings WHERE skey = 'experience_years_hospital'"));
    $home = (new Client($base))->get('index.php')->body;
    assert_contains($home, '45+</strong> <span>years of care');
    assert_contains((new Client($base))->get('index.php?lang=si')->body, '45+</strong> <span>වසරක රෝගී සේවය');
    assert_same(302, $post('abc')->code);
    assert_same('', val("SELECT svalue FROM settings WHERE skey = 'experience_years_hospital'"));
    assert_contains((new Client($base))->get('index.php')->body, '+</strong> <span>years of care'); // back to years since 1986
});

/* ---------- 1 and 5: the OPD board title, the dial picture ---------- */

test('the home board is titled "OPD" and the OPD band list is "Doctors on duty today"', function () use ($base) {
    $home = (new Client($base))->get('index.php')->body;
    assert_contains($home, '<h2 class="board__title" id="board-title">OPD</h2>');
    assert_contains($home, 'Doctors on duty today');
    assert_not_contains($home, 'Today at Care Hospital');
});

test('the dial has the faded hospital picture, clipped round and hidden from screen readers', function () use ($base) {
    $home = (new Client($base))->get('index.php')->body;
    assert_true((bool)preg_match('#<image class="dial__bg" href="[^"]*assets/img/dial-bg\.webp"[^>]*preserveAspectRatio="xMidYMid slice" clip-path="url\(\#dial-bg-clip\)" aria-hidden="true"/>#', $home), 'dial picture');
    assert_true(is_file(dirname(__DIR__) . '/assets/img/dial-bg.webp'), 'the picture is in assets/img');
    assert_true((bool)preg_match('/\.dial__bg \{ opacity: \.2;/', (string)file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css')), 'faded');
});
