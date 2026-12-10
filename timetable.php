<?php
/**
 * Weekly doctor timetable (spec §6): a day-by-day list on phones and tablets, starting with today (.tt-days), and the wide
 * table from 64rem (.tt-table); both are in the page and CSS shows one. The specialty chips are plain links, so
 * the filter works without JavaScript; ?specialty=<id> is kept for shared links.
 */
require __DIR__ . '/includes/functions.php';

$specId = (int)($_GET['specialty'] ?? 0) ?: null;
$now = page_now();
$rows = db()->query('SELECT sc.*, d.name AS doctor_name, d.specialty_id, d.booking_mode, sp.name AS specialty, sp.name_si AS specialty_si, sp.sort_order
    FROM schedules sc JOIN doctors d ON d.id = sc.doctor_id LEFT JOIN specialties sp ON sp.id = d.specialty_id
    WHERE sc.active = 1 AND sc.on_date IS NULL AND d.active = 1 ORDER BY sp.sort_order, d.name, sc.start_time')->fetchAll();

// Group by doctor then weekday (table), and by weekday (list)
$grid = [];
$byDay = [];
foreach ($rows as $r) {
    if ($specId && (int)$r['specialty_id'] !== $specId) continue;
    $grid[$r['doctor_id']]['doctor'] = $r;
    $grid[$r['doctor_id']]['days'][(int)$r['weekday']][] = $r;
    $byDay[(int)$r['weekday']][] = $r;
}
foreach ($byDay as &$list) usort($list, fn($a, $b) => [$a['start_time'], $a['doctor_name']] <=> [$b['start_time'], $b['doctor_name']]);
unset($list);
$todayW = (int)date('w', $now);
$order = [1, 2, 3, 4, 5, 6, 0]; // the table's columns, Monday first
$listOrder = array_map(fn($i) => ($todayW + $i) % 7, range(0, 6)); // the list's days, today first

/** "Dental Surgeon, walk in" under a doctor's name */
$sub = fn(array $r): string => implode(', ', array_filter([
    $r['specialty'] !== null ? spec_name(['name' => $r['specialty'], 'name_si' => $r['specialty_si']]) : '',
    $r['booking_mode'] === 'walkin' ? t('tt.walk_in') : '',
]));
$tab = fn(?int $id): string => base_url('timetable.php') . ($id ? '?specialty=' . $id : '');

$pageTitle = t('tt.page_title');
$active = 'timetable';
require __DIR__ . '/includes/header.php';
?>
<header class="section section--mist tt-head">
  <div class="wrap">
    <h1 id="tt-title"><?= e(t('tt.title')) ?></h1>
    <p class="lead"><?= e(t('tt.lead')) ?></p>
  </div>
</header>
<section class="section tt-page" aria-labelledby="tt-title">
  <div class="wrap">
    <nav class="tt-filter" aria-label="<?= e(t('tt.filter')) ?>">
      <ul class="chips">
        <li><a class="chip" href="<?= e($tab(null)) ?>"<?= $specId ? '' : ' aria-current="true"' ?>><?= e(t('tt.all')) ?></a></li>
        <?php foreach (specialties_in_use() as $s): ?>
          <li><a class="chip" href="<?= e($tab((int)$s['id'])) ?>"<?= $specId === (int)$s['id'] ? ' aria-current="true"' : '' ?>><?= e(spec_name($s)) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <?php if (!$grid): ?>
      <div class="dir-empty">
        <p class="dir-empty__title"><?= e(t('tt.empty')) ?></p>
        <a class="btn btn--line" href="<?= e($tab(null)) ?>"><?= e(t('tt.show_all')) ?></a>
      </div>
    <?php else: ?>
    <ol class="tt-days" aria-label="<?= e(t('tt.days_label')) ?>">
      <?php foreach ($listOrder as $i => $w): ?>
        <li class="tt-day<?= $i === 0 ? ' is-today' : '' ?>">
          <h2 class="tt-day__name"><?= e(t('day_' . $w)) ?><?= $i === 0 ? ' <span class="roster__tag">' . e(t('status.today')) . '</span>' : '' ?></h2>
          <?php if (empty($byDay[$w])): ?>
            <p class="tt-day__empty"><?= e(t('tt.no_sessions')) ?></p>
          <?php else: ?>
            <ul class="tt-day__slots">
              <?php foreach ($byDay[$w] as $s): ?>
                <li class="tt-slot">
                  <span class="tt-slot__time"><?= e(session_range($s)) ?></span>
                  <span class="tt-slot__who">
                    <a href="<?= e(base_url('doctor.php?id=' . (int)$s['doctor_id'])) ?>"><?= e($s['doctor_name']) ?></a>
                    <?php if ($sub($s) !== ''): ?><small><?= e($sub($s)) ?></small><?php endif; ?>
                  </span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>

    <div class="tt-scroll" tabindex="0" role="region" aria-label="<?= e(t('tt.table_label')) ?>">
      <table class="tt-table">
        <thead>
          <tr>
            <th scope="col"><?= e(t('tt.doctor')) ?></th>
            <?php foreach ($order as $w): ?>
              <th scope="col"<?= $w === $todayW ? ' class="is-today"' : '' ?>><?= e(t('day_short_' . $w)) ?><?= $w === $todayW ? '<small>' . e(t('status.today')) . '</small>' : '' ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($grid as $docId => $g): $d = $g['doctor']; ?>
            <tr>
              <th scope="row">
                <a href="<?= e(base_url('doctor.php?id=' . (int)$docId)) ?>"><?= e($d['doctor_name']) ?></a>
                <?php if ($sub($d) !== ''): ?><small><?= e($sub($d)) ?></small><?php endif; ?>
              </th>
              <?php foreach ($order as $w): ?>
                <td<?= $w === $todayW ? ' class="is-today"' : '' ?>>
                  <?php foreach ($g['days'][$w] ?? [] as $s): ?><span class="tt-table__slot"><?= e(session_range($s)) ?></span><?php endforeach; ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
