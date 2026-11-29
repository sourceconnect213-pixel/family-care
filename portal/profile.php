<?php
require __DIR__ . '/_layout.php';
$doc = require_doctor();
$errors = [];

if (is_post()) {
    verify_csrf();
    $photo = $doc['photo'];
    if (!empty($_FILES['photo']['name'])) {
        $f = $_FILES['photo'];
        $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
        $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
        if (!$ext) $errors[] = 'Photo must be a JPG, PNG or WebP image.';
        elseif ($f['size'] > 3 * 1024 * 1024) $errors[] = 'Photo must be smaller than 3 MB.';
        else {
            if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
            $name = bin2hex(random_bytes(10)) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
                if ($photo) @unlink(UPLOAD_DIR . '/' . basename($photo));
                $photo = $name;
            } else $errors[] = 'Couldn\'t save the photo. Please ask the hospital admin.';
        }
    }
    if (!empty($_POST['remove_photo']) && $photo) { @unlink(UPLOAD_DIR . '/' . basename($photo)); $photo = null; }
    if (!$errors) {
        db()->prepare('UPDATE doctors SET qualifications = ?, bio = ?, photo = ? WHERE id = ?')->execute([
            trim(mb_substr((string)($_POST['qualifications'] ?? ''), 0, 200)), trim(mb_substr((string)($_POST['bio'] ?? ''), 0, 3000)), $photo, $doc['id'],
        ]);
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
    <div class="span-4"><button class="btn btn--red" type="submit">Save profile</button></div>
  </form>
  <p class="muted">Your name, specialty, fees and session times are set by the hospital. To change them, contact the hospital admin.</p>
</section>
<?php portal_footer(); ?>
