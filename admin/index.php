<?php
require __DIR__ . '/_layout.php';
require_admin();

$now = page_now();
$today = date('Y-m-d', $now);
$pdo = db();
$q = fn($sql, $args = []) => (function () use ($pdo, $sql, $args) { $st = $pdo->prepare($sql); $st->execute($args); return $st; })();

$todayCount = (int)$q("SELECT COUNT(*) FROM appointments WHERE appt_date = ? AND status <> 'cancelled'", [$today])->fetchColumn();
$weekCount = (int)$q("SELECT COUNT(*) FROM appointments WHERE appt_date > ? AND appt_date <= ? AND status <> 'cancelled'", [$today, date('Y-m-d', strtotime('+7 days'))])->fetchColumn();
$newToday = (int)$q("SELECT COUNT(*) FROM appointments WHERE created_at >= ?", [$today . ' 00:00:00'])->fetchColumn();
$doctorCount = (int)$pdo->query('SELECT COUNT(*) FROM doctors WHERE active = 1')->fetchColumn();
$sessions = sessions_on($today);
// Selected session for the check-in list: only today's sessions count. Default: the one running now (a bookable
// session before leave / walk-in duty), else the next one to start, else the last of the day.
$selected = 0;
$ids = array_map(fn($r) => (int)$r['schedule']['id'], $sessions);
if (in_array((int)($_GET['schedule'] ?? 0), $ids, true)) {
    $selected = (int)$_GET['schedule'];
} else {
    $running = $next = [];
    foreach ($sessions as $r) {
        $start = strtotime("$today {$r['schedule']['start_time']}");
        $end = strtotime("$today {$r['schedule']['end_time']}");
        if ($end <= $start) $end += 86400; // overnight duty
        $bookable = !in_array($r['state'], ['leave', 'walkin'], true);
        if ($start <= $now && $now < $end) $running[$bookable ? 'a' : 'b'][] = (int)$r['schedule']['id'];
        elseif ($start > $now) $next[] = (int)$r['schedule']['id'];
    }
    $selected = ($running['a'][0] ?? $running['b'][0] ?? $next[0] ?? ($ids ? end($ids) : 0));
}
$patients = [];
if ($selected) $patients = $q('SELECT * FROM appointments WHERE schedule_id = ? AND appt_date = ? ORDER BY number', [$selected, $today])->fetchAll();
$recent = $pdo->query('SELECT a.*, d.name AS doctor_name FROM appointments a JOIN doctors d ON d.id = a.doctor_id ORDER BY a.created_at DESC LIMIT 8')->fetchAll();

admin_header('Dashboard', 'dashboard');
?>
<p class="muted"><?= e(fmt_date($today)) ?></p>
<?php $newMsgs = new_enquiry_count(); ?>
<?php $drRequests = is_main_admin() ? (int)db()->query('SELECT COUNT(*) FROM doctors WHERE pending = 1')->fetchColumn() : 0; ?>
<?php if ($drRequests): ?><div class="alert alert--info"><?= $drRequests ?> doctor<?= $drRequests === 1 ? ' has' : 's have' ?> asked for a portal login. <a href="doctor_accounts.php#requests">Review <?= $drRequests === 1 ? 'the request' : 'the requests' ?></a></div><?php endif; ?>
<div class="tiles">
  <a class="tile<?= $newMsgs ? ' tile--alert' : '' ?>" href="inbox.php"><strong><?= $newMsgs ?></strong><span>New website <?= $newMsgs === 1 ? 'message' : 'messages' ?></span></a>
  <a class="tile" href="appointments.php?date=<?= e($today) ?>"><strong><?= $todayCount ?></strong><span>Patients booked today</span></a>
  <a class="tile" href="appointments.php?from=<?= e(date('Y-m-d', strtotime('+1 day'))) ?>&amp;to=<?= e(date('Y-m-d', strtotime('+7 days'))) ?>"><strong><?= $weekCount ?></strong><span>Booked for the next 7 days</span></a>
  <a class="tile" href="doctors.php"><strong><?= $doctorCount ?></strong><span>Active doctors</span></a>
</div>

