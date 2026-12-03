<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins today's public forms: consent, spam trap, what is stored in the inbox, and CV uploads.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';

$base = start_server();
$tmpFiles = [];
on_test_exit(function () use (&$tmpFiles) {
    foreach ($tmpFiles as $f) @unlink($f);
});

/** Rows from the database on a new connection (this process's own can show the data from before the web server wrote) */
function rows(string $sql, array $params = []): array
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function enquiry_count(): int
{
    return (int)rows('SELECT COUNT(*) AS n FROM enquiries')[0]['n'];
}

function temp_file(string $content, string $suffix): string
{
    global $tmpFiles;
    $f = tempnam(sys_get_temp_dir(), 'fc-up-');
    $tmpFiles[] = $f;
    $named = $f . $suffix;
    rename($f, $named);
    $tmpFiles[] = $named;
    file_put_contents($named, $content);
    return $named;
}

$person = ['name' => 'Forms Tester', 'phone' => '0771234567', 'email' => '', 'consent' => '1'];

test('a contact message without consent shows the consent error and stores nothing', function () use ($base, $person) {
    $c = new Client($base);
    $page = $c->get('contact.php');
    unset($person['consent']);
    $r = $c->post('contact.php', $person + ['csrf' => $page->csrf(), 'form' => 'contact', 'type' => 'contact', 'message' => 'Is there parking?']);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Tick the box to let us store your details and contact you.');
    assert_same(0, enquiry_count());
});

test('feedback is stored as feedback', function () use ($base, $person) {
    $c = new Client($base);
    $page = $c->get('contact.php');
    $r = $c->post('contact.php', $person + ['csrf' => $page->csrf(), 'form' => 'contact', 'type' => 'feedback', 'message' => 'The nurses were kind.']);
    assert_same(302, $r->code);
    assert_contains((string)$r->location, '#form-contact');
    $rows = rows("SELECT * FROM enquiries WHERE kind = 'feedback'");
    assert_same(1, count($rows));
    assert_same('Forms Tester', $rows[0]['name']);
    assert_same('0771234567', $rows[0]['phone']);
    assert_same('The nurses were kind.', $rows[0]['message']);
    assert_same('new', $rows[0]['status']);
    assert_contains($c->get('contact.php')->body, 'Message sent.');
});

test('a health check request is stored with the package name', function () use ($base, $person) {
    $pkg = rows("SELECT id, name FROM packages WHERE name = 'Full body check'")[0];
    $c = new Client($base);
    $page = $c->get('health-checks.php?package=' . $pkg['id']);
    $r = $c->post('health-checks.php', $person + ['csrf' => $page->csrf(), 'form' => 'health_check', 'ref' => (string)$pkg['id'], 'message' => 'Saturday morning please']);
    assert_same(302, $r->code);
    $rows = rows("SELECT * FROM enquiries WHERE kind = 'health_check'");
    assert_same(1, count($rows));
    assert_same('Full body check', $rows[0]['ref_title']);
    assert_same((int)$pkg['id'], (int)$rows[0]['ref_id']);
    assert_same('Saturday morning please', $rows[0]['message']);
});

test('a job application with a real PDF is stored with the file', function () use ($base, $person) {
    $pdf = temp_file("%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n", '.pdf');
    $c = new Client($base);
    $page = $c->get('careers.php');
    $r = $c->post('careers.php', $person + ['csrf' => $page->csrf(), 'form' => 'job', 'message' => 'Registered nurse'], ['cv' => $pdf]);
    assert_same(302, $r->code);
    $rows = rows("SELECT * FROM enquiries WHERE kind = 'job'");
    assert_same(1, count($rows));
    assert_same('General application (talent pool)', $rows[0]['ref_title']);
    assert_same(basename($pdf), $rows[0]['attachment_name']);
    assert_true((bool)preg_match('/^[a-f0-9]{24}\.pdf$/', (string)$rows[0]['attachment']), 'stored under a random name');
    $stored = dirname(__DIR__) . '/uploads/private/' . $rows[0]['attachment'];
    on_test_exit(fn() => @unlink($stored));
    assert_true(is_file($stored), 'file saved');
    assert_same('%PDF-1.4', substr((string)file_get_contents($stored), 0, 8));
});

test('a PHP file renamed .pdf is rejected', function () use ($base, $person) {
    $fake = temp_file("<?php echo 'not a cv'; ?>\n", '.pdf');
    $before = enquiry_count();
    $files = glob(dirname(__DIR__) . '/uploads/private/*') ?: [];
    $c = new Client($base);
    $page = $c->get('careers.php');
    $r = $c->post('careers.php', $person + ['csrf' => $page->csrf(), 'form' => 'job', 'message' => 'Nurse'], ['cv' => $fake]);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Upload your CV as a PDF or Word document.');
    assert_same($before, enquiry_count(), 'nothing stored');
    assert_same($files, glob(dirname(__DIR__) . '/uploads/private/*') ?: [], 'no file saved');
});

test('a course application is stored with the course title', function () use ($base, $person) {
    $course = rows("SELECT id, title FROM courses ORDER BY sort_order LIMIT 1")[0];
    $c = new Client($base);
    $page = $c->get('academy.php');
    $r = $c->post('academy.php', $person + ['csrf' => $page->csrf(), 'form' => 'course', 'ref' => (string)$course['id'], 'message' => 'A/L 2025']);
    assert_same(302, $r->code);
    $rows = rows("SELECT * FROM enquiries WHERE kind = 'course'");
    assert_same(1, count($rows));
    assert_same($course['title'], $rows[0]['ref_title']);
});

test('the spam trap field sends the visitor home and stores nothing', function () use ($base, $person) {
    $before = enquiry_count();
    $c = new Client($base);
    $page = $c->get('contact.php');
    $r = $c->post('contact.php', $person + ['csrf' => $page->csrf(), 'form' => 'contact', 'type' => 'contact', 'message' => 'Buy cheap pills', 'website' => 'http://spam.example']);
    assert_same(302, $r->code);
    assert_same('index.php', $r->location);
    assert_same($before, enquiry_count(), 'nothing stored');
});
