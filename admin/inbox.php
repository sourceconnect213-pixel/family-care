<?php
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();

if (is_post()) {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM enquiries WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if ($row && ($_POST['action'] ?? '') === 'status' && isset(ENQUIRY_STATUSES[$_POST['status'] ?? ''])) {
        $pdo->prepare('UPDATE enquiries SET status = ? WHERE id = ?')->execute([$_POST['status'], $id]);
        flash('success', 'Marked ' . strtolower(ENQUIRY_STATUSES[$_POST['status']]) . '.');
        redirect('inbox.php?id=' . $id);
    }
    if ($row && ($_POST['action'] ?? '') === 'delete') {
        if ($row['attachment']) @unlink(PRIVATE_UPLOAD_DIR . '/' . basename($row['attachment']));
        $pdo->prepare('DELETE FROM enquiries WHERE id = ?')->execute([$id]);
        flash('success', 'Message deleted.');
    }
    redirect('inbox.php');
}

/* ---- one message ---- */
if (isset($_GET['id'])) {
    $st = $pdo->prepare('SELECT * FROM enquiries WHERE id = ?');
    $st->execute([(int)$_GET['id']]);
    $m = $st->fetch();
    if (!$m) { flash('error', 'Message not found.'); redirect('inbox.php'); }
    admin_header(ENQUIRY_KINDS[$m['kind']] ?? 'Message', 'inbox');
    ?>
    <p><a href="inbox.php">Back to inbox</a></p>
    <section class="panel">
      <div class="panel__head">
        <h2><?= e($m['name']) ?></h2>
        <span class="badge badge--<?= e($m['status']) ?>"><?= e(ENQUIRY_STATUSES[$m['status']] ?? $m['status']) ?></span>
      </div>
      <dl class="facts">
        <dt>Type</dt><dd><?= e(ENQUIRY_KINDS[$m['kind']] ?? $m['kind']) ?></dd>
        <?php if ($m['ref_title']): ?><dt>About</dt><dd><?= e($m['ref_title']) ?></dd><?php endif; ?>
        <dt>Phone</dt><dd><a href="tel:<?= e($m['phone']) ?>"><?= e($m['phone']) ?></a></dd>
        <?php if ($m['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></dd><?php endif; ?>
        <?php if ($m['subject']): ?><dt>Subject</dt><dd><?= e($m['subject']) ?></dd><?php endif; ?>
        <dt>Received</dt><dd><?= e(fmt_date($m['created_at'], 'l, j F Y, g.i a')) ?></dd>
        <?php if ($m['attachment']): ?><dt>CV</dt><dd><a href="download.php?id=<?= (int)$m['id'] ?>"><?= e($m['attachment_name'] ?: 'Download file') ?></a></dd><?php endif; ?>
      </dl>
      <?php if ($m['message']): ?><pre class="msg"><?= e($m['message']) ?></pre><?php else: ?><p class="muted">No message written.</p><?php endif; ?>
    </section>
    <section class="panel">
      <h2>Status</h2>
      <div class="status-buttons">
        <?php foreach (ENQUIRY_STATUSES as $k => $l): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= e($k) ?>">
            <button class="btn btn--ghost<?= $m['status'] === $k ? ' is-current' : '' ?>" type="submit"><?= e($l) ?></button></form>
        <?php endforeach; ?>
        <form method="post" class="inline" onsubmit="return confirm('Delete this message<?= $m['attachment'] ? ' and its CV' : '' ?>?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="delete">
          <button class="btn btn--danger" type="submit">Delete</button></form>
      </div>
    </section>
    <?php
    admin_footer();
    exit;
}

/* ---- list ---- */
$kind = (string)($_GET['kind'] ?? '');
$status = (string)($_GET['status'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$where = ['1=1']; $args = [];
if (isset(ENQUIRY_KINDS[$kind])) { $where[] = 'kind = ?'; $args[] = $kind; }
if (isset(ENQUIRY_STATUSES[$status])) { $where[] = 'status = ?'; $args[] = $status; }
elseif ($status === '') { $where[] = "status <> 'done'"; }
if ($q !== '') { $where[] = '(name LIKE ? OR phone LIKE ? OR email LIKE ? OR message LIKE ? OR ref_title LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%"); }
$st = $pdo->prepare('SELECT * FROM enquiries WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT 500');
$st->execute($args);
$rows = $st->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inbox-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Received', 'Type', 'About', 'Name', 'Phone', 'Email', 'Subject', 'Message', 'Status']);
    $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v;
    foreach ($rows as $r) fputcsv($out, array_map($safe, [$r['created_at'], ENQUIRY_KINDS[$r['kind']] ?? $r['kind'], $r['ref_title'], $r['name'], $r['phone'], $r['email'], $r['subject'], $r['message'], ENQUIRY_STATUSES[$r['status']] ?? $r['status']]));
    exit;
}

admin_header('Inbox', 'inbox');
?>
<form class="filters" method="get">
  <label>Type
    <select name="kind"><option value="">All types</option>
      <?php foreach (ENQUIRY_KINDS as $k => $l): ?><option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Status
    <select name="status">
      <option value="">New and in progress</option>
      <?php foreach (ENQUIRY_STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Search <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, phone, email or text"></label>
  <div class="filters__btns"><button class="btn btn--navy" type="submit">Filter</button></div>
</form>
<section class="panel">
  <div class="panel__head">
    <h2><?= count($rows) ?> <?= count($rows) === 1 ? 'message' : 'messages' ?></h2>
    <a class="btn btn--ghost btn--small" href="?<?= e(http_build_query(['kind' => $kind, 'status' => $status, 'q' => $q, 'export' => 'csv'])) ?>">Download CSV</a>
  </div>
  <?php if (!$rows): ?>
    <p class="muted">Nothing here. Messages from the contact, health check, careers and <?= e(setting('academy_short')) ?> forms appear in this inbox.</p>
  <?php else: ?>
  <div class="table-scroll">
  <table class="table table--stack">
    <thead><tr><th>Received</th><th>Type</th><th>From</th><th>About</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Received" class="nowrap"><?= e(fmt_date($r['created_at'], 'j M, g.i a')) ?></td>
        <td data-label="Type"><span class="kind"><?= e(ENQUIRY_KINDS[$r['kind']] ?? $r['kind']) ?></span></td>
        <td data-label="From"><strong><a href="inbox.php?id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a></strong><br><small class="muted"><?= e($r['phone']) ?></small></td>
        <td data-label="About"><?= e($r['ref_title'] ?: ($r['subject'] ?: mb_strimwidth((string)$r['message'], 0, 60, '…'))) ?><?= $r['attachment'] ? ' <span class="chip">CV</span>' : '' ?></td>
        <td data-label="Status"><span class="badge badge--<?= e($r['status']) ?>"><?= e(ENQUIRY_STATUSES[$r['status']] ?? $r['status']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
