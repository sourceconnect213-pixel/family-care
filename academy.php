<?php
/**
 * IHT Academy: the one page that wears the IHT colours (its logo's blue). Courses are filtered by level with plain links
 * (?level=), which work without JavaScript; assets/js/site.js then filters in place using data-level on the links and cards.
 */
require __DIR__ . '/includes/functions.php';

$courses = db()->query('SELECT * FROM courses WHERE active = 1 ORDER BY sort_order, title')->fetchAll();
$byId = array_column($courses, null, 'id');
$course = $byId[(int)($_POST['ref'] ?? $_GET['course'] ?? 0)] ?? null;
// ref_title is stored in English for the admin Inbox
[$v, $errors] = handle_enquiry('course', ['ref_id' => $course['id'] ?? null, 'ref_title' => $course['title'] ?? 'Not sure yet']);
$sent = enquiry_sent('course');
if (!$v['ref'] && $course) $v['ref'] = (string)$course['id'];
$levels = array_values(array_unique(array_column($courses, 'level')));
$level = in_array(input_str($_GET, 'level'), $levels, true) ? input_str($_GET, 'level') : '';
$news = db()->query("SELECT * FROM posts WHERE kind = 'academy' AND published = 1 AND published_on <= '" . date('Y-m-d') . "' ORDER BY published_on DESC LIMIT 3")->fetchAll();
$phone = setting('academy_phone') ?: setting('phone');
$email = setting('academy_email') ?: setting('email');
$short = setting('academy_short');

$pageTitle = setting('academy_name') . ' (' . $short . ')';
$active = 'academy';
require __DIR__ . '/includes/header.php';
?>
<header class="iht-hero">
  <div class="wrap iht-hero__grid">
    <div class="iht-hero__main">
      <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.academy', ['short' => $short])]]) ?>
      <h1><?= e(setting('academy_name')) ?></h1>
      <p class="iht-hero__tag"><?= e(setting('academy_tagline')) ?></p>
      <p class="lead"><?= e(setting('academy_intro')) ?></p>
      <p class="iht-hero__actions">
        <a class="btn btn--light btn--lg" href="#form-course"><?= e(t('iht.apply_now')) ?></a>
        <a class="btn btn--glass btn--lg" href="#courses"><?= e(t('iht.see_courses')) ?></a>
      </p>
    </div>
    <div class="iht-hero__side">
      <img class="iht-hero__logo" src="<?= e(base_url('assets/img/iht-logo.jpg')) ?>" alt="<?= e(setting('academy_name') . ' (' . $short . '): ' . setting('academy_tagline')) ?>" width="296" height="145">
      <?php if ($why = lines(setting('academy_highlights'))): ?>
        <ul class="iht-why" aria-label="<?= e(t('iht.why')) ?>">
          <?php foreach ($why as $h): ?><li><?= icon('check') ?><span><?= e($h) ?></span></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</header>

