<?php
/**
 * A5 print pages (invoices, lab invoices and the doctor's slip). A plain page with its own styles: no admin
 * menu, sized for A5 paper (148 × 210 mm). "Print" opens the browser's print dialog; ?print=1 opens it at once.
 *
 * "Issued by": every print names the person who issued it (&by=Name, at most 60 characters; without it, the name the
 * staff member saved, else their account name). The bar over the page has an "Issued by" box: it posts (with CSRF)
 * to the same page, which saves the name for next time (admins.print_name) and opens the print again with &by=.
 */

/** The "Issued by" name for this print: ?by= when given, else the staff member's saved print name or account name */
function a5_issuer(array $me): string
{
    $by = clean_print_name(input_str($_GET, 'by'));
    return $by !== '' ? $by : admin_print_name($me);
}

/**
 * The "Issued by" box posted (action=issuer): save the name as this staff member's print name and go to $printUrl
 * with &by=Name. Does nothing for any other request.
 */
function a5_handle_issuer(array $me, string $printUrl): void
{
    if (!is_post() || input_str($_POST, 'action') !== 'issuer') return;
    verify_csrf();
    $by = save_print_name((int)$me['id'], input_str($_POST, 'by'));
    redirect($printUrl . ($by !== '' ? '&by=' . rawurlencode($by) : ''));
}

/**
 * An "Issued by" box with a print button: a POST form (CSRF) with action=issuer, handled by a5_handle_issuer().
 * $opts: action (the page it posts to; default this page), hidden (extra fields), new_tab, class, button_class.
 */
function a5_issuer_form(string $value, string $button, array $opts = []): string
{
    static $n = 0;
    $id = 'issuer-' . ++$n;
    $fields = '';
    foreach ($opts['hidden'] ?? [] as $k => $v) $fields .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return '<form method="post" class="' . e($opts['class'] ?? 'issuer') . '"'
        . (($opts['action'] ?? '') !== '' ? ' action="' . e($opts['action']) . '"' : '') . (!empty($opts['new_tab']) ? ' target="_blank"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="action" value="issuer">' . $fields
        . '<label for="' . $id . '">Issued by</label> <input id="' . $id . '" name="by" maxlength="' . PRINT_NAME_MAX . '" size="16" autocomplete="name" value="' . e($value) . '">'
        . ' <button' . (isset($opts['button_class']) ? ' class="' . e($opts['button_class']) . '"' : '') . ' type="submit">' . e($button) . '</button></form>';
}

/** $issuer: show the "Issued by" box in the bar, filled with this name (null: no box); $back: where Back goes */
function a5_start(string $title, ?string $issuer = null, string $back = 'reception.php'): void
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
  .bar a:focus-visible, .bar button:focus-visible, .bar input:focus-visible { outline: 3px solid #1557B0; outline-offset: 3px; }
  .bar { flex-wrap: wrap; align-items: center; }
  .issuer { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0; font-weight: 700; }
  .issuer input { min-height: 44px; padding: 0 10px; border: 2px solid #0F2557; border-radius: 8px; font: 14px/1 inherit; color: #0F2557; background: #fff; }
  .bar .issuer button { background: #fff; color: #0F2557; }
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
  .box--rx { min-height: 120mm; }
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
<div class="bar"><button type="button" onclick="window.print()">Print (A5)</button><?= $issuer !== null ? a5_issuer_form($issuer, 'Save name and print') : '' ?><a href="<?= e($back) ?>">Back</a></div>
<?php
}

/** The hospital's name, address and phone at the top of every A5 page */
function a5_head(): void
{
    ?><header class="head">
  <img src="../assets/img/logo.png" alt="" width="30" height="38">
  <div>
    <h1><?= e(setting('hospital_name')) ?>, <?= e(setting('hospital_town')) ?></h1>
    <?php $a5Contact = array_filter([trim(preg_replace('/\s+/', ' ', setting('address'))), setting('phone') !== '' ? 'Tel ' . setting('phone') : '', setting('whatsapp') !== '' ? 'WhatsApp ' . setting('whatsapp') : ''], 'strlen'); ?>
    <?php if ($a5Contact): ?><p><?= e(implode(' · ', $a5Contact)) ?></p><?php endif; ?>
  </div>
</header>
<?php
}

function a5_end(bool $autoPrint = false): void
{
    if ($autoPrint) echo "<script>addEventListener('load', () => window.print());</script>\n";
    echo "</body>\n</html>\n";
}
