<?php
/**
 * Day summary for reception: how many patients came, the channelling and lab invoices made, what was collected in
 * cash and online, discounts given, and every invoice of the day. Any date; CSV download for the accounts.
 */
require __DIR__ . '/_layout.php';
require_admin();
$date = valid_ymd((string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : date('Y-m-d');
$sum = day_summary($date);
$st = db()->prepare("SELECT i.*, p.name AS patient_name, p.phone, d.name AS doctor_name, a.number AS token FROM invoices i
    LEFT JOIN patients p ON p.id = i.patient_id LEFT JOIN doctors d ON d.id = i.doctor_id LEFT JOIN appointments a ON a.id = i.appointment_id
    WHERE i.created_at BETWEEN ? AND ? ORDER BY i.id");
$st->execute(["$date 00:00:00", "$date 23:59:59"]);
$rows = $st->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="day-' . $date . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Invoice', 'Kind', 'Time', 'Patient', 'Phone', 'Doctor', 'Token', 'Subtotal', 'Discount', 'Total', 'Paid', 'Status']);
    foreach ($rows as $r) fputcsv($out, [$r['invoice_no'], $r['kind'], substr($r['created_at'], 11, 5), $r['patient_name'], $r['phone'], $r['doctor_name'], $r['token'],
        $r['subtotal'], $r['discount'], $r['total'], $r['paid'], $r['status']]);
    exit;
}

admin_header('Day summary', 'day');
?>
<form class="filters" method="get">
  <label>Date <input type="date" name="date" value="<?= e($date) ?>"></label>
  <div class="filters__btns">
    <button class="btn btn--navy" type="submit">Show</button>
    <a class="btn btn--ghost" href="day.php">Today</a>
    <a class="btn btn--ghost" href="day.php?date=<?= e($date) ?>&amp;export=csv">Download CSV</a>
  </div>
</form>
<h2><?= e(fmt_date($date)) ?></h2>
<div class="stat-row">
  <div class="stat-card"><strong><?= (int)$sum['patients'] ?></strong><span>Patients with appointments</span></div>
  <div class="stat-card"><strong><?= (int)$sum['new_patients'] ?></strong><span>New patients registered</span></div>
  <div class="stat-card"><strong><?= (int)$sum['by_kind']['channel']['n'] ?></strong><span>Channelling invoices, <?= e(money($sum['by_kind']['channel']['total'])) ?></span></div>
  <div class="stat-card"><strong><?= (int)$sum['by_kind']['lab']['n'] ?></strong><span>Lab invoices, <?= e(money($sum['by_kind']['lab']['total'])) ?></span></div>
  <div class="stat-card"><strong><?= e(money($sum['paid']['cash'])) ?></strong><span>Cash collected</span></div>
  <div class="stat-card"><strong><?= e(money($sum['paid']['online'])) ?></strong><span>Online collected</span></div>
  <div class="stat-card"><strong><?= e(money($sum['collected'])) ?></strong><span>Total collected (channelling <?= e(money($sum['paid_by_kind']['channel'])) ?>, lab <?= e(money($sum['paid_by_kind']['lab'])) ?>)</span></div>
  <div class="stat-card"><strong><?= e(money($sum['by_kind']['channel']['discount'] + $sum['by_kind']['lab']['discount'])) ?></strong><span>Loyalty discounts given</span></div>
</div>
<section class="panel">
  <h2><?= count($rows) ?> invoices</h2>
  <?php if (!$rows): ?><p class="muted">No invoices on this day.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Invoice</th><th>Time</th><th>Patient</th><th>Doctor</th><th>Total</th><th>Paid</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td data-label="Invoice"><a href="invoice.php?id=<?= (int)$r['id'] ?>"><?= e($r['invoice_no']) ?></a><br><small class="muted"><?= $r['kind'] === 'lab' ? 'Lab' : 'Channelling' ?></small></td>
        <td data-label="Time"><?= e(date('g.i a', strtotime($r['created_at']))) ?></td>
        <td data-label="Patient"><?= $r['patient_id'] ? '<a href="patient.php?id=' . (int)$r['patient_id'] . '">' . e($r['patient_name']) . '</a>' : '–' ?><br><small class="muted"><?= e((string)$r['phone']) ?></small></td>
        <td data-label="Doctor"><?= e((string)$r['doctor_name']) ?><?= $r['token'] ? ' · ' . (int)$r['token'] : '' ?></td>
        <td data-label="Total"><?= e(money($r['total'])) ?></td><td data-label="Paid"><?= e(money($r['paid'])) ?></td>
        <td data-label="Status"><span class="badge badge--<?= e($r['status']) ?>"><?= e(INVOICE_STATUSES[$r['status']] ?? '') ?></span></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
