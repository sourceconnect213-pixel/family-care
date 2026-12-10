<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/** HTTP helpers: start_server(), Client (cookie jar, no redirects) and Response. */

final class Response
{
    public function __construct(public int $code, public string $body, public array $headers, public ?string $location)
    {
    }

    /** The CSRF token of the first form on the page ('' if there is none) */
    public function csrf(): string
    {
        return preg_match('/name="csrf" value="([a-f0-9]+)"/', $this->body, $m) ? $m[1] : '';
    }
}

final class Client
{
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'fc-jar-');
        on_test_exit(fn() => @unlink($this->jar));
    }

    public function get(string $path): Response
    {
        return $this->request($path, null);
    }

    /** @param array<string,string> $files field name => file path, sent as uploads */
    public function post(string $path, array $fields, array $files = []): Response
    {
        foreach ($files as $name => $file) $fields[$name] = new CURLFile($file);
        return $this->request($path, $fields);
    }

    private function request(string $path, ?array $post): Response
    {
        $headers = [];
        $ch = curl_init(rtrim($this->base, '/') . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))][] = trim($v);
                }
                return strlen($line);
            },
        ]);
        if ($post !== null) {
            $hasFile = (bool)array_filter($post, fn($v) => $v instanceof CURLFile);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $hasFile ? $post : http_build_query($post)]);
        }
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return new Response($code, $body, $headers, $headers['location'][0] ?? null);
    }
}

/**
 * Start `php -S` on a free port with this process's database; returns the base URL. Stops at shutdown.
 * $phpArgs go before -S (for example ['-d', 'auto_prepend_file=...']); $env is added to the server's environment.
 */
function start_server(array $phpArgs = [], array $env = []): string
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
    if (!$sock) throw new RuntimeException("No free port: $err");
    $port = (int)explode(':', stream_socket_get_name($sock, false))[1];
    fclose($sock);

    $root = dirname(__DIR__, 2);
    $env = $env + getenv() + ['FC_DB_PATH' => (string)getenv('FC_DB_PATH')];
    $env['FC_I18N_STRICT'] = '1';
    $proc = proc_open(['php', ...$phpArgs, '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, $env);
    if (!is_resource($proc)) throw new RuntimeException('Could not start php -S');
    on_test_exit(function () use ($proc) {
        proc_terminate($proc);
        proc_close($proc);
    });

    for ($i = 0; $i < 100; $i++) {
        $c = @fsockopen('127.0.0.1', $port, $errno, $err, 0.2);
        if ($c) {
            fclose($c);
            return "http://127.0.0.1:$port/";
        }
        usleep(100000);
    }
    throw new RuntimeException('Test server did not start');
}
