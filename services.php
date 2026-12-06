<?php
/**
 * Services: every department that has doctors (cards that link to the department page), then the general services.
 * Server-rendered links only, so it works without JavaScript.
 */
require __DIR__ . '/includes/functions.php';

$specs = specialties_in_use();
$general = services();
$phone = setting('phone');

$pageTitle = t('services.title');
$active = 'services';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.services')]]) ?>
    <h1><?= e(t('services.title')) ?></h1>
    <p class="lead"><?= e(t('services.lead', ['town' => setting('hospital_town')])) ?></p>
  </div>
</header>

<section class="section" aria-labelledby="svc-medical">
  <div class="wrap">
    <h2 id="svc-medical"><?= e(t('services.medical')) ?></h2>
    <ul class="svc-grid" data-reveal>
      <?php foreach ($specs as $s): $n = (int)$s['doctor_count']; ?>
        <li class="card svc-card">
          <h3 class="svc-card__title"><a href="<?= e(base_url('specialty.php?id=' . (int)$s['id'])) ?>"><?= e(spec_name($s)) ?></a></h3>
          <?php if (trim((string)$s['description']) !== ''): ?><p class="svc-card__text"><?= e($s['description']) ?></p><?php endif; ?>
          <p class="svc-card__count"><?= icon('chevron') ?><?= e(tn('doctors.count', $n)) ?></p>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<section class="section section--wash" aria-labelledby="svc-general">
  <div class="wrap">
    <h2 id="svc-general"><?= e(t('services.general')) ?></h2>
    <p><a class="btn btn--ink" href="<?= e(base_url('health-checks.php')) ?>"><?= e(t('home.checks_link')) ?></a></p>
    <ul class="svc-list">
      <?php foreach ($general as $s): ?>
        <li id="service-<?= (int)$s['id'] ?>">
          <strong><?= e($s['name']) ?></strong>
          <?php if (trim((string)$s['description']) !== ''): ?><span><?= e($s['description']) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="svc-call"><?= e(t('services.questions')) ?> <a href="<?= e(tel($phone)) ?>"><?= e($phone) ?></a></p>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
