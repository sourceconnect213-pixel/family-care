<?php
/**
 * Home page (spec §4.4, §4.5, §6, §8a): the hero (headline, search, the four patient jobs) beside the
 * "Today at F Care" board, then our specialists, services, health checks and the IHT Academy, About with
 * real numbers only, the latest health tips, and Find us.
 */
require __DIR__ . '/includes/functions.php';

$hospital = setting('hospital_name');
$emergency = setting('emergency_phone');
$phone = setting('phone');
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('tomorrow'));

$cheapest = db()->query('SELECT MIN(price) FROM packages WHERE active = 1')->fetchColumn();
$checksFrom = $cheapest !== null && $cheapest !== false ? fmt_price((float)$cheapest) : null;

// Photos (§8a): the home photo closes up when there is none; About falls back to the logo on a wash panel
$heroPhoto = photo_img(setting('hero_image'), 'site', setting('hero_image_alt'), '(min-width: 64rem) 36rem, calc(100vw - 2rem)', eager: true); // above the fold
$aboutPhoto = photo_img(setting('about_image'), 'site', setting('about_image_alt'), '(min-width: 64rem) 32rem, calc(100vw - 2rem)');

// Specialists: channelling doctors (walk-in OPD doctors are on the board), with their next open session
$specById = array_column(specialties(), null, 'id');
$specOf = fn(array $d): string => isset($specById[$d['specialty_id']]) ? spec_name($specById[$d['specialty_id']]) : '';
$doctorsAll = doctors();
$specialists = array_slice(array_values(array_filter($doctorsAll, fn($d) => $d['booking_mode'] !== 'walkin')), 0, 6);
$when = 'session_when';

// Real numbers only: doctors and specialties are counted; the OPD (24 hours) has its own line, so it isn't counted twice
$opdId = opd_specialty_id();
// The OPD has its own link and board; "medical services" lists the specialist departments only
$specialtiesInUse = array_values(array_filter(specialties_in_use(), fn($s) => (int)$s['id'] !== $opdId));
$specialtyCount = count($specialtiesInUse);

$about = get_page('about');
$aboutFirst = $about ? trim(preg_split('/\n\s*\n/', trim((string)$about['body']))[0] ?? '') : '';
$courses = db()->query('SELECT title, level, duration FROM courses WHERE active = 1 ORDER BY sort_order, title LIMIT 4')->fetchAll();
$tips = posts(3);
$mapEmbed = setting('map_embed_url');
$mapOk = (bool)preg_match('#^https://(www\.)?google\.[a-z.]+/maps/embed\?#', $mapEmbed);

$active = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="home-hero" aria-labelledby="home-title">
  <div class="wrap home-hero__grid">
    <div class="home-hero__intro">
      <h1 id="home-title"><?= e(t('home.h1')) ?></h1>
      <p class="lead home-hero__lead"><?= e(t('home.lead')) ?></p>

      <form class="home-search" action="<?= e(base_url('doctors.php')) ?>" method="get" role="search">
        <label class="sr-only" for="home-q"><?= e(t('home.search_label')) ?></label>
        <?= icon('search') ?>
        <input id="home-q" type="search" name="q" placeholder="<?= e(t('home.search_hint')) ?>" autocomplete="off" enterkeyhint="search">
        <button class="btn" type="submit" data-busy="<?= e(t('form.busy_search')) ?>"><?= e(t('home.search')) ?></button>
      </form>

      <div class="home-actions">
        <a class="home-action home-action--channel" href="<?= e(base_url('doctors.php')) ?>">
          <?= icon('calendar') ?>
          <span class="home-action__text"><span class="home-action__title"><?= e(t('home.channel')) ?></span> <span class="home-action__sub"><?= e(t('home.channel_sub')) ?></span></span>
          <?= icon('chevron') ?>
        </a>
        <a class="home-action" href="<?= e(base_url('check.php')) ?>">
          <span class="home-action__text"><span class="home-action__title"><?= e(t('nav.my_booking')) ?></span> <span class="home-action__sub"><?= e(t('home.booking_sub')) ?></span></span>
        </a>
        <a class="home-action" href="<?= e(base_url('health-checks.php')) ?>">
          <span class="home-action__text"><span class="home-action__title"><?= e(t('nav.health_checks')) ?></span><?php if ($checksFrom !== null): ?> <span class="home-action__sub"><?= e(t('home.checks_from', ['price' => $checksFrom])) ?></span><?php endif; ?></span>
        </a>
        <a class="home-action home-action--emergency" href="<?= e(tel($emergency)) ?>">
          <?= icon('phone') ?>
          <span class="home-action__text"><span class="home-action__title"><?= e(t('chrome.emergency')) ?></span> <span class="home-action__sub"><?= e($emergency) ?></span></span>
        </a>
      </div>
    </div>

    <?= board_html(today_board()) ?>

    <?php if ($heroPhoto !== ''): ?>
      <figure class="home-photo"><?= $heroPhoto ?></figure>
    <?php endif; ?>
  </div>
