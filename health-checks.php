<?php
require __DIR__ . '/includes/functions.php';

$packages = db()->query('SELECT * FROM packages WHERE active = 1 ORDER BY sort_order, price')->fetchAll();
$byId = array_column($packages, null, 'id');
$chosen = $byId[(int)($_POST['ref'] ?? $_GET['package'] ?? 0)] ?? null;
// ref_title is stored in English for the admin Inbox
[$v, $errors] = handle_enquiry('health_check', ['ref_id' => $chosen['id'] ?? null, 'ref_title' => $chosen['name'] ?? 'Not sure yet', 'message_required' => false]);
$sent = enquiry_sent('health_check');
if (!$v['ref'] && $chosen) $v['ref'] = (string)$chosen['id'];
$phone = setting('phone');

$pageTitle = t('nav.health_checks');
$active = 'health';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.health_checks')]]) ?>
    <h1><?= e(t('hc.title')) ?></h1>
    <p class="lead"><?= e(t('home.checks_text')) ?></p>
  </div>
</header>

<section class="section">
  <div class="wrap">
    <?php if (!$packages): ?>
      <div class="card empty-card"><p><?= e(t('hc.empty', ['phone' => $phone])) ?></p></div>
    <?php else: ?>
    <ul class="packages">
      <?php foreach ($packages as $p): $tests = lines($p['tests']); ?>
        <li class="card package">
          <h2 class="package__name"><?= e($p['name']) ?></h2>
          <p class="package__price"><?= e(fmt_price((float)$p['price'])) ?></p>
          <?php if ($tests): ?>
            <ul class="package__tests"><?php foreach ($tests as $t): ?><li><?= icon('check') ?><span><?= e($t) ?></span></li><?php endforeach; ?></ul>
          <?php endif; ?>
          <?php if ($p['note']): ?><p class="package__note"><?= nl2br(e($p['note'])) ?></p><?php endif; ?>
          <a class="btn btn--ink package__cta" href="<?= e(base_url('health-checks.php?package=' . (int)$p['id'])) ?>#form-health_check"><?= e(t('hc.request_package')) ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>

<section class="section section--wash" id="form-health_check">
  <div class="wrap form-split">
    <div class="form-split__intro">
      <h2><?= e(t('hc.form_title')) ?></h2>
      <p><?= e(t('hc.form_text')) ?></p>
      <p class="muted"><?= e(t('hc.questions')) ?> <a href="<?= e(tel($phone)) ?>"><?= e($phone) ?></a></p>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status" tabindex="-1" data-focus><?= icon('check') ?><p><strong><?= e(t('hc.sent')) ?></strong> <?= e(t('hc.sent_text')) ?></p></div>
      <?php endif; ?>
      <?php enquiry_errors_summary($errors, 'health_check'); ?>
      <form class="card form-card" method="post" action="#form-health_check" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="health_check">
        <div class="field">
          <label for="f-health_check-ref"><?= e(t('hc.package')) ?></label>
          <select id="f-health_check-ref" name="ref">
            <option value=""><?= e(t('form.not_sure')) ?></option>
            <?php foreach ($packages as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $v['ref'] === (string)$p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?> (<?= e(fmt_price((float)$p['price'])) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'health_check'); ?>
        <div class="field">
          <label for="f-health_check-message"><?= e(t('hc.message')) ?></label>
          <textarea id="f-health_check-message" name="message" rows="3" maxlength="4000"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'health_check', t('hc.send')); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
