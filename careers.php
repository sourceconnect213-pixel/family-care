<?php
require __DIR__ . '/includes/functions.php';

$jobs = db()->query("SELECT * FROM vacancies WHERE active = 1 AND (closing_date IS NULL OR closing_date = '' OR closing_date >= '" . date('Y-m-d') . "') ORDER BY created_at DESC")->fetchAll();
$byId = array_column($jobs, null, 'id');
$job = $byId[(int)($_POST['ref'] ?? $_GET['job'] ?? 0)] ?? null;
// ref_title is stored in English for the admin Inbox
[$v, $errors] = handle_enquiry('job', ['ref_id' => $job['id'] ?? null, 'ref_title' => $job['title'] ?? 'General application (talent pool)', 'file' => true]);
$sent = enquiry_sent('job');
if (!$v['ref'] && $job) $v['ref'] = (string)$job['id'];
$intro = get_page('careers');

$pageTitle = t('nav.careers');
$active = 'careers';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain section--mist">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.careers')]]) ?>
    <h1><?= e(t('careers.title')) ?></h1>
    <p class="lead"><?= e($intro['summary'] ?? t('careers.lead')) ?></p>
  </div>
</header>

<section class="section" aria-labelledby="open-jobs">
  <div class="wrap">
    <h2 id="open-jobs"><?= e(t('careers.open')) ?></h2>
    <?php if (!$jobs): ?>
      <div class="card empty-card"><p><?= e(t('careers.none')) ?></p></div>
    <?php else: ?>
      <div class="jobs">
        <?php foreach ($jobs as $j): ?>
          <div class="arrive"><details class="job acc"<?= $job && (int)$job['id'] === (int)$j['id'] ? ' open' : '' ?>>
            <summary>
              <span class="job__title"><?= e($j['title']) ?></span>
              <span class="job__meta">
                <?php if ($j['department']): ?><span><?= e($j['department']) ?></span><?php endif; ?>
                <?php if ($j['job_type']): ?><span><?= e($j['job_type']) ?></span><?php endif; ?>
                <?php if ($j['closing_date']): ?><span><?= e(t('careers.apply_by', ['date' => fmt_date($j['closing_date'], 'j M Y')])) ?></span><?php endif; ?>
              </span>
              <?= icon('chevron') ?>
            </summary>
            <div class="job__body">
              <?= paragraphs($j['description']) ?>
              <a class="btn btn--ink" href="<?= e(base_url('careers.php?job=' . (int)$j['id'])) ?>#form-job"><?= e(t('careers.apply_job')) ?></a>
            </div>
          </details></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="section section--mist" id="form-job">
  <div class="wrap form-split">
    <div class="form-split__intro">
      <h2><?= e(t('careers.form_title')) ?></h2>
      <p><?= e(t('careers.form_text')) ?></p>
      <?php if ($intro && $intro['body']): ?><div class="prose"><?= paragraphs(preg_replace('/\n\n\(Sample text.*$/s', '', $intro['body'])) ?></div><?php endif; ?>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status" tabindex="-1" data-focus><?= icon('check') ?><p><strong><?= e(t('careers.sent')) ?></strong> <?= e(t('careers.sent_text')) ?></p></div>
      <?php endif; ?>
      <?php enquiry_errors_summary($errors, 'job'); ?>
      <form class="card form-card" method="post" action="#form-job" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="job">
        <div class="field">
          <label for="f-job-ref"><?= e(t('careers.position')) ?></label>
          <select id="f-job-ref" name="ref">
            <option value=""><?= e(t('careers.general')) ?></option>
            <?php foreach ($jobs as $j): ?><option value="<?= (int)$j['id'] ?>"<?= $v['ref'] === (string)$j['id'] ? ' selected' : '' ?>><?= e($j['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'job'); ?>
        <div class="field">
          <label for="f-job-cv"><?= e(t('careers.cv', ['mb' => upload_mb(5)])) ?></label>
          <input id="f-job-cv" type="file" name="cv" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"<?= isset($errors['cv']) ? ' aria-invalid="true" aria-describedby="e-job-cv"' : '' ?>>
          <?php enquiry_error($errors, 'job', 'cv'); ?>
        </div>
        <div class="field">
          <label for="f-job-message"><?= e(t('careers.about')) ?></label>
          <textarea id="f-job-message" name="message" rows="4" maxlength="4000"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'job', t('careers.send')); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
