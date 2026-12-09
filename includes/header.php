<?php
/**
 * Page chrome, part 1 of 2 (spec §5): <head>, the one-row header and the menu sheet, then opens <main>.
 * includes/footer.php closes <main> and adds the footer and the phone bottom bar.
 *
 * Pages set $pageTitle and $active before requiring this file. $active is one of the main pages
 * (home doctors opd services health academy contact), which marks the header link, or a secondary
 * page (timetable news gallery careers check page-<slug>), which marks its link in the menu sheet.
 *
 * The menu works without JavaScript: the menu button is a link to #menu, which shows the sheet
 * through :target; its close link goes to #menu-closed, a fixed point that never scrolls the page.
 * assets/js/site.js turns both into buttons (aria-expanded, focus kept inside, Escape closes).
 */
/** @var string $pageTitle @var string $active */
$pageTitle = $pageTitle ?? '';
$active = $active ?? '';
$fcLang = current_lang();
$fcOther = $fcLang === 'si' ? 'en' : 'si';
$fcHospital = setting('hospital_name') . ', ' . setting('hospital_town');
$fcCurrent = fn(string $key): string => $active === $key ? ' aria-current="page"' : '';
$fcAsset = fn(string $path): string => e(base_url($path) . '?v=' . (@filemtime(dirname(__DIR__) . '/' . $path) ?: 1));

// Main pages: in the header row on wide screens, and first in the menu sheet
$fcMain = [
    'doctors'  => ['doctors.php', t('nav.doctors')],
    'opd'      => ['opd.php', t('nav.opd')],
    'services' => ['services.php', t('nav.services')],
    'academy'  => ['academy.php', t('nav.academy', ['short' => setting('academy_short')])],
    'contact'  => ['contact.php', t('nav.contact')],
];
// Secondary pages, in the menu sheet only: the website pages set "in the top menu" in the admin, then the fixed ones
$fcMore = [];
foreach (pages(true) as $pg) {
    if ($pg['slug'] === 'careers') continue; // careers.php is its own page, below
    $fcMore['page-' . $pg['slug']] = ['page.php?slug=' . urlencode($pg['slug']), $pg['title']];
}
$fcMore['timetable'] = ['timetable.php', t('nav.timetable')];
$fcMore['news'] = ['news.php', t('nav.health_tips')];
$fcMore['gallery'] = ['gallery.php', t('media.title')];
$fcMore['careers'] = ['careers.php', t('nav.careers')];
$fcMore['account'] = ['account.php', t('nav.patient')];
$fcMore['check'] = ['check.php', t('nav.my_booking')];
$fcMore['reports'] = ['reports.php', t('nav.reports')];
$fcMore['health'] = ['health-checks.php', t('nav.health')];
?><!DOCTYPE html>
<html lang="<?= e($fcLang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle !== '' ? "$pageTitle | $fcHospital" : $fcHospital . ' | ' . t('chrome.title_home')) ?></title>
<meta name="description" content="<?= e(t('chrome.description', ['hospital' => $fcHospital])) ?>">
<link rel="alternate" hreflang="en" href="<?= e(lang_url('en')) ?>">
<link rel="alternate" hreflang="si" href="<?= e(lang_url('si')) ?>">
<link rel="icon" href="<?= e(base_url('assets/img/favicon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible+Next:wght@400;700;800&amp;family=Noto+Sans+Sinhala:wght@400;600;700&amp;display=swap">
<link rel="stylesheet" href="<?= $fcAsset('assets/css/fc-base.css') ?>">
<link rel="stylesheet" href="<?= $fcAsset('assets/css/fc-components.css') ?>">
<link rel="stylesheet" href="<?= $fcAsset('assets/css/fc-pages.css') ?>">
</head>
<body class="has-bottom-bar">
<a class="skip-link" href="#main"><?= e(t('chrome.skip')) ?></a>
<header class="site-header">
  <div class="wrap site-header__row">
    <a class="brand" href="<?= e(base_url('index.php')) ?>"<?= $fcCurrent('home') ?>>
      <img class="brand__logo" src="<?= e(base_url('assets/img/logo.png')) ?>" alt="" width="40" height="51">
      <span class="brand__text"><span class="brand__name"><?= e(setting('hospital_name')) ?></span> <span class="brand__town"><?= e(setting('hospital_town')) ?></span></span>
    </a>
    <nav class="site-nav" aria-label="<?= e(t('nav.main')) ?>">
      <ul>
        <?php foreach ($fcMain as $key => [$href, $label]): ?>
          <li><a href="<?= e(base_url($href)) ?>"<?= $fcCurrent($key) ?>><?= e($label) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <div class="site-header__actions">
      <a class="lang-switch" href="<?= e(lang_url($fcOther)) ?>" hreflang="<?= $fcOther ?>" lang="<?= $fcOther ?>" data-keep-scroll><?= e(t('lang.' . $fcOther)) ?></a>
      <span class="menu-anchor" id="menu-closed"></span>
      <a class="menu-button" href="#menu"><?= icon('menu') ?><span class="menu-button__label"><?= e(t('nav.menu')) ?></span></a>
      <?php if (setting('emergency_phone') !== ''): ?><a class="site-header__emergency" href="<?= e(tel(setting('emergency_phone'))) ?>"><?= icon('phone') ?><span class="sr-only"><?= e(t('chrome.emergency_call')) ?></span> <?= e(setting('emergency_phone')) ?></a><?php endif; ?>
      <a class="site-header__account" href="<?= e(base_url('account.php')) ?>"<?= $fcCurrent('account') ?>><?= e(t('nav.patient')) ?></a>
      <a class="btn btn--red site-header__cta" href="<?= e(base_url('doctors.php')) ?>"><?= icon('calendar') ?><?= e(t('nav.channel')) ?></a>
    </div>
  </div>
</header>
<div class="header-sentinel" aria-hidden="true"></div>

<div class="sheet" id="menu" role="dialog" aria-modal="true" aria-labelledby="menu-title" tabindex="-1">
  <div class="sheet__head">
    <h2 class="sheet__title" id="menu-title"><?= e(t('nav.menu')) ?></h2>
    <a class="sheet__close" href="#menu-closed"><?= icon('close') ?><?= e(t('nav.close_menu')) ?></a>
  </div>
  <nav class="sheet__nav" aria-labelledby="menu-title">
    <ul class="sheet__links">
      <li><a href="<?= e(base_url('index.php')) ?>"<?= $fcCurrent('home') ?>><?= e(t('nav.home')) ?><?= icon('chevron') ?></a></li>
      <?php foreach ($fcMain as $key => [$href, $label]): ?>
        <li><a href="<?= e(base_url($href)) ?>"<?= $fcCurrent($key) ?>><?= e($label) ?><?= icon('chevron') ?></a></li>
      <?php endforeach; ?>
    </ul>
    <ul class="sheet__links sheet__links--minor">
      <?php foreach ($fcMore as $key => [$href, $label]): ?>
        <li><a href="<?= e(base_url($href)) ?>"<?= $fcCurrent($key) ?>><?= e($label) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </nav>
  <?php if (setting('emergency_phone') !== ''): ?>
  <div class="sheet__foot">
    <a class="btn btn--line btn--red btn--lg btn--block sheet__emergency" href="<?= e(tel(setting('emergency_phone'))) ?>">
      <?= icon('phone') ?><span class="sheet__emergency-text"><span><?= e(t('chrome.emergency')) ?></span> <strong><?= e(setting('emergency_phone')) ?></strong></span>
    </a>
  </div>
  <?php endif; ?>
</div>

<main id="main">
