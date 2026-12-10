<?php
/** Photos & videos (spec §12): main admin and staff add, edit, order and delete what gallery.php and the home band show. */
require __DIR__ . '/_layout.php';
require_admin();
$pdo = db();
const MEDIA_KINDS = ['photo' => 'Photo', 'video_link' => 'Video link (YouTube or Facebook)', 'video_file' => 'Uploaded video'];

// A post larger than post_max_size arrives with no fields at all (not even the CSRF token): say why instead of "session expired"
if (is_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
    flash('error', 'That file is too large for this server. Videos must be smaller than ' . media_video_limit_mb() . '; put a longer video on YouTube and add its link instead.');
    redirect('media.php?new=1');
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM media WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch() ?: null;
    if (!$row) { flash('error', 'Item not found.'); redirect('media.php'); }
}

$errors = []; // field => message
$form = $row ?? ['kind' => 'video_link', 'title' => '', 'caption' => '', 'url' => '', 'on_home' => 0, 'published' => 1];

if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'delete' && $row) {
        media_delete_files($row);
        $pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        flash('success', 'Deleted "' . $row['title'] . '".');
        redirect('media.php');
    }
    if (($action === 'up' || $action === 'down') && $row) {
        // renumber 1, 2, 3… with this item swapped with its neighbour (also tidies equal numbers)
        $ids = array_map('intval', $pdo->query('SELECT id FROM media ORDER BY sort_order, id')->fetchAll(PDO::FETCH_COLUMN));
        $i = array_search($id, $ids, true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if (isset($ids[$j])) [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $st = $pdo->prepare('UPDATE media SET sort_order = ? WHERE id = ?');
        foreach ($ids as $n => $mid) $st->execute([$n + 1, $mid]);
        redirect('media.php#m-' . $id);
    }

    $kind = isset(MEDIA_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'photo';
    $form = [
        'kind' => $kind,
        'title' => mb_substr(trim(input_str($_POST, 'title')), 0, 200),
        'caption' => mb_substr(trim(input_str($_POST, 'caption')), 0, 1000),
        'url' => trim(input_str($_POST, 'url')),
        'on_home' => empty($_POST['on_home']) ? 0 : 1,
        'published' => empty($_POST['published']) ? 0 : 1,
    ];
    if ($form['title'] === '') $errors['title'] = 'Enter a title. It is shown under the item and read out to blind visitors.';

    // Files saved during this request: removed again if the form has an error, so nothing is left behind
    $new = ['file' => null, 'poster' => null];
    $same = $row && $row['kind'] === $kind; // the files already stored for this item can be kept
    $file = $same ? $row['file'] : null;
    $poster = $same ? $row['poster'] : null;
    $link = null;
    if ($kind === 'photo') {
        [$new['file'], $err] = save_photo($_FILES['photo'] ?? [], 'site', null, 1600);
        if ($err) $errors['photo'] = $err;
        elseif (!$new['file'] && !$file) $errors['photo'] = 'Choose a photo (JPG, PNG or WebP).';
    } elseif ($kind === 'video_file') {
        if (($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE || !$file) {
            $v = media_save_video($_FILES['video'] ?? []);
            if ($v['ok']) $new['file'] = $v['name'];
            else $errors['video'] = $v['error'];
        }
        [$new['poster'], $err] = save_photo($_FILES['poster'] ?? [], 'site', null, 1600);
        if ($err) $errors['poster'] = $err;
        elseif (!$new['poster'] && !$poster) $errors['poster'] = 'Choose a poster photo. It shows before the video plays, so nothing large loads until someone taps play.';
    } else {
        $link = media_parse_link($form['url']);
        if (!$link) $errors['url'] = 'Paste the address of a YouTube or Facebook video, for example https://youtu.be/… (copy it from the Share button).';
    }

    if ($errors) {
        if ($new['file']) media_delete_files(['kind' => $kind, 'file' => $new['file'], 'poster' => null]);
        delete_photo($new['poster'], 'site');
    } else {
        $vals = [$kind, $form['title'], $form['caption'], $new['file'] ?? $file, $new['poster'] ?? $poster,
            $link['url'] ?? null, $link['id'] ?? null, $form['on_home'], $form['published']];
        if ($row) {
            $pdo->prepare('UPDATE media SET kind=?, title=?, caption=?, file=?, poster=?, url=?, video_id=?, on_home=?, published=? WHERE id=?')->execute([...$vals, $id]);
            // files the item no longer uses: replaced ones, or all of them when the kind changed
            $keep = [$vals[3], $vals[4]];
            media_delete_files(['kind' => $row['kind'], 'file' => in_array($row['file'], $keep, true) ? null : $row['file'], 'poster' => in_array($row['poster'], $keep, true) ? null : $row['poster']]);
        } else {
            $next = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM media')->fetchColumn();
            $pdo->prepare('INSERT INTO media (kind, title, caption, file, poster, url, video_id, on_home, published, sort_order, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([...$vals, $next, date('Y-m-d H:i:s')]);
        }
        flash('success', 'Saved "' . $form['title'] . '".');
        redirect('media.php');
    }
}

/** aria attributes and the message for a field with an error */
$invalid = fn(string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="e-' . $f . '"' : '';
$message = fn(string $f): string => isset($errors[$f]) ? '<span class="hint field-error" id="e-' . $f . '">' . e($errors[$f]) . '</span>' : '';
$help = '<p class="muted">For videos, a <strong>YouTube link is best</strong>: YouTube sends a smaller version to patients on mobile data, and nothing loads until they tap play. '
    . 'An uploaded video must be MP4 or WebM and smaller than <strong>' . e(media_video_limit_mb()) . '</strong> on this server, with a poster photo.</p>';

if ($row || isset($_GET['new']) || $errors) {
    admin_header($row ? 'Edit photo or video' : 'Add a photo or video', 'media');
    ?>
    <p><a href="media.php">All photos and videos</a></p>
    <?php if ($errors): ?><div class="alert alert--error" role="alert"><p>Not saved yet. Please fix:</p><ul><?php foreach ($errors as $f => $err): ?><li><a href="#f-<?= e($f) ?>"><?= e($err) ?></a></li><?php endforeach; ?></ul></div><?php endif; ?>
    <?= $help ?>
    <form method="post" enctype="multipart/form-data" class="panel grid-form form--sticky">
      <?= csrf_field() ?><?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><?php endif; ?>
      <fieldset class="span-4">
        <legend>What are you adding?</legend>
        <?php foreach (MEDIA_KINDS as $k => $label): ?>
          <label class="check"><input type="radio" name="kind" value="<?= e($k) ?>"<?= $form['kind'] === $k ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <label class="span-2">Title <input id="f-title" name="title" value="<?= e($form['title']) ?>" required maxlength="200" placeholder="Our new children's ward"<?= $invalid('title') ?>><?= $message('title') ?></label>
      <label class="span-2">Caption <span class="help">(optional)</span><input name="caption" value="<?= e($form['caption']) ?>" maxlength="1000"></label>
      <label class="span-4">Video link <span class="help">(for a video link: YouTube or Facebook)</span><input id="f-url" name="url" type="url" inputmode="url" value="<?= e($form['url']) ?>" placeholder="https://youtu.be/..."<?= $invalid('url') ?>><?= $message('url') ?></label>
      <label class="span-2">Photo <span class="help">(for a photo: JPG, PNG or WebP, up to <?= upload_mb(5) ?> MB<?= ($row['kind'] ?? '') === 'photo' ? '; leave empty to keep the current one' : '' ?>)</span><input id="f-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"<?= $invalid('photo') ?>><?= $message('photo') ?></label>
      <label class="span-2">Video file <span class="help">(for an uploaded video: MP4 or WebM, up to <?= e(media_video_limit_mb()) ?><?= ($row['kind'] ?? '') === 'video_file' ? '; leave empty to keep the current one' : '' ?>)</span><input id="f-video" type="file" name="video" accept="video/mp4,video/webm"<?= $invalid('video') ?>><?= $message('video') ?></label>
      <label class="span-2">Poster photo <span class="help">(for an uploaded video: shown before it plays<?= ($row['kind'] ?? '') === 'video_file' ? '; leave empty to keep the current one' : '' ?>)</span><input id="f-poster" type="file" name="poster" accept="image/jpeg,image/png,image/webp"<?= $invalid('poster') ?>><?= $message('poster') ?></label>
      <label class="check span-4"><input type="checkbox" name="on_home" value="1"<?= $form['on_home'] ? ' checked' : '' ?>> On the home page <span class="help">(up to 6 show there, in this list's order)</span></label>
      <label class="check span-4"><input type="checkbox" name="published" value="1"<?= $form['published'] ? ' checked' : '' ?>> Published (shown on the website)</label>
      <div class="span-4"><button class="btn btn--red" type="submit">Save</button></div>
    </form>
    <?php if ($row): ?>
      <form method="post" onsubmit="return confirm('Delete this item? Its files are deleted too.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger" type="submit">Delete</button></form>
    <?php endif;
    admin_footer();
    exit;
}

$list = $pdo->query('SELECT * FROM media ORDER BY sort_order, id')->fetchAll();
admin_header('Photos & videos', 'media');
?>
<p><a class="btn btn--red" href="media.php?new=1">Add a photo or video</a> <a class="btn btn--ghost" href="../gallery.php" target="_blank" rel="noopener">View page</a></p>
<section class="panel">
  <?= $help ?>
  <?php if (!$list): ?><p class="muted">No photos or videos yet.</p><?php else: ?>
  <div class="table-scroll"><table class="table table--stack">
    <thead><tr><th>Item</th><th>Kind</th><th>Home page</th><th>Status</th><th>Order</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $n => $m): $hidden = !$m['published']; ?>
      <tr id="m-<?= (int)$m['id'] ?>" class="<?= $hidden ? 'is-muted' : '' ?>">
        <td data-label="Item"><strong><a href="media.php?id=<?= (int)$m['id'] ?>"><?= e($m['title']) ?></a></strong><?php if ($m['caption']): ?><br><small class="muted"><?= e($m['caption']) ?></small><?php endif; ?></td>
        <td data-label="Kind"><?= e(MEDIA_KINDS[$m['kind']] ?? $m['kind']) ?></td>
        <td data-label="Home page"><?= $m['on_home'] ? 'Yes' : 'No' ?></td>
        <td data-label="Status"><?= $hidden ? 'Hidden' : 'Published' ?></td>
        <td data-label="Order" class="nowrap">
          <?php foreach (['up' => ['Move up', $n === 0], 'down' => ['Move down', $n === count($list) - 1]] as $dir => [$label, $edge]): if ($edge) continue; ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="<?= $dir ?>"><button class="btn btn--ghost btn--small" type="submit" aria-label="<?= e($label . ': ' . $m['title']) ?>"><?= $dir === 'up' ? 'Up' : 'Down' ?></button></form>
          <?php endforeach; ?>
        </td>
        <td class="nowrap"><a class="btn btn--ghost btn--small" href="media.php?id=<?= (int)$m['id'] ?>">Edit</a>
          <form method="post" class="inline" onsubmit="return confirm('Delete this item? Its files are deleted too.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn--danger btn--small" type="submit" aria-label="<?= e('Delete: ' . $m['title']) ?>">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
