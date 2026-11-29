<?php
require __DIR__ . '/includes/functions.php';

$packages = db()->query('SELECT * FROM packages WHERE active = 1 ORDER BY sort_order, price')->fetchAll();
$byId = array_column($packages, null, 'id');
$chosen = $byId[(int)($_POST['ref'] ?? $_GET['package'] ?? 0)] ?? null;
[$v, $errors] = handle_enquiry('health_check', ['ref_id' => $chosen['id'] ?? null, 'ref_title' => $chosen['name'] ?? 'Not sure yet', 'message_required' => false]);
$sent = enquiry_sent('health_check');
if (!$v['ref'] && $chosen) $v['ref'] = (string)$chosen['id'];

$pageTitle = 'Health checks';
$active = 'health';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
  <div class="wrap">
    <?= breadcrumbs([['Home', 'index.php'], ['Health checks']]) ?>
    <h1>Health check packages</h1>
    <p class="lead">Catch problems early. Choose a package, send a request, and we'll call you to fix a date.</p>
  </div>
</section>
<section class="section">
  <div class="wrap">
    <?php if (!$packages): ?>
      <div class="empty"><p>Packages will be listed here soon. Call <?= e(setting('phone')) ?> to ask.</p></div>
    <?php else: ?>
    <div class="packages">
      <?php foreach ($packages as $p): $tests = lines($p['tests']); ?>
        <article class="package">
          <h2><?= e($p['name']) ?></h2>
          <p class="package__price"><?= e(money($p['price'])) ?></p>
          <?php if ($tests): ?>
            <ul><?php foreach ($tests as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
          <?php endif; ?>
          <?php if ($p['note']): ?><p class="package__note"><?= nl2br(e($p['note'])) ?></p><?php endif; ?>
          <a class="btn btn--red" href="health-checks.php?package=<?= (int)$p['id'] ?>#form-health_check">Request this package</a>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<section class="section section--mist" id="form-health_check">
  <div class="wrap form-split">
    <div>
      <h2 class="section__title">Request a health check</h2>
      <p>Tell us which package you'd like. We'll call you to choose a date and explain how to prepare. You pay on the day.</p>
      <p class="muted">Questions? Call <a href="<?= e(tel(setting('phone'))) ?>"><?= e(setting('phone')) ?></a>.</p>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status"><strong>Request sent.</strong> We'll call you within one working day.</div>
      <?php endif; ?>
      <form class="form card-form" method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="health_check">
        <div class="field">
          <label for="f-pkg">Package</label>
          <select id="f-pkg" name="ref">
            <option value="">Not sure yet: please advise me</option>
            <?php foreach ($packages as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $v['ref'] === (string)$p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?> (<?= e(money($p['price'])) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'health_check'); ?>
        <div class="field">
          <label for="f-hc-msg">Preferred date or anything we should know (optional)</label>
          <textarea id="f-hc-msg" name="message" rows="3" maxlength="4000"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'health_check', 'Send request'); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
