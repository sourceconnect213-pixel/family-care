<?php
/**
 * A5 print pages (invoices, lab invoices and the doctor's slip). A plain page with its own styles: no admin
 * menu, sized for A5 paper (148 × 210 mm). "Print" opens the browser's print dialog; ?print=1 opens it at once.
 */

function a5_start(string $title): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | <?= e(setting('hospital_name')) ?></title>
<style>
  @page { size: A5 portrait; margin: 8mm; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #E9EEF6; color: #0F2557; font: 12px/1.45 "Atkinson Hyperlegible Next", Arial, sans-serif; }
  .bar { display: flex; gap: 8px; justify-content: center; padding: 12px; }
  .bar a, .bar button { display: inline-flex; align-items: center; min-height: 44px; padding: 0 18px; border: 2px solid #0F2557; border-radius: 999px; background: #fff; color: #0F2557; font: 700 14px/1 inherit; text-decoration: none; cursor: pointer; }
  .bar button { background: #0F2557; color: #fff; }
  .bar a:focus-visible, .bar button:focus-visible { outline: 3px solid #1557B0; outline-offset: 3px; }
  .a5 { width: 148mm; max-width: 100%; overflow-wrap: anywhere; min-height: 210mm; margin: 0 auto 24px; padding: 8mm; background: #fff; box-shadow: 0 2px 12px rgb(15 37 87 / .15); }
  .head { display: flex; align-items: center; gap: 10px; padding-bottom: 6px; border-bottom: 2px solid #0F2557; }
  .head img { width: 30px; height: auto; }
  .head h1 { margin: 0; font-size: 16px; line-height: 1.2; }
  .head p { margin: 0; color: #4F5D7A; font-size: 10.5px; }
  .title { display: flex; justify-content: space-between; align-items: baseline; margin: 8px 0 6px; }
  .title h2 { margin: 0; font-size: 14px; text-transform: uppercase; letter-spacing: .06em; }
  .title strong { font-size: 13px; }
  dl.meta { display: grid; grid-template-columns: auto 1fr auto 1fr; gap: 2px 10px; margin: 0 0 8px; }
  dl.meta dt { color: #4F5D7A; }
  dl.meta dd { margin: 0; font-weight: 700; }
  .token { display: inline-block; min-width: 40px; padding: 2px 8px; border: 2px solid #0F2557; border-radius: 6px; text-align: center; font-size: 18px; font-weight: 800; }
  table { width: 100%; border-collapse: collapse; margin: 6px 0; }
  th, td { padding: 4px 6px; border-bottom: 1px solid #D8E0EE; text-align: left; vertical-align: top; }
  th { color: #4F5D7A; font-size: 10.5px; text-transform: uppercase; letter-spacing: .04em; }
  td.amt, th.amt { text-align: right; white-space: nowrap; }
  tr.total td { border-top: 2px solid #0F2557; border-bottom: 0; font-weight: 800; font-size: 13px; }
  .box { min-height: 60mm; margin-top: 6px; padding: 6px; border: 1px solid #0F2557; border-radius: 4px; }
  .box h3 { margin: 0 0 4px; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; }
  .box--rx { min-height: 78mm; }
  .box--lab { min-height: 40mm; }
  .stamp { display: inline-block; padding: 2px 8px; border: 2px solid currentColor; border-radius: 4px; font-weight: 800; text-transform: uppercase; }
  .stamp--paid { color: #0E7A4D; } .stamp--unpaid, .stamp--part { color: #B00E16; } .stamp--void { color: #4F5D7A; }
  .foot { margin-top: 10px; padding-top: 6px; border-top: 1px dashed #4F5D7A; color: #4F5D7A; font-size: 10px; display: flex; justify-content: space-between; gap: 8px; }
  @media screen and (max-width: 600px) {
    .a5 { padding: 4mm; min-height: 0; }
    .head, .title { flex-wrap: wrap; }
    dl.meta { grid-template-columns: auto 1fr; }
  }
  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .a5 { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
  }
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print (A5)</button><a href="javascript:history.back()">Back</a></div>
<?php
}

/** The hospital's name, address and phone at the top of every A5 page */
function a5_head(): void
{
    ?><header class="head">
  <img src="../assets/img/logo.png" alt="" width="30" height="38">
  <div>
    <h1><?= e(setting('hospital_name')) ?>, <?= e(setting('hospital_town')) ?></h1>
    <p><?= e(trim(preg_replace('/\s+/', ' ', setting('address')))) ?><?= setting('phone') !== '' ? ' · Tel ' . e(setting('phone')) : '' ?><?= setting('whatsapp') !== '' ? ' · WhatsApp ' . e(setting('whatsapp')) : '' ?></p>
  </div>
</header>
<?php
}

function a5_end(bool $autoPrint = false): void
{
    if ($autoPrint) echo "<script>addEventListener('load', () => window.print());</script>\n";
    echo "</body>\n</html>\n";
}
