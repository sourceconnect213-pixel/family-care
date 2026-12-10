<?php
/**
 * A patient's profile for staff: details (editable), every visit with the doctor and what it was about, channelling
 * invoices, lab invoices, payments and what is still due, and their lab reports. After the doctor writes the lab tests
 * on the slip, reception ticks them here: that makes a separate lab invoice to print and pay.
 */
require __DIR__ . '/_layout.php';
require __DIR__ . '/_book_form.php';
$me = require_admin();
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = get_patient($id);
if (!$p) { flash('error', 'Patient not found.'); redirect('reception.php'); }

if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save') {
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
        $age = trim((string)($_POST['age'] ?? ''));
        $gender = in_array($_POST['gender'] ?? '', ['male', 'female', 'other'], true) ? $_POST['gender'] : null;
        $nic = strtoupper(trim((string)($_POST['nic'] ?? '')));
        if (mb_strlen($name) < 2) flash('error', 'Enter the patient\'s name.');
        elseif ($age !== '' && (!ctype_digit($age) || (int)$age > 120)) flash('error', 'Age must be a number up to 120.');
        elseif (!valid_nic($nic)) flash('error', 'That NIC number doesn\'t look right.');
        else {
            $pdo->prepare('UPDATE patients SET name = ?, age = ?, gender = ?, nic = ?, loyalty = ? WHERE id = ?')
                ->execute([$name, $age !== '' ? (int)$age : null, $gender, $nic ?: null, empty($_POST['loyalty']) ? 0 : 1, $id]);
            flash('success', 'Patient details saved.');
        }
    } elseif ($action === 'lab') {
        $res = create_lab_invoice($id, (array)($_POST['tests'] ?? []), (int)($_POST['doctor_id'] ?? 0) ?: null, (int)$me['id']);
        if (is_string($res)) flash('error', $res);
        else {
            if (!empty($_POST['loyalty'])) set_invoice_loyalty($res, true);
            flash('success', 'Lab invoice made, separate from the channelling invoice. Print it with "Print lab invoice" and take the payment before the slip goes to the lab.');
            redirect('invoice.php?id=' . $res);
        }
    }
    redirect('patient.php?id=' . $id);
}

$visits = patient_appointments($id);
$channel = patient_invoices($id, 'channel');
$lab = patient_invoices($id, 'lab');
$visitInvoice = []; // appointment id => its channelling invoice, for the Print invoice button on each visit
foreach ($channel as $i) if ($i['appointment_id'] && $i['status'] !== 'void') $visitInvoice[(int)$i['appointment_id']] ??= (int)$i['id'];
$reports = patient_reports($id);
$due = patient_due($id);
$tests = lab_tests();
$doctors = doctors();
$lastDoctor = $visits[0]['doctor_id'] ?? 0;
$inv = fn(array $i) => '<a href="invoice.php?id=' . (int)$i['id'] . '">' . e($i['invoice_no']) . '</a>';

