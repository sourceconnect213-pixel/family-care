<?php
/** A website page written in the admin panel (about us, facilities…). Title and text stay in the one language they were written in. */
require __DIR__ . '/includes/functions.php';

if (($_GET['slug'] ?? '') === 'careers') redirect('careers.php');
$page = get_page(input_str($_GET, 'slug'));
if (!$page) {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('page.not_found'), t('page.not_found_text'), base_url('index.php'), t('nf.home')];
    require __DIR__ . '/includes/not_found.php';
}
$banner = photo_img($page['image'], 'site', '', '100vw', eager: true); // decorative: the heading says what the page is about
$pageTitle = $page['title'];
$active = 'page-' . $page['slug'];
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner <?= $banner !== '' ? 'dept-banner--photo section--night' : 'dept-banner--plain section--mist' ?>">
  <?php if ($banner !== ''): ?><?= $banner ?><span class="dept-banner__shade" aria-hidden="true"></span><?php endif; ?>
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [$page['title']]]) ?>
    <h1><?= e($page['title']) ?></h1>
    <?php if ($page['summary']): ?><p class="lead"><?= e($page['summary']) ?></p><?php endif; ?>
  </div>
</header>
<section class="section">
  <div class="wrap doc-layout">
    <article class="prose"><?= paragraphs($page['body']) ?></article>
    <aside class="card doc-side" aria-labelledby="side-title">
      <h2 id="side-title"><?= e(t('page.side_title')) ?></h2>
      <p><?= e(t('page.side_text')) ?></p>
      <a class="btn btn--red btn--block" href="<?= e(base_url('doctors.php')) ?>"><?= e(t('nav.channel')) ?></a>
      <?php if (setting('phone') !== ''): ?><p class="doc-side__call"><?= e(t('page.or_call')) ?> <a href="<?= e(tel(setting('phone'))) ?>"><?= e(setting('phone')) ?></a></p><?php endif; ?>
    </aside>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
