<?php
require __DIR__ . '/includes/functions.php';

$jobs = db()->query("SELECT * FROM vacancies WHERE active = 1 AND (closing_date IS NULL OR closing_date = '' OR closing_date >= '" . date('Y-m-d') . "') ORDER BY created_at DESC")->fetchAll();
$byId = array_column($jobs, null, 'id');
$job = $byId[(int)($_POST['ref'] ?? $_GET['job'] ?? 0)] ?? null;
[$v, $errors] = handle_enquiry('job', ['ref_id' => $job['id'] ?? null, 'ref_title' => $job['title'] ?? 'General application (talent pool)', 'file' => true]);
$sent = enquiry_sent('job');
if (!$v['ref'] && $job) $v['ref'] = (string)$job['id'];
$intro = get_page('careers');

$pageTitle = 'Careers';
$active = 'careers';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
  <div class="wrap">
    <?= breadcrumbs([['Home', 'index.php'], ['Careers']]) ?>
    <h1>Work with us</h1>
    <p class="lead"><?= e($intro['summary'] ?? 'Join our team of doctors, nurses and staff caring for Kelaniya.') ?></p>
  </div>
</section>
<section class="section">
  <div class="wrap">
    <h2 class="section__title">Open positions</h2>
    <?php if (!$jobs): ?>
      <div class="empty"><p>No open positions right now. Send us your CV below and we'll keep it on file for the next opening.</p></div>
    <?php else: ?>
      <div class="jobs">
        <?php foreach ($jobs as $j): ?>
          <details class="job">
            <summary>
              <strong><?= e($j['title']) ?></strong>
              <span><?= e(implode(' · ', array_filter([$j['department'], $j['job_type'], $j['closing_date'] ? 'Apply by ' . fmt_date($j['closing_date'], 'j M Y') : null]))) ?></span>
            </summary>
            <div class="job__body">
              <?= paragraphs($j['description']) ?>
              <a class="btn btn--red" href="careers.php?job=<?= (int)$j['id'] ?>#form-job">Apply for this job</a>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<section class="section section--mist" id="form-job">
  <div class="wrap form-split">
    <div>
      <h2 class="section__title">Apply now</h2>
      <p>Apply for an open position, or join our talent pool and we'll contact you when a suitable job opens.</p>
      <?php if ($intro && $intro['body']): ?><div class="prose prose--small"><?= paragraphs(preg_replace('/\n\n\(Sample text.*$/s', '', $intro['body'])) ?></div><?php endif; ?>
    </div>
    <div>
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status"><strong>Application sent.</strong> Thank you. We'll contact you if your profile matches.</div>
      <?php endif; ?>
      <form class="form card-form" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="job">
        <div class="field">
          <label for="f-job">Position</label>
          <select id="f-job" name="ref">
            <option value="">General application (talent pool)</option>
            <?php foreach ($jobs as $j): ?><option value="<?= (int)$j['id'] ?>"<?= $v['ref'] === (string)$j['id'] ? ' selected' : '' ?>><?= e($j['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php enquiry_contact_fields($v, $errors, 'job'); ?>
        <div class="field<?= isset($errors['cv']) ? ' field--error' : '' ?>">
          <label for="f-cv">Your CV (PDF or Word, up to 5 MB, optional)</label>
          <input id="f-cv" type="file" name="cv" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
          <?php if (isset($errors['cv'])): ?><p class="field__error"><?= e($errors['cv']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label for="f-job-msg">Tell us about yourself (optional)</label>
          <textarea id="f-job-msg" name="message" rows="4" maxlength="4000"><?= e($v['message']) ?></textarea>
        </div>
        <?php enquiry_footer($errors, 'job', 'Send application'); ?>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
