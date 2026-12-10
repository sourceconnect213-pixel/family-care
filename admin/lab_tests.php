<?php
/** Lab test prices: the list reception ticks from when making a lab invoice. The lab and the main admin keep it. */
require __DIR__ . '/_layout.php';
$me = require_admin();
if (!in_array($me['role'], ['lab', 'main', 'dev'], true)) { flash('error', 'Only the lab or the main admin can change lab test prices.'); redirect('lab_orders.php'); }
$pdo = db();
if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'save') {
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 200));
        $price = str_replace(',', '', trim((string)($_POST['price'] ?? '')));
        if ($name === '') flash('error', 'Enter the test name.');
        elseif (!is_numeric($price) || (float)$price < 0) flash('error', 'Enter the price in rupees, for example 1500.');
        elseif (array_filter(lab_tests(false), fn($t) => (int)$t['id'] !== $id && mb_strtolower(trim($t['name'])) === mb_strtolower($name))) {
            // Two tests with one name would leave reception guessing which price to tick
            flash('error', '"' . $name . '" is already in the list. Change its price there instead of adding it again.');
        } else {
            $args = [$name, round((float)$price, 2), empty($_POST['active']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0)];
            if ($id) $pdo->prepare('UPDATE lab_tests SET name = ?, price = ?, active = ?, sort_order = ? WHERE id = ?')->execute([...$args, $id]);
            else $pdo->prepare('INSERT INTO lab_tests (name, price, active, sort_order) VALUES (?,?,?,?)')->execute($args);
            flash('success', 'Lab test saved.');
        }
    } elseif ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM lab_tests WHERE id = ?')->execute([$id]);
        flash('success', 'Lab test removed. Invoices already made keep their price.');
    }
    redirect('lab_tests.php');
}
$tests = lab_tests(false);
$edit = null;
foreach ($tests as $t) if ((int)$t['id'] === (int)($_GET['edit'] ?? 0)) $edit = $t;
admin_header('Lab test prices', 'lab_tests');
?>
<section class="panel">
  <h2><?= $edit ? 'Edit ' . e($edit['name']) : 'Add a lab test' ?></h2>
  <form method="post" class="grid-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <label class="span-2">Test name <input name="name" required maxlength="200" value="<?= e($edit['name'] ?? '') ?>" placeholder="Full blood count (FBC)"></label>
    <label>Price (Rs.) <input name="price" inputmode="decimal" required value="<?= e(isset($edit['price']) ? (string)(float)$edit['price'] : '') ?>"></label>
    <label>Order <input name="sort_order" type="number" value="<?= (int)($edit['sort_order'] ?? 0) ?>"></label>
    <label class="check"><input type="checkbox" name="active" value="1"<?= ($edit['active'] ?? 1) ? ' checked' : '' ?>> In use</label>
    <div><button class="btn btn--navy" type="submit">Save test</button><?php if ($edit): ?> <a href="lab_tests.php">Cancel</a><?php endif; ?></div>
  </form>
</section>
<section class="panel">
  <h2><?= count($tests) ?> lab tests</h2>
  <?php if (!$tests): ?><p class="muted">No tests yet. Add the tests the lab does, with their prices.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Test</th><th>Price</th><th>In use</th><th></th></tr></thead>
    <tbody><?php foreach ($tests as $t): ?>
      <tr class="<?= $t['active'] ? '' : 'is-muted' ?>"><td data-label="Test"><strong><?= e($t['name']) ?></strong></td><td data-label="Price"><?= e(money($t['price'])) ?></td><td data-label="In use"><?= $t['active'] ? 'Yes' : 'No' ?></td>
        <td data-label=""><div class="row-gap"><a class="btn btn--ghost btn--small" href="lab_tests.php?edit=<?= (int)$t['id'] ?>">Edit</a>
          <form method="post" class="inline" onsubmit="return confirm('Remove this test?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="linkish" type="submit">Remove</button></form></div></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
