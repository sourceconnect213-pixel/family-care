<?php
require __DIR__ . '/_layout.php';
$doc = require_doctor();
$errors = [];

if (is_post()) {
    verify_csrf();
    // The old photo is deleted only once the profile is saved with the new one (or without one)
    $avatar = is_string($_POST['avatar'] ?? null) ? $_POST['avatar'] : (isset($_POST['avatar']) ? '' : $doc['avatar']);
    if (!in_array($avatar, DOCTOR_AVATARS, true)) $errors[] = AVATAR_ERROR;
    $oldPhoto = $doc['photo'];
    [$newPhoto, $photoErr] = save_photo($_FILES['photo'] ?? [], 'doctors', null, 800);
    if ($photoErr) $errors[] = photo_error_for_doctor($photoErr);
    $remove = !empty($_POST['remove_photo']);
    $photo = $remove ? null : ($newPhoto ?? $oldPhoto);
    if ($newPhoto && ($errors || $remove)) delete_photo($newPhoto, 'doctors');
    if (!$errors) {
        db()->prepare('UPDATE doctors SET qualifications = ?, bio = ?, photo = ?, avatar = ? WHERE id = ?')->execute([
            trim(mb_substr((string)($_POST['qualifications'] ?? ''), 0, 200)), trim(mb_substr((string)($_POST['bio'] ?? ''), 0, 3000)), $photo, $avatar, $doc['id'],
        ]);
        if ($oldPhoto && $oldPhoto !== $photo) delete_photo($oldPhoto, 'doctors');
        flash('success', 'Profile saved. Patients now see the new details on your page.');
        redirect('profile.php');
    }
}

portal_header('My profile', 'profile');
?>
<?php foreach ($errors as $err): ?><div class="alert alert--error"><?= e($err) ?></div><?php endforeach; ?>
<section class="panel">
  <div class="profile-preview">
    <?= doctor_avatar($doc) ?>
    <div>
      <h2 style="margin:0"><?= e($doc['name']) ?></h2>
      <p class="muted" style="margin:0"><?= e($doc['specialty'] ?? '') ?><?= $doc['booking_mode'] === 'walkin' ? ', OPD (walk-in)' : '' ?></p>
      <p style="margin:4px 0 0"><a href="../doctor.php?id=<?= (int)$doc['id'] ?>" target="_blank" rel="noopener">See my public page</a></p>
    </div>
  </div>
  <form method="post" enctype="multipart/form-data" class="grid-form">
    <?= csrf_field() ?>
    <label class="span-4">Qualifications <input name="qualifications" value="<?= e($doc['qualifications'] ?? '') ?>" maxlength="200" placeholder="MBBS (Colombo), MD"></label>
    <label class="span-4">About me <span class="help">(shown to patients; leave an empty line between paragraphs)</span><textarea name="bio" rows="6" maxlength="3000"><?= e($doc['bio'] ?? '') ?></textarea></label>
    <div class="span-4 photo-field">
      <label>Photo (JPG, PNG or WebP, up to 3 MB) <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
      <?php if ($doc['photo']): ?><label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove my photo</label><?php endif; ?>
    </div>
    <div class="span-4">
<?php $current = $doc['avatar']; require dirname(__DIR__) . '/includes/avatar_picker.php'; ?>
    </div>
    <div class="span-4"><button class="btn btn--red" type="submit">Save profile</button></div>
  </form>
  <p class="muted">Your name, specialty, fees and session times are set by the hospital. To change them, contact the hospital admin.</p>
</section>
<?php portal_footer(); ?>
