<?php
/**
 * Home page (spec §4.4, §4.5, §6, §8a; signature spec §4, §7.1): the headline and search, the live token board
 * ("OPD": today's shifts and clinics, the first section on the page), the patient jobs, then our specialists, services and the IHT Academy, About with
 * real numbers only, photos and videos (when any are ticked for the home page), the latest health tips, and Find us.
 */
require __DIR__ . '/includes/functions.php';

$hospital = setting('hospital_name');
$emergency = setting('emergency_phone');
$phone = setting('phone');
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('tomorrow'));

// Photos (§8a): the board leads the hero, so the home photo moves to About (signature spec §4) and wins over
// About's own photo, which shows only when there is no home photo; with neither, About shows the logo on a wash panel
$aboutSizes = '(min-width: 64rem) 32rem, calc(100vw - 2rem)';
$aboutPhoto = photo_img(setting('hero_image'), 'site', setting('hero_image_alt'), $aboutSizes)
    ?: photo_img(setting('about_image'), 'site', setting('about_image_alt'), $aboutSizes);

// Specialists: channelling doctors (walk-in OPD doctors are on the board), as carousel cards (includes/doctor_card.php)
$specById = array_column(specialties(), null, 'id');
$doctorsAll = doctors();
$specialists = array_slice(array_values(array_filter($doctorsAll, fn($d) => $d['booking_mode'] !== 'walkin')), 0, 12);
$board = today_board();
// The OPD band names the doctor on duty now: the board's first "now" row
$opdNow = null;
foreach ($board['rows'] as $r) if ($r['kind'] === 'now') { $opdNow = $r['schedule']; break; }
// "Doctors on duty today": every walk-in duty today, in time order (night duties read "9.00 pm – 6.00 am")
$opdToday = duty_roster()[(int)date('w', page_now())] ?? [];
$reviews = testimonials();
$onlinePrice = (float)setting('online_channel_price', '5000');
$healthSoon = !health_packages();

// Real numbers only: doctors and specialties are counted; the OPD (24 hours) has its own line, so it isn't counted twice
$opdId = opd_specialty_id();
// The OPD has its own link and board; "medical services" lists the specialist departments only
$specialtiesInUse = array_values(array_filter(specialties_in_use(), fn($s) => (int)$s['id'] !== $opdId));
// "Popular searches" under the search box: the departments with the most doctors
$popular = $specialtiesInUse;
usort($popular, fn($a, $b) => (int)$b['doctor_count'] <=> (int)$a['doctor_count']);
$popular = array_slice($popular, 0, 5);
$specialtyCount = count($specialtiesInUse);

$about = get_page('about');
$aboutFirst = $about ? trim(preg_split('/\n\s*\n/', trim((string)$about['body']))[0] ?? '') : '';
$courses = db()->query('SELECT title, level, duration FROM courses WHERE active = 1 ORDER BY sort_order, title LIMIT 4')->fetchAll();
$tips = posts(3);
$media = media_items(true);
$mapEmbed = setting('map_embed_url');
$mapOk = (bool)preg_match('#^https://(www\.)?google\.[a-z.]+/maps/embed\?#', $mapEmbed);

$active = 'home';
require __DIR__ . '/includes/header.php';
?>
<div class="home-hero section--sky">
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
      <?php if ($popular): ?>
      <p class="popular"><span class="popular__label"><?= e(t('home.popular')) ?></span>
        <?php foreach ($popular as $s): ?><a class="popular__chip" href="<?= e(base_url('specialty.php?id=' . (int)$s['id'])) ?>"><?= e(spec_name($s)) ?></a><?php endforeach; ?>
      </p>
      <?php endif; ?>
    </div>

    <?php $dial = dial_data(time()); ?>
    <div class="dial home-hero__dial"<?= dial_attrs(time()) ?>><?= dial_svg($dial) ?><?= dial_list($dial) ?></div>
  </div>
</div>

