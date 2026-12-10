<?php
// Lab reports: staff upload a patient's PDF; the patient downloads it on reports.php with the report number and phone.
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();
$errors = [];
$form = ['patient_name' => '', 'phone' => '', 'test_name' => ''];
// From Lab orders: the order's patient, tests and doctor fill the form, and the report is tied to that lab invoice
$order = get_invoice((int)($_GET['invoice'] ?? $_POST['invoice'] ?? 0));
if ($order && $order['kind'] !== 'lab') $order = null;
if ($order) {
    $form = ['patient_name' => (string)$order['patient_name'], 'phone' => (string)$order['phone'],
        'test_name' => implode(', ', array_column(invoice_items((int)$order['id']), 'description'))];
}

$tooBig = 'The file is too large. The server accepts up to ' . ini_get('upload_max_filesize') . ' per file.';
// a POST bigger than post_max_size arrives empty, so say so instead of failing the CSRF check
if (is_post() && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $errors[] = $tooBig;
} elseif (is_post()) {
    verify_csrf();
    $action = input_str($_POST, 'action');
    if ($action === 'delete') {
        $st = $pdo->prepare('SELECT file FROM lab_reports WHERE id = ?');
        $st->execute([(int)($_POST['id'] ?? 0)]);
        if ($file = $st->fetchColumn()) {
            if (!storage_delete('private/' . basename($file))) {
                flash('error', 'The file could not be deleted, so the report was kept. Check the folder permissions.');
            } else {
                $pdo->prepare('DELETE FROM lab_reports WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('success', 'Lab report deleted.');
            }
        }
        redirect('lab_reports.php');
    }
    if ($action === 'upload') {
        foreach ($form as $k => $_) $form[$k] = trim(input_str($_POST, $k));
        $phone = normalize_phone($form['phone']);
        $f = $_FILES['report'] ?? [];
        if ($form['patient_name'] === '') $errors[] = 'Enter the patient\'s name.';
        if ($form['test_name'] === '') $errors[] = 'Enter the test name.';
        if (!valid_phone($phone)) $errors[] = 'Enter the patient\'s mobile number, for example 077 123 4567.';
        if (in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) $errors[] = $tooBig;
        elseif (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) $errors[] = 'Choose the report PDF to upload.';
        elseif ($f['size'] > upload_mb(10) * 1024 * 1024) $errors[] = 'The PDF is larger than ' . upload_mb(10) . ' MB.';
        elseif ((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) !== 'application/pdf' || file_get_contents($f['tmp_name'], false, null, 0, 5) !== '%PDF-') $errors[] = 'That file is not a PDF.';
        if (!$errors) {
            if (storage_is_local() && !is_dir(PRIVATE_UPLOAD_DIR)) mkdir(PRIVATE_UPLOAD_DIR, 0775, true);
            $name = bin2hex(random_bytes(12)) . '.pdf';
            if (!is_uploaded_file($f['tmp_name']) || !storage_put("private/$name", $f['tmp_name'], 'application/pdf')) {
                $errors[] = 'The file could not be saved. Try again.';
            } else {
                $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
                $ins = $pdo->prepare('INSERT INTO lab_reports (ref, patient_name, phone, test_name, file, created_at, patient_id, invoice_id, doctor_id) VALUES (?,?,?,?,?,?,?,?,?)');
                $patientId = $order['patient_id'] ?? (patient_by_phone($phone)['id'] ?? null);
                for ($try = 0; ; $try++) {
                    $ref = '';
                    for ($i = 0; $i < 8; $i++) $ref .= $alphabet[random_int(0, 31)];
                    try {
                        $ins->execute([$ref, $form['patient_name'], $phone, $form['test_name'], $name, time(), $patientId, $order['id'] ?? null, $order['doctor_id'] ?? null]);
                        break;
                    } catch (PDOException $e) { // only a taken ref (UNIQUE) is retried
                        if (!db_is_duplicate($e) || $try >= 9) { storage_delete("private/$name"); throw $e; }
                    }
                }
                flash('success', "Report uploaded. Report number: $ref. Write it on the patient's receipt." . ($order && $order['status'] !== 'paid' ? ' The lab invoice is not fully paid yet, so the patient can open it only after paying.' : ''));
                redirect('lab_reports.php');
            }
        }
    }
}

$list = $pdo->query('SELECT r.*, d.name AS doctor_name FROM lab_reports r LEFT JOIN doctors d ON d.id = r.doctor_id ORDER BY r.id DESC LIMIT 100')->fetchAll();
admin_header('Lab reports', 'lab_reports');
?>
<section class="panel">
  <h2>Upload a report</h2>
  <?php foreach ($errors as $err): ?><p class="alert alert--error" role="alert"><?= e($err) ?></p><?php endforeach; ?>
  <form method="post" enctype="multipart/form-data" class="grid-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <?php if ($order): ?><input type="hidden" name="invoice" value="<?= (int)$order['id'] ?>">
      <p class="span-4">For lab order <strong><?= e($order['invoice_no']) ?></strong><?= $order['doctor_name'] ? ', asked for by ' . e($order['doctor_name']) : '' ?> · <span class="badge badge--<?= e($order['status']) ?>"><?= e(INVOICE_STATUSES[$order['status']] ?? '') ?></span></p><?php endif; ?>
    <label>Patient name <input name="patient_name" value="<?= e($form['patient_name']) ?>" required maxlength="255"></label>
    <label>Mobile number <input name="phone" type="tel" inputmode="tel" value="<?= e($form['phone']) ?>" required maxlength="20" placeholder="077 123 4567"></label>
    <label>Test name <input name="test_name" value="<?= e($form['test_name']) ?>" required maxlength="255" placeholder="Full blood count"></label>
    <label>Report (PDF, up to <?= upload_mb(10) ?> MB) <input name="report" type="file" accept="application/pdf,.pdf" required></label>
    <div class="span-4"><button class="btn btn--red" type="submit">Upload report</button></div>
  </form>
  <p class="muted">The patient gets the report on the website (with the report number and this mobile number, or in their account), once its lab invoice is fully paid. The report shows the doctor who asked for the tests.</p>
</section>
<section class="panel">
  <h2>Recent reports</h2>
  <?php if (!$list): ?><p class="muted">No reports yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Report number</th><th>Patient</th><th>Phone</th><th>Test</th><th>Doctor</th><th>Paid</th><th>Uploaded</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): ?>
      <tr>
        <td data-label="Report number"><strong><?= e($r['ref']) ?></strong></td>
        <td data-label="Patient"><?= e($r['patient_name']) ?></td>
        <td data-label="Phone"><?= e($r['phone']) ?></td>
        <td data-label="Test"><?= e($r['test_name']) ?></td>
        <td data-label="Doctor"><?= e((string)($r['doctor_name'] ?? '')) ?></td>
        <td data-label="Paid"><?= lab_report_unlocked($r) ? 'Yes, open' : '<span class="badge badge--unpaid">Not paid: locked</span>' ?></td>
        <td data-label="Uploaded" class="nowrap"><?= e(date('j M Y', (int)$r['created_at'])) ?></td>
        <td><form method="post" onsubmit="return confirm('Delete this report?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn--danger btn--small" type="submit">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
