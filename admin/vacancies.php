<?php
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM vacancies WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch() ?: null;
    if (!$row) { flash('error', 'Vacancy not found.'); redirect('vacancies.php'); }
}

if (is_post()) {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        $pdo->prepare('DELETE FROM vacancies WHERE id = ?')->execute([$id]);
        flash('success', 'Vacancy deleted.');
        redirect('vacancies.php');
    }
    $title = trim((string)($_POST['title'] ?? ''));
    $closing = (string)($_POST['closing_date'] ?? '');
    if ($title === '') { flash('error', 'Enter a job title.'); redirect($id ? "vacancies.php?id=$id" : 'vacancies.php?new=1'); }
    if ($closing !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $closing)) $closing = '';
    $vals = [$title, trim((string)$_POST['department']), trim((string)$_POST['job_type']), $closing ?: null, trim((string)$_POST['description']), empty($_POST['active']) ? 0 : 1];
    if ($row) $pdo->prepare('UPDATE vacancies SET title=?, department=?, job_type=?, closing_date=?, description=?, active=? WHERE id=?')->execute([...$vals, $id]);
    else $pdo->prepare('INSERT INTO vacancies (title, department, job_type, closing_date, description, active, created_at) VALUES (?,?,?,?,?,?,?)')->execute([...$vals, date('Y-m-d H:i:s')]);
    flash('success', 'Vacancy saved.');
    redirect('vacancies.php');
}

if ($row || isset($_GET['new'])) {
    admin_header($row ? 'Edit vacancy' : 'Add a vacancy', 'vacancies');
    ?>
    <p><a href="vacancies.php">All vacancies</a></p>
    <form method="post" class="panel grid-form">
      <?= csrf_field() ?><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <label class="span-2">Job title <input name="title" value="<?= e($row['title'] ?? '') ?>" required placeholder="Staff nurse"></label>
      <label>Department <input name="department" value="<?= e($row['department'] ?? '') ?>" placeholder="Nursing"></label>
      <label>Type <input name="job_type" value="<?= e($row['job_type'] ?? 'Full time') ?>" list="job-types"></label>
      <datalist id="job-types"><option value="Full time"><option value="Part time"><option value="Contract"><option value="Visiting"></datalist>
      <label>Closing date <span class="help">(the job hides after this day)</span><input type="date" name="closing_date" value="<?= e($row['closing_date'] ?? '') ?>"></label>
      <label class="span-4">Description, duties and requirements <span class="help">(leave an empty line between paragraphs)</span><textarea name="description" class="tall"><?= e($row['description'] ?? '') ?></textarea></label>
      <label class="check span-4"><input type="checkbox" name="active" value="1"<?= ($row['active'] ?? 1) ? ' checked' : '' ?>> Show on the Careers page</label>
      <div class="span-4"><button class="btn btn--red" type="submit">Save vacancy</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this vacancy?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete vacancy</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = $pdo->query('SELECT * FROM vacancies ORDER BY created_at DESC')->fetchAll();
admin_header('Careers: vacancies', 'vacancies');
?>
<p><a class="btn btn--red" href="vacancies.php?new=1">Add a vacancy</a> <a class="btn btn--ghost" href="../careers.php" target="_blank" rel="noopener">View page</a></p>
<section class="panel">
  <p class="muted">Applications (with CVs) arrive in the <a href="inbox.php?kind=job">Inbox</a>. With no open vacancies, the Careers page still takes applications for the talent pool.</p>
  <?php if (!$list): ?><p class="muted">No vacancies yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Job</th><th>Department</th><th>Closes</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $v): $closed = $v['closing_date'] && $v['closing_date'] < date('Y-m-d'); ?>
      <tr class="<?= $v['active'] && !$closed ? '' : 'is-muted' ?>">
        <td data-label="Job"><strong><a href="vacancies.php?id=<?= (int)$v['id'] ?>"><?= e($v['title']) ?></a></strong><br><small class="muted"><?= e($v['job_type']) ?></small></td>
        <td data-label="Department"><?= e($v['department']) ?></td>
        <td data-label="Closes" class="nowrap"><?= $v['closing_date'] ? e(fmt_date($v['closing_date'], 'j M Y')) : 'Open' ?></td>
        <td data-label="Status"><?= !$v['active'] ? 'Hidden' : ($closed ? 'Closed' : 'Open') ?></td>
        <td><a class="btn btn--ghost btn--small" href="vacancies.php?id=<?= (int)$v['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
