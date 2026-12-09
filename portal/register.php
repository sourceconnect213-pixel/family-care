<?php
/** A doctor asks for their own portal login. The request waits for the main admin's approval (Admin -> Doctor logins). */
require __DIR__ . '/_layout.php';
if (current_doctor()) redirect('index.php');

$errors = [];
$done = false;
$v = fn(string $k): string => e(is_string($_POST[$k] ?? null) ? $_POST[$k] : '');
if (is_post()) {
    verify_csrf();
    $key = 'dr:' . client_ip(); // at most 3 requests per device in 15 minutes
    if (login_blocked($key, 3)) $errors['form'] = 'Too many requests from this device. Wait 15 minutes and try again.';
    else {
        [$id, $errors] = register_doctor_request($_POST);
        if ($id) { login_failed($key, false); $done = true; }
    }
}

portal_header('Request a doctor login');
?>
<div class="login login--wide">
  <img src="../assets/img/logo.png" alt="" width="70" height="89">
  <h1>Request a doctor login</h1>
<?php if ($done): ?>
  <div class="alert alert--success" role="status">Thank you. Your request is with the hospital admin. Once it is approved you can sign in with the username and password you chose.</div>
  <p><a href="login.php">Back to doctor sign in</a></p>
<?php else: ?>
  <p class="muted">Consultants at <?= e(setting('hospital_name')) ?> can see their appointments and keep their own profile, qualifications and FAQ up to date. The hospital checks every request before it is turned on.</p>
  <?php if ($errors): ?><div class="alert alert--error" role="alert"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label>Full name <input name="name" value="<?= $v('name') ?>" required maxlength="120" placeholder="Dr. A. B. Perera" autocomplete="name"></label>
    <label>Post <span class="help">(optional)</span> <input name="title" value="<?= $v('title') ?>" maxlength="120" placeholder="Consultant Cardiologist"></label>
    <label>Specialty
      <select name="specialty_id">
        <option value="">Choose…</option>
        <?php foreach (specialties() as $sp): ?><option value="<?= (int)$sp['id'] ?>"<?= (int)($_POST['specialty_id'] ?? 0) === (int)$sp['id'] ? ' selected' : '' ?>><?= e($sp['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Qualifications <span class="help">(optional)</span> <input name="qualifications" value="<?= $v('qualifications') ?>" maxlength="200" placeholder="MBBS (Colombo), MD"></label>
    <label>Mobile number <input name="phone" type="tel" inputmode="tel" value="<?= $v('phone') ?>" required maxlength="20" placeholder="07X XXX XXXX" autocomplete="tel"></label>
    <label>Username <input name="username" value="<?= $v('username') ?>" required maxlength="30" autocomplete="username" autocapitalize="none"></label>
    <label>Password <span class="help">(at least 8 characters)</span> <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Password again <input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn--navy" type="submit">Send request</button>
  </form>
  <p class="muted"><a href="login.php">I already have a login</a></p>
<?php endif; ?>
</div>
<?php portal_footer(); ?>
