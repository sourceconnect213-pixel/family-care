<?php
require __DIR__ . '/_layout.php';
require_main();
$pdo = db();

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    // Create temporary passwords and show printable login slips (once; passwords are never stored in plain text)
    if ($action === 'issue_all' || $action === 'issue_one') {
        $ids = $action === 'issue_one'
            ? [(int)($_POST['doctor_id'] ?? 0)]
            : $pdo->query("SELECT id FROM doctors WHERE active = 1 AND (login_enabled = 0 OR password_hash IS NULL OR password_hash = '') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $slips = issue_doctor_logins($ids);
        header('Cache-Control: no-store');
        require __DIR__ . '/doctor_slips.php';
        exit;
    }

    // A doctor's own account request: approve (login on, shown on the website) or turn it down (deleted)
    if ($action === 'approve' || $action === 'reject') {
        $rid = (int)($_POST['doctor_id'] ?? 0);
        $req = $pdo->prepare('SELECT * FROM doctors WHERE id = ? AND pending = 1');
        $req->execute([$rid]);
        if ($r = $req->fetch()) {
            if ($action === 'approve') {
                $pdo->prepare('UPDATE doctors SET pending = 0, login_enabled = 1, active = ? WHERE id = ?')->execute([!empty($_POST['show']) ? 1 : 0, $rid]);
                flash('success', $r['name'] . ' can sign in now.' . (!empty($_POST['show']) ? ' Their page is on the website: add sessions and fees in Doctors.' : ' Their page stays hidden until you turn it on in Doctors.'));
            } else {
                $pdo->prepare('DELETE FROM doctors WHERE id = ? AND pending = 1')->execute([$rid]);
                flash('success', 'Request from ' . $r['name'] . ' turned down and removed.');
            }
        }
        redirect('doctor_accounts.php');
    }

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
$requests = array_values(array_filter($doctors, fn($d) => (int)$d['pending'] === 1));
$doctors = array_values(array_filter($doctors, fn($d) => (int)$d['pending'] !== 1));
$withLogin = count(array_filter($doctors, fn($d) => $d['login_enabled']));
$waiting = count(array_filter($doctors, fn($d) => $d['active'] && (!$d['login_enabled'] || !$d['password_hash'])));

admin_header('Doctor logins', 'doctor_logins');
?>
<section class="panel">
  <p>Each doctor gets their own login to the <strong>doctor portal</strong>, where they see only the appointments booked with them, new bookings highlighted, and their timetable and leave. They can also update their own profile (qualifications, about, photo).</p>
  <p>Doctors sign in at: <a href="../portal/login.php" target="_blank" rel="noopener"><strong><?= e(portal_url()) ?></strong></a></p>
  <p class="muted"><?= $withLogin ?> of <?= count($doctors) ?> doctors can sign in. As main admin you see every doctor's appointments in <a href="appointments.php">Appointments</a>.</p>
  <?php if ($waiting): ?>
    <form method="post" class="issue-all" onsubmit="return confirm('Create temporary passwords for <?= $waiting ?> doctors and turn their logins on? You\'ll see printable login slips once.')">
      <?= csrf_field() ?><input type="hidden" name="action" value="issue_all">
      <button class="btn btn--red" type="submit">Create logins for all <?= $waiting ?> doctors without one</button>
      <span class="muted">Each doctor gets a temporary password on a printable slip, and chooses their own password the first time they sign in.</span>
    </form>
  <?php endif; ?>
</section>

<?php if ($requests): ?>
<section class="panel" id="requests">
  <h2>Login requests from doctors (<?= count($requests) ?>)</h2>
  <p class="muted">These doctors asked for a portal login themselves. They cannot sign in and are not on the website until you approve them.</p>
  <ul class="plain-list">
  <?php foreach ($requests as $r): ?>
    <li>
      <strong><?= e($r['name']) ?></strong><?= $r['title'] ? ', ' . e($r['title']) : '' ?>
      <br><small class="muted"><?= e($r['specialty'] ?? 'No specialty') ?> · <?= e((string)$r['phone']) ?> · username <?= e((string)$r['username']) ?><?= $r['qualifications'] ? ' · ' . e($r['qualifications']) : '' ?> · asked <?= e(time_ago($r['created_at'])) ?></small>
      <form method="post" class="login-row">
        <?= csrf_field() ?><input type="hidden" name="doctor_id" value="<?= (int)$r['id'] ?>">
        <label class="check"><input type="checkbox" name="show" value="1"> Show on the website now</label>
        <button class="btn btn--navy btn--small" type="submit" name="action" value="approve">Approve</button>
        <button class="btn btn--small" type="submit" name="action" value="reject" onclick="return confirm('Turn down and delete this request?')">Turn down</button>
      </form>
    </li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="panel">
  <div class="table-scroll">
  <table class="table table--stack table--form">
    <thead><tr><th>Doctor</th><th>Upcoming bookings</th><th>Last sign-in</th><th>Login</th></tr></thead>
    <tbody>
    <?php foreach ($doctors as $d): ?>
      <tr id="doc-<?= (int)$d['id'] ?>" class="<?= $d['active'] ? '' : 'is-muted' ?>">
        <td data-label="Doctor">
          <strong><a href="doctor_edit.php?id=<?= (int)$d['id'] ?>"><?= e($d['name']) ?></a></strong>
          <br><small class="muted"><?= e($d['specialty'] ?? 'No specialty') ?><?= $d['booking_mode'] === 'walkin' ? ', walk-in OPD' : '' ?><?= $d['active'] ? '' : ', hidden from website' ?></small>
        </td>
        <td data-label="Upcoming bookings">
          <?php if ($d['booking_mode'] === 'walkin'): ?>
            <span class="muted">Walk-in, no bookings</span>
          <?php else: ?>
            <a href="appointments.php?doctor=<?= (int)$d['id'] ?>&amp;from=<?= e($today) ?>"><?= (int)$d['upcoming'] ?> booked</a>
            <?php if ($d['unseen']): ?><br><small class="muted"><?= (int)$d['unseen'] ?> not yet seen by the doctor</small><?php endif; ?>
          <?php endif; ?>
        </td>
        <td data-label="Last sign-in" class="nowrap">
          <?= $d['login_enabled'] ? e(time_ago($d['last_login_at'])) : '<span class="muted">No login</span>' ?>
          <?php if ($d['login_enabled'] && $d['must_change_password']): ?><br><small class="muted">Hasn't chosen own password yet</small><?php endif; ?>
          <form method="post" onsubmit="return confirm('Make a new temporary password for <?= e(addslashes($d['name'])) ?>? Their old password stops working.')">
            <?= csrf_field() ?><input type="hidden" name="action" value="issue_one"><input type="hidden" name="doctor_id" value="<?= (int)$d['id'] ?>">
            <button class="linkbtn" type="submit"><?= $d['password_hash'] ? 'New temporary password' : 'Create login slip' ?></button>
          </form>
        </td>
        <td data-label="Login">
          <form method="post" class="login-row">
            <?= csrf_field() ?><input type="hidden" name="doctor_id" value="<?= (int)$d['id'] ?>">
            <label><span class="sr-only">Username for <?= e($d['name']) ?></span>
              <input name="username" value="<?= e($d['username'] ?: suggest_doctor_username($d['name'], (int)$d['id'])) ?>" placeholder="username" autocomplete="off" required></label>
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
  <p class="muted">Leave the password empty to keep the current one. A password you type here is temporary: the doctor must choose their own at first sign-in. Untick "On" to stop a doctor signing in without deleting anything.</p>
</section>
<?php admin_footer(); ?>