<div class="home-today">
  <div class="wrap home-today__grid">
    <?= board_html($board) ?>

    <div class="home-actions">
      <a class="home-action home-action--channel" href="<?= e(base_url('doctors.php')) ?>">
        <?= icon('calendar') ?>
        <span class="home-action__text"><span class="home-action__title"><?= e(t('home.channel')) ?></span> <span class="home-action__sub"><?= e(t('home.channel_sub')) ?></span></span>
        <?= icon('chevron') ?>
      </a>
      <a class="home-action" href="<?= e(base_url('check.php')) ?>">
        <span class="home-action__text"><span class="home-action__title"><?= e(t('nav.my_booking')) ?></span> <span class="home-action__sub"><?= e(t('home.booking_sub')) ?></span></span>
      </a>
      <?php if ($emergency !== ''): ?>
      <a class="home-action home-action--emergency" href="<?= e(tel($emergency)) ?>">
        <?= icon('phone') ?>
        <span class="home-action__text"><span class="home-action__title"><?= e(t('chrome.emergency')) ?></span> <span class="home-action__sub"><?= e($emergency) ?></span></span>
      </a>
      <?php endif; ?>
      <?php if ($onlinePrice > 0): ?>
      <a class="home-action home-action--online" href="<?= e(base_url('doctors.php')) ?>">
        <?= icon('calendar') ?>
        <span class="home-action__text"><span class="home-action__title"><?= e(t('online.title')) ?> <span class="price-chip"><?= e(money($onlinePrice)) ?></span></span> <span class="home-action__sub"><?= e(t('online.sub')) ?></span></span>
        <?= icon('chevron') ?>
      </a>
      <?php endif; ?>
      <a class="home-action" href="<?= e(base_url('health-checks.php')) ?>">
        <?= icon('heart') ?>
        <span class="home-action__text"><span class="home-action__title"><?= e(t('nav.health')) ?></span> <span class="home-action__sub"><?= e(t($healthSoon ? 'home.health_soon' : 'home.health_sub')) ?></span></span>
      </a>
      <a class="home-action" href="<?= e(base_url('reports.php')) ?>">
        <?= icon('report') ?>
        <span class="home-action__text"><span class="home-action__title"><?= e(t('home.report')) ?></span> <span class="home-action__sub"><?= e(t('home.report_sub')) ?></span></span>
      </a>
    </div>
  </div>
</div>

<?php if ($specialtiesInUse): ?>
<section class="section" aria-labelledby="specialties-title">
  <div class="wrap">
    <div class="home-head"><h2 id="specialties-title"><?= e(t('home.by_specialty')) ?></h2></div>
    <ul class="spec-grid">
      <?php foreach ($specialtiesInUse as $s): ?>
        <li class="arrive">
          <a class="spec-tile" href="<?= e(base_url('specialty.php?id=' . (int)$s['id'])) ?>">
            <span class="spec-tile__badge"><?= icon(specialty_icon($s)) ?></span>
            <span class="spec-tile__name"><?= e(spec_name($s)) ?></span>
            <span class="spec-tile__count"><?= e(tn('home.tile_doctors', (int)$s['doctor_count'])) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<?php if ($specialists): ?>
