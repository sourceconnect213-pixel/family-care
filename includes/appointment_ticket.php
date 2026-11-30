<?php
/**
 * One booking as a ticket (booking.php, check.php): the appointment number on the stub, then the reference, doctor,
 * date, estimated time and session, patient, and the fees. Prints on its own (see the print rules in fc-pages.css).
 * @var array $a appointment row from get_appointment_by_ref()
 */
$tkDoc = get_doctor((int)$a['doctor_id'], false);
$tkSpec = $tkDoc && $tkDoc['specialty_id'] ? get_specialty((int)$tkDoc['specialty_id']) : null;
$tkEst = estimated_time(['start_time' => $a['start_time'], 'minutes_per_patient' => $a['minutes_per_patient']], (int)$a['number']);
$tkRange = session_range($a) . (trim((string)$a['room']) !== '' ? ', ' . $a['room'] : '');
?>
<article class="ticket ticket--<?= e($a['status']) ?>" aria-label="<?= e(t('ticket.label', ['ref' => $a['ref']])) ?>">
  <div class="ticket__stub ticket__number">
    <span class="ticket__label"><?= e(t('ticket.number')) ?></span>
    <strong><?= (int)$a['number'] ?></strong>
    <span class="ticket__status"><?= e(t('ticket.status', ['status' => t('status.' . $a['status'])])) ?></span>
  </div>
  <div class="ticket__body">
    <dl class="facts ticket__facts">
      <div class="ticket__ref"><dt><?= e(t('ticket.ref')) ?></dt><dd><?= e($a['ref']) ?></dd></div>
      <div><dt><?= e(t('book.doctor')) ?></dt><dd><?= e($a['doctor_name']) ?><?php if ($tkSpec): ?><small><?= e(spec_name($tkSpec)) ?></small><?php endif; ?></dd></div>
      <div><dt><?= e(t('book.date')) ?></dt><dd><?= e(fmt_date($a['appt_date'], 'l j F Y')) ?></dd></div>
      <div><dt><?= e(t('book.est_time')) ?></dt><dd><?= e(fmt_time($tkEst)) ?><small><?= e(t('ticket.session', ['range' => $tkRange])) ?></small></dd></div>
      <div><dt><?= e(t('book.patient')) ?></dt><dd><?= e($a['patient_name']) ?><small><?= e($a['phone']) ?></small></dd></div>
    </dl>
    <?= booking_fees((float)$a['fee']) ?>
  </div>
</article>
