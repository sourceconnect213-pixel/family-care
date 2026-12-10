<?php
/**
 * Reception. Type a mobile number (or a name or patient number): a registered patient's details, visits, invoices
 * and what they still owe come up at once. From here reception registers a new patient, books a walk-in or phone
 * appointment (the channelling invoice is made with it), and sees today's patients with their token, doctor and
 * whether they have paid.
 */
require __DIR__ . '/_layout.php';
require __DIR__ . '/_book_form.php';
$me = require_admin();
$pdo = db();

if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'register') {
        [$p, $errors] = validate_patient($_POST);
        unset($errors['notes']);
        if ($errors) { flash('error', implode(' ', $errors)); redirect('reception.php?q=' . urlencode((string)($_POST['phone'] ?? ''))); }
        $pt = find_or_create_patient($p);
        flash('success', $pt['name'] . ' is registered (' . $pt['patient_no'] . ').');
        redirect('patient.php?id=' . (int)$pt['id']);
    }
    if ($action === 'book') {
        $res = desk_book($_POST, (int)$me['id']);
        if (!$res['ok']) { flash('error', $res['error']); redirect('reception.php?q=' . urlencode((string)($_POST['phone'] ?? ''))); }
        flash('success', $res['message']);
        redirect($res['invoice'] ? 'invoice.php?id=' . (int)$res['invoice']['id'] : 'reception.php');
    }
    redirect('reception.php');
}

$today = date('Y-m-d');
$q = trim((string)($_GET['q'] ?? ''));
$matches = [];
$patient = null;
if ($q !== '') {
    $phone = normalize_phone($q);
    if (valid_phone($phone)) $patient = patient_by_phone($phone);
    if (!$patient) {
        $st = $pdo->prepare('SELECT * FROM patients WHERE name ' . db_like() . ' ? OR patient_no = ? OR phone ' . db_like() . ' ? ORDER BY name LIMIT 20');
        $st->execute(['%' . $q . '%', strtoupper($q), '%' . preg_replace('/\D+/', '', $q) . '%']);
        $matches = preg_replace('/\D+/', '', $q) === '' && mb_strlen($q) < 2 ? [] : $st->fetchAll();
        if (count($matches) === 1) { $patient = $matches[0]; $matches = []; }
    }
}

// Booking date (today unless picked): the form lists that day's sessions, or books an extra session
$bookDate = valid_ymd((string)($_GET['date'] ?? '')) && $_GET['date'] >= $today ? (string)$_GET['date'] : $today;

