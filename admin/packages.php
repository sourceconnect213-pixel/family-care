<?php
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM packages WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch() ?: null;
    if (!$row) { flash('error', 'Health check not found.'); redirect('packages.php'); }
}

if (is_post()) {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        $pdo->prepare('DELETE FROM packages WHERE id = ?')->execute([$id]);
        flash('success', 'Health check deleted.');
        redirect('packages.php');
    }
    $back = $id ? "packages.php?id=$id" : 'packages.php?new=1';
    $name = trim((string)($_POST['name'] ?? ''));
    $price = trim((string)($_POST['price'] ?? ''));
    $hours = trim((string)($_POST['report_hours'] ?? ''));
    $tag = trim((string)($_POST['tag'] ?? ''));
    if ($name === '') { flash('error', 'Enter a name.'); redirect($back); }
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $price)) { flash('error', 'The price must be a number, 0 or more.'); redirect($back); }
    if ($hours !== '' && (!ctype_digit($hours) || (int)$hours < 1 || (int)$hours > 720)) { flash('error', 'Report time must be empty or 1 to 720 hours.'); redirect($back); }
    if ($tag !== '' && !in_array($tag, PACKAGE_TAGS, true)) { flash('error', 'Choose a tag from the list.'); redirect($back); }
    $vals = [$name, (float)$price, trim((string)($_POST['tests'] ?? '')), trim((string)($_POST['note'] ?? '')), $hours === '' ? null : (int)$hours,
             $tag === '' ? null : $tag, (int)($_POST['sort_order'] ?? 0), empty($_POST['active']) ? 0 : 1];
    if ($row) $pdo->prepare('UPDATE packages SET name=?, price=?, tests=?, note=?, report_hours=?, tag=?, sort_order=?, active=? WHERE id=?')->execute([...$vals, $id]);
    else $pdo->prepare('INSERT INTO packages (name, price, tests, note, report_hours, tag, sort_order, active) VALUES (?,?,?,?,?,?,?,?)')->execute($vals);
    flash('success', 'Health check saved.');
    redirect('packages.php');
}

if ($row || isset($_GET['new'])) {
    admin_header($row ? 'Edit health check' : 'Add a health check', 'packages');
    ?>
    <p><a href="packages.php">All health checks</a></p>
    <form method="post" class="panel grid-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <label class="span-2">Name <input name="name" value="<?= e($row['name'] ?? '') ?>" required placeholder="Full Body Check"></label>
      <label>Price (Rs.) <input type="number" name="price" min="0" step="0.01" value="<?= e($row['price'] ?? '0') ?>" required></label>
      <label>Report ready in (hours) <span class="help">(empty hides the badge)</span><input type="number" name="report_hours" min="1" max="720" value="<?= e($row['report_hours'] ?? '') ?>"></label>
      <label>Need <select name="tag"><option value="">None</option>
        <?php foreach (PACKAGE_TAGS as $t): ?><option value="<?= e($t) ?>"<?= ($row['tag'] ?? '') === $t ? ' selected' : '' ?>><?= e(t("health.tag_$t")) ?></option><?php endforeach; ?>
      </select></label>
      <label>Order <input type="number" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>"></label>
      <label class="span-4">Tests included <span class="help">(one per line)</span><textarea name="tests" class="tall"><?= e($row['tests'] ?? '') ?></textarea></label>
      <label class="span-4">Note <input name="note" value="<?= e($row['note'] ?? '') ?>" placeholder="Fasting for 10 hours before the test."></label>
      <label class="check span-4"><input type="checkbox" name="active" value="1"<?= ($row['active'] ?? 1) ? ' checked' : '' ?>> Show on the Health checks page</label>
      <div class="span-4"><button class="btn btn--red" type="submit">Save health check</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this health check?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete health check</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = health_packages('', '', false);
admin_header('Health checks', 'packages');
?>
<p><a class="btn btn--red" href="packages.php?new=1">Add a health check</a> <a class="btn btn--ghost" href="../health-checks.php" target="_blank" rel="noopener">View page</a></p>
<section class="panel">
  <?php if (!$list): ?><p class="muted">No health checks yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Name</th><th>Price</th><th>Tests</th><th>Report</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $p): ?>
      <tr class="<?= $p['active'] ? '' : 'is-muted' ?>">
        <td data-label="Name"><strong><a href="packages.php?id=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a></strong><?= $p['tag'] ? '<br><small class="muted">' . e(t('health.tag_' . $p['tag'])) . '</small>' : '' ?></td>
        <td data-label="Price" class="nowrap"><?= e(fmt_price((float)$p['price'])) ?></td>
        <td data-label="Tests"><?= count(package_tests($p)) ?></td>
        <td data-label="Report"><?= $p['report_hours'] ? (int)$p['report_hours'] . ' h' : '-' ?></td>
        <td data-label="Status"><?= $p['active'] ? 'Shown' : 'Hidden' ?></td>
        <td><a class="btn btn--ghost btn--small" href="packages.php?id=<?= (int)$p['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
