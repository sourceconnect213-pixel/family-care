<?php
require __DIR__ . '/_layout.php';
$doc = require_doctor();
$errors = [];

if (is_post() && in_array($_POST['action'] ?? '', ['faq_add', 'faq_save', 'faq_delete'], true)) {
    verify_csrf();
    $action = $_POST['action'];
    $q = trim(mb_substr((string)($_POST['question'] ?? ''), 0, 255));
    $a = trim(mb_substr((string)($_POST['answer'] ?? ''), 0, 2000));
    $fid = (int)($_POST['faq_id'] ?? 0);
    if ($action === 'faq_delete') {
        db()->prepare('DELETE FROM doctor_faqs WHERE id = ? AND doctor_id = ?')->execute([$fid, $doc['id']]);
        flash('success', 'Question removed.');
    } elseif ($q === '' || $a === '') {
        flash('error', 'Write both the question and the answer.');
    } elseif ($action === 'faq_add') {
        if (count(doctor_faqs((int)$doc['id'])) >= 20) flash('error', 'Up to 20 questions. Remove one to add another.');
        else {
            db()->prepare('INSERT INTO doctor_faqs (doctor_id, question, answer, sort_order) VALUES (?,?,?,?)')->execute([$doc['id'], $q, $a, (int)($_POST['sort_order'] ?? 0)]);
            flash('success', 'Question added to your page.');
        }
    } else {
        db()->prepare('UPDATE doctor_faqs SET question = ?, answer = ?, sort_order = ? WHERE id = ? AND doctor_id = ?')->execute([$q, $a, (int)($_POST['sort_order'] ?? 0), $fid, $doc['id']]);
        flash('success', 'Question saved.');
    }
    redirect('profile.php#faq');
}

