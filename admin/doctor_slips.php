<?php
/** @var array $slips from issue_doctor_logins(); printed once, right after the passwords are created */
admin_header('Doctor login slips', 'doctor_logins');
?>
<div class="slips-head">
  <?php if (!$slips): ?>
    <div class="alert alert--info">No logins were created. Every active doctor already has one.</div>
  <?php else: ?>
    <div class="alert alert--success"><strong><?= count($slips) ?> <?= count($slips) === 1 ? 'login' : 'logins' ?> created.</strong> Print these slips now and give each one to the doctor in person. For safety, the passwords are not shown again: if a slip is lost, create a new temporary password.</div>
  <?php endif; ?>
  <p><button class="btn btn--navy" type="button" onclick="window.print()">Print slips</button> <a class="btn btn--ghost" href="doctor_accounts.php">Back to Doctor logins</a></p>
</div>
<div class="slips">
  <?php foreach ($slips as $s): ?>
    <article class="slip">
      <header>
        <img src="../assets/img/logo.png" alt="" width="34" height="43">
        <div><strong><?= e(setting('hospital_name')) ?>, <?= e(setting('hospital_town')) ?></strong><span>Doctor portal login</span></div>
      </header>
      <p class="slip__name"><?= e($s['name']) ?><small><?= e($s['specialty'] ?? '') ?></small></p>
      <dl>
        <div><dt>Sign in at</dt><dd><?= e(portal_url()) ?></dd></div>
        <div><dt>Username</dt><dd class="slip__code"><?= e($s['username']) ?></dd></div>
        <div><dt>Temporary password</dt><dd class="slip__code"><?= e($s['password']) ?></dd></div>
      </dl>
      <p class="slip__note">When you first sign in you'll be asked to choose your own password. There you'll see the patients who booked with you, your timetable, and your profile.</p>
    </article>
  <?php endforeach; ?>
</div>
<?php admin_footer(); ?>
