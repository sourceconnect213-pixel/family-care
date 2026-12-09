<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Patient account (account.php): name + mobile, a 6-digit code by normal SMS (or WhatsApp when chosen; both mocked here), profile with
// appointments, bills and lab reports; a report downloads only once its lab bill is fully paid.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());

// A stand-in for graph.facebook.com: saves each request body, answers like the Cloud API
$mockDir = sys_get_temp_dir() . '/fc-wa-mock-' . getmypid();
@mkdir($mockDir);
$log = "$mockDir/requests.log";
file_put_contents("$mockDir/router.php", '<?php file_put_contents(' . var_export($log, true) . ', file_get_contents("php://input") . "\n", FILE_APPEND);'
    . ' header("Content-Type: application/json"); echo json_encode(["status" => "success", "messages" => [["id" => "wamid.test"]]]);');
$sock = stream_socket_server('tcp://127.0.0.1:0');
$mockPort = (int)explode(':', stream_socket_get_name($sock, false))[1];
fclose($sock);
$mock = proc_open(['php', '-S', "127.0.0.1:$mockPort", "$mockDir/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
on_test_exit(function () use ($mock, $mockDir) { proc_terminate($mock); proc_close($mock); array_map('unlink', glob("$mockDir/*")); @rmdir($mockDir); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $mockPort); $i++) usleep(100000);
putenv("FC_SMS_MOCK_URL=http://127.0.0.1:$mockPort/");
foreach (['wa_token' => 'test-token', 'wa_phone_id' => '123456', 'wa_template' => 'login_code', 'sms_provider' => 'notify_lk', 'otp_channel' => 'sms'] as $k => $v) {
    db()->prepare('UPDATE settings SET svalue = ? WHERE skey = ?')->execute([$v, $k]);
}
$base = start_server();

function last_code(string $log): string
{
    $lines = array_values(array_filter(explode("\n", (string)@file_get_contents($log))));
    $last = (string)end($lines);
    if (preg_match('/code is (\d{6})/', urldecode($last), $m)) return $m[1]; // an SMS
    $req = json_decode($last, true);
    return (string)($req['template']['components'][0]['parameters'][0]['text'] ?? '');
}

function ask_code(Client $c, string $name, string $phone): Response
{
    return $c->post('account.php', ['csrf' => $c->get('account.php')->csrf(), 'action' => 'send', 'name' => $name, 'phone' => $phone]);
}

function enter_code(Client $c, string $code): Response
{
    return $c->post('account.php', ['csrf' => $c->get('account.php')->csrf(), 'action' => 'verify', 'code' => $code]);
}

test('the sign-in page asks for name and mobile, in both languages', function () use ($base) {
    $c = new Client($base);
    $r = $c->get('account.php');
    assert_same(200, $r->code);
    assert_contains($r->body, 'name="phone"');
    assert_contains($r->body, 'Send my code');
    assert_contains($c->get('account.php?lang=si')->body, 'මගේ කේතය එවන්න');
});

test('a wrong number is refused and sends nothing', function () use ($base, $log) {
    $c = new Client($base);
    $r = ask_code($c, 'Kamala', '12345');
    assert_same(200, $r->code);
    assert_contains($r->body, '10-digit');
    assert_true(!is_file($log), 'nothing sent');
});

test('by default the code goes as a normal SMS, is stored hashed and is never logged', function () use ($base, $log) {
    $c = new Client($base);
    $r = ask_code($c, 'Kamala Silva', '077 888 9990');
    assert_same(302, $r->code);
    $code = last_code($log);
    assert_true((bool)preg_match('/^\d{6}$/', $code), "code '$code'");
    parse_str(trim((string)file_get_contents($log)), $sms);
    assert_same('94778889990', $sms['to'] ?? null);
    assert_contains((string)($sms['message'] ?? ''), "sign-in code is $code");
    $hash = db()->query("SELECT code_hash FROM otp_codes WHERE phone = '0778889990'")->fetchColumn();
    assert_true(password_verify($code, (string)$hash), 'hashed');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM sms_log WHERE message LIKE '%$code%' OR response LIKE '%$code%'")->fetchColumn());
    $page = $c->get('account.php')->body;
    assert_contains($page, 'by SMS to 0778889990');
    assert_contains((new Client($base))->get('account.php')->body, 'like a normal text message');
});

test('chosen in settings, the code goes by WhatsApp template instead', function () use ($base, $log) {
    db()->exec("UPDATE settings SET svalue = 'whatsapp' WHERE skey = 'otp_channel'");
    try {
        $c = new Client($base);
        assert_same(302, ask_code($c, 'Wa Patient', '0778889980')->code);
        $lines = array_values(array_filter(explode("\n", (string)file_get_contents($log))));
        $req = json_decode((string)end($lines), true);
        assert_same('94778889980', $req['to'] ?? null);
        assert_same('login_code', $req['template']['name'] ?? null);
        assert_true((bool)preg_match('/^\d{6}$/', last_code($log)));
        assert_contains($c->get('account.php')->body, 'by WhatsApp to 0778889980');
    } finally {
        db()->exec("UPDATE settings SET svalue = 'sms' WHERE skey = 'otp_channel'");
        db()->exec('DELETE FROM login_attempts');
    }
});

test('a wrong code counts down; the right code signs in and registers the patient', function () use ($base, $log) {
    $c = new Client($base);
    ask_code($c, 'Sunil Fernando', '0718889991');
    $code = last_code($log);
    $wrong = enter_code($c, $code === '000000' ? '111111' : '000000');
    assert_contains($wrong->body, '4 tries left');
    $ok = enter_code($c, $code);
    assert_same(302, $ok->code);
    $page = $c->get('account.php');
    assert_contains($page->body, 'Hello, Sunil Fernando');
    assert_contains($page->body, 'Patient No. CH');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM otp_codes WHERE phone = '0718889991'")->fetchColumn(), 'code used up');
    assert_true(db()->query("SELECT last_login_at FROM patients WHERE phone = '0718889991'")->fetchColumn() !== null);
});

test('five wrong codes end the code', function () use ($base, $log) {
    $c = new Client($base);
    ask_code($c, 'Wrong Five', '0718889992');
    $code = last_code($log);
    $bad = $code === '000000' ? '111111' : '000000';
    for ($i = 0; $i < 4; $i++) enter_code($c, $bad);
    $r = enter_code($c, $bad);
    assert_contains($r->body, 'Ask for a new code');
    $again = enter_code($c, $code);
    assert_true($again->code !== 302 || !str_contains($c->get('account.php')->body, 'Hello,'), 'the right code no longer works');
});

test('an expired code does not sign in', function () use ($base, $log) {
    $c = new Client($base);
    ask_code($c, 'Late Patient', '0718889993');
    $code = last_code($log);
    db()->exec("UPDATE otp_codes SET expires_at = " . (time() - 1) . " WHERE phone = '0718889993'");
    $r = enter_code($c, $code);
    assert_contains($r->body, 'expired');
    assert_not_contains($c->get('account.php')->body, 'Hello, Late Patient');
});

test('a fourth code for one number within 15 minutes is refused', function () use ($base) {
    $c = new Client($base);
    $_ = [ask_code(new Client($base), 'Many', '0718889994'), ask_code(new Client($base), 'Many', '0718889994'), ask_code(new Client($base), 'Many', '0718889994')];
    $r = ask_code($c, 'Many', '0718889994');
    assert_contains($r->body, 'Too many codes');
});

test('the profile shows the booking, the bill to pay, and keeps an unpaid lab report locked', function () use ($base, $log) {
    db()->exec('DELETE FROM login_attempts');
    $p = find_or_create_patient(['name' => 'Profile Patient', 'phone' => '0758889995']);
    $inv = create_invoice('channel', (int)$p['id'], [['description' => 'Online channelling', 'price' => 5000]]);
    $tid = (int)db()->query('SELECT id FROM lab_tests ORDER BY id LIMIT 1')->fetchColumn();
    if (!$tid) { db()->exec("INSERT INTO lab_tests (name, price, active, sort_order) VALUES ('Lipid profile', 1800, 1, 0)"); $tid = (int)db()->lastInsertId(); }
    $lab = create_lab_invoice((int)$p['id'], [$tid], (int)db()->query('SELECT id FROM doctors ORDER BY id LIMIT 1')->fetchColumn(), null);
    $file = bin2hex(random_bytes(12)) . '.pdf';
    @mkdir(PRIVATE_UPLOAD_DIR, 0700, true);
    file_put_contents(PRIVATE_UPLOAD_DIR . "/$file", "%PDF-1.4\n%%EOF\n");
    on_test_exit(fn() => @unlink(PRIVATE_UPLOAD_DIR . "/$file"));
    db()->prepare('INSERT INTO lab_reports (ref, patient_name, phone, test_name, file, created_at, patient_id, invoice_id, doctor_id) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute(['PRF8TEST', 'Profile Patient', '0758889995', 'Lipid profile', $file, date('Y-m-d H:i:s'), $p['id'], $lab, get_invoice($lab)['doctor_id']]);
    $rid = (int)db()->lastInsertId();

    $c = new Client($base);
    ask_code($c, 'Profile Patient', '0758889995');
    enter_code($c, last_code($log));
    $page = $c->get('account.php');
    assert_contains($page->body, get_invoice($inv)['invoice_no']);
    assert_contains($page->body, 'To pay: ' . fmt_price(5000 + (float)get_invoice($lab)['total']));
    assert_contains($page->body, 'Opens when the lab bill is paid');
    assert_contains($page->body, 'Requested by');
    $dl = $c->post('account.php', ['csrf' => $page->csrf(), 'action' => 'report', 'report' => $rid]);
    assert_not_contains(strtolower(json_encode($dl->headers)), 'application\/pdf');
    assert_contains($dl->body, 'not fully paid');

    add_payment($lab, (float)get_invoice($lab)['total'], 'cash', null);
    $page = $c->get('account.php');
    assert_contains($page->body, 'Download PDF');
    $dl = $c->post('account.php', ['csrf' => $page->csrf(), 'action' => 'report', 'report' => $rid]);
    assert_same(200, $dl->code);
    assert_true(str_starts_with($dl->body, '%PDF'), 'the PDF');
});

test('another patient cannot download someone else\'s report', function () use ($base, $log) {
    db()->exec('DELETE FROM login_attempts');
    $rid = (int)db()->query("SELECT id FROM lab_reports WHERE ref = 'PRF8TEST'")->fetchColumn();
    $c = new Client($base);
    ask_code($c, 'Other Person', '0758889996');
    enter_code($c, last_code($log));
    $page = $c->get('account.php');
    $dl = $c->post('account.php', ['csrf' => $page->csrf(), 'action' => 'report', 'report' => $rid]);
    assert_true(!str_starts_with($dl->body, '%PDF'));
});

test('sign out ends the session', function () use ($base, $log) {
    db()->exec('DELETE FROM login_attempts');
    $c = new Client($base);
    ask_code($c, 'Bye Patient', '0758889997');
    enter_code($c, last_code($log));
    $page = $c->get('account.php');
    assert_contains($page->body, 'Hello, Bye Patient');
    $c->post('account.php', ['csrf' => $page->csrf(), 'action' => 'logout']);
    assert_contains($c->get('account.php')->body, 'Send my code');
});
