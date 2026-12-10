<?php
/**
 * Sessions kept in the database (table sessions, migration v20) instead of files on this server's disk. Used on Vercel,
 * where each request may run on a different instance and the disk does not last: FC_SESSIONS=db switches it on
 * anywhere, FC_SESSIONS=files switches it off; with neither it is on exactly when the site runs on Vercel.
 * The session cookie is the same as with files (fcsess, HttpOnly, SameSite=Lax, Secure on HTTPS: includes/functions.php).
 *
 * Session data is stored as text. Data that is not plain UTF-8 text (or that could be mistaken for the encoded form)
 * is stored base64-encoded behind "b64:", because PostgreSQL's TEXT accepts neither NUL bytes nor invalid UTF-8.
 */

/** Should sessions go to the database? */
function session_db_enabled(): bool
{
    $mode = (string)getenv('FC_SESSIONS');
    if ($mode === 'db') return true;
    if ($mode === 'files') return false;
    return fc_on_vercel();
}

final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** A session read less than this many seconds after its last write is not touched again just to keep it alive */
    private const TOUCH_AFTER = 60;

    /** id => updated_at of the sessions read in this request */
    private array $seen = [];

    public function __construct(private ?PDO $pdo = null)
    {
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= db();
    }

    public static function encode(string $data): string
    {
        $plain = !str_contains($data, "\0") && mb_check_encoding($data, 'UTF-8') && !str_starts_with($data, 'b64:');
        return $plain ? $data : 'b64:' . base64_encode($data);
    }

    public static function decode(string $stored): string
    {
        if (!str_starts_with($stored, 'b64:')) return $stored;
        $raw = base64_decode(substr($stored, 4), true);
        return $raw === false ? '' : $raw;
    }

    private function maxLifetime(): int
    {
        return max(60, (int)ini_get('session.gc_maxlifetime'));
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $st = $this->pdo()->prepare('SELECT data, updated_at FROM sessions WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['updated_at'] < time() - $this->maxLifetime()) return '';
        $this->seen[$id] = (int)$row['updated_at'];
        return self::decode((string)$row['data']);
    }

    public function write(string $id, string $data): bool
    {
        $pdo = $this->pdo();
        $now = time();
        $data = self::encode($data);
        $up = $pdo->prepare('UPDATE sessions SET data = ?, updated_at = ? WHERE id = ?');
        $up->execute([$data, $now, $id]);
        if ($up->rowCount() === 0) {
            try {
                $pdo->prepare('INSERT INTO sessions (id, data, updated_at) VALUES (?, ?, ?)')->execute([$id, $data, $now]);
            } catch (PDOException $e) {
                // MySQL counts an UPDATE that changed nothing as 0 rows, and two requests may insert at once: the row exists
                if (!db_is_duplicate($e)) throw $e;
                $up->execute([$data, $now, $id]);
            }
        }
        $this->seen[$id] = $now;
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->pdo()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
        unset($this->seen[$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = $this->pdo()->prepare('DELETE FROM sessions WHERE updated_at < ?');
        $st->execute([time() - $max_lifetime]);
        return $st->rowCount();
    }

    /** session.use_strict_mode: an id the browser made up (or one that expired) is replaced with a new one */
    public function validateId(string $id): bool
    {
        $st = $this->pdo()->prepare('SELECT updated_at FROM sessions WHERE id = ?');
        $st->execute([$id]);
        $at = $st->fetchColumn();
        return $at !== false && (int)$at >= time() - $this->maxLifetime();
    }

    /** Unchanged data (session.lazy_write): only keep the session alive, at most once a minute */
    public function updateTimestamp(string $id, string $data): bool
    {
        if (isset($this->seen[$id]) && $this->seen[$id] >= time() - self::TOUCH_AFTER) return true;
        $this->pdo()->prepare('UPDATE sessions SET updated_at = ? WHERE id = ?')->execute([time(), $id]);
        $this->seen[$id] = time();
        return true;
    }
}

/** Register the database session handler; call before session_start() */
function session_db_register(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.lazy_write', '1');
    // keep a session as long as the admin panel's 2-hour idle sign-out (PHP's default is 24 minutes)
    if ((int)ini_get('session.gc_maxlifetime') < 7200) ini_set('session.gc_maxlifetime', '7200');
    // the handler's gc() runs on about 1 request in 100 (some php.ini files switch session clean-up off)
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_set_save_handler(new DbSessionHandler(), true);
}
