<?php
/**
 * The doctor's slip, A5: reception prints it when the patient arrives. It carries the patient (name, age, phone,
 * patient number), the doctor, the date and the token number; the doctor writes the medicine and any lab tests on it,
 * and the patient brings it back to reception (lab tests go on a separate lab invoice: Patient profile → Add lab tests).
 * The footer names who issued it ("Issued by", see admin/_a5.php).
 */
require __DIR__ . '/_layout.php';
require __DIR__ . '/_a5.php';
$me = require_admin();
$st = db()->prepare('SELECT a.*, d.name AS doctor_name, d.title AS doctor_title, d.qualifications, sp.name AS specialty, sc.start_time, sc.minutes_per_patient, sc.room, p.patient_no
    FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN schedules sc ON sc.id = a.schedule_id
    LEFT JOIN specialties sp ON sp.id = d.specialty_id LEFT JOIN patients p ON p.id = a.patient_id WHERE a.id = ?');
$st->execute([(int)($_GET['appointment'] ?? 0)]);
$a = $st->fetch();
if (!$a) { flash('error', 'Appointment not found.'); redirect('reception.php'); }
$inv = appointment_invoice((int)$a['id']);
a5_handle_issuer($me, 'slip.php?appointment=' . (int)$a['id'] . '&print=1');
$issuer = a5_issuer($me);

a5_start('Slip ' . $a['ref'], $issuer);
?>
<article class="a5">
  <?php a5_head(); ?>
  <div class="title"><h2>Doctor's slip</h2><span>Token <span class="token"><?= (int)$a['number'] ?></span></span></div>
  <dl class="meta">
    <dt>Date</dt><dd><?= e(date('d M Y', strtotime($a['appt_date']))) ?>, <?= e(fmt_time(estimated_time($a, (int)$a['number']))) ?></dd>
    <dt>Ref</dt><dd><?= e($a['ref']) ?></dd>
    <dt>Patient</dt><dd><?= e($a['patient_name']) ?></dd>
    <dt>Patient no.</dt><dd><?= e((string)$a['patient_no']) ?></dd>
    <dt>Age</dt><dd><?= $a['age'] !== null ? (int)$a['age'] . ' years' : '–' ?><?= $a['gender'] ? ', ' . e(ucfirst($a['gender'])) : '' ?></dd>
    <dt>Phone</dt><dd><?= e($a['phone']) ?></dd>
    <dt>Doctor</dt><dd><?= e($a['doctor_name']) ?><?= $a['doctor_title'] ? ', ' . e($a['doctor_title']) : '' ?></dd>
    <dt>Specialty</dt><dd><?= e((string)$a['specialty']) ?><?= $a['room'] ? ' · ' . e($a['room']) : '' ?></dd>
    <?php if ($inv): ?><dt>Invoice</dt><dd><?= e($inv['invoice_no']) ?> · <?= e(INVOICE_STATUSES[$inv['status']] ?? '') ?></dd><?php endif; ?>
    <?php if ($a['notes']): ?><dt>About</dt><dd><?= e($a['notes']) ?></dd><?php endif; ?>
  </dl>
  <section class="box box--rx"><h3>Rx · Medicine</h3></section>
  <section class="box box--lab"><h3>Lab tests</h3></section>
  <footer class="foot"><span>Bring this slip back to reception. Pay for lab tests before they are done.</span><span>Printed <?= e(date('d M Y, g.i a')) ?><?= $issuer !== '' ? ' · Issued by ' . e($issuer) : '' ?></span></footer>
</article>
<?php a5_end(($_GET['print'] ?? '') === '1');
