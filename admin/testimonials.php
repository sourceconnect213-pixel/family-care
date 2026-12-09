<?php
/** Patient reviews for the home page slider ("What our patients say"). Only real reviews, with the patient's permission. */
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM testimonials WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch() ?: null;
    if (!$row) { flash('error', 'Review not found.'); redirect('testimonials.php'); }
}

if (is_post()) {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        $pdo->prepare('DELETE FROM testimonials WHERE id = ?')->execute([$id]);
        flash('success', 'Review deleted.');
        redirect('testimonials.php');
    }
    $back = $id ? "testimonials.php?id=$id" : 'testimonials.php?new=1';
    $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
    $quote = trim(mb_substr((string)($_POST['quote'] ?? ''), 0, 600));
    $lang = in_array($_POST['lang'] ?? '', ['', 'en', 'si'], true) ? (string)$_POST['lang'] : '';
    $doctorId = (int)($_POST['doctor_id'] ?? 0);
    if ($name === '' || $quote === '') { flash('error', 'Enter the patient\'s name (or initials) and what they said.'); redirect($back); }
    if ($doctorId && !get_doctor($doctorId, false)) $doctorId = 0;
    $vals = [$name, trim(mb_substr((string)($_POST['detail'] ?? ''), 0, 120)) ?: null, $quote, $lang, $doctorId ?: null,
             empty($_POST['active']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0)];
    if ($row) $pdo->prepare('UPDATE testimonials SET name=?, detail=?, quote=?, lang=?, doctor_id=?, active=?, sort_order=? WHERE id=?')->execute([...$vals, $id]);
    else $pdo->prepare('INSERT INTO testimonials (name, detail, quote, lang, doctor_id, active, sort_order, created_at) VALUES (?,?,?,?,?,?,?,?)')->execute([...$vals, date('Y-m-d H:i:s')]);
    flash('success', 'Review saved.');
    redirect('testimonials.php');
}

if ($row || isset($_GET['new'])) {
    admin_header($row ? 'Edit review' : 'Add a patient review', 'testimonials');
    ?>
    <p><a href="testimonials.php">All reviews</a></p>
    <form method="post" class="panel grid-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <label class="span-2">Patient's name or initials <input name="name" maxlength="120" value="<?= e($row['name'] ?? '') ?>" required placeholder="K. Perera"></label>
      <label class="span-2">Detail <span class="help">(optional: town or treatment)</span><input name="detail" maxlength="120" value="<?= e($row['detail'] ?? '') ?>" placeholder="Kelaniya"></label>
      <label class="span-4">What they said <textarea name="quote" rows="4" maxlength="600" required><?= e($row['quote'] ?? '') ?></textarea></label>
      <label>Language <select name="lang">
        <?php foreach (['' => 'Show in both languages', 'en' => 'English site only', 'si' => 'Sinhala site only'] as $v => $l): ?><option value="<?= $v ?>"<?= ($row['lang'] ?? '') === $v ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></label>
      <label class="span-2">About a doctor <span class="help">(optional: also shown on that doctor's page)</span><select name="doctor_id"><option value="">No doctor</option>
        <?php foreach (doctors() as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($row['doctor_id'] ?? 0) === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Order <input type="number" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>"></label>
      <label class="check span-4"><input type="checkbox" name="active" value="1"<?= ($row['active'] ?? 1) ? ' checked' : '' ?>> Show on the website</label>
      <p class="span-4 muted">Add only real reviews, with the patient's permission. Never put medical details or full names without consent.</p>
      <div class="span-4"><button class="btn btn--red" type="submit">Save review</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this review?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete review</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = $pdo->query('SELECT t.*, d.name AS doctor_name FROM testimonials t LEFT JOIN doctors d ON d.id = t.doctor_id ORDER BY t.sort_order, t.id DESC')->fetchAll();
admin_header('Patient reviews', 'testimonials');
?>
<p><a class="btn btn--red" href="testimonials.php?new=1">Add a patient review</a> <a class="btn btn--ghost" href="../index.php#reviews-title" target="_blank" rel="noopener">View on home page</a></p>
<section class="panel">
  <p class="muted">The home page shows "What our patients say" as a slider once at least one review is shown. With none, the section stays hidden.</p>
  <?php if (!$list): ?><p class="muted">No reviews yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Patient</th><th>Review</th><th>Doctor</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): ?>
      <tr class="<?= $r['active'] ? '' : 'is-muted' ?>">
        <td data-label="Patient"><strong><?= e($r['name']) ?></strong><?= $r['detail'] ? '<br><small class="muted">' . e($r['detail']) . '</small>' : '' ?></td>
        <td data-label="Review"><?= e(mb_strimwidth($r['quote'], 0, 120, '…')) ?></td>
        <td data-label="Doctor"><?= e($r['doctor_name'] ?? '-') ?></td>
        <td data-label="Status"><?= $r['active'] ? 'Shown' : 'Hidden' ?><?= $r['lang'] ? ' (' . strtoupper($r['lang']) . ' only)' : '' ?></td>
        <td><a class="btn btn--ghost btn--small" href="testimonials.php?id=<?= (int)$r['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