admin_header($p['name'], 'reception');
?>
<section class="panel">
  <div class="panel__head">
    <h2><?= e($p['patient_no']) ?> · <?= e($p['phone']) ?></h2>
    <div class="row-gap">
      <?php if ($p['loyalty']): ?><span class="badge badge--completed">Loyalty customer</span><?php endif; ?>
      <span>To pay: <strong class="<?= $due > 0 ? 'due' : '' ?>"><?= e(money($due)) ?></strong></span>
      <a class="btn btn--red btn--small" href="reception.php?q=<?= e(urlencode($p['phone'])) ?>#book">New appointment</a>
    </div>
  </div>
  <?php desk_visit_actions($visits, $visitInvoice, 'reception.php?q=' . urlencode($p['phone']) . '#book'); ?>
  <form method="post" class="grid-form">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="save">
    <label>Name <input name="name" required value="<?= e($p['name']) ?>"></label>
    <label>Age <input name="age" type="number" min="0" max="120" value="<?= e((string)$p['age']) ?>"></label>
    <label>Gender <select name="gender"><option value="">–</option><?php foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $k => $l): ?><option value="<?= $k ?>"<?= $p['gender'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>NIC <input name="nic" value="<?= e((string)$p['nic']) ?>"></label>
    <label class="check span-2"><input type="checkbox" name="loyalty" value="1"<?= $p['loyalty'] ? ' checked' : '' ?>> Loyalty customer (can get the <?= (int)setting('loyalty_pct', '10') ?>% discount)</label>
    <div><button class="btn btn--navy" type="submit">Save details</button></div>
  </form>
  <p class="muted">Registered <?= e(date('d M Y', strtotime($p['created_at']))) ?><?= $p['last_login_at'] ? ' · last signed in online ' . e(time_ago($p['last_login_at'])) : '' ?>.</p>
</section>

<section class="panel" id="lab">
  <h2>Add lab tests (from the doctor's slip)</h2>
  <?php if (!$tests): ?>
    <p class="muted">No lab tests yet. The lab or the main admin adds them with their prices in <a href="lab_tests.php">Lab test prices</a>.</p>
  <?php else: ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="lab">
    <fieldset class="test-picks">
      <legend class="sr-only">Lab tests</legend>
      <?php foreach ($tests as $t): ?><label class="check"><input type="checkbox" name="tests[]" value="<?= (int)$t['id'] ?>"> <?= e($t['name']) ?> <small class="muted"><?= e(money($t['price'])) ?></small></label><?php endforeach; ?>
    </fieldset>
    <div class="grid-form">
      <label class="span-2">Doctor who asked for them
        <select name="doctor_id"><option value="">–</option><?php foreach ($doctors as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)$lastDoctor === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="check"><input type="checkbox" name="loyalty" value="1"> Loyalty discount (<?= (int)setting('loyalty_pct', '10') ?>%)</label>
      <div><button class="btn btn--red" type="submit">Make lab invoice</button></div>
    </div>
  </form>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Visits</h2>
  <?php if (!$visits): ?><p class="muted">No appointments yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Date</th><th>Token</th><th>Doctor</th><th>About</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($visits as $v): ?>
      <tr><td data-label="Date"><?= e(date('d M Y', strtotime($v['appt_date']))) ?></td><td data-label="Token" class="num"><?= (int)$v['number'] ?></td>
        <td data-label="Doctor"><?= e($v['doctor_name']) ?><br><small class="muted"><?= e($v['specialty'] ?? '') ?></small></td>
        <td data-label="About"><?= e((string)$v['notes']) ?: '–' ?></td><td data-label="Status"><?= status_badge($v['status']) ?></td>
        <td data-label=""><span class="row-gap"><?php if (isset($visitInvoice[(int)$v['id']])): ?><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= $visitInvoice[(int)$v['id']] ?>&amp;print=1">Print invoice</a><?php endif; ?>
          <a class="btn btn--ghost btn--small" href="slip.php?appointment=<?= (int)$v['id'] ?>&amp;print=1">Doctor slip</a></span></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php foreach (['Channelling invoices' => $channel, 'Lab invoices' => $lab] as $title => $rows): ?>
<section class="panel">
  <h2><?= e($title) ?></h2>
  <?php if (!$rows): ?><p class="muted"><?= $title === 'Lab invoices' ? 'None yet. Tick the lab tests above and press Make lab invoice.' : 'None yet. Press New appointment to book one: its invoice is made with it.' ?></p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Invoice</th><th>Date</th><th>Doctor</th><th>Total</th><th>Paid</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $i): ?>
      <tr><td data-label="Invoice"><?= $inv($i) ?></td><td data-label="Date"><?= e(date('d M Y', strtotime($i['created_at']))) ?></td>
        <td data-label="Doctor"><?= e((string)$i['doctor_name']) ?><?= $i['token'] ? ' · token ' . (int)$i['token'] : '' ?></td>
        <td data-label="Total"><?= e(money($i['total'])) ?><?= (float)$i['discount'] > 0 ? ' <small class="muted">(−' . (int)$i['discount_pct'] . '%)</small>' : '' ?></td>
        <td data-label="Paid"><?= e(money($i['paid'])) ?></td>
        <td data-label="Status"><span class="badge badge--<?= e($i['status']) ?>"><?= e(INVOICE_STATUSES[$i['status']] ?? '') ?></span></td>
        <td data-label=""><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= (int)$i['id'] ?>&amp;print=1"><?= $i['kind'] === 'lab' ? 'Print lab invoice' : 'Print invoice' ?></a></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<section class="panel">
  <h2>Lab reports</h2>
  <?php if (!$reports): ?><p class="muted">No reports yet.</p><?php else: ?>
  <ul class="plain-list">
    <?php foreach ($reports as $r): $open = lab_report_unlocked($r); ?>
      <li><strong><?= e($r['test_name']) ?></strong> · <?= e(date('d M Y', (int)$r['created_at'])) ?> · report no. <code><?= e($r['ref']) ?></code><?= $r['doctor_name'] ? ' · ' . e($r['doctor_name']) : '' ?>
        · <?= $open ? '<span class="badge badge--paid">Open to the patient</span>' : '<span class="badge badge--unpaid">Locked until the lab invoice is paid</span>' ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
