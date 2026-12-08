<?php
require __DIR__ . '/includes/functions.php';

$list = posts();
$pageTitle = t('news.title');
$active = 'news';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain section--mist">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('news.title')]]) ?>
    <h1><?= e(t('news.title')) ?></h1>
    <p class="lead"><?= e(t('news.lead', ['hospital' => setting('hospital_name')])) ?></p>
  </div>
</header>
<section class="section">
  <div class="wrap">
    <?php if (!$list): ?>
      <div class="card empty-card"><p><?= e(t('news.none')) ?></p></div>
    <?php else: ?>
      <div class="post-grid">
        <?php $pcArrive = true; foreach ($list as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
