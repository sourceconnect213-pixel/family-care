<?php
require __DIR__ . '/_layout.php';
require_main();
$pdo = db();
$en = i18n_catalog('en');
$fileSi = i18n_catalog('si');

if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $key = (string)($_POST['tkey'] ?? '');
    $back = 'translations.php?' . http_build_query(array_filter([
        'q' => trim((string)($_POST['q'] ?? '')),
        'unreviewed' => !empty($_POST['unreviewed']) ? '1' : '',
    ])) . '#k-' . rawurlencode(str_replace('.', '-', $key));
    if (!isset($en[$key])) {
        flash('error', 'That text does not exist. Reload the page and try again.');
        redirect($back);
    }
    $now = date('Y-m-d H:i:s');
    if ($action === 'save') {
        $si = trim(str_replace("\r\n", "\n", (string)($_POST['si'] ?? '')));
        $si = mb_substr($si, 0, 2000);
        // {name} parts are replaced by real values (the hospital's name, a count): a Sinhala text without one would
        // show the page without that value, so it is refused (an empty value is fine: the English text is used)
        preg_match_all('/\{[a-z_]+\}/', $en[$key], $m);
        $lost = array_values(array_filter(array_unique($m[0]), fn($p) => !str_contains($si, $p)));
        if ($si !== '' && $lost) {
            flash('error', 'Not saved: the Sinhala text for ' . $key . ' must keep ' . implode(', ', $lost)
                . ' exactly as in the English text (it is replaced by the real value on the website). Add '
                . (count($lost) === 1 ? 'it' : 'them') . ' and save again.');
            redirect($back);
        }
        // Only the Sinhala text changes here: an English text changed in the visual editor stays
        i18n_save_override($pdo, $key, 'si', $si, $now);
        flash('success', 'Saved ' . $key . '.');
    } elseif ($action === 'review') {
        i18n_mark_reviewed($pdo, $key, $now);
        flash('success', 'Marked ' . $key . ' as reviewed.');
    } elseif ($action === 'reset') {
        // Back to the file's Sinhala text; an English text changed in the visual editor stays
        $st = $pdo->prepare('SELECT en FROM translations WHERE tkey = ?');
        $st->execute([$key]);
        if (trim((string)$st->fetchColumn()) !== '') i18n_save_override($pdo, $key, 'si', '', $now);
        else $pdo->prepare('DELETE FROM translations WHERE tkey = ?')->execute([$key]);
        flash('success', 'Reset ' . $key . ' to the default text.');
    }
    redirect($back);
}

$rows = [];
foreach ($pdo->query('SELECT tkey, si, reviewed FROM translations') as $r) $rows[$r['tkey']] = $r;

$q = trim((string)($_GET['q'] ?? ''));
$onlyNew = !empty($_GET['unreviewed']);
$total = count($en);
$done = 0;
$list = [];
foreach ($en as $key => $english) {
    $row = $rows[$key] ?? null;
    $default = (string)($fileSi[$key] ?? '');
    $current = ($row && $row['si'] !== null && trim((string)$row['si']) !== '') ? (string)$row['si'] : $default;
    $reviewed = $row && (int)$row['reviewed'] === 1;
    if ($reviewed) $done++;
    $status = !$reviewed ? 'Not reviewed' : ($current !== $default ? 'Changed' : 'Reviewed');
    if ($onlyNew && $reviewed) continue;
    if ($q !== '' && mb_stripos($key . "\n" . $english . "\n" . $current, $q) === false) continue;
    $list[] = compact('key', 'english', 'current', 'status');
}

admin_header('Translations', 'translations');
?>
<section class="panel">
  <p><strong><?= (int)$done ?> of <?= (int)$total ?> texts reviewed</strong></p>
  <p class="muted">Every public text on the website is listed here. Sinhala text you save replaces the text that came with the site, straight away. Use "Mark as reviewed" when the Sinhala is already right, and "Reset to default" to go back to the original wording. Use <code>{name}</code>-style words exactly as they are; they are filled in by the site.</p>
  <form method="get" class="filters">
    <label>Search by key, English or Sinhala <input type="search" name="q" value="<?= e($q) ?>"></label>
    <label class="check"><input type="checkbox" name="unreviewed" value="1"<?= $onlyNew ? ' checked' : '' ?>> Not reviewed only</label>
    <div class="filters__btns"><button class="btn btn--navy" type="submit">Search</button><a class="btn btn--ghost" href="translations.php">Clear</a></div>
  </form>
  <p class="muted">Showing <?= count($list) ?> of <?= (int)$total ?> texts.</p>
  <div class="table-scroll">
  <table class="table table--stack table--form">
    <thead><tr><th>Key</th><th>English</th><th>Sinhala</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $i => $it): $fid = 'tr' . $i; ?>
      <tr id="k-<?= e(str_replace('.', '-', $it['key'])) ?>">
        <td data-label="Key"><code><?= e($it['key']) ?></code></td>
        <td data-label="English"><?= e($it['english']) ?></td>
        <td data-label="Sinhala">
          <form id="<?= $fid ?>" method="post" class="inline">
            <?= csrf_field() ?><input type="hidden" name="tkey" value="<?= e($it['key']) ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="unreviewed" value="<?= $onlyNew ? '1' : '' ?>">
            <textarea name="si" lang="si" rows="2" aria-label="Sinhala text for <?= e($it['key']) ?>"><?= e($it['current']) ?></textarea>
          </form>
        </td>
        <td data-label="Status"><span class="badge badge--<?= $it['status'] === 'Not reviewed' ? 'arrived' : ($it['status'] === 'Changed' ? 'booked' : 'completed') ?>"><?= e($it['status']) ?></span></td>
        <td class="nowrap">
          <button form="<?= $fid ?>" name="action" value="save" class="btn btn--navy btn--small">Save</button>
          <button form="<?= $fid ?>" name="action" value="review" class="btn btn--ghost btn--small" formnovalidate>Mark as reviewed</button>
          <button form="<?= $fid ?>" name="action" value="reset" class="btn btn--danger btn--small" onclick="return confirm('Reset this text to the default?')">Reset to default</button>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="5" class="muted">No texts match.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php admin_footer(); ?>
