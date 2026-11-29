<?php
require __DIR__ . '/_layout.php';
require_main();
$pdo = db();

if (is_post()) {
    verify_csrf();
    $id = (int)($_POST['doctor_id'] ?? 0);
    $doc = get_doctor($id, false);
    if ($doc) {
        $enabled = !empty($_POST['login_enabled']);
        $err = save_doctor_login($id, (string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''), $enabled);
        if ($err) flash('error', $doc['name'] . ': ' . $err);
        elseif ($enabled) flash('success', $doc['name'] . ' can sign in. Give them the username and password in person.');
        else flash('success', $doc['name'] . '\'s login is turned off.');
    }
    redirect('doctor_accounts.php#doc-' . $id);
}

$today = date('Y-m-d');
$doctors = $pdo->query("SELECT d.*, s.name AS specialty,
        (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = d.id AND a.appt_date >= '$today' AND a.status <> 'cancelled') AS upcoming,
        (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = d.id AND a.appt_date >= '$today' AND a.status <> 'cancelled' AND a.seen_by_doctor = 0) AS unseen
    FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id ORDER BY d.active DESC, s.sort_order, d.name")->fetchAll();
$withLogin = count(array_filter($doctors, fn($d) => $d['login_enabled']));

admin_header('Doctor logins', 'doctor_logins');
?>
<section class="panel">
  <p>Each doctor gets their own login to the <strong>doctor portal</strong>, where they see only the appointments booked with them, new bookings highlighted, and their timetable and leave. They can also update their own profile (qualifications, about, photo).</p>
  <p>Doctors sign in at: <a href="../portal/login.php" target="_blank" rel="noopener"><strong><?= e(portal_url()) ?></strong></a></p>
  <p class="muted"><?= $withLogin ?> of <?= count($doctors) ?> doctors can sign in. As main admin you see every doctor's appointments in <a href="appointments.php">Appointments</a>.</p>
</section>

<section class="panel">
  <div class="table-scroll">
  <table class="table table--form">
    <thead><tr><th>Doctor</th><th>Upcoming bookings</th><th>Last sign-in</th><th>Login</th></tr></thead>
    <tbody>
    <?php foreach ($doctors as $d): ?>
      <tr id="doc-<?= (int)$d['id'] ?>" class="<?= $d['active'] ? '' : 'is-muted' ?>">
        <td>
          <strong><a href="doctor_edit.php?id=<?= (int)$d['id'] ?>"><?= e($d['name']) ?></a></strong>
          <br><small class="muted"><?= e($d['specialty'] ?? 'No specialty') ?><?= $d['booking_mode'] === 'walkin' ? ', walk-in OPD' : '' ?><?= $d['active'] ? '' : ', hidden from website' ?></small>
        </td>
        <td>
          <?php if ($d['booking_mode'] === 'walkin'): ?>
            <span class="muted">Walk-in, no bookings</span>
          <?php else: ?>
            <a href="appointments.php?doctor=<?= (int)$d['id'] ?>&amp;from=<?= e($today) ?>"><?= (int)$d['upcoming'] ?> booked</a>
            <?php if ($d['unseen']): ?><br><small class="muted"><?= (int)$d['unseen'] ?> not yet seen by the doctor</small><?php endif; ?>
          <?php endif; ?>
        </td>
        <td class="nowrap"><?= $d['login_enabled'] ? e(time_ago($d['last_login_at'])) : '<span class="muted">No login</span>' ?></td>
        <td>
          <form method="post" class="login-row">
            <?= csrf_field() ?><input type="hidden" name="doctor_id" value="<?= (int)$d['id'] ?>">
            <label><span class="sr-only">Username for <?= e($d['name']) ?></span>
              <input name="username" value="<?= e($d['username'] ?? '') ?>" placeholder="username" autocomplete="off" required></label>
            <label><span class="sr-only"><?= $d['password_hash'] ? 'New password' : 'Password' ?> for <?= e($d['name']) ?></span>
              <input type="password" name="password" minlength="8" placeholder="<?= $d['password_hash'] ? 'New password (optional)' : 'Password' ?>" autocomplete="new-password"></label>
            <label class="check"><input type="checkbox" name="login_enabled" value="1"<?= $d['login_enabled'] ? ' checked' : '' ?>> On</label>
            <button class="btn btn--navy btn--small" type="submit">Save</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="muted">Leave the password empty to keep the current one. Untick "On" to stop a doctor signing in without deleting anything.</p>
</section>
<?php admin_footer(); ?>
