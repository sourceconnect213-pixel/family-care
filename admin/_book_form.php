<?php
/**
 * The front desk booking form, on Reception (for a patient found by search) and on New patient (no search first).
 * One form: patient details, date, doctor and session, loyalty and payment. When the doctor has no session that day,
 * "Extra session" with a time books them all the same (desk_book() makes a one-day session).
 * $patient: the registered patient or null; $phone: mobile to start with; $keep: GET fields kept when the date changes.
 */
function desk_book_form(string $page, string $bookDate, ?array $patient, string $phone = '', array $keep = []): void
{
    $today = date('Y-m-d');
    $sessions = array_filter(sessions_on($bookDate, true), fn($r) => !in_array($r['state'], ['leave', 'walkin'], true));
    $doctors = doctors(null, '', true);
    $fees = array_column($doctors, 'fee', 'id'); // usual doctor fee, shown in the Doctor fee box when a doctor is picked
    // a time for an extra session: the next quarter hour today, 9 am on a later day
    $t = $bookDate === $today ? (int)(ceil((time() + 60) / 900) * 900) : strtotime("$bookDate 09:00");
    $extraTime = date('Y-m-d', $t) === $bookDate ? date('H:i', $t) : '23:00';
    ?>
  <form method="get" class="lookup" action="<?= e($page) ?>">
    <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    <label>Date <input type="date" name="date" value="<?= e($bookDate) ?>" min="<?= e($today) ?>"></label>
    <button class="btn btn--ghost" type="submit">Show sessions</button>
  </form>
  <?php if (!$sessions): ?>
    <p class="muted">No doctor sessions on <?= e(fmt_date($bookDate, 'D j M')) ?>. Pick the doctor under <strong>Extra session</strong> and give the time: the patient is booked all the same.</p>
  <?php endif; ?>
  <form method="post" class="grid-form" action="<?= e($page) ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="book"><input type="hidden" name="date" value="<?= e($bookDate) ?>">
    <label class="span-2">Doctor and session
      <select name="schedule" required data-extra-session>
        <?php if (!$sessions): ?><option value="">Choose a doctor…</option><?php endif; ?>
        <?php if ($sessions): ?><optgroup label="Sessions on <?= e(fmt_date($bookDate, 'D j M')) ?>">
        <?php foreach ($sessions as $r): $s = $r['schedule']; ?>
          <option value="<?= (int)$s['id'] ?>" data-fee="<?= e((string)(float)($fees[$s['doctor_id']] ?? 0)) ?>"<?= $r['state'] === 'full' ? ' disabled' : '' ?>><?= e(fmt_time($s['start_time'])) ?> · <?= e($s['doctor_name']) ?> (<?= (int)$r['booked'] ?>/<?= (int)$s['max_patients'] ?><?= $r['state'] === 'full' ? ', full' : '' ?><?= !empty($s['on_date']) ? ', extra session' : '' ?>)</option>
        <?php endforeach; ?>
        </optgroup><?php endif; ?>
        <optgroup label="Extra session (doctor has no session then)">
        <?php foreach ($doctors as $d): ?>
          <option value="new:<?= (int)$d['id'] ?>" data-fee="<?= e((string)(float)$d['fee']) ?>"><?= e($d['name']) ?> · extra session</option>
        <?php endforeach; ?>
        </optgroup>
      </select>
    </label>
    <label class="extra-time">Extra session time <input type="time" name="extra_time" value="<?= e($extraTime) ?>"><small class="muted">Only for an extra session</small></label>
    <label class="doctor-fee">Doctor fee (Rs.) <input name="doctor_fee" inputmode="decimal" autocomplete="off" placeholder="Usual fee"><small class="muted">Empty: the doctor's usual fee<span data-usual-fee></span></small></label>
    <label>Patient name <input name="patient_name" required autocomplete="off" value="<?= e($patient['name'] ?? '') ?>"></label>
    <label>Mobile <input name="phone" type="tel" required autocomplete="off" value="<?= e($patient['phone'] ?? $phone) ?>"></label>
    <label>Age <input name="age" type="number" min="0" max="120" value="<?= e((string)($patient['age'] ?? '')) ?>"></label>
    <label>Gender <select name="gender"><option value="">–</option><?php foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $k => $l): ?><option value="<?= $k ?>"<?= ($patient['gender'] ?? '') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>NIC <input name="nic" value="<?= e((string)($patient['nic'] ?? '')) ?>"></label>
    <label class="span-2">What is it about? <input name="notes" maxlength="500" placeholder="Fever, follow-up, scan…"></label>
    <?php if ($patient && $patient['loyalty']): ?><label class="check span-2"><input type="checkbox" name="loyalty" value="1" checked> Loyalty discount (<?= (int)setting('loyalty_pct', '10') ?>%)</label><?php endif; ?>
    <fieldset class="pay-choice"><legend>Payment</legend>
      <label class="check"><input type="radio" name="payment" value="" checked> Not paid yet</label>
      <?php foreach (PAY_METHODS as $k => $l): ?><label class="check"><input type="radio" name="payment" value="<?= e($k) ?>"> Paid in full · <?= e($l) ?></label><?php endforeach; ?>
    </fieldset>
    <div><button class="btn btn--red" type="submit">Book and make invoice</button></div>
  </form>
<?php
}
/**
 * "Channelling invoice and doctor slip" box on a patient (Reception and the patient profile). With a booking: the
 * latest one (not cancelled) with big Print channelling invoice and Doctor slip buttons. Without one: says that both
 * are made by booking a doctor, with a Book a doctor button, since there is nothing to print yet.
 * $visitInvoice: appointment id => channelling invoice id.
 */
function desk_visit_actions(array $visits, array $visitInvoice, string $bookHref): void
{
    $v = null;
    foreach ($visits as $row) if ($row['status'] !== 'cancelled') { $v = $row; break; }
    ?>
  <div class="visit-actions">
    <h3>Channelling invoice and doctor slip</h3>
    <?php if ($v): ?>
      <p><?= e(date('d M Y', strtotime($v['appt_date']))) ?> · <?= e($v['doctor_name']) ?> · token <?= (int)$v['number'] ?> · <?= status_badge($v['status']) ?></p>
      <div class="row-gap">
        <?php if (isset($visitInvoice[(int)$v['id']])): ?><a class="btn btn--navy" href="invoice.php?id=<?= $visitInvoice[(int)$v['id']] ?>&amp;print=1">Print channelling invoice</a><?php endif; ?>
        <a class="btn btn--navy" href="slip.php?appointment=<?= (int)$v['id'] ?>&amp;print=1">Print doctor slip</a>
        <a class="btn btn--ghost" href="<?= e($bookHref) ?>">Book another doctor</a>
      </div>
    <?php else: ?>
      <p class="muted">No doctor booked yet, so there is no channelling invoice or doctor slip to print. Book a doctor: both are made at once and open ready to print.</p>
      <a class="btn btn--red" href="<?= e($bookHref) ?>">Book a doctor</a>
    <?php endif; ?>
  </div>
<?php
}
