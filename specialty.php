<?php
require_once __DIR__ . '/includes/functions.php';

$spec = isset($specialtyId) ? get_specialty($specialtyId) : get_specialty((int)($_GET['id'] ?? 0));
$docs = $spec ? doctors((int)$spec['id']) : [];
if (!$spec || !$docs) {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = ['Department not found', 'We may not have doctors in this specialty right now. Call us to ask.', 'services.php', 'See all services'];
    require __DIR__ . '/includes/not_found.php';
}
$walkin = array_values(array_filter($docs, fn($d) => $d['booking_mode'] === 'walkin'));
$channel = array_values(array_filter($docs, fn($d) => $d['booking_mode'] !== 'walkin'));
$onDuty = $walkin ? array_values(array_filter(on_duty_now(), fn($r) => in_array((int)$r['schedule']['doctor_id'], array_map(fn($d) => (int)$d['id'], $walkin), true))) : [];
$roster = $walkin ? duty_roster((int)$spec['id']) : [];
$highlights = lines($spec['highlights']);
$img = site_image_url($spec['image']);
$isOpd = (int)$spec['id'] === opd_specialty_id();

$pageTitle = $spec['name'];
$active = $isOpd ? 'opd' : 'services';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero<?= $img ? ' page-hero--photo' : '' ?>"<?= $img ? ' style="--hero-img: url(\'' . e($img) . '\')"' : '' ?>>
  <div class="wrap">
    <?= breadcrumbs([['Home', 'index.php'], ['Services', 'services.php'], [$spec['name']]]) ?>
    <h1><?= e($isOpd ? 'OPD: walk-in doctors' : $spec['name']) ?></h1>
    <p class="lead"><?= e($spec['description']) ?></p>
  </div>
</section>

<?php if ($walkin): ?>
<section class="section section--tight-top">
  <div class="wrap duty-now">
    <div class="duty-now__status<?= $onDuty ? ' is-on' : '' ?>">
      <span class="duty__dot" aria-hidden="true"></span>
      <?php if ($onDuty): ?>
        <div>
          <p class="duty-now__label">Doctor on duty now</p>
          <?php foreach ($onDuty as $r): ?>
            <p class="duty-now__name"><?= e($r['schedule']['doctor_name']) ?> <small>until <?= e(fmt_time($r['schedule']['end_time'])) ?></small></p>
          <?php endforeach; ?>
        </div>
      <?php else: $next = next_duty(); ?>
        <div>
          <p class="duty-now__label">No OPD doctor on duty right now</p>
          <?php if ($next): ?><p class="duty-now__name"><?= e($next['schedule']['doctor_name']) ?> <small>from <?= e(fmt_time($next['schedule']['start_time'])) ?><?= $next['date'] !== date('Y-m-d') ? ', ' . e(fmt_date($next['date'], 'l')) : '' ?></small></p><?php endif; ?>
          <p class="duty-now__help">In an emergency call <a href="<?= e(tel(setting('emergency_phone'))) ?>"><?= e(setting('emergency_phone')) ?></a>.</p>
        </div>
      <?php endif; ?>
    </div>
    <p class="duty-now__note">No appointment needed. Come to the OPD counter<?= $spec['location'] ? ' (' . e($spec['location']) . ')' : '' ?> and you'll be seen in order.</p>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="wrap dept-layout">
    <div>
      <?php if ($spec['intro']): ?><div class="prose"><?= paragraphs($spec['intro']) ?></div><?php endif; ?>

      <?php if ($highlights): ?>
        <h2 class="section__title">What we offer</h2>
        <ul class="offer-list">
          <?php foreach ($highlights as $h): ?><li><?= e($h) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($walkin): ?>
        <h2 class="section__title">Weekly duty roster</h2>
        <div class="roster" role="table" aria-label="Doctors on duty each day">
          <?php foreach ($roster as $w => $shifts): $isToday = $w === (int)date('w'); ?>
            <div class="roster__day<?= $isToday ? ' is-today' : '' ?>" role="row">
              <span class="roster__name" role="rowheader"><?= e(WEEKDAYS[$w]) ?><?= $isToday ? ' <small>Today</small>' : '' ?></span>
              <span class="roster__shifts" role="cell">
                <?php if (!$shifts): ?><em>No OPD doctor listed. Call to check.</em><?php endif; ?>
                <?php foreach ($shifts as $s): ?>
                  <span class="shift<?= is_overnight($s) ? ' shift--night' : ((int)substr($s['start_time'], 0, 2) >= 16 ? ' shift--evening' : '') ?>">
                    <strong><?= e(session_range($s)) ?></strong><?= e($s['doctor_name']) ?>
                  </span>
                <?php endforeach; ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($channel): ?>
        <h2 class="section__title"><?= $walkin ? 'Specialists' : 'Our doctors' ?></h2>
        <div class="dept-docs">
          <?php foreach ($channel as $d): $next = next_open_session((int)$d['id']); ?>
            <article class="dept-doc">
              <?= doctor_avatar($d) ?>
              <div>
                <h3><a href="doctor.php?id=<?= (int)$d['id'] ?>"><?= e($d['name']) ?></a></h3>
                <?php if ($d['qualifications']): ?><p class="muted"><?= e($d['qualifications']) ?></p><?php endif; ?>
                <?php if ($next): ?>
                  <p class="dept-doc__next">Next: <?= e(fmt_date($next['date'], 'D j M')) ?>, <?= e(fmt_time($next['schedule']['start_time'])) ?></p>
                <?php else: ?>
                  <p class="dept-doc__next dept-doc__next--call">Call <a href="<?= e(tel(setting('phone'))) ?>"><?= e(setting('phone')) ?></a> for session times</p>
                <?php endif; ?>
              </div>
              <?php if ($next): ?>
                <a class="btn btn--red btn--small" href="book.php?schedule=<?= (int)$next['schedule']['id'] ?>&amp;date=<?= e($next['date']) ?>">Book No. <?= (int)$next['next'] ?></a>
              <?php else: ?>
                <a class="btn btn--ghost btn--small" href="doctor.php?id=<?= (int)$d['id'] ?>">View profile</a>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <aside class="contact-card">
      <h2>Contact details</h2>
      <dl>
        <div><dt>Phone</dt><dd><a href="<?= e(tel($spec['phone'] ?: setting('phone'))) ?>"><?= e($spec['phone'] ?: setting('phone')) ?></a></dd></div>
        <?php if ($spec['hours']): ?><div><dt>Hours</dt><dd><?= nl2br(e($spec['hours'])) ?></dd></div><?php endif; ?>
        <?php if ($spec['location']): ?><div><dt>Where</dt><dd><?= e($spec['location']) ?>, <?= e(setting('hospital_name')) ?></dd></div><?php endif; ?>
        <div><dt>Emergency, 24 hours</dt><dd><a href="<?= e(tel(setting('emergency_phone'))) ?>"><?= e(setting('emergency_phone')) ?></a></dd></div>
      </dl>
      <?php if ($channel): ?><a class="btn btn--navy" href="doctors.php?specialty=<?= (int)$spec['id'] ?>">See all session times</a><?php endif; ?>
    </aside>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
