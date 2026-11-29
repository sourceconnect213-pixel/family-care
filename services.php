<?php
require __DIR__ . '/includes/functions.php';

$specs = specialties_in_use();
$general = services();

$pageTitle = 'Services';
$active = 'services';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
  <div class="wrap">
    <?= breadcrumbs([['Home', 'index.php'], ['Services']]) ?>
    <h1>Our services</h1>
    <p class="lead">Specialist channelling, tests, emergency care and more, under one roof in <?= e(setting('hospital_town')) ?>.</p>
  </div>
</section>
<section class="section">
  <div class="wrap">
    <h2 class="section__title">Medical &amp; surgical services</h2>
    <ul class="spec-list">
      <?php foreach ($specs as $s): $n = (int)$s['doctor_count']; ?>
        <li>
          <a href="specialty.php?id=<?= (int)$s['id'] ?>">
            <strong><?= e($s['name']) ?></strong>
            <span><?= e($s['description']) ?></span>
            <em><?= $n . ' ' . ($n === 1 ? 'doctor' : 'doctors') ?></em>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<section class="section section--mist">
  <div class="wrap">
    <h2 class="section__title">General services</h2>
    <p><a class="btn btn--navy" href="health-checks.php">See health check packages</a></p>
    <ul class="spec-list spec-list--plain">
      <?php foreach ($general as $s): ?>
        <li id="service-<?= (int)$s['id'] ?>"><div><strong><?= e($s['name']) ?></strong><span><?= e($s['description']) ?></span></div></li>
      <?php endforeach; ?>
    </ul>
    <p class="services-call">Questions about a service? Call <a href="<?= e(tel(setting('phone'))) ?>"><?= e(setting('phone')) ?></a>.</p>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