<section class="section section--mist" aria-labelledby="specialists-title">
  <div class="wrap">
    <div class="home-head">
      <h2 id="specialists-title"><?= e(t('home.our_doctors')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('doctors.php')) ?>"><?= e(t('home.all_doctors')) ?></a>
    </div>
    <div class="carousel" data-carousel>
      <ul class="carousel__track" id="doctor-track">
        <?php $dcSpecs = $specById; $dcToday = doctors_available_today(); $dcCard = true; foreach ($specialists as $d) include __DIR__ . '/includes/doctor_card.php'; ?>
      </ul>
      <div class="carousel__nav">
        <button class="btn btn--line carousel__prev" type="button" aria-controls="doctor-track" aria-label="<?= e(t('home.prev_doctors')) ?>" disabled><?= icon('chevron') ?></button>
        <button class="btn btn--line carousel__next" type="button" aria-controls="doctor-track" aria-label="<?= e(t('home.next_doctors')) ?>"><?= icon('chevron') ?></button>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section section--sky opd-band" aria-labelledby="opd-band-title">
  <div class="wrap opd-band__grid">
    <h2 id="opd-band-title"><?= e(t('home.opd_title')) ?></h2>
    <?php if ($opdNow): ?>
      <p class="opd-band__duty"><span class="pulse" aria-hidden="true"></span><?= e(t('home.opd_on_duty', ['doctor' => $opdNow['doctor_name']])) ?></p>
    <?php endif; ?>
    <p class="lead"><?= e(t('home.opd_walkin')) ?></p>
    <div class="opd-today">
      <h3 class="opd-today__title"><?= e(t('home.opd_today')) ?></h3>
      <?php if ($opdToday): ?>
        <ul class="opd-today__list">
          <?php foreach ($opdToday as $s): ?>
            <li><span class="opd-today__time"><?= e(session_range($s)) ?></span> <strong><?= e($s['doctor_name']) ?></strong></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted"><?= e(t('home.opd_today_none')) ?></p>
      <?php endif; ?>
    </div>
    <a class="btn" href="<?= e(base_url('opd.php')) ?>"><?= e(t('home.opd_link')) ?></a>
  </div>
</section>

<section class="section" aria-labelledby="services-title">
  <div class="wrap">
    <div class="home-head">
      <h2 id="services-title"><?= e(t('home.services')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('services.php')) ?>"><?= e(t('home.services_all')) ?></a>
    </div>
    <ul class="home-links home-links--columns">
      <?php foreach (services() as $s): ?>
        <li class="arrive"><a href="<?= e(base_url('services.php#service-' . (int)$s['id'])) ?>"><?= e($s['name']) ?><?= icon('chevron') ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<div class="section section--mist">
  <div class="wrap">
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
  <div class="wrap home-about">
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
        <?php if ($years = hospital_experience_years(page_now())): ?><li class="home-numbers__years"><strong><?= e(t('home.stat_years_value', ['n' => $years])) ?></strong> <span><?= e(t('home.stat_years')) ?></span></li><?php endif; ?>
        <?php if (setting('founded_year') !== ''): ?><li><strong><?= e(setting('founded_year')) ?></strong> <span><?= e(t('home.history', ['year' => setting('founded_year'), 'hospital_year' => setting('hospital_year')])) ?></span></li><?php endif; ?>
      </ul>
      <?php if ($about): ?><a class="btn btn--line" href="<?= e(base_url('page.php?slug=about')) ?>"><?= e(t('home.about_more')) ?></a><?php endif; ?>
    </div>
  </div>
</section>

<?php if ($media): ?>
<section class="section section--mist" aria-labelledby="media-title">
  <div class="wrap">
    <div class="home-head">
      <h2 id="media-title"><?= e(t('media.title')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('gallery.php')) ?>"><?= e(t('media.all')) ?></a>
    </div>
    <ul class="media-grid media-grid--band" role="list">
      <?php foreach ($media as $m) echo media_tile($m); ?>
    </ul>
    <?= media_lightbox() ?>
  </div>
</section>
<?php endif; ?>

