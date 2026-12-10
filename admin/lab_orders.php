<?php
/**
 * Lab orders and bills: every lab invoice with its tests, the doctor who asked for them and whether it is paid.
 * The lab sees what to do; a paid order can have its report uploaded (the report then opens for the patient).
 * Each lab bill prints on its own A5 sheet ("Print lab invoice"), apart from the channelling invoice.
 */
require __DIR__ . '/_layout.php';
require_admin();
$date = valid_ymd((string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : '';
$status = isset(INVOICE_STATUSES[$_GET['status'] ?? '']) ? (string)$_GET['status'] : '';
$where = ["i.kind = 'lab'"];
$args = [];
if ($date !== '') { $where[] = 'i.created_at BETWEEN ? AND ?'; $args[] = "$date 00:00:00"; $args[] = "$date 23:59:59"; }
if ($status !== '') { $where[] = 'i.status = ?'; $args[] = $status; }
$st = db()->prepare('SELECT i.*, p.name AS patient_name, p.phone, p.patient_no, d.name AS doctor_name,
        (SELECT COUNT(*) FROM lab_reports r WHERE r.invoice_id = i.id) AS reports
    FROM invoices i LEFT JOIN patients p ON p.id = i.patient_id LEFT JOIN doctors d ON d.id = i.doctor_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY i.id DESC LIMIT 200');
$st->execute($args);
$rows = $st->fetchAll();
$canInvoice = admin_can('invoice.php', current_admin()['role']); // the lab login sees orders, reception prints the bills
admin_header('Lab orders & bills', 'lab_orders');
?>
<form class="filters" method="get">
  <label>Date <input type="date" name="date" value="<?= e($date) ?>"></label>
  <label>Payment
    <select name="status"><option value="">Any</option><?php foreach (INVOICE_STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  </label>
  <div class="filters__btns"><button class="btn btn--navy" type="submit">Filter</button><a class="btn btn--ghost" href="lab_orders.php?date=<?= e(date('Y-m-d')) ?>">Today</a></div>
</form>
<section class="panel">
  <h2><?= count($rows) ?> lab orders</h2>
  <?php if (!$rows): ?><p class="muted">No lab orders. Reception makes one from the patient's profile after the doctor writes the tests on the slip.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Invoice</th><th>Patient</th><th>Tests</th><th>Doctor</th><th>Payment</th><th>Report</th></tr></thead>
    <tbody><?php foreach ($rows as $r): $items = invoice_items((int)$r['id']); ?>
      <tr><td data-label="Invoice"><a href="invoice.php?id=<?= (int)$r['id'] ?>"><?= e($r['invoice_no']) ?></a><br><small class="muted"><?= e(date('d M, g.i a', strtotime($r['created_at']))) ?></small>
          <?php if ($canInvoice): ?><br><a class="btn btn--ghost btn--small" href="invoice.php?id=<?= (int)$r['id'] ?>&amp;print=1" target="_blank">Print lab invoice</a><?php endif; ?></td>
        <td data-label="Patient"><strong><?= e((string)$r['patient_name']) ?></strong><br><small class="muted"><?= e((string)$r['patient_no']) ?> · <?= e((string)$r['phone']) ?></small></td>
        <td data-label="Tests"><?= e(implode(', ', array_column($items, 'description'))) ?></td>
        <td data-label="Doctor"><?= e((string)$r['doctor_name']) ?></td>
        <td data-label="Payment"><span class="badge badge--<?= e($r['status']) ?>"><?= e(INVOICE_STATUSES[$r['status']] ?? '') ?></span><br><small><?= e(money($r['paid'])) ?> of <?= e(money($r['total'])) ?></small></td>
        <td data-label="Report"><?php if ((int)$r['reports'] > 0): ?><span class="badge badge--completed">Uploaded</span><?php elseif (admin_can('lab_reports.php', current_admin()['role'])): ?><a class="btn btn--ghost btn--small" href="lab_reports.php?invoice=<?= (int)$r['id'] ?>">Upload report</a><?php else: ?>–<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