<section class="panel">
  <div class="panel__head">
    <h2>Today's sessions</h2>
    <a class="btn btn--ghost btn--small" href="appointments.php?date=<?= e($today) ?>">All of today's patients</a>
  </div>
  <?php if (!$sessions): ?>
    <p class="muted">No sessions scheduled today.</p>
  <?php else: ?>
  <div class="table-scroll" tabindex="0" role="region" aria-label="Today's sessions"><table class="table table--stack">
    <thead><tr><th>Time</th><th>Doctor</th><th>Booked</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $r): $s = $r['schedule']; ?>
      <tr<?= (int)$s['id'] === $selected ? ' aria-current="true"' : '' ?>>
        <td data-label="Time" class="nowrap"><?= e(session_range($s)) ?></td>
        <td data-label="Doctor"><strong><?= e($s['doctor_name']) ?></strong><br><small class="muted"><?= e($s['specialty'] ?? '') ?><?= $s['room'] ? ', ' . e($s['room']) : '' ?></small></td>
        <td data-label="Booked">
          <div class="meter" role="img" aria-label="<?= (int)$r['booked'] ?> of <?= (int)$s['max_patients'] ?> booked"><span style="width: <?= min(100, round(100 * $r['booked'] / max(1, $s['max_patients']))) ?>%"></span></div>
          <small><?= (int)$r['booked'] ?> / <?= (int)$s['max_patients'] ?></small>
        </td>
        <td data-label="Status"><?= e(['open' => 'Taking bookings', 'full' => 'Full', 'closed' => 'Online booking closed', 'leave' => 'On leave', 'walkin' => 'OPD duty (walk-in)'][$r['state']] ?? '') ?></td>
        <td class="nowrap">
          <a class="tap" href="index.php?schedule=<?= (int)$s['id'] ?>#checkin"<?= (int)$s['id'] === $selected ? ' aria-current="true"' : '' ?>>Check in</a> ·
          <a class="tap" href="print.php?date=<?= e($today) ?>&amp;schedule=<?= (int)$s['id'] ?>" target="_blank">Print list</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($selected): $sel = array_values(array_filter($sessions, fn($r) => (int)$r['schedule']['id'] === $selected))[0]['schedule']; ?>
<section class="panel" id="checkin">
  <div class="panel__head"><h2>Check-in: <?= e($sel['doctor_name']) ?>, <?= e(session_range($sel)) ?></h2></div>
  <?php if (!$patients): ?>
    <p class="muted">No patients booked for this session yet.</p>
  <?php else: ?>
  <table class="table table--stack">
    <thead><tr><th>No.</th><th>Patient</th><th>Phone</th><th>Status</th><th>Check in</th></tr></thead>
    <tbody>
    <?php foreach ($patients as $a): $n = e($a['patient_name']); ?>
      <tr>
        <td data-label="No."><?= (int)$a['number'] ?></td>
        <td data-label="Patient" class="checkin__who"><?= $n ?></td>
        <td data-label="Phone"><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $a['phone'])) ?>"><?= e($a['phone']) ?></a></td>
        <td data-label="Status"><?= status_badge($a['status']) ?></td>
        <td data-label="Check in">
          <?php if ($a['status'] !== 'cancelled'): ?>
          <div class="checkin">
            <?php foreach (['arrived' => 'Arrived', 'completed' => 'Completed', 'no_show' => 'No-show'] as $key => $label): ?>
            <form method="post" action="appointments.php#checkin">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="status">
              <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <input type="hidden" name="back" value="index.php?schedule=<?= $selected ?>">
              <button class="btn btn--small <?= $a['status'] === $key ? 'btn--navy' : 'btn--line' ?>" type="submit" name="status" value="<?= $key ?>" aria-pressed="<?= $a['status'] === $key ? 'true' : 'false' ?>" aria-label="<?= $label ?>: <?= $n ?>"><?= $a['status'] === $key ? '&#10003; ' : '' ?><?= $label ?></button>
            </form>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel__head"><h2>Latest bookings</h2></div>
  <?php if (!$recent): ?>
    <p class="muted">No bookings yet. They'll appear here as patients book online or you add walk-ins.</p>
  <?php else: ?>
  <div class="table-scroll" tabindex="0" role="region" aria-label="Latest bookings"><table class="table table--stack">
    <thead><tr><th>Ref</th><th>Patient</th><th>Doctor</th><th>Date</th><th>No.</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $a): ?>
      <tr>
        <td data-label="Ref"><code><?= e($a['ref']) ?></code></td>
        <td data-label="Patient"><?= e($a['patient_name']) ?><br><small class="muted"><?= e($a['phone']) ?></small></td>
        <td data-label="Doctor"><?= e($a['doctor_name']) ?></td>
        <td data-label="Date" class="nowrap"><?= e(fmt_date($a['appt_date'], 'D j M')) ?></td>
        <td data-label="No."><?= (int)$a['number'] ?></td>
        <td data-label="Status"><?= status_badge($a['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
