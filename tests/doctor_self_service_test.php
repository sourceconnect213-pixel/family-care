<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Doctors: ask for their own login (approved by the main admin), edit name, post and FAQ; the FAQ and post show publicly.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

function q1(string $sql, array $p = []): mixed
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_NUM)[0][0] ?? null;
}

function request_login(Client $c, array $over = []): Response
{
    return $c->post('portal/register.php', $over + ['csrf' => $c->get('portal/register.php')->csrf(), 'name' => 'Dr. Nadeesha Wijesinghe',
        'title' => 'Consultant Paediatrician', 'phone' => '0771230001', 'username' => 'nadeesha', 'password' => 'long-secret-1', 'password2' => 'long-secret-1']);
}

test('the sign-in page links to the request form', function () use ($base) {
    assert_contains((new Client($base))->get('portal/login.php')->body, 'href="register.php"');
});

test('a request with mismatched passwords or a taken username is refused', function () use ($base) {
    $c = new Client($base);
    assert_contains(request_login($c, ['password2' => 'different-1'])->body, 'not the same');
    assert_contains(request_login(new Client($base), ['username' => 'demo'])->body, 'username is taken');
    assert_same(0, (int)q1("SELECT COUNT(*) FROM doctors WHERE pending = 1"));
});

test('a request waits: hidden from the website and cannot sign in', function () use ($base) {
    $r = request_login(new Client($base));
    assert_contains($r->body, 'Your request is with the hospital admin');
    $id = (int)q1("SELECT id FROM doctors WHERE username = 'nadeesha'");
    assert_true($id > 0);
    assert_same(1, (int)q1('SELECT pending FROM doctors WHERE id = ?', [$id]));
    assert_same(0, (int)q1('SELECT active FROM doctors WHERE id = ?', [$id]));
    assert_same(404, (new Client($base))->get("doctor.php?id=$id")->code);
    assert_not_contains((new Client($base))->get('doctors.php')->body, 'Nadeesha');
    $c = new Client($base);
    $c->post('portal/login.php', ['csrf' => $c->get('portal/login.php')->csrf(), 'username' => 'nadeesha', 'password' => 'long-secret-1']);
    assert_same(302, $c->get('portal/index.php')->code, 'not signed in');
});

test('the main admin sees the request and approves it; the doctor signs in with their own password', function () use ($base, $seed) {
    $id = (int)q1("SELECT id FROM doctors WHERE username = 'nadeesha'");
    $admin = new Client($base);
    $admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
    assert_contains($admin->get('admin/index.php')->body, 'asked for a portal login');
    $page = $admin->get('admin/doctor_accounts.php');
    assert_contains($page->body, 'Dr. Nadeesha Wijesinghe');
    $admin->post('admin/doctor_accounts.php', ['csrf' => $page->csrf(), 'doctor_id' => $id, 'action' => 'approve', 'show' => '1']);
    assert_same(0, (int)q1('SELECT pending FROM doctors WHERE id = ?', [$id]));
    assert_same(1, (int)q1('SELECT login_enabled FROM doctors WHERE id = ?', [$id]));
    assert_same(1, (int)q1('SELECT active FROM doctors WHERE id = ?', [$id]));
    $c = new Client($base);
    $r = $c->post('portal/login.php', ['csrf' => $c->get('portal/login.php')->csrf(), 'username' => 'nadeesha', 'password' => 'long-secret-1']);
    assert_same(302, $r->code);
    assert_same(200, $c->get('portal/index.php')->code);
});

test('staff cannot approve requests', function () use ($base, $seed) {
    request_login(new Client($base), ['username' => 'second.dr', 'phone' => '0771230002', 'name' => 'Dr. Second Request']);
    $id = (int)q1("SELECT id FROM doctors WHERE username = 'second.dr'");
    $staff = new Client($base);
    $staff->post('admin/login.php', ['csrf' => $staff->get('admin/login.php')->csrf(), 'username' => $seed['staff'][0], 'password' => $seed['staff'][1]]);
    $staff->post('admin/doctor_accounts.php', ['csrf' => $staff->get('admin/index.php')->csrf(), 'doctor_id' => $id, 'action' => 'approve']);
    assert_same(1, (int)q1('SELECT pending FROM doctors WHERE id = ?', [$id]));
});

test('turning a request down deletes it', function () use ($base, $seed) {
    $id = (int)q1("SELECT id FROM doctors WHERE username = 'second.dr'");
    $admin = new Client($base);
    $admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
    $admin->post('admin/doctor_accounts.php', ['csrf' => $admin->get('admin/doctor_accounts.php')->csrf(), 'doctor_id' => $id, 'action' => 'reject']);
    assert_same(0, (int)q1('SELECT COUNT(*) FROM doctors WHERE id = ?', [$id]));
});

test('a doctor edits name and post and adds, edits and removes FAQ; the public page shows them', function () use ($base) {
    $id = (int)q1("SELECT id FROM doctors WHERE username = 'nadeesha'");
    $c = new Client($base);
    $c->post('portal/login.php', ['csrf' => $c->get('portal/login.php')->csrf(), 'username' => 'nadeesha', 'password' => 'long-secret-1']);
    $page = $c->get('portal/profile.php');
    assert_contains($page->body, 'Questions patients ask');
    $c->post('portal/profile.php', ['csrf' => $page->csrf(), 'name' => 'Dr. Nadeesha Wijesinghe', 'title' => 'Senior Consultant Paediatrician',
        'qualifications' => 'MBBS, MD (Paed)', 'bio' => '', 'avatar' => (string)q1('SELECT avatar FROM doctors WHERE id = ?', [$id])]);
    assert_same('Senior Consultant Paediatrician', q1('SELECT title FROM doctors WHERE id = ?', [$id]));
    $c->post('portal/profile.php', ['csrf' => $c->get('portal/profile.php')->csrf(), 'action' => 'faq_add', 'question' => 'Should my child fast?', 'answer' => 'No fasting is needed.', 'sort_order' => '1']);
    $fid = (int)q1('SELECT id FROM doctor_faqs WHERE doctor_id = ?', [$id]);
    assert_true($fid > 0, 'FAQ saved');
    $public = (new Client($base))->get("doctor.php?id=$id");
    assert_contains($public->body, 'Senior Consultant Paediatrician');
    assert_contains($public->body, 'Should my child fast?');
    $c->post('portal/profile.php', ['csrf' => $c->get('portal/profile.php')->csrf(), 'action' => 'faq_save', 'faq_id' => $fid, 'question' => 'Does my child need to fast?', 'answer' => 'No.', 'sort_order' => '1']);
    assert_same('Does my child need to fast?', q1('SELECT question FROM doctor_faqs WHERE id = ?', [$fid]));
    // another doctor's FAQ cannot be touched
    $other = new Client($base);
    $other->post('portal/login.php', ['csrf' => $other->get('portal/login.php')->csrf(), 'username' => 'demo', 'password' => 'preview-only']);
    $other->post('portal/profile.php', ['csrf' => $other->get('portal/profile.php')->csrf(), 'action' => 'faq_delete', 'faq_id' => $fid]);
    assert_same(1, (int)q1('SELECT COUNT(*) FROM doctor_faqs WHERE id = ?', [$fid]));
    $c->post('portal/profile.php', ['csrf' => $c->get('portal/profile.php')->csrf(), 'action' => 'faq_delete', 'faq_id' => $fid]);
    assert_same(0, (int)q1('SELECT COUNT(*) FROM doctor_faqs WHERE id = ?', [$fid]));
});
