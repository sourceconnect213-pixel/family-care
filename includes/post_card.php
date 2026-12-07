<?php
/**
 * One health tip or news card (home page, news page). The title link covers the whole card.
 * The picture is the article photo (its 600 px copy), else the video's thumbnail, else a wash panel with the
 * logo's shield in ink (spec §8a), so a card never looks unfinished. Variables are prefixed $pc so they don't
 * collide with the including page's.
 * @var array $p post row
 */
$pcPhoto = site_image_url($p['image'], true);
$pcVideo = youtube_id($p['youtube_url']);
$pcThumb = $pcPhoto ?: ($pcVideo ? "https://i.ytimg.com/vi/$pcVideo/hqdefault.jpg" : null);
?>
<article class="post-card<?= !empty($pcArrive) ? ' arrive' : '' ?>">
  <div class="post-card__media<?= $pcThumb ? '' : ' post-card__media--plain' ?>">
    <?php if ($pcThumb): ?>
      <img src="<?= e($pcThumb) ?>" alt="" loading="lazy" decoding="async">
    <?php else: ?>
      <span class="post-card__mark" aria-hidden="true"></span>
    <?php endif; ?>
    <?php if ($pcVideo): ?><span class="post-card__badge"><?= e(t('post.video')) ?></span><?php endif; ?>
  </div>
  <div class="post-card__body">
    <time class="post-card__date" datetime="<?= e($p['published_on']) ?>"><?= e(fmt_date($p['published_on'], 'j F Y')) ?></time>
    <h3 class="post-card__title"><a href="<?= e(base_url('post.php?id=' . (int)$p['id'])) ?>"><?= e($p['title']) ?></a></h3>
    <?php if ($p['summary']): ?><p class="post-card__summary"><?= e($p['summary']) ?></p><?php endif; ?>
  </div>
</article>
