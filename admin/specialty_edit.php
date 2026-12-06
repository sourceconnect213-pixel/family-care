<?php
require __DIR__ . '/_layout.php';
require_admin();

$spec = get_specialty((int)($_GET['id'] ?? $_POST['id'] ?? 0));
if (!$spec) { flash('error', 'Specialty not found.'); redirect('specialties.php'); }

if (is_post()) {
    verify_csrf();
    [$image, $err] = save_site_image($_FILES['image'] ?? [], $spec['image']);
    if (!empty($_POST['remove_image']) && $image) { delete_site_image($image); $image = null; }
    db()->prepare('UPDATE specialties SET name_si=?, description=?, intro=?, highlights=?, phone=?, hours=?, location=?, image=? WHERE id=?')->execute([
        trim(mb_substr((string)($_POST['name_si'] ?? ''), 0, 255)) ?: null,
        trim(mb_substr((string)$_POST['description'], 0, 300)), trim((string)$_POST['intro']), trim((string)$_POST['highlights']),
        trim(mb_substr((string)$_POST['phone'], 0, 40)), trim((string)$_POST['hours']), trim(mb_substr((string)$_POST['location'], 0, 200)), $image, $spec['id'],
    ]);
    $err ? flash('error', 'Saved, but the photo wasn\'t: ' . $err) : flash('success', 'Department page saved.');
    redirect('specialty_edit.php?id=' . $spec['id']);
}

$img = site_image_url($spec['image']);
$doctorCount = count(doctors((int)$spec['id']));
admin_header('Department page: ' . $spec['name'], 'specialties');
?>
<p><a href="specialties.php">All departments</a><?php if ($doctorCount): ?> · <a href="../specialty.php?id=<?= (int)$spec['id'] ?>" target="_blank" rel="noopener">View page</a><?php endif; ?></p>
<?php if (!$doctorCount): ?><div class="alert alert--info">This department has no active doctors, so patients can't see its page yet.</div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="panel grid-form form--sticky">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$spec['id'] ?>">
  <label class="span-4">Sinhala name <span class="help">(shown to patients reading Sinhala; empty = the English name, <?= e($spec['name']) ?>)</span><input name="name_si" lang="si" value="<?= e((string)$spec['name_si']) ?>" maxlength="255"></label>
  <label class="span-4">One-line description <input name="description" value="<?= e($spec['description']) ?>" maxlength="300"></label>
  <label class="span-4">Introduction <span class="help">(leave an empty line between paragraphs)</span><textarea name="intro" rows="6"><?= e($spec['intro']) ?></textarea></label>
  <label class="span-2">What we offer <span class="help">(one per line)</span><textarea name="highlights" rows="7"><?= e($spec['highlights']) ?></textarea></label>
  <div class="span-2 grid-form" style="grid-template-columns: 1fr">
    <label>Department phone <span class="help">(empty = main number)</span><input name="phone" value="<?= e($spec['phone']) ?>"></label>
    <label>Hours <input name="hours" value="<?= e($spec['hours']) ?>" placeholder="Monday to Saturday, 8.00 am – 5.00 pm"></label>
    <label>Location in the hospital <input name="location" value="<?= e($spec['location']) ?>" placeholder="First floor"></label>
  </div>
  <div class="span-4 photo-field">
    <?php if ($img): ?><img src="<?= e($img) ?>" alt="" class="thumb"><?php endif; ?>
    <label>Banner photo <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <?php if ($img): ?><label class="check"><input type="checkbox" name="remove_image" value="1"> Remove photo</label><?php endif; ?>
  </div>
  <div class="span-4"><button class="btn btn--red" type="submit">Save department page</button></div>
</form>
<?php admin_footer(); ?>
