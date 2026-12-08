<?php
/** Photos & videos (spec §12): every published item from Admin → Photos & videos, in the admin's order. */
require __DIR__ . '/includes/functions.php';

$items = media_items();
$pageTitle = t('media.title');
$active = 'gallery';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain section--mist">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('media.title')]]) ?>
    <h1><?= e(t('media.title')) ?></h1>
    <p class="lead"><?= e(t('media.lead')) ?></p>
  </div>
</header>
<section class="section">
  <div class="wrap">
    <?php if (!$items): ?>
      <div class="card empty-card"><p><?= e(t('media.none')) ?></p></div>
    <?php else: ?>
      <ul class="media-grid" role="list">
        <?php foreach ($items as $m) echo media_tile($m); ?>
      </ul>
      <?= media_lightbox() ?>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