// Today's patients: every booking today with its invoice
$st = $pdo->prepare("SELECT a.id, a.number, a.patient_name, a.phone, a.age, a.status, a.patient_id, a.source, d.name AS doctor_name, sc.start_time,
        i.id AS invoice_id, i.invoice_no, i.total, i.paid, i.status AS pay_status
    FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN schedules sc ON sc.id = a.schedule_id
    LEFT JOIN invoices i ON i.appointment_id = a.id AND i.kind = 'channel'
    WHERE a.appt_date = ? AND a.status <> 'cancelled' ORDER BY sc.start_time, d.name, a.number");
$st->execute([$today]);
$todayRows = $st->fetchAll();
$sum = day_summary($today);

admin_header('Reception', 'reception');
?>
<div class="stat-row">
  <div class="stat-card"><strong><?= count($todayRows) ?></strong><span>Appointments today</span></div>
  <div class="stat-card"><strong><?= (int)$sum['new_patients'] ?></strong><span>New patients today</span></div>
  <div class="stat-card"><strong><?= e(money($sum['collected'])) ?></strong><span>Collected today</span></div>
  <div class="stat-card"><strong><?= e(money($sum['paid']['cash'])) ?></strong><span>Cash</span></div>
  <div class="stat-card"><strong><?= e(money($sum['paid']['online'])) ?></strong><span>Online</span></div>
</div>

<nav class="desk-tabs" aria-label="Reception">
  <a href="reception.php" aria-current="page">Find a patient</a>
  <a href="walkin.php">New patient</a>
</nav>

<section class="panel">
  <h2>Find a patient</h2>
  <form method="get" class="lookup" role="search">
    <label>Mobile number, name or patient number <input type="search" name="q" value="<?= e($q) ?>" placeholder="07X XXX XXXX" autofocus autocomplete="off"></label>
    <button class="btn btn--navy" type="submit">Find</button>
  </form>
</section>

<?php if ($matches): ?>
<section class="panel">
  <h2><?= count($matches) ?> patients found</h2>
  <ul class="plain-list">
    <?php foreach ($matches as $m): ?><li><a href="reception.php?q=<?= e(urlencode($m['phone'])) ?>"><strong><?= e($m['name']) ?></strong></a> · <?= e($m['phone']) ?> · <?= e($m['patient_no']) ?></li><?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($patient):
    $due = patient_due((int)$patient['id']);
    $visits = patient_appointments((int)$patient['id']);
    $invoices = patient_invoices((int)$patient['id']); ?>
<section class="panel">
  <div class="panel__head">
    <h2><?= e($patient['name']) ?> <small class="muted"><?= e($patient['patient_no']) ?></small></h2>
    <div class="row-gap">
      <?php if ($patient['loyalty']): ?><span class="badge badge--completed">Loyalty customer</span><?php endif; ?>
      <a class="btn btn--navy btn--small" href="patient.php?id=<?= (int)$patient['id'] ?>">Open profile</a>
    </div>
  </div>
  <dl class="facts-grid">
    <div><dt>Mobile</dt><dd><?= e($patient['phone']) ?></dd></div>
    <div><dt>Age</dt><dd><?= $patient['age'] !== null ? (int)$patient['age'] : '–' ?></dd></div>
    <div><dt>Gender</dt><dd><?= e(ucfirst((string)$patient['gender']) ?: '–') ?></dd></div>
    <div><dt>NIC</dt><dd><?= e($patient['nic'] ?: '–') ?></dd></div>
    <div><dt>Registered</dt><dd><?= e(date('d M Y', strtotime($patient['created_at']))) ?></dd></div>
    <div><dt>Visits</dt><dd><?= count($visits) ?></dd></div>
    <div><dt>To pay</dt><dd class="<?= $due > 0 ? 'due' : '' ?>"><?= e(money($due)) ?></dd></div>
  </dl>
  <?php $visitInvoice = []; foreach ($invoices as $i) if ($i['appointment_id'] && $i['status'] !== 'void') $visitInvoice[(int)$i['appointment_id']] ??= (int)$i['id']; ?>
  <?php desk_visit_actions($visits, $visitInvoice, '#book'); ?>
  <?php if ($visits): ?>
  <h3>Last visits</h3>
  <ul class="plain-list print-list">
    <?php foreach (array_slice($visits, 0, 5) as $v): ?><li><span><?= e(date('d M Y', strtotime($v['appt_date']))) ?> · <?= e($v['doctor_name']) ?> · token <?= (int)$v['number'] ?> · <?= status_badge($v['status']) ?></span>
      <span class="row-gap"><?php if (isset($visitInvoice[(int)$v['id']])): ?><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= $visitInvoice[(int)$v['id']] ?>&amp;print=1">Print invoice</a><?php endif; ?>
      <a class="btn btn--ghost btn--small" href="slip.php?appointment=<?= (int)$v['id'] ?>&amp;print=1">Doctor slip</a></span></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if ($invoices): ?>
  <h3>Invoices</h3>
  <ul class="plain-list print-list">
    <?php foreach (array_slice($invoices, 0, 6) as $i): ?><li><span><a href="invoice.php?id=<?= (int)$i['id'] ?>"><?= e($i['invoice_no']) ?></a> · <?= $i['kind'] === 'lab' ? 'Lab' : 'Channelling' ?> · <?= e(money($i['total'])) ?> · <span class="badge badge--<?= e($i['status']) ?>"><?= e(INVOICE_STATUSES[$i['status']] ?? '') ?></span></span>
      <a class="btn btn--ghost btn--small" href="invoice.php?id=<?= (int)$i['id'] ?>&amp;print=1"><?= $i['kind'] === 'lab' ? 'Print lab invoice' : 'Print invoice' ?></a></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if (!$invoices): ?><p class="muted">No invoices yet. Book an appointment below to make a channelling invoice, or open the profile and add lab tests to make a lab invoice. Each invoice then has its Print button here.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($q !== '' && !$patient && !$matches): ?>
<section class="panel">
  <h2>Not registered yet</h2>
  <p>No patient with “<?= e($q) ?>”. To channel them now, fill in <a href="#book"><strong>Book an appointment</strong></a> below (or use the <a href="walkin.php">New patient</a> tab): they are registered with the booking, and the invoice and doctor slip are ready to print.</p>
  <details class="register-only"><summary>Only register them (no booking)</summary>
  <form method="post" class="grid-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="register">
    <label>Name <input name="patient_name" required></label>
    <label>Mobile <input name="phone" type="tel" required value="<?= e(valid_phone(normalize_phone($q)) ? normalize_phone($q) : '') ?>"></label>
    <label>Age <input name="age" type="number" min="0" max="120"></label>
    <label>Gender <select name="gender"><option value="">–</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
    <label>NIC <input name="nic"></label>
    <div><button class="btn btn--navy" type="submit">Register patient</button></div>
  </form>
  </details>
</section>
<?php endif; ?>

<section class="panel" id="book">
  <h2>Book an appointment<?= $patient ? ' for ' . e($patient['name']) : '' ?></h2>
  <?php if (!$patient): ?><p class="muted">A new patient is registered with the booking, from these details.</p><?php endif; ?>
  <?php desk_book_form('reception.php', $bookDate, $patient, valid_phone(normalize_phone($q)) ? normalize_phone($q) : '', $q !== '' ? ['q' => $q] : []); ?>
</section>

<section class="panel">
  <div class="panel__head">
    <h2>Today's patients</h2>
    <a class="btn btn--ghost btn--small" href="day.php">Day summary</a>
  </div>
  <?php if (!$todayRows): ?>
    <p class="muted">No appointments today yet.</p>
  <?php else: ?>
  <div class="table-scroll">
  <table class="table table--stack">
    <thead><tr><th>Token</th><th>Patient</th><th>Doctor</th><th>Invoice</th><th>Paid</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($todayRows as $r): ?>
      <tr>
        <td data-label="Token" class="num"><?= (int)$r['number'] ?></td>
        <td data-label="Patient"><strong><?= $r['patient_id'] ? '<a href="patient.php?id=' . (int)$r['patient_id'] . '">' . e($r['patient_name']) . '</a>' : e($r['patient_name']) ?></strong><?= $r['age'] !== null ? ', ' . (int)$r['age'] . 'y' : '' ?><br><small class="muted"><?= e($r['phone']) ?> · <?= $r['source'] === 'online' ? 'Online' : 'Desk' ?></small></td>
        <td data-label="Doctor"><?= e($r['doctor_name']) ?><br><small class="muted"><?= e(fmt_time($r['start_time'])) ?> · <?= status_badge($r['status']) ?></small></td>
        <td data-label="Invoice"><?= $r['invoice_id'] ? '<a href="invoice.php?id=' . (int)$r['invoice_id'] . '">' . e($r['invoice_no']) . '</a><br><small>' . e(money($r['total'])) . '</small>' : '–' ?></td>
        <td data-label="Paid"><?php if ($r['invoice_id']): ?><span class="badge badge--<?= e($r['pay_status']) ?>"><?= e(INVOICE_STATUSES[$r['pay_status']] ?? '') ?></span><?php endif; ?></td>
        <td data-label=""><div class="row-gap">
          <?php if ($r['invoice_id']): ?><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= (int)$r['invoice_id'] ?>&amp;print=1">Print invoice</a><?php endif; ?>
          <a class="btn btn--ghost btn--small" href="slip.php?appointment=<?= (int)$r['id'] ?>&amp;print=1">Doctor slip</a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
