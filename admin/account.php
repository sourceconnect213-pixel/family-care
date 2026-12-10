<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();
$isMain = in_array($me['role'], ['main', 'dev'], true);
$isDev = $me['role'] === 'dev';
// Roles this account may give: only the development team can make (or change) development team accounts
$giveRoles = $isDev ? ADMIN_ROLES : array_diff_key(ADMIN_ROLES, ['dev' => 1]);

$mainCount = fn() => (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role IN ('main', 'dev') AND removed_at IS NULL")->fetchColumn();
// Is this username free? (removed accounts give theirs up, see 'delete' below)
$usernameFree = function (string $u, int $exceptId = 0) use ($pdo): bool {
    $st = $pdo->prepare('SELECT 1 FROM admins WHERE username = ? AND id <> ?');
    $st->execute([$u, $exceptId]);
    return !$st->fetchColumn();
};
$validUsername = fn(string $u): bool => (bool)preg_match('/^[a-z0-9._-]{3,30}$/', $u);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'password') {
        $st = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $st->execute([$me['id']]);
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$st->fetchColumn())) flash('error', 'Current password is wrong.');
        elseif (strlen($new) < 8) flash('error', 'New password must be at least 8 characters.');
        elseif ($new !== ($_POST['new2'] ?? '')) flash('error', 'The two new passwords don\'t match.');
        else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$hash, $me['id']]);
            admin_sign_in((int)$me['id'], $hash); // this browser stays signed in; every other session of this account ends
            flash('success', 'Password changed. Any other device signed in to your account has been signed out.');
        }
        redirect('account.php');
    }
    if ($action === 'print_name') {
        // "Issued by" on A5 invoices and slips: any staff member sets their own (empty: their account name)
        $saved = save_print_name((int)$me['id'], input_str($_POST, 'print_name'));
        flash('success', 'Your printouts will say "Issued by ' . ($saved !== '' ? $saved : $me['name']) . '".');
        redirect('account.php');
    }

    // Everything below manages other people's accounts: main admin only
    if (!$isMain) { flash('error', 'Only the main admin can manage staff accounts.'); redirect('account.php'); }
    $id = (int)($_POST['admin_id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM admins WHERE id = ? AND removed_at IS NULL');
    $st->execute([$id]);
    $target = $st->fetch();
    if ($target && $target['role'] === 'dev' && !$isDev) { flash('error', 'Only the development team can change a development team account.'); redirect('account.php'); }

    if ($action === 'add') {
        $u = strtolower(trim((string)($_POST['username'] ?? '')));
        $n = trim((string)($_POST['name'] ?? ''));
        $p = (string)($_POST['password'] ?? '');
        $role = isset($giveRoles[$_POST['role'] ?? '']) ? $_POST['role'] : 'reception';
        if (!$validUsername($u)) flash('error', 'Username: 3–30 small letters, numbers, dots or dashes.');
        elseif (!$usernameFree($u)) flash('error', 'That username is taken.');
        elseif ($n === '') flash('error', 'Enter the person\'s name.');
        elseif (strlen($p) < 8) flash('error', 'Password must be at least 8 characters.');
        else {
            $pdo->prepare('INSERT INTO admins (username, name, password_hash, created_at, role) VALUES (?,?,?,?,?)')->execute([$u, $n, password_hash($p, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $role]);
            flash('success', ADMIN_ROLES[$role] . " account created for $n. Give them the username and password in person.");
        }
    } elseif ($target && $action === 'edit') {
        // Name and username of any account (the main admin's own included)
        $u = strtolower(trim((string)($_POST['username'] ?? '')));
        $n = trim((string)($_POST['name'] ?? ''));
        if ($n === '' || mb_strlen($n) > 80) flash('error', 'Enter a name (up to 80 characters).');
        elseif (!$validUsername($u)) flash('error', 'Username: 3–30 small letters, numbers, dots or dashes.');
        elseif (!$usernameFree($u, $id)) flash('error', 'That username is taken.');
        else {
            $pdo->prepare('UPDATE admins SET name = ?, username = ? WHERE id = ?')->execute([$n, $u, $id]);
            flash('success', $id === (int)$me['id'] ? "Saved. You now sign in as \"$u\"." : "Saved. $n now signs in as \"$u\".");
        }
    } elseif ($target && $action === 'role' && isset($giveRoles[$_POST['role'] ?? ''])) {
        if (in_array($target['role'], ['main', 'dev'], true) && !in_array($_POST['role'], ['main', 'dev'], true) && $mainCount() <= 1) flash('error', 'There must always be at least one main admin.');
        else {
            $pdo->prepare('UPDATE admins SET role = ? WHERE id = ?')->execute([$_POST['role'], $id]);
            flash('success', $target['name'] . ' is now ' . strtolower(ADMIN_ROLES[$_POST['role']]) . '.');
        }
    } elseif ($target && $action === 'reset') {
        $p = (string)($_POST['password'] ?? '');
        if (strlen($p) < 8) flash('error', 'New password must be at least 8 characters.');
        else {
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($p, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset for ' . $target['name'] . '. They are signed out everywhere; give them the new password in person.');
        }
    } elseif ($target && $action === 'delete') {
        if ($id === (int)$me['id']) flash('error', 'You can\'t remove your own account.');
        elseif (in_array($target['role'], ['main', 'dev'], true) && $mainCount() <= 1) flash('error', 'There must always be at least one main admin.');
        else {
            // Kept for the records (invoices and payments still show who made them), but it can never sign in again,
            // and its username is freed for someone new
            $pdo->prepare('UPDATE admins SET removed_at = ?, username = ? WHERE id = ?')
                ->execute([date('Y-m-d H:i:s'), substr('~removed-' . $id . '-' . $target['username'], 0, 60), $id]);
            flash('success', $target['name'] . '\'s account is removed. They can no longer sign in.');
        }
    }
    redirect('account.php');
}

$admins = $isMain ? $pdo->query("SELECT id, username, name, role, created_at, last_login_at FROM admins WHERE removed_at IS NULL ORDER BY role IN ('dev', 'main') DESC, name")->fetchAll() : [];
admin_header($isMain ? 'Staff accounts' : 'My account', 'account');
?>
<?php if ($isMain): ?>
<section class="panel">
  <h2>Who can sign in to the admin panel</h2>
  <p class="muted"><strong>Development team</strong>: full access to everything. <strong>Main admin</strong>: everything, including staff accounts, doctors' logins, hospital settings and SMS. <strong>Reception</strong>: the front desk only (patients, appointments, invoices, payments, the day summary). <strong>Lab &amp; nurses</strong>: lab orders, lab test prices and lab reports only. <strong>Staff</strong>: appointments, inbox, doctors' sessions and leave, and website content.</p>
  <div class="table-scroll">
  <table class="table table--stack">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last sign-in</th><th>Reset password</th><th><span class="sr-only">Remove</span></th></tr></thead>
    <tbody>
    <?php foreach ($admins as $a): $self = (int)$a['id'] === (int)$me['id']; ?>
      <tr>
        <?php $fid = 'edit-' . (int)$a['id']; ?>
        <td data-label="Name">
          <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>"></form>
          <label class="sr-only" for="name-<?= (int)$a['id'] ?>">Name of <?= e($a['name']) ?></label>
          <input form="<?= $fid ?>" id="name-<?= (int)$a['id'] ?>" name="name" value="<?= e($a['name']) ?>" maxlength="80" required autocomplete="off">
          <?= $self ? '<small class="muted">(you)</small>' : '' ?>
        </td>
        <td data-label="Username">
          <div class="inline-status">
            <label class="sr-only" for="user-<?= (int)$a['id'] ?>">Username of <?= e($a['name']) ?></label>
            <input form="<?= $fid ?>" id="user-<?= (int)$a['id'] ?>" name="username" value="<?= e($a['username']) ?>" maxlength="30" required autocomplete="off" autocapitalize="none" spellcheck="false" pattern="[a-z0-9._\-]{3,30}" title="3–30 small letters, numbers, dots or dashes">
            <button form="<?= $fid ?>" class="btn btn--ghost btn--small" type="submit" aria-label="Save name and username of <?= e($a['name']) ?>">Save name</button>
          </div>
        </td>
        <td data-label="Role">
          <form method="post" class="inline-status">
            <?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>">
            <label class="sr-only" for="role-<?= (int)$a['id'] ?>">Role for <?= e($a['name']) ?></label>
            <select id="role-<?= (int)$a['id'] ?>" name="role">
              <?php foreach ($giveRoles as $k => $l): ?><option value="<?= e($k) ?>"<?= $a['role'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn--ghost btn--small" type="submit" aria-label="Save role of <?= e($a['name']) ?>">Save role</button>
          </form>
        </td>
        <td data-label="Last sign-in" class="nowrap"><?= e(time_ago($a['last_login_at'])) ?></td>
        <td data-label="Reset password">
          <?php if (!$self): ?>
          <form method="post" class="inline-status">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>">
            <label class="sr-only" for="pw-<?= (int)$a['id'] ?>">New password for <?= e($a['name']) ?></label>
            <input id="pw-<?= (int)$a['id'] ?>" type="password" name="password" minlength="8" placeholder="New password" autocomplete="new-password" required>
            <button class="btn btn--ghost btn--small" type="submit">Reset</button>
          </form>
          <?php endif; ?>
        </td>
        <td><?php if (!$self): ?>
          <form method="post" class="inline" onsubmit="return confirm(this.dataset.ask)" data-ask="<?= e('Remove ' . $a['name'] . '\'s account? They will no longer be able to sign in. Their invoices and records stay.') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>"><button class="btn btn--danger btn--small">Remove</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="muted">Doctors sign in separately, at the doctor portal. Manage their logins in <a href="doctor_accounts.php">Doctor logins</a>.</p>
</section>
<?php endif; ?>

<div class="two-col">
<section class="panel">
  <h2>Change your password</h2>
  <p class="muted">Signed in as <strong><?= e($me['name']) ?></strong> (<?= e(strtolower(ADMIN_ROLES[$me['role']] ?? $me['role'])) ?>).</p>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label>Repeat new password <input type="password" name="new2" required minlength="8" autocomplete="new-password"></label>
    <div><button class="btn btn--navy" type="submit">Change password</button></div>
  </form>
</section>
<section class="panel">
  <h2>Name on printouts</h2>
  <p class="muted">Invoices and doctor's slips say "Issued by" this name. You can also change it next to the Print button each time.</p>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="print_name">
    <label>Issued by <input name="print_name" maxlength="<?= PRINT_NAME_MAX ?>" autocomplete="name" value="<?= e(admin_print_name($me)) ?>"></label>
    <p class="muted">Leave it empty to use your account name (<?= e($me['name']) ?>).</p>
    <div><button class="btn btn--navy" type="submit">Save name</button></div>
  </form>
</section>
<?php if ($isMain): ?>
<section class="panel">
  <h2>Add an account</h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <label>Name <input name="name" required></label>
    <label>Username <span class="help">(3–30 small letters, numbers, dots or dashes)</span> <input name="username" required autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="30" pattern="[a-z0-9._\-]{3,30}"></label>
    <label>Password <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Role
      <select name="role">
        <?php foreach ($giveRoles as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === 'reception' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </label>
    <div><button class="btn btn--red" type="submit">Create account</button></div>
  </form>
</section>
<?php endif; ?>
</div>
<?php admin_footer(); ?>
