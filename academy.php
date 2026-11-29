<?php
require __DIR__ . '/includes/functions.php';

$courses = db()->query('SELECT * FROM courses WHERE active = 1 ORDER BY sort_order, title')->fetchAll();
$byId = array_column($courses, null, 'id');
$course = $byId[(int)($_POST['ref'] ?? $_GET['course'] ?? 0)] ?? null;
[$v, $errors] = handle_enquiry('course', ['ref_id' => $course['id'] ?? null, 'ref_title' => $course['title'] ?? 'Not sure yet']);
$sent = enquiry_sent('course');
if (!$v['ref'] && $course) $v['ref'] = (string)$course['id'];
$levels = array_values(array_unique(array_column($courses, 'level')));
$news = db()->query("SELECT * FROM posts WHERE kind = 'academy' AND published = 1 AND published_on <= '" . date('Y-m-d') . "' ORDER BY published_on DESC LIMIT 3")->fetchAll();
$phone = setting('academy_phone') ?: setting('phone');
$email = setting('academy_email') ?: setting('email');
$short = setting('academy_short');

$pageTitle = setting('academy_name') . ' (' . $short . ')';
$active = 'academy';
require __DIR__ . '/includes/header.php';
?>
<section class="iht-hero">
  <div class="wrap iht-hero__grid">
    <div>
      <?= breadcrumbs([['Home', 'index.php'], [$short . ' Academy']]) ?>
      <img class="iht-hero__logo" src="assets/img/iht-logo.jpg" alt="<?= e(setting('academy_name') . ' (' . $short . '): ' . setting('academy_tagline')) ?>" width="296" height="145">
      <h1><?= e(setting('academy_name')) ?></h1>
      <p class="iht-hero__tag"><?= e(setting('academy_tagline')) ?></p>
      <p class="lead"><?= e(setting('academy_intro')) ?></p>
      <p class="actions">
        <a class="btn btn--red btn--large" href="#form-course">Apply now</a>
        <a class="btn btn--light btn--large" href="#courses">See courses</a>
      </p>
    </div>
    <ul class="iht-why" aria-label="Why study with us">
      <?php foreach (lines(setting('academy_highlights')) as $h): ?><li><?= e($h) ?></li><?php endforeach; ?>
    </ul>
  </div>
</section>

<section class="section" id="courses">
  <div class="wrap">
    <div class="section__head">
      <h2 class="section__title">Courses</h2>
      <?php if (count($levels) > 1): ?>
        <div class="chips" role="group" aria-label="Show courses">
          <button type="button" class="chip is-on" data-level="">All</button>
          <?php foreach ($levels as $l): ?><button type="button" class="chip" data-level="<?= e($l) ?>"><?= e($l) ?></button><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if (!$courses): ?>
      <div class="empty"><p>New courses will be announced here. Call <?= e($phone) ?> to ask about the next intake.</p></div>
    <?php else: ?>
    <div class="courses">
      <?php foreach ($courses as $c): $img = site_image_url($c['image']); ?>
        <article class="course" data-level="<?= e($c['level']) ?>">
          <?php if ($img): ?><img class="course__img" src="<?= e($img) ?>" alt="" loading="lazy"><?php endif; ?>
          <div class="course__body">
            <span class="course__level"><?= e($c['level']) ?></span>
            <h3><?= e($c['title']) ?></h3>
            <dl class="course__facts">
              <?php if ($c['duration']): ?><div><dt>Duration</dt><dd><?= e($c['duration']) ?></dd></div><?php endif; ?>
              <?php if ($c['intake']): ?><div><dt>Intake</dt><dd><?= e($c['intake']) ?></dd></div><?php endif; ?>
              <?php if ($c['fee']): ?><div><dt>Fee</dt><dd><?= e($c['fee']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($c['description'] || $c['requirements']): ?>
              <details>
                <summary>Course details</summary>
                <?= paragraphs($c['description']) ?>
                <?php if ($c['requirements']): ?><p><strong>Entry requirements:</strong> <?= e($c['requirements']) ?></p><?php endif; ?>
              </details>
            <?php endif; ?>
          </div>
          <a class="btn btn--navy" href="academy.php?course=<?= (int)$c['id'] ?>#form-course">Apply for this course</a>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($news): ?>
<section class="section section--mist">
  <div class="wrap">
    <h2 class="section__title"><?= e($short) ?> news &amp; events</h2>
    <div class="post-grid">
      <?php foreach ($news as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section iht-apply" id="form-course">
  <div class="wrap form-split">
    <div>
      <h2 class="section__title">Apply or ask about a course</h2>
      <p>Send your details and we'll call you about fees, the next intake and how to register.</p>
      <dl class="contact-list">
        <div><dt>Call</dt><dd><a href="<?= e(tel($phone)) ?>"><?= e($phone) ?></a></dd></div>
        <div><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
        <div><dt>Where</dt><dd><?= e(setting('address')) ?></dd></div>
      </dl>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status"><strong>Application sent.</strong> We'll call you within two working days.</div>
      <?php endif; ?>
      <form class="form card-form" method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="course">
        <div class="field">
          <label for="f-course">Course</label>
          <select id="f-course" name="ref">
            <option value="">Not sure yet: please advise me</option>
            <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $v['ref'] === (string)$c['id'] ? ' selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'course'); ?>
        <div class="field">
          <label for="f-c-msg">Your school results or experience (optional)</label>
          <textarea id="f-c-msg" name="message" rows="3" maxlength="4000" placeholder="For example: O/L 2024, 7 passes"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'course', 'Send application'); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