<section class="section section--mist" id="courses" aria-labelledby="courses-title">
  <div class="wrap">
    <div class="iht-head">
      <h2 id="courses-title"><?= e(t('iht.courses')) ?></h2>
      <?php if (count($levels) > 1): ?>
        <nav class="chips" aria-label="<?= e(t('iht.filter')) ?>">
          <a class="chip<?= $level === '' ? ' is-on' : '' ?>" data-level="" href="<?= e(base_url('academy.php')) ?>#courses"<?= $level === '' ? ' aria-current="true"' : '' ?>><?= e(t('iht.all')) ?></a>
          <?php foreach ($levels as $l): ?><a class="chip<?= $level === $l ? ' is-on' : '' ?>" data-level="<?= e($l) ?>" href="<?= e(base_url('academy.php?level=' . urlencode($l))) ?>#courses"<?= $level === $l ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
        </nav>
      <?php endif; ?>
    </div>
    <?php if (!$courses): ?>
      <div class="card empty-card"><p><?= e(t_phone('iht.none', $phone)) ?></p></div>
    <?php else: ?>
    <div class="courses">
      <?php foreach ($courses as $c): $img = photo_img($c['image'], 'site', '', '(min-width: 64rem) 380px, 100vw'); ?>
        <article class="card course arrive" data-level="<?= e($c['level']) ?>"<?= $level !== '' && $c['level'] !== $level ? ' hidden' : '' ?>>
          <?php if ($img !== ''): ?><div class="course__img"><?= $img ?></div><?php endif; ?>
          <div class="course__body">
            <p class="course__level"><?= e($c['level']) ?></p>
            <h3><?= e($c['title']) ?></h3>
            <dl class="course__facts">
              <?php if ($c['duration']): ?><div><dt><?= e(t('iht.duration')) ?></dt><dd><?= e($c['duration']) ?></dd></div><?php endif; ?>
              <?php if ($c['intake']): ?><div><dt><?= e(t('iht.intake')) ?></dt><dd><?= e($c['intake']) ?></dd></div><?php endif; ?>
              <?php if ($c['fee']): ?><div><dt><?= e(t('iht.fee')) ?></dt><dd><?= e($c['fee']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($c['description'] || $c['requirements']): ?>
              <details class="course__more acc">
                <summary><?= e(t('iht.details')) ?></summary>
                <?= paragraphs($c['description']) ?>
                <?php if ($c['requirements']): ?><p><strong><?= e(t('iht.requirements')) ?></strong> <?= e($c['requirements']) ?></p><?php endif; ?>
              </details>
            <?php endif; ?>
          </div>
          <a class="btn btn--iht" href="<?= e(base_url('academy.php?course=' . (int)$c['id'])) ?>#form-course"><?= e(t('iht.apply_course')) ?></a>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($news): ?>
<section class="section" aria-labelledby="iht-news">
  <div class="wrap">
    <h2 id="iht-news"><?= e(t('iht.news', ['short' => $short])) ?></h2>
    <div class="post-grid">
      <?php foreach ($news as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section iht-apply" id="form-course">
  <div class="wrap form-split">
    <div class="form-split__intro">
      <h2><?= e(t('iht.form_title')) ?></h2>
      <p><?= e(t('iht.form_text')) ?></p>
      <?php if ($phone !== '' || $email !== '' || trim(setting('address')) !== ''): ?>
      <dl class="contact-list">
        <?php if ($phone !== ''): ?><div><dt><?= e(t('iht.call')) ?></dt><dd><a href="<?= e(tel($phone)) ?>"><?= e($phone) ?></a></dd></div><?php endif; ?>
        <?php if ($email !== ''): ?><div><dt><?= e(t('footer.email')) ?></dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div><?php endif; ?>
        <?php if (trim(setting('address')) !== ''): ?><div><dt><?= e(t('iht.where')) ?></dt><dd><?= e(setting('address')) ?></dd></div><?php endif; ?>
      </dl>
      <?php endif; ?>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status" tabindex="-1" data-focus><?= icon('check') ?><p><strong><?= e(t('careers.sent')) ?></strong> <?= e(t('iht.sent_text')) ?></p></div>
      <?php endif; ?>
      <?php enquiry_errors_summary($errors, 'course'); ?>
      <form class="card form-card" method="post" action="#form-course" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="course">
        <div class="field">
          <label for="f-course-ref"><?= e(t('iht.course')) ?></label>
          <select id="f-course-ref" name="ref">
            <option value=""><?= e(t('form.not_sure')) ?></option>
            <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $v['ref'] === (string)$c['id'] ? ' selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'course'); ?>
        <div class="field">
          <label for="f-course-message"><?= e(t('iht.message')) ?></label>
          <textarea id="f-course-message" name="message" rows="3" maxlength="4000" placeholder="<?= e(t('iht.message_hint')) ?>"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'course', t('careers.send')); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
