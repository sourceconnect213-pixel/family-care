<?php
/**
 * Reception → New patient. No search first: type the patient's details, pick the doctor (a session that day, or an
 * extra session when the doctor has none), say whether they paid, and book. The patient is registered with the
 * booking (a mobile number already on file keeps that patient), the channelling invoice is made, and the invoice page
 * opens with Print invoice and Doctor slip.
 */
require __DIR__ . '/_layout.php';
require __DIR__ . '/_book_form.php';
$me = require_admin();
$today = date('Y-m-d');

if (is_post()) {
    verify_csrf();
    if ((string)($_POST['action'] ?? '') === 'book') {
        $date = (string)($_POST['date'] ?? '');
        $res = desk_book($_POST, (int)$me['id']);
        if (!$res['ok']) {
            // keep what was typed, so reception only fixes the mistake
            $_SESSION['walkin_form'] = array_intersect_key($_POST, array_flip(['patient_name', 'phone', 'age', 'gender', 'nic']));
            flash('error', $res['error']);
            redirect('walkin.php' . (valid_ymd($date) ? '?date=' . urlencode($date) : ''));
        }
        flash('success', $res['message']);
        redirect($res['invoice'] ? 'invoice.php?id=' . (int)$res['invoice']['id'] : 'walkin.php');
    }
    redirect('walkin.php');
}

$bookDate = valid_ymd((string)($_GET['date'] ?? '')) && $_GET['date'] >= $today ? (string)$_GET['date'] : $today;
$typed = $_SESSION['walkin_form'] ?? null;
unset($_SESSION['walkin_form']);
$prefill = $typed ? [
    'name' => (string)($typed['patient_name'] ?? ''), 'phone' => (string)($typed['phone'] ?? ''), 'age' => (string)($typed['age'] ?? ''),
    'gender' => (string)($typed['gender'] ?? ''), 'nic' => (string)($typed['nic'] ?? ''), 'loyalty' => 0,
] : null;

// Bookings made at the desk today, newest first, to print again
$st = db()->prepare("SELECT a.id, a.number, a.patient_name, a.patient_id, d.name AS doctor_name, i.id AS invoice_id, i.invoice_no, i.status AS pay_status
    FROM appointments a JOIN doctors d ON d.id = a.doctor_id
    LEFT JOIN invoices i ON i.appointment_id = a.id AND i.kind = 'channel'
    WHERE a.source = 'admin' AND a.status <> 'cancelled' AND a.created_at >= ? ORDER BY a.id DESC LIMIT 8");
$st->execute([$today . ' 00:00:00']);
$recent = $st->fetchAll();

admin_header('New patient', 'walkin');
?>
<nav class="desk-tabs" aria-label="Reception">
  <a href="reception.php">Find a patient</a>
  <a href="walkin.php" aria-current="page">New patient</a>
</nav>

<section class="panel" id="book">
  <h2>New patient: register and book</h2>
  <p class="muted">Fill in the patient, pick the doctor and say whether they paid. The patient is registered with the booking (a mobile number already registered keeps that patient), and the invoice and doctor slip are ready to print.</p>
  <?php desk_book_form('walkin.php', $bookDate, $prefill); ?>
</section>

<section class="panel">
  <h2>Booked at the desk today</h2>
  <?php if (!$recent): ?>
    <p class="muted">Nothing booked at the desk today yet.</p>
  <?php else: ?>
  <ul class="plain-list print-list">
    <?php foreach ($recent as $r): ?><li><span>Token <?= (int)$r['number'] ?> · <?= $r['patient_id'] ? '<a href="patient.php?id=' . (int)$r['patient_id'] . '">' . e($r['patient_name']) . '</a>' : e($r['patient_name']) ?> · <?= e($r['doctor_name']) ?><?php if ($r['invoice_id']): ?> · <span class="badge badge--<?= e($r['pay_status']) ?>"><?= e(INVOICE_STATUSES[$r['pay_status']] ?? '') ?></span><?php endif; ?></span>
      <span class="row-gap"><?php if ($r['invoice_id']): ?><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= (int)$r['invoice_id'] ?>&amp;print=1">Print invoice</a><?php endif; ?>
      <a class="btn btn--ghost btn--small" href="slip.php?appointment=<?= (int)$r['id'] ?>&amp;print=1">Doctor slip</a></span></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