if (is_post()) {
    verify_csrf();
    // name and post: a form without them (an older page) keeps what is saved
    $name = isset($_POST['name']) ? trim(mb_substr((string)$_POST['name'], 0, 120)) : (string)$doc['name'];
    if (mb_strlen($name) < 3) $errors[] = 'Enter your full name.';
    $title = isset($_POST['title']) ? trim(mb_substr((string)$_POST['title'], 0, 120)) : (string)($doc['title'] ?? '');
    // The old photo is deleted only once the profile is saved with the new one (or without one)
    $avatar = is_string($_POST['avatar'] ?? null) ? $_POST['avatar'] : (isset($_POST['avatar']) ? '' : $doc['avatar']);
    if (!in_array($avatar, DOCTOR_AVATARS, true)) $errors[] = AVATAR_ERROR;
    $detail = doctor_detail_input($_POST, $errors);
    $oldPhoto = $doc['photo'];
    [$newPhoto, $photoErr] = save_photo($_FILES['photo'] ?? [], 'doctors', null, 800);
    if ($photoErr) $errors[] = photo_error_for_doctor($photoErr);
    $remove = !empty($_POST['remove_photo']);
    $photo = $remove ? null : ($newPhoto ?? $oldPhoto);
    if ($newPhoto && ($errors || $remove)) delete_photo($newPhoto, 'doctors');
    if (!$errors) {
        db()->prepare('UPDATE doctors SET name = ?, title = ?, qualifications = ?, bio = ?, photo = ?, avatar = ?, experience_years = ?, reg_no = ?, services = ?, education = ? WHERE id = ?')->execute([
            $name, $title !== '' ? $title : null, trim(mb_substr((string)($_POST['qualifications'] ?? ''), 0, 200)), trim(mb_substr((string)($_POST['bio'] ?? ''), 0, 3000)), $photo, $avatar, $detail['experience_years'], $detail['reg_no'], $detail['services'], $detail['education'], $doc['id'],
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
    <label class="span-2">Name <input name="name" required maxlength="120" value="<?= e(is_string($_POST['name'] ?? null) ? $_POST['name'] : (string)$doc['name']) ?>"></label>
    <label class="span-2">Post <span class="help">(shown under your name)</span><input name="title" maxlength="120" value="<?= e(is_string($_POST['title'] ?? null) ? $_POST['title'] : (string)($doc['title'] ?? '')) ?>" placeholder="Consultant Cardiologist"></label>
    <label class="span-4">Qualifications <input name="qualifications" value="<?= e(is_string($_POST['qualifications'] ?? null) ? $_POST['qualifications'] : (string)($doc['qualifications'] ?? '')) ?>" maxlength="200" placeholder="MBBS (Colombo), MD"></label>
    <label class="span-4">About me <span class="help">(shown to patients; leave an empty line between paragraphs)</span><textarea name="bio" rows="6" maxlength="3000"><?= e(is_string($_POST['bio'] ?? null) ? $_POST['bio'] : (string)($doc['bio'] ?? '')) ?></textarea></label>
    <label class="span-1">Experience (years) <input name="experience_years" inputmode="numeric" maxlength="2" value="<?= e((string)($_POST['experience_years'] ?? $doc['experience_years'] ?? '')) ?>" placeholder="12"></label>
    <label class="span-2">SLMC registration no. <input name="reg_no" maxlength="30" value="<?= e((string)($_POST['reg_no'] ?? $doc['reg_no'] ?? '')) ?>"></label>
    <label class="span-4">Services <span class="help">(one per line, shown to patients)</span><textarea name="services" rows="4" maxlength="3000"><?= e((string)($_POST['services'] ?? $doc['services'] ?? '')) ?></textarea></label>
    <label class="span-4">Education <span class="help">(one per line, shown to patients)</span><textarea name="education" rows="4" maxlength="3000"><?= e((string)($_POST['education'] ?? $doc['education'] ?? '')) ?></textarea></label>
    <div class="span-4 photo-field">
      <label>Photo (JPG, PNG or WebP, up to <?= upload_mb(3) ?> MB) <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
      <?php if ($doc['photo']): ?><label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove my photo</label><?php endif; ?>
    </div>
    <div class="span-4">
<?php $current = $doc['avatar']; require dirname(__DIR__) . '/includes/avatar_picker.php'; ?>
    </div>
    <div class="span-4"><button class="btn btn--red" type="submit">Save profile</button></div>
  </form>
  <p class="muted">Your specialty, fees and session times are set by the hospital. To change them, contact the hospital admin.</p>
</section>

<section class="panel" id="faq">
  <h2>Questions patients ask (FAQ)</h2>
  <p class="muted">Shown on your public page, in this order. Keep answers short and general: patients with symptoms should still see a doctor.</p>
  <?php foreach (doctor_faqs((int)$doc['id']) as $f): ?>
  <form method="post" class="grid-form faq-edit">
    <?= csrf_field() ?><input type="hidden" name="faq_id" value="<?= (int)$f['id'] ?>">
    <label class="span-3">Question <input name="question" required maxlength="255" value="<?= e($f['question']) ?>"></label>
    <label class="span-1">Order <input name="sort_order" inputmode="numeric" value="<?= (int)$f['sort_order'] ?>"></label>
    <label class="span-4">Answer <textarea name="answer" rows="3" required maxlength="2000"><?= e($f['answer']) ?></textarea></label>
    <div class="span-4">
      <button class="btn btn--navy btn--small" type="submit" name="action" value="faq_save">Save</button>
      <button class="btn btn--small" type="submit" name="action" value="faq_delete" formnovalidate onclick="return confirm('Remove this question?')">Remove</button>
    </div>
  </form>
  <?php endforeach; ?>
  <form method="post" class="grid-form faq-edit">
    <?= csrf_field() ?><input type="hidden" name="action" value="faq_add">
    <label class="span-3">New question <input name="question" required maxlength="255" placeholder="Do I need to fast before my appointment?"></label>
    <label class="span-1">Order <input name="sort_order" inputmode="numeric" value="<?= count(doctor_faqs((int)$doc['id'])) + 1 ?>"></label>
    <label class="span-4">Answer <textarea name="answer" rows="3" required maxlength="2000"></textarea></label>
    <div class="span-4"><button class="btn btn--red" type="submit">Add question</button></div>
  </form>
</section>
<?php portal_footer(); ?>