<?php if ($tips): ?>
<section class="section" aria-labelledby="tips-title">
  <div class="wrap">
    <div class="home-head">
      <h2 id="tips-title"><?= e(t('nav.health_tips')) ?></h2>
      <a class="home-head__link" href="<?= e(base_url('news.php')) ?>"><?= e(t('home.tips_all')) ?></a>
    </div>
    <div class="post-grid">
      <?php $pcArrive = true; foreach ($tips as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($reviews): ?>
<section class="section section--mist reviews" aria-labelledby="reviews-title" data-reviews>
  <div class="wrap">
    <div class="home-head reviews__head">
      <h2 id="reviews-title"><?= e(t('home.reviews_title')) ?></h2>
      <p class="muted"><?= e(t('home.reviews_sub', ['hospital' => $hospital])) ?></p>
    </div>
    <div class="reviews__frame">
      <button class="reviews__arrow reviews__arrow--prev" type="button" aria-controls="reviews-track" aria-label="<?= e(t('home.reviews_prev')) ?>" hidden><?= icon('chevron') ?></button>
      <ul class="reviews__track" id="reviews-track" tabindex="0" aria-label="<?= e(t('home.reviews_title')) ?>">
        <?php foreach ($reviews as $i => $r): ?>
          <li class="review" id="review-<?= $i + 1 ?>" aria-roledescription="slide" aria-label="<?= e(t('home.review_n', ['n' => $i + 1, 'total' => count($reviews)])) ?>">
            <blockquote class="review__quote"><p><?= e($r['quote']) ?></p></blockquote>
            <p class="review__who"><span class="review__avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim($r['name']), 0, 1))) ?></span>
              <span><strong><?= e($r['name']) ?></strong><?php if ($r['detail']): ?> <small><?= e($r['detail']) ?></small><?php endif; ?></span></p>
          </li>
        <?php endforeach; ?>
      </ul>
      <button class="reviews__arrow reviews__arrow--next" type="button" aria-controls="reviews-track" aria-label="<?= e(t('home.reviews_next')) ?>" hidden><?= icon('chevron') ?></button>
    </div>
    <?php if (count($reviews) > 1): ?>
    <div class="reviews__controls" hidden>
      <button class="reviews__pause" type="button" aria-pressed="false" data-pause="<?= e(t('home.reviews_pause')) ?>" data-play="<?= e(t('home.reviews_play')) ?>"><?= e(t('home.reviews_pause')) ?></button>
      <div class="reviews__dots">
        <?php foreach ($reviews as $i => $r): ?><button type="button" class="reviews__dot" aria-controls="reviews-track" aria-label="<?= e(t('home.review_n', ['n' => $i + 1, 'total' => count($reviews)])) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>></button><?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="section section--sky app-band" aria-labelledby="app-band-title">
  <div class="wrap app-band__grid">
    <div class="app-band__phone" aria-hidden="true">
      <div class="app-band__screen">
        <span class="app-band__bubble"><?= e(t('home.app_bubble', ['hospital' => $hospital])) ?></span>
        <span class="app-band__code">••• •••</span>
      </div>
    </div>
    <div class="app-band__text">
      <h2 id="app-band-title"><?= e(t('home.app_title')) ?></h2>
      <p class="lead"><?= e(t('home.app_text')) ?></p>
      <form class="app-band__form" method="post" action="<?= e(base_url('account.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="send">
        <div class="field">
          <label for="app-name"><?= e(t('home.app_name')) ?></label>
          <input id="app-name" name="name" required maxlength="120" autocomplete="name">
        </div>
        <div class="field">
          <label for="app-phone"><?= e(t('book.phone')) ?></label>
          <div class="prefix-input"><span class="prefix-input__pre" aria-hidden="true">+94</span><input id="app-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" placeholder="7X XXX XXXX"></div>
        </div>
        <button class="btn btn--ink" type="submit" data-busy="<?= e(t('account.sending')) ?>"><?= e(t('home.app_send')) ?></button>
      </form>
      <p class="muted app-band__note"><?= e(t(login_code_by_whatsapp() ? 'account.how_wa' : 'account.how')) ?></p>
    </div>
  </div>
</section>

<section class="section section--mist" aria-labelledby="find-title">
  <div class="wrap home-find<?= $mapOk ? ' home-find--map' : '' ?>">
    <div class="home-find__text">
      <h2 id="find-title"><?= e(t('home.find_title')) ?></h2>
      <?php if (trim(setting('address')) !== ''): ?><address class="home-find__address"><?= nl2br(e(setting('address'))) ?></address><?php endif; ?>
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