</section>

<?php if ($specialists): ?>
<section class="section" aria-labelledby="specialists-title">
  <div class="wrap">
    <div class="home-head" data-reveal>
      <h2 id="specialists-title"><?= e(t('home.specialists')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('doctors.php')) ?>"><?= e(t('home.all_doctors')) ?></a>
    </div>
    <ul class="home-docs" data-reveal>
      <?php foreach ($specialists as $d): $next = next_open_session((int)$d['id']); $spec = $specOf($d); ?>
        <li class="card doc-tile">
          <?= shield($d, 'md') ?>
          <div class="doc-tile__body">
            <h3 class="doc-tile__name"><a href="<?= e(base_url('doctor.php?id=' . (int)$d['id'])) ?>"><?= e($d['name']) ?></a></h3>
            <?php if ($spec !== ''): ?><p class="doc-tile__spec"><?= e($spec) ?></p><?php endif; ?>
            <?php if ($next): ?><p class="doc-tile__next"><?= e(t('home.next', ['when' => $when($next)])) ?></p><?php endif; ?>
          </div>
          <?php if ($next): ?>
            <a class="btn btn--red doc-tile__action" href="<?= e(base_url('book.php?schedule=' . (int)$next['schedule']['id'] . '&date=' . $next['date'])) ?>"
               aria-label="<?= e(t('home.book_label', ['doctor' => $d['name'], 'when' => $when($next)])) ?>"><?= e(t('home.book')) ?></a>
          <?php else: ?>
            <a class="btn btn--line doc-tile__action" href="<?= e(tel($phone)) ?>"
               aria-label="<?= e(t('home.call_label', ['doctor' => $d['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<section class="section section--wash" aria-labelledby="services-title">
  <div class="wrap">
    <div class="home-head" data-reveal>
      <h2 id="services-title"><?= e(t('home.services')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('services.php')) ?>"><?= e(t('home.services_all')) ?></a>
    </div>
    <div class="home-services" data-reveal>
      <?php if ($specialtiesInUse): ?>
        <div class="home-services__group">
          <h3><?= e(t('home.services_medical')) ?></h3>
          <ul class="home-links">
            <?php foreach ($specialtiesInUse as $s): ?>
              <li><a href="<?= e(base_url('specialty.php?id=' . (int)$s['id'])) ?>"><?= e(spec_name($s)) ?><?= icon('chevron') ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <div class="home-services__group home-services__group--wide">
        <h3><?= e(t('home.services_general')) ?></h3>
        <ul class="home-links home-links--columns">
          <?php foreach (services() as $s): ?>
            <li><a href="<?= e(base_url('services.php#service-' . (int)$s['id'])) ?>"><?= e($s['name']) ?><?= icon('chevron') ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<div class="section">
  <div class="wrap home-pair" data-reveal>
    <section class="home-checks" aria-labelledby="checks-title">
      <h2 id="checks-title"><?= e(t('nav.health_checks')) ?></h2>
      <p><?= e(t('home.checks_text')) ?></p>
      <?php if ($checksFrom !== null): ?><p class="home-checks__price"><?= e(t('home.checks_price', ['price' => $checksFrom])) ?></p><?php endif; ?>
      <a class="btn btn--line" href="<?= e(base_url('health-checks.php')) ?>"><?= e(t('home.checks_link')) ?></a>
    </section>

    <section class="home-iht" aria-labelledby="iht-title">
      <img class="home-iht__logo" src="<?= e(base_url('assets/img/iht-logo.jpg')) ?>" alt="" width="148" height="72" loading="lazy" decoding="async">
      <h2 id="iht-title"><?= e(setting('academy_name')) ?></h2>
      <?php if (setting('academy_tagline') !== ''): ?><p class="home-iht__tagline"><?= e(setting('academy_tagline')) ?></p><?php endif; ?>
      <?php if (setting('academy_intro') !== ''): ?><p><?= e(setting('academy_intro')) ?></p><?php endif; ?>
      <?php if ($courses): ?>
        <ul class="home-iht__courses">
          <?php foreach ($courses as $c): ?>
            <li><strong><?= e($c['title']) ?></strong> <span><?= e($c['level']) ?><?= $c['duration'] ? ', ' . e($c['duration']) : '' ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <a class="btn" href="<?= e(base_url('academy.php')) ?>"><?= e(t('footer.iht_link', ['short' => setting('academy_short')])) ?></a>
    </section>
  </div>
