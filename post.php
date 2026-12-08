<?php
/** One health tip or news article. Title and text stay in the one language they were written in; the body goes through paragraphs() only. */
require __DIR__ . '/includes/functions.php';

$st = db()->prepare('SELECT * FROM posts WHERE id = ? AND published = 1 AND published_on <= ?');
$st->execute([(int)($_GET['id'] ?? 0), date('Y-m-d')]);
$post = $st->fetch();
if (!$post) {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('post.not_found'), t('post.not_found_text'), base_url('news.php'), t('post.see_all')];
    require __DIR__ . '/includes/not_found.php';
}
$photo = photo_img($post['image'], 'site', '', '(min-width: 48rem) 720px, 100vw');
$yt = youtube_id($post['youtube_url']);
$more = array_values(array_filter(posts(4), fn($p) => (int)$p['id'] !== (int)$post['id']));
$pageTitle = $post['title'];
$active = 'news';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain section--mist">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('news.title'), 'news.php'], [$post['title']]]) ?>
    <h1><?= e($post['title']) ?></h1>
    <p class="post-date"><time datetime="<?= e($post['published_on']) ?>"><?= e(fmt_date($post['published_on'], 'j F Y')) ?></time></p>
  </div>
</header>
<section class="section">
  <div class="wrap">
    <article class="article">
      <?php if ($yt): ?>
        <div class="video"><iframe src="https://www.youtube-nocookie.com/embed/<?= e($yt) ?>" title="<?= e($post['title']) ?>" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>
      <?php elseif ($photo !== ''): ?>
        <figure class="article__photo"><?= $photo ?></figure>
      <?php endif; ?>
      <?php if ($post['summary']): ?><p class="lead"><?= e($post['summary']) ?></p><?php endif; ?>
      <div class="prose"><?= paragraphs($post['body']) ?></div>
    </article>
  </div>
</section>
<?php if ($more): ?>
<section class="section section--mist" aria-labelledby="more-tips">
  <div class="wrap">
    <h2 id="more-tips"><?= e(t('post.more')) ?></h2>
    <div class="post-grid">
      <?php foreach (array_slice($more, 0, 3) as $p): include __DIR__ . '/includes/post_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
