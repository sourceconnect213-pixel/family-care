<?php
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();
$short = setting('academy_short');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM courses WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch() ?: null;
    if (!$row) { flash('error', 'Course not found.'); redirect('courses.php'); }
}
$academyFields = [
    'academy_name'       => ['Institute name', 'span-2'],
    'academy_short'      => ['Short name', ''],
    'academy_tagline'    => ['Tagline', ''],
    'academy_intro'      => ['Introduction', 'span-4', 'textarea'],
    'academy_highlights' => ['Why study with us (one per line)', 'span-2', 'textarea'],
    'academy_phone'      => ['Phone (empty = hospital phone)', ''],
    'academy_email'      => ['Email (empty = hospital email)', ''],
];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'academy') {
        $st = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
        foreach ($academyFields as $k => $_) $st->execute([trim(mb_substr((string)($_POST[$k] ?? ''), 0, 2000)), $k]);
        flash('success', 'Academy details saved.');
        redirect('courses.php');
    }
    if ($action === 'delete' && $row) {
        delete_site_image($row['image']);
        $pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
        flash('success', 'Course deleted.');
        redirect('courses.php');
    }
    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') { flash('error', 'Enter a course title.'); redirect($id ? "courses.php?id=$id" : 'courses.php?new=1'); }
    [$image, $err] = save_site_image($_FILES['image'] ?? [], $row['image'] ?? null);
    if (!empty($_POST['remove_image']) && $image) { delete_site_image($image); $image = null; }
    $vals = [$title, trim((string)$_POST['level']) ?: 'Certificate', trim((string)$_POST['duration']), trim((string)$_POST['intake']), trim((string)$_POST['fee']),
        trim((string)$_POST['requirements']), trim((string)$_POST['description']), $image, (int)($_POST['sort_order'] ?? 0), empty($_POST['active']) ? 0 : 1];
    if ($row) $pdo->prepare('UPDATE courses SET title=?, level=?, duration=?, intake=?, fee=?, requirements=?, description=?, image=?, sort_order=?, active=? WHERE id=?')->execute([...$vals, $id]);
    else $pdo->prepare('INSERT INTO courses (title, level, duration, intake, fee, requirements, description, image, sort_order, active) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($vals);
    $err ? flash('error', 'Course saved, but the photo wasn\'t: ' . $err) : flash('success', 'Course saved.');
    redirect('courses.php');
}

if ($row || isset($_GET['new'])) {
    $img = site_image_url($row['image'] ?? null);
    admin_header($row ? 'Edit course' : 'Add a course', 'courses');
    ?>
    <p><a href="courses.php">All courses</a></p>
    <form method="post" enctype="multipart/form-data" class="panel grid-form form--sticky">
      <?= csrf_field() ?><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <label class="span-2">Course title <input name="title" value="<?= e($row['title'] ?? '') ?>" required></label>
      <label>Level <input name="level" value="<?= e($row['level'] ?? 'Certificate') ?>" list="levels"></label>
      <datalist id="levels"><option value="Diploma"><option value="Certificate"><option value="Short course"></datalist>
      <label>Order <input type="number" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>"></label>
      <label>Duration <input name="duration" value="<?= e($row['duration'] ?? '') ?>" placeholder="6 months"></label>
      <label>Next intake <input name="intake" value="<?= e($row['intake'] ?? '') ?>" placeholder="March 2027"></label>
      <label>Fee <input name="fee" value="<?= e($row['fee'] ?? '') ?>" placeholder="Rs. 85,000 or Ask for fees"></label>
      <label>Entry requirements <input name="requirements" value="<?= e($row['requirements'] ?? '') ?>"></label>
      <label class="span-4">About the course <span class="help">(leave an empty line between paragraphs)</span><textarea name="description" class="tall"><?= e($row['description'] ?? '') ?></textarea></label>
      <div class="span-4 photo-field">
        <?php if ($img): ?><img src="<?= e($img) ?>" alt="" class="thumb"><?php endif; ?>
        <label>Photo (optional) <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        <?php if ($img): ?><label class="check"><input type="checkbox" name="remove_image" value="1"> Remove photo</label><?php endif; ?>
      </div>
      <label class="check span-4"><input type="checkbox" name="active" value="1"<?= ($row['active'] ?? 1) ? ' checked' : '' ?>> Show on the <?= e($short) ?> Training page</label>
      <div class="span-4"><button class="btn btn--red" type="submit">Save course</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this course?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete course</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = $pdo->query('SELECT * FROM courses ORDER BY sort_order, title')->fetchAll();
admin_header($short . ' Training', 'courses');
?>
<p><a class="btn btn--red" href="courses.php?new=1">Add a course</a> <a class="btn btn--ghost" href="../academy.php" target="_blank" rel="noopener">View page</a></p>
<section class="panel">
  <h2>Courses</h2>
  <p class="muted">Course applications arrive in the <a href="inbox.php?kind=course">Inbox</a>. To post <?= e($short) ?> news, write an article in <a href="posts.php">Health tips &amp; news</a> and choose the type "<?= e($short) ?> Academy news".</p>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Course</th><th>Level</th><th>Duration</th><th>Intake</th><th>On website</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $c): ?>
      <tr class="<?= $c['active'] ? '' : 'is-muted' ?>">
        <td data-label="Course"><strong><a href="courses.php?id=<?= (int)$c['id'] ?>"><?= e($c['title']) ?></a></strong></td>
        <td data-label="Level"><?= e($c['level']) ?></td>
        <td data-label="Duration"><?= e($c['duration']) ?></td>
        <td data-label="Intake"><?= e($c['intake']) ?></td>
        <td data-label="On website"><?= $c['active'] ? 'Shown' : 'Hidden' ?></td>
        <td><a class="btn btn--ghost btn--small" href="courses.php?id=<?= (int)$c['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<section class="panel">
  <h2>Academy details</h2>
  <form method="post" class="grid-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="academy">
    <?php foreach ($academyFields as $k => $f): ?>
      <label class="<?= e($f[1]) ?>"><?= e($f[0]) ?>
        <?php if (($f[2] ?? '') === 'textarea'): ?><textarea name="<?= e($k) ?>" rows="4"><?= e(setting($k)) ?></textarea>
        <?php else: ?><input name="<?= e($k) ?>" value="<?= e(setting($k)) ?>"><?php endif; ?>
      </label>
    <?php endforeach; ?>
    <div class="span-4"><button class="btn btn--navy" type="submit">Save academy details</button></div>
  </form>
</section>
<?php admin_footer(); ?>