</div>

<section class="section home-about-section" aria-labelledby="about-title">
  <div class="wrap home-about" data-reveal>
    <div class="home-about__media<?= $aboutPhoto === '' ? ' home-about__media--logo' : '' ?>">
      <?= $aboutPhoto !== '' ? $aboutPhoto : '<img src="' . e(base_url('assets/img/logo.png')) . '" alt="" width="160" height="203" loading="lazy" decoding="async">' ?>
    </div>
    <div class="home-about__text">
      <h2 id="about-title"><?= e(t('home.about_title', ['hospital' => $hospital])) ?></h2>
      <?php if ($about && $about['summary']): ?><p class="lead"><?= e($about['summary']) ?></p><?php endif; ?>
      <?php if ($aboutFirst !== ''): ?><p class="prose"><?= e($aboutFirst) ?></p><?php endif; ?>
      <ul class="home-numbers" aria-label="<?= e(t('home.numbers', ['hospital' => $hospital])) ?>">
        <li><strong><?= count($doctorsAll) ?></strong> <span><?= e(tn('home.stat_doctors', count($doctorsAll))) ?></span></li>
        <li><strong><?= $specialtyCount ?></strong> <span><?= e(tn('home.stat_specialties', $specialtyCount)) ?></span></li>
        <li><strong><?= e(t('home.stat_opd_value')) ?></strong> <span><?= e(t('home.stat_opd')) ?></span></li>
      </ul>
      <?php if ($about): ?><a class="btn btn--line" href="<?= e(base_url('page.php?slug=about')) ?>"><?= e(t('home.about_more')) ?></a><?php endif; ?>
    </div>
  </div>
</section>

<?php if ($tips): ?>
<section class="section section--wash" aria-labelledby="tips-title">
  <div class="wrap">
    <div class="home-head" data-reveal>
      <h2 id="tips-title"><?= e(t('nav.health_tips')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('news.php')) ?>"><?= e(t('home.tips_all')) ?></a>
    </div>
    <div class="post-grid" data-reveal>
      <?php foreach ($tips as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section" aria-labelledby="find-title">
  <div class="wrap home-find<?= $mapOk ? ' home-find--map' : '' ?>">
    <div class="home-find__text">
      <h2 id="find-title"><?= e(t('home.find_title')) ?></h2>
      <address class="home-find__address"><?= nl2br(e(setting('address'))) ?></address>
      <h3><?= e(t('footer.hours')) ?></h3>
      <p><?= nl2br(e(setting('opening_hours'))) ?></p>
      <?php if (web_url(setting('map_url')) !== ''): ?>
        <a class="btn btn--line" href="<?= e(web_url(setting('map_url'))) ?>" rel="noopener"><?= icon('pin') ?><?= e(t('footer.directions')) ?></a>
      <?php endif; ?>
    </div>
    <?php if ($mapOk): ?>
      <div class="home-find__map">
        <iframe src="<?= e($mapEmbed) ?>" title="<?= e(t('home.map_title', ['hospital' => $hospital])) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
