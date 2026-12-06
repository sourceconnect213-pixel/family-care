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
    if (!$row) { flash('error', 'Package not found.'); redirect('packages.php'); }
}

if (is_post()) {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        $pdo->prepare('DELETE FROM packages WHERE id = ?')->execute([$id]);
        flash('success', 'Package deleted.');
        redirect('packages.php');
    }
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') { flash('error', 'Enter a package name.'); redirect($id ? "packages.php?id=$id" : 'packages.php?new=1'); }
    $vals = [$name, max(0, (float)($_POST['price'] ?? 0)), trim((string)$_POST['tests']), trim((string)$_POST['note']), (int)($_POST['sort_order'] ?? 0), empty($_POST['active']) ? 0 : 1];
    if ($row) $pdo->prepare('UPDATE packages SET name=?, price=?, tests=?, note=?, sort_order=?, active=? WHERE id=?')->execute([...$vals, $id]);
    else $pdo->prepare('INSERT INTO packages (name, price, tests, note, sort_order, active) VALUES (?,?,?,?,?,?)')->execute($vals);
    flash('success', 'Package saved.');
    redirect('packages.php');
}

if ($row || isset($_GET['new'])) {
    admin_header($row ? 'Edit package' : 'Add a health check package', 'packages');
    ?>
    <p><a href="packages.php">All packages</a></p>
    <form method="post" class="panel grid-form">
      <?= csrf_field() ?><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <label class="span-2">Package name <input name="name" value="<?= e($row['name'] ?? '') ?>" required></label>
      <label>Price (Rs.) <input type="number" name="price" min="0" step="50" value="<?= e($row['price'] ?? '0') ?>"></label>
      <label>Order <input type="number" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>"></label>
      <label class="span-2">Tests included <span class="help">(one per line)</span><textarea name="tests" class="tall"><?= e($row['tests'] ?? '') ?></textarea></label>
      <label class="span-2">Note for patients <span class="help">(for example, fasting)</span><textarea name="note" rows="4"><?= e($row['note'] ?? '') ?></textarea></label>
      <label class="check span-4"><input type="checkbox" name="active" value="1"<?= ($row['active'] ?? 1) ? ' checked' : '' ?>> Show on the website</label>
      <div class="span-4"><button class="btn btn--red" type="submit">Save package</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this package?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete package</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = $pdo->query('SELECT * FROM packages ORDER BY sort_order, price')->fetchAll();
admin_header('Health check packages', 'packages');
?>
<p><a class="btn btn--red" href="packages.php?new=1">Add a package</a> <a class="btn btn--ghost" href="../health-checks.php" target="_blank" rel="noopener">View page</a></p>
<section class="panel">
  <p class="muted">Patients see these on the Health checks page and can send a request. Requests arrive in the <a href="inbox.php?kind=health_check">Inbox</a>.</p>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Package</th><th>Price</th><th>Tests</th><th>On website</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $p): ?>
      <tr class="<?= $p['active'] ? '' : 'is-muted' ?>">
        <td data-label="Package"><strong><a href="packages.php?id=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a></strong></td>
        <td data-label="Price" class="nowrap"><?= e(money($p['price'])) ?></td>
        <td data-label="Tests"><?= count(lines($p['tests'])) ?></td>
        <td data-label="On website"><?= $p['active'] ? 'Shown' : 'Hidden' ?></td>
        <td><a class="btn btn--ghost btn--small" href="packages.php?id=<?= (int)$p['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php admin_footer(); ?>
