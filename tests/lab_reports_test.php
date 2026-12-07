<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Lab reports: staff upload a PDF (admin/lab_reports.php), the patient downloads it with report number + phone (reports.php).
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

function tmp_file(string $bytes): string
{
    $f = tempnam(sys_get_temp_dir(), 'fc-lab-') . '.pdf';
    file_put_contents($f, $bytes);
    on_test_exit(fn() => @unlink($f));
    return $f;
}

function lab_upload(Client $c, string $file, string $phone = '077 123 4567'): Response
{
    return $c->post('admin/lab_reports.php', ['csrf' => $c->get('admin/lab_reports.php')->csrf(), 'action' => 'upload',
        'patient_name' => 'Lab Patient', 'phone' => $phone, 'test_name' => 'Full blood count'], ['report' => $file]);
}

test('the migration creates lab_reports at schema version 12', function () {
    assert_same('12', setting('schema_version'));
    db()->query('SELECT id, ref, patient_name, phone, test_name, file, created_at FROM lab_reports')->fetchAll();
    assert_true(true);
});

$admin = new Client($base);
$admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);

test('staff upload of a valid PDF stores a row with an 8-char ref and a private file', function () use ($admin, $PDF) {
    $r = lab_upload($admin, tmp_file($PDF));
    assert_same(302, $r->code);
    $row = db()->query('SELECT * FROM lab_reports')->fetch();
    assert_true((bool)$row, 'row stored');
    assert_true((bool)preg_match('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $row['ref']), 'ref ' . $row['ref']);
    assert_same('0771234567', $row['phone']);
    assert_true((bool)preg_match('/^[a-f0-9]{24}\.pdf$/', $row['file']));
    assert_true(is_file(PRIVATE_UPLOAD_DIR . '/' . $row['file']), 'file under PRIVATE_UPLOAD_DIR');
    on_test_exit(fn() => @unlink(PRIVATE_UPLOAD_DIR . '/' . $row['file']));
    assert_contains($admin->get('admin/lab_reports.php')->body, $row['ref']);
});

test('a PNG renamed .pdf is refused and stores nothing', function () use ($admin) {
    $n = (int)db()->query('SELECT COUNT(*) FROM lab_reports')->fetchColumn();
    $files = glob(PRIVATE_UPLOAD_DIR . '/*') ?: [];
    $png = tmp_file(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $r = lab_upload($admin, $png);
    assert_same(200, $r->code);
    assert_same($n, (int)db()->query('SELECT COUNT(*) FROM lab_reports')->fetchColumn());
    assert_same($files, glob(PRIVATE_UPLOAD_DIR . '/*') ?: []);
});

$row = db()->query('SELECT * FROM lab_reports')->fetch() ?: [];
$ask = fn(Client $c, string $ref, string $phone) => $c->post('reports.php', ['csrf' => $c->get('reports.php')->csrf(), 'ref' => $ref, 'phone' => $phone]);
$attempts = fn() => (int)db()->query('SELECT COUNT(*) FROM login_attempts')->fetchColumn();

test('the right report number and phone stream the PDF as an attachment; lower-case ref works', function () use ($base, $row, $ask, $PDF) {
    foreach ([$row['ref'], strtolower($row['ref'])] as $ref) {
        $r = $ask(new Client($base), $ref, '+94 77 123 4567');
        assert_same(200, $r->code);
        assert_same($PDF, $r->body);
        assert_same('application/pdf', $r->headers['content-type'][0]);
        assert_same('attachment; filename="report-' . $row['ref'] . '.pdf"', $r->headers['content-disposition'][0]);
        assert_same('private, no-store', $r->headers['cache-control'][0]);
        assert_same('nosniff', $r->headers['x-content-type-options'][0]);
    }
});

test('a wrong phone gives one generic message and records a failed attempt; 5 failures block the right pair too', function () use ($base, $row, $ask, $attempts) {
    db()->exec('DELETE FROM login_attempts');
    $c = new Client($base);
    $r = $ask($c, $row['ref'], '0779999999');
    assert_contains($r->body, 'We could not find a report with that number and phone. Check both and try again.');
    assert_same(1, $attempts());
    assert_contains($ask($c, 'NOSUCHREF', '0771234567')->body, 'We could not find a report with that number and phone.');
    for ($i = 0; $i < 3; $i++) $ask($c, $row['ref'], '0779999999');
    assert_same(5, $attempts());
    $r = $ask($c, $row['ref'], '0771234567');
    assert_true(($r->headers['content-type'][0] ?? '') !== 'application/pdf', 'blocked');
    assert_contains($r->body, 'Too many attempts');
    db()->exec('DELETE FROM login_attempts');
});

test('admin delete removes the row and the file', function () use ($admin, $row) {
    $r = $admin->post('admin/lab_reports.php', ['csrf' => $admin->get('admin/lab_reports.php')->csrf(), 'action' => 'delete', 'id' => $row['id']]);
    assert_same(302, $r->code);
    assert_same(0, (int)db()->query('SELECT COUNT(*) FROM lab_reports')->fetchColumn());
    clearstatcache();
    assert_true(!is_file(PRIVATE_UPLOAD_DIR . "/" . $row["file"]), "file gone");
});
