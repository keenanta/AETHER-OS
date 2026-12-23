<?php

declare(strict_types=1);

/**
 * AETHER OS v3.0 — Native PHP Cyber-Deck
 * Author : @handryan_ | KVLAR Team
 * Jalankan : php -S 127.0.0.1:8000
 * Kunci    : AETHER_PASS="secretpass" php -S 127.0.0.1:8000   (mandatory if hosted)
 */

const DATA_DIR  = __DIR__ . '/aether_data';
const MAX_BODY  = 65536;
const MAX_ITEMS = 200;

date_default_timezone_set(getenv('AETHER_TZ') ?: 'Asia/Jakarta');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Strict',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

$_SESSION['csrf']      ??= bin2hex(random_bytes(32));
$_SESSION['req_count'] ??= 0;
$_SESSION['req_count']++;

$nonce    = base64_encode(random_bytes(16));
$password = (string)(getenv('AETHER_PASS') ?: '');
$authed   = $password === '' || !empty($_SESSION['authed']);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; form-action 'self'");

/* ===================== helper ===================== */
function out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $msg, int $code = 400): never
{
    out(['error' => $msg], $code);
}

function body(): array
{
    $raw = (string)file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
    if (strlen($raw) > MAX_BODY) fail('Payload terlalu besar (maks 64 KB).', 413);
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}
function str(array $a, string $k, string $def = ''): string
{
    return isset($a[$k]) && is_scalar($a[$k]) ? (string)$a[$k] : $def;
}
function cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
}

function store(?callable $mutate = null): array
{
    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0700, true)) fail('Data directory could not be created.', 500);
    $guard = "<?php exit; ?>\n";
    $fp = @fopen(DATA_DIR . '/store.php', 'c+');
    if (!$fp) fail('Data file could not be opened.', 500);
    flock($fp, $mutate ? LOCK_EX : LOCK_SH);
    $raw  = (string)stream_get_contents($fp);
    $data = json_decode(substr($raw, strlen($guard)), true) ?: [];
    $data += ['notes' => [], 'tasks' => []];
    if ($mutate) {
        $data = $mutate($data);
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, $guard . json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
        fflush($fp);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return $data;
}

function calc(string $expr): float
{
    if (strlen($expr) > 200) throw new InvalidArgumentException('Expression too long.');
    $expr = str_replace(' ', '', $expr);
    if ($expr === '' || !preg_match('/^(?:\d+(?:\.\d+)?|[-+*\/%^()])+$/', $expr)) {
        throw new InvalidArgumentException('Only numbers and + - * / % ^ ( ) are supported.');
    }
    preg_match_all('/\d+(?:\.\d+)?|[-+*\/%^()]/', $expr, $m);
    $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2, '%' => 2, 'u' => 3, '^' => 4];
    $nums = [];
    $ops = [];
    $prev = null;
    $apply = function () use (&$nums, &$ops) {
        $op = array_pop($ops);
        if ($nums === [] || ($op !== 'u' && count($nums) < 2)) throw new InvalidArgumentException('Expression is incomplete.');
        $b = array_pop($nums);
        if ($op === 'u') {
            $nums[] = -$b;
            return;
        }
        $a = array_pop($nums);
        if (($op === '/' || $op === '%') && $b == 0) throw new InvalidArgumentException('Cannot divide by zero.');
        $nums[] = match ($op) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => $a / $b,
            '%' => fmod($a, $b),
            '^' => $a ** $b
        };
    };
    foreach ($m[0] as $t) {
        $unaryPos = $prev === null || $prev === '(' || isset($prec[$prev]);
        if (is_numeric($t)) $nums[] = (float)$t;
        elseif ($t === '(') $ops[] = $t;
        elseif ($t === ')') {
            while ($ops && end($ops) !== '(') $apply();
            if (!$ops) throw new InvalidArgumentException('Parentheses are not balanced.');
            array_pop($ops);
        } elseif ($unaryPos && ($t === '-' || $t === '+')) {
            if ($t === '-') $ops[] = 'u';
        } else {
            while ($ops && end($ops) !== '(' && ($prec[end($ops)] > $prec[$t] || ($prec[end($ops)] === $prec[$t] && $t !== '^'))) $apply();
            $ops[] = $t;
        }
        $prev = $t;
    }
    while ($ops) {
        if (end($ops) === '(') throw new InvalidArgumentException('Parentheses are not balanced.');
        $apply();
    }
    if (count($nums) !== 1) throw new InvalidArgumentException('Expression is invalid.');
    return $nums[0];
}

function make_password(int $len): string
{
    $len = max(8, min(64, $len));
    $sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#$%^&*_-+=?'];
    $chars = [];
    foreach ($sets as $s) $chars[] = $s[random_int(0, strlen($s) - 1)];
    $all = implode('', $sets);
    while (count($chars) < $len) $chars[] = $all[random_int(0, strlen($all) - 1)];
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}
function uuid4(): string
{
    $d = random_bytes(16);
    $d[6] = chr(ord($d[6]) & 0x0f | 0x40);
    $d[8] = chr(ord($d[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}
function extensions(): array
{
    $e = get_loaded_extensions();
    sort($e, SORT_FLAG_CASE | SORT_STRING);
    return $e;
}

/* ===================== API ===================== */
if (isset($_GET['api'])) {
    $action = is_string($_GET['api']) ? $_GET['api'] : '';
    $post   = $_SERVER['REQUEST_METHOD'] === 'POST';
    $t0     = microtime(true);

    if ($post && !hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) fail('Invalid CSRF token. Please reload the page.', 403);

    if ($action === 'login' && $post) {
        usleep(400000);
        if (!hash_equals($password, str(body(), 'password'))) fail('Invalid password.', 401);
        session_regenerate_id(true);
        $_SESSION['authed'] = true;
        out(['ok' => true]);
    }
    if (!$authed) fail('Belum login.', 401);
    if ($action === 'logout' && $post) {
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
    }

    if ($post) {
        $now = time();
        $hits = array_filter($_SESSION['hits'] ?? [], fn($t) => $t > $now - 10);
        if (count($hits) >= 60) fail('Too fast. Wait a few seconds.', 429);
        $hits[] = $now;
        $_SESSION['hits'] = $hits;
    }
    $reqCount = $_SESSION['req_count'];
    session_write_close();

    try {
        if ($action === 'telemetry') {
            $free  = (float)(@disk_free_space(__DIR__) ?: 0);
            $total = (float)(@disk_total_space(__DIR__) ?: 1);
            $load  = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
            $op    = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
            out([
                'php' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'os' => PHP_OS_FAMILY . ' (' . php_uname('m') . ')',
                'time' => date('H:i:s'),
                'mem' => round(memory_get_usage() / 1048576, 2),
                'peak' => round(memory_get_peak_usage() / 1048576, 2),
                'limit' => ini_get('memory_limit'),
                'disk_free' => round($free / 1073741824, 1),
                'disk_pct' => round((1 - $free / $total) * 100, 1),
                'load' => $load ? round($load[0], 2) : null,
                'ext' => count(get_loaded_extensions()),
                'opcache' => (bool)($op['opcache_enabled'] ?? false),
                'req' => $reqCount,
            ]);
        }

        if ($action === 'extensions') {
            out(['extensions' => array_map(fn($e) => ['name' => $e, 'version' => phpversion($e) ?: 'core'], extensions())]);
        }

        if ($action === 'data') out(store());

        if ($action === 'note' && $post) {
            $in = body();
            $op = str($in, 'op');
            $id = str($in, 'id');
            $text = cut(trim(str($in, 'text')), 2000);
            out(store(function (array $d) use ($op, $id, $text) {
                if ($op === 'add' && $text !== '') {
                    array_unshift($d['notes'], ['id' => bin2hex(random_bytes(6)), 'text' => $text, 'pin' => false, 'time' => date('d M H:i')]);
                    $d['notes'] = array_slice($d['notes'], 0, MAX_ITEMS);
                } elseif ($op === 'delete') {
                    $d['notes'] = array_values(array_filter($d['notes'], fn($n) => $n['id'] !== $id));
                } else {
                    foreach ($d['notes'] as &$n) {
                        if ($n['id'] !== $id) continue;
                        if ($op === 'pin') $n['pin'] = !$n['pin'];
                        if ($op === 'edit' && $text !== '') $n['text'] = $text;
                    }
                }
                return $d;
            }));
        }

        if ($action === 'task' && $post) {
            $in = body();
            $op = str($in, 'op');
            $id = str($in, 'id');
            $col = str($in, 'col', 'todo');
            $text = cut(trim(str($in, 'text')), 300);
            if (!in_array($col, ['todo', 'doing', 'done'], true)) fail('Invalid column.');
            out(store(function (array $d) use ($op, $id, $col, $text) {
                if ($op === 'add' && $text !== '' && count($d['tasks']) < MAX_ITEMS) {
                    $d['tasks'][] = ['id' => bin2hex(random_bytes(6)), 'text' => $text, 'col' => $col];
                } elseif ($op === 'delete') {
                    $d['tasks'] = array_values(array_filter($d['tasks'], fn($t) => $t['id'] !== $id));
                } elseif ($op === 'move') {
                    foreach ($d['tasks'] as &$t) if ($t['id'] === $id) $t['col'] = $col;
                }
                return $d;
            }));
        }

        if ($action === 'tool' && $post) {
            $in = body();
            $tool = str($in, 'tool');
            $text = str($in, 'text');
            $key = str($in, 'key');
            $res = '';
            switch ($tool) {
                case 'encrypt':
                    if ($text === '' || $key === '') fail('Text and key are required.');
                    $salt = random_bytes(16);
                    $iv = random_bytes(12);
                    $tag = '';
                    $k = hash_pbkdf2('sha256', $key, $salt, 210000, 32, true);
                    $enc = openssl_encrypt($text, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag);
                    $res = base64_encode($salt . $iv . $tag . $enc);
                    break;
                case 'decrypt':
                    $raw = base64_decode(trim($text), true);
                    if ($raw === false || strlen($raw) < 45) fail('Invalid payload.');
                    $k = hash_pbkdf2('sha256', $key, substr($raw, 0, 16), 210000, 32, true);
                    $res = openssl_decrypt(substr($raw, 44), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 16, 12), substr($raw, 28, 16));
                    if ($res === false) fail('Decryption failed. The key might be incorrect or the data has been tampered with.');
                    break;
                case 'bcrypt':
                    $res = password_hash($text, PASSWORD_BCRYPT);
                    break;
                case 'verify':
                    $res = password_verify($text, $key) ? 'MATCH ✔' : 'NOT MATCH ✘';
                    break;
                case 'hmac':
                    $res = hash_hmac('sha256', $text, $key);
                    break;
                case 'hash':
                    foreach (['md5', 'sha1', 'sha256', 'sha512'] as $a) $res .= strtoupper($a) . ":\n" . hash($a, $text) . "\n\n";
                    break;
                case 'b64enc':
                    $res = base64_encode($text);
                    break;
                case 'b64dec':
                    $res = base64_decode(trim($text), true);
                    if ($res === false) fail('Invalid Base64 string.');
                    break;
                case 'urlenc':
                    $res = rawurlencode($text);
                    break;
                case 'urldec':
                    $res = rawurldecode($text);
                    break;
                case 'json':
                    $j = json_decode($text, false, 128, JSON_THROW_ON_ERROR);
                    $res = json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    break;
                case 'jwt':
                    $p = explode('.', trim($text));
                    if (count($p) !== 3) fail('JWS must consist of 3 parts.');
                    $dec = fn($s) => json_decode((string)base64_decode(strtr($s, '-_', '+/')), true, 64, JSON_THROW_ON_ERROR);
                    $res = json_encode(['header' => $dec($p[0]), 'payload' => $dec($p[1]), 'signature' => 'NOT VERIFIED'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    break;
                case 'regex': // key = pola lengkap, mis. /\d+/i
                    if (strlen($key) > 300 || strlen($text) > 10000) fail('Pattern or text is too long.');
                    ini_set('pcre.backtrack_limit', '100000');
                    $n = @preg_match_all($key, $text, $m, PREG_SET_ORDER);
                    if ($n === false) fail('Regex error: ' . preg_last_error_msg());
                    $res = "$n kecocokan\n";
                    foreach (array_slice($m, 0, 100) as $i => $g) $res .= '#' . ($i + 1) . ' ' . json_encode($g, JSON_UNESCAPED_UNICODE) . "\n";
                    break;
                case 'password':
                    $res = make_password((int)($text ?: 20));
                    break;
                case 'uuid':
                    $res = uuid4();
                    break;
                default:
                    fail('Unknown tool.');
            }
            out(['result' => $res, 'ms' => round((microtime(true) - $t0) * 1000, 2)]);
        }

        if ($action === 'terminal' && $post) {
            [$cmd, $arg] = array_pad(preg_split('/\s+/', trim(str(body(), 'cmd')), 2), 2, '');
            $cmd = strtolower($cmd);
            $type = 'info';
            switch ($cmd) {
                case 'help':
                    $res = "SERVER COMMAND\n  sysinfo | neofetch | date | ip | ext [filter]\n  bench              benchmark 150k SHA-256\n  calc <expression>    example: calc (2+3)*4^2\n  hash <text>        SHA-256\n  uuid | passgen [n]\n  todo <text>        add task\n  note <text>        add notes\n\LOCAL COMMAND\n  goto <menu> | theme <cyan|violet|emerald|amber> | history | clear\n  Tab = complete the command, ↑/↓ = history";
                    break;
                case 'sysinfo':
                case 'neofetch':
                    $res = sprintf(
                        "     /\\        AETHER OS 3.0\n    /  \\       ----------------\n   / /\\ \\      PHP    : %s (%s)\n  / ____ \\     OS     : %s %s\n /_/    \\_\\    Memory : %.2f MB / %s\n               Ext    : %d\n               Server : %s",
                        PHP_VERSION,
                        PHP_SAPI,
                        php_uname('s'),
                        php_uname('r'),
                        memory_get_usage() / 1048576,
                        ini_get('memory_limit'),
                        count(get_loaded_extensions()),
                        $_SERVER['SERVER_SOFTWARE'] ?? '-'
                    );
                    $type = 'success';
                    break;
                case 'bench':
                    $s = microtime(true);
                    $h = 'aether';
                    for ($i = 0; $i < 150000; $i++) $h = hash('sha256', $h . $i);
                    $el = microtime(true) - $s;
                    $res = sprintf("150.000 rounds in %.2f ms (%s hash/detik)", $el * 1000, number_format(150000 / $el));
                    $type = 'success';
                    break;
                case 'calc':
                    $res = '= ' . calc($arg);
                    $type = 'success';
                    break;
                case 'hash':
                    if ($arg === '') fail('Use: hash <text>');
                    $res = hash('sha256', $arg);
                    $type = 'success';
                    break;
                case 'uuid':
                    $res = uuid4();
                    $type = 'success';
                    break;
                case 'passgen':
                    $res = make_password((int)($arg ?: 20));
                    $type = 'success';
                    break;
                case 'ext':
                    $e = array_filter(extensions(), fn($x) => $arg === '' || stripos($x, $arg) !== false);
                    $res = $e ? implode(', ', $e) : 'No matches found.';
                    break;
                case 'ip':
                    $res = 'IP    : ' . ($_SERVER['REMOTE_ADDR'] ?? '-') . "\nAGENT : " . ($_SERVER['HTTP_USER_AGENT'] ?? '-');
                    break;
                case 'date':
                    $res = date('c') . ' [' . date_default_timezone_get() . ']';
                    break;
                case 'todo':
                case 'note':
                    $v = cut(trim($arg), 300);
                    if ($v === '') fail("Use: $cmd <text>");
                    store(function (array $d) use ($cmd, $v) {
                        $id = bin2hex(random_bytes(6));
                        if ($cmd === 'todo') $d['tasks'][] = ['id' => $id, 'text' => $v, 'col' => 'todo'];
                        else array_unshift($d['notes'], ['id' => $id, 'text' => $v, 'pin' => false, 'time' => date('d M H:i')]);
                        return $d;
                    });
                    $res = "Saved: $v";
                    $type = 'success';
                    break;
                default:
                    $res = "Unknown command: '$cmd'. Type 'help' for assistance.";
                    $type = 'error';
            }
            out(['output' => $res, 'type' => $type, 'ms' => round((microtime(true) - $t0) * 1000, 2)]);
        }
        fail('Endpoint not found.', 404);
    } catch (InvalidArgumentException | JsonException $e) {
        fail($e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="cyan">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AETHER OS v3 || Native PHP Cyber-Deck</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>Æ</text></svg>">
    <style>
        :root {
            --bg: #04060b;
            --card: rgba(12, 17, 29, .74);
            --deep: rgba(3, 5, 10, .7);
            --line: rgba(148, 163, 184, .14);
            --text: #f1f5f9;
            --mut: #94a3b8;
            --a: #38bdf8;
            --a2: #a855f7;
            --rgb: 56, 189, 248;
            --ok: #34d399;
            --warn: #fbbf24;
            --err: #fb7185;
            --mono: ui-monospace, Menlo, Consolas, monospace
        }

        [data-theme=violet] {
            --a: #c084fc;
            --a2: #f472b6;
            --rgb: 192, 132, 252
        }

        [data-theme=emerald] {
            --a: #34d399;
            --a2: #22d3ee;
            --rgb: 52, 211, 153
        }

        [data-theme=amber] {
            --a: #fbbf24;
            --a2: #fb7185;
            --rgb: 251, 191, 36
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0
        }

        body {
            background: var(--bg);
            color: var(--text);
            font: 14px/1.5 -apple-system, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh
        }

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            background: radial-gradient(600px at 0 0, rgba(var(--rgb), .14), transparent), radial-gradient(600px at 100% 100%, rgba(168, 85, 247, .1), transparent)
        }

        #bg {
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none
        }

        .app {
            display: grid;
            grid-template-columns: 212px minmax(0, 1fr);
            gap: 18px;
            max-width: 1340px;
            margin: auto;
            padding: 18px
        }

        aside {
            position: sticky;
            top: 18px;
            height: calc(100vh - 36px);
            display: flex;
            flex-direction: column;
            gap: 6px;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 14px;
            overflow: auto
        }

        .brand {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 12px
        }

        .brand b {
            letter-spacing: .14em;
            font-size: 13px
        }

        .mark {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-weight: 900;
            color: #04060b;
            background: linear-gradient(135deg, var(--a), var(--a2));
            box-shadow: 0 0 22px rgba(var(--rgb), .4)
        }

        .nav {
            background: none;
            border: 0;
            color: var(--mut);
            text-align: left;
            padding: 9px 12px;
            border-radius: 10px;
            cursor: pointer;
            font: 600 13px inherit;
            font-family: inherit;
            white-space: nowrap
        }

        .nav.on {
            background: rgba(var(--rgb), .14);
            color: var(--a)
        }

        .foot {
            margin-top: auto;
            display: flex;
            flex-direction: column;
            gap: 8px
        }

        .dots {
            display: flex;
            gap: 8px
        }

        .dot {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid transparent;
            cursor: pointer
        }

        .dot.on {
            border-color: #fff
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px
        }

        h1 {
            font-size: 21px
        }

        .mut {
            color: var(--mut);
            font: 11.5px var(--mono)
        }

        .view {
            display: none
        }

        .view.on {
            display: block;
            animation: up .25s
        }

        @keyframes up {
            from {
                opacity: 0;
                transform: translateY(8px)
            }
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 14px
        }

        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
            min-width: 0
        }

        .c3 {
            grid-column: span 3
        }

        .c4 {
            grid-column: span 4
        }

        .c5 {
            grid-column: span 5
        }

        .c6 {
            grid-column: span 6
        }

        .c7 {
            grid-column: span 7
        }

        .c12 {
            grid-column: span 12
        }

        .label {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            color: var(--mut);
            font: 11px var(--mono);
            text-transform: uppercase;
            letter-spacing: .1em;
            margin-bottom: 10px
        }

        .big {
            font-size: 26px;
            font-weight: 800
        }

        .bar {
            height: 5px;
            background: var(--line);
            border-radius: 9px;
            margin-top: 10px;
            overflow: hidden
        }

        .bar i {
            display: block;
            height: 100%;
            width: 0;
            background: linear-gradient(90deg, var(--a), var(--a2));
            transition: width .4s
        }

        canvas.chart {
            width: 100%;
            height: 110px;
            display: block
        }

        input,
        textarea,
        select {
            width: 100%;
            background: var(--deep);
            color: var(--text);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 9px 11px;
            font: 13px var(--mono);
            outline: none
        }

        input:focus,
        textarea:focus,
        select:focus {
            border-color: var(--a)
        }

        textarea {
            min-height: 130px;
            resize: vertical
        }

        select option {
            background: #0c111d
        }

        .btn {
            border: 0;
            border-radius: 9px;
            padding: 9px 15px;
            font-weight: 700;
            cursor: pointer;
            color: #04060b;
            background: linear-gradient(135deg, var(--a), var(--a2));
            white-space: nowrap
        }

        .chip {
            background: rgba(148, 163, 184, .1);
            border: 1px solid var(--line);
            color: var(--mut);
            border-radius: 7px;
            padding: 4px 10px;
            font: 11px var(--mono);
            cursor: pointer
        }

        .chip:hover,
        .chip.on {
            color: var(--a);
            border-color: var(--a)
        }

        button:focus-visible {
            outline: 2px solid var(--a);
            outline-offset: 2px
        }

        .row {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap
        }

        .row>input,
        .row>select {
            flex: 1;
            min-width: 140px;
            width: auto
        }

        .stack {
            display: flex;
            flex-direction: column;
            gap: 10px
        }

        .scroll {
            max-height: 380px;
            overflow: auto
        }

        #term {
            height: 300px;
            overflow: auto;
            background: var(--deep);
            border-radius: 10px;
            padding: 12px;
            font: 12.5px/1.6 var(--mono);
            white-space: pre-wrap;
            word-break: break-word;
            margin-bottom: 10px
        }

        .l-cmd {
            color: var(--a)
        }

        .l-success {
            color: var(--ok)
        }

        .l-warn {
            color: var(--warn)
        }

        .l-error {
            color: var(--err)
        }

        .item {
            background: var(--deep);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            display: flex;
            justify-content: space-between;
            gap: 10px
        }

        .item p {
            white-space: pre-wrap;
            word-break: break-word
        }

        .item.pin {
            border-color: var(--a)
        }

        .col {
            min-height: 220px
        }

        .col.over {
            border-color: var(--a)
        }

        .col .item {
            cursor: grab;
            margin-top: 8px
        }

        .ic {
            background: none;
            border: 0;
            color: var(--mut);
            cursor: pointer;
            font-size: 14px;
            padding: 2px 5px
        }

        .ic:hover {
            color: var(--a)
        }

        .timer {
            font: 800 54px var(--mono);
            text-align: center
        }

        .exts {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 8px;
            margin-top: 12px
        }

        #pal {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, .65);
            display: none;
            justify-content: center;
            align-items: start;
            padding-top: 12vh;
            z-index: 9
        }

        #pal.open {
            display: flex
        }

        .palbox {
            width: min(520px, 92vw);
            background: #0c1220;
            border: 1px solid rgba(var(--rgb), .45);
            border-radius: 14px;
            padding: 10px
        }

        .pi {
            display: block;
            width: 100%;
            text-align: left;
            background: none;
            border: 0;
            color: #cbd5e1;
            padding: 9px 12px;
            border-radius: 8px;
            cursor: pointer
        }

        .pi.on {
            background: rgba(var(--rgb), .16);
            color: var(--a)
        }

        #toast {
            position: fixed;
            right: 18px;
            bottom: 18px;
            z-index: 20;
            background: #0c1220;
            border: 1px solid var(--a);
            border-radius: 10px;
            padding: 10px 16px;
            opacity: 0;
            pointer-events: none;
            transition: .25s
        }

        #toast.show {
            opacity: 1
        }

        .login {
            max-width: 340px;
            margin: 18vh auto
        }

        @media(max-width:920px) {
            .app {
                grid-template-columns: 1fr;
                padding: 10px 10px 80px
            }

            aside {
                position: fixed;
                top: auto;
                bottom: 8px;
                left: 8px;
                right: 8px;
                height: auto;
                flex-direction: row;
                z-index: 5;
                background: #0c1220
            }

            .brand,
            .foot {
                display: none
            }

            .c3,
            .c4 {
                grid-column: span 6
            }

            .c5,
            .c6,
            .c7 {
                grid-column: span 12
            }
        }

        @media(prefers-reduced-motion:reduce) {
            * {
                animation: none !important;
                transition: none !important
            }
        }
    </style>
</head>

<body>
    <?php if (!$authed): ?>
        <form class="card login stack" id="login">
            <div class="brand">
                <div class="mark">Æ</div><b>AETHER OS</b>
            </div>
            <input type="password" id="pw" placeholder="Password" autofocus required>
            <button class="btn">Masuk</button>
            <div class="mut" id="lmsg"></div>
        </form>
        <script nonce="<?= $nonce ?>">
            document.getElementById('login').onsubmit = async e => {
                e.preventDefault();
                const r = await fetch('?api=login', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-Token': '<?= $_SESSION['csrf'] ?>'
                    },
                    body: JSON.stringify({
                        password: document.getElementById('pw').value
                    })
                });
                if (r.ok) location.reload();
                else document.getElementById('lmsg').textContent = (await r.json()).error;
            };
        </script>
    <?php else: ?>
        <canvas id="bg"></canvas>
        <div class="app">
            <aside>
                <div class="brand">
                    <div class="mark">Æ</div>
                    <div><b>AETHER OS</b>
                        <div class="mut">v3.0</div>
                    </div>
                </div>
                <button class="nav on" data-v="overview">◈ Overview</button>
                <button class="nav" data-v="tasks">▦ Tasks</button>
                <button class="nav" data-v="notes">✎ Notes</button>
                <button class="nav" data-v="tools">⚒ Toolbox</button>
                <button class="nav" data-v="focus">◷ Focus</button>
                <button class="nav" data-v="system">⬡ System</button>
                <div class="foot">
                    <div class="dots">
                        <button class="dot" data-t="cyan" style="background:#38bdf8" aria-label="cyan"></button>
                        <button class="dot" data-t="violet" style="background:#c084fc" aria-label="violet"></button>
                        <button class="dot" data-t="emerald" style="background:#34d399" aria-label="emerald"></button>
                        <button class="dot" data-t="amber" style="background:#fbbf24" aria-label="amber"></button>
                    </div>
                    <button class="chip" id="sfx"></button>
                    <?php if ($password !== ''): ?><button class="chip" id="logout">Logout</button><?php endif; ?>
                </div>
            </aside>

            <main>
                <header>
                    <div>
                        <h1 id="title">Overview</h1>
                        <div class="mut" id="status">connecting...</div>
                    </div>
                    <button class="chip" id="openpal">Ctrl + K</button>
                </header>

                <section class="view on" id="v-overview">
                    <div class="grid">
                        <div class="card c3">
                            <div class="label">PHP <span id="sapi"></span></div>
                            <div class="big" id="php">-</div>
                            <div class="mut" id="os"></div>
                        </div>
                        <div class="card c3">
                            <div class="label">Memory</div>
                            <div class="big" id="mem">-</div>
                            <div class="mut" id="peak"></div>
                        </div>
                        <div class="card c3">
                            <div class="label">Disk</div>
                            <div class="big" id="disk">-</div>
                            <div class="mut" id="dfree"></div>
                            <div class="bar"><i id="dbar"></i></div>
                        </div>
                        <div class="card c3">
                            <div class="label">Task done</div>
                            <div class="big" id="done">-</div>
                            <div class="mut" id="dtext"></div>
                            <div class="bar"><i id="tbar"></i></div>
                        </div>
                        <div class="card c6">
                            <div class="label">Latency API (ms) <span id="lat"></span></div><canvas class="chart" id="clat"></canvas>
                        </div>
                        <div class="card c6">
                            <div class="label">CPU load (1 minute) <span id="load"></span></div><canvas class="chart" id="cload"></canvas>
                        </div>
                        <div class="card c12">
                            <div class="label">Backend PHP Shell <span id="ms">ready</span></div>
                            <div id="term">AETHER Shell 3.0 — type 'help' to get started.</div>
                            <form class="row" id="tform"><input id="tin" placeholder="help, neofetch, calc (2+3)*4, todo beli kopi" autocomplete="off"><button class="btn">RUN</button></form>
                        </div>
                    </div>
                </section>

                <section class="view" id="v-tasks">
                    <form class="row card" id="kform" style="margin-bottom:14px"><input id="kin" placeholder="Task baru..." maxlength="300"><button class="btn">Add</button></form>
                    <div class="grid">
                        <div class="card c4 col" data-col="todo">
                            <div class="label">To do</div>
                        </div>
                        <div class="card c4 col" data-col="doing">
                            <div class="label">Doing</div>
                        </div>
                        <div class="card c4 col" data-col="done">
                            <div class="label">Done</div>
                        </div>
                    </div>
                </section>

                <section class="view" id="v-notes">
                    <div class="card stack">
                        <textarea id="nin" placeholder="Tulis catatan... (Ctrl+Enter untuk simpan)" maxlength="2000" style="min-height:80px"></textarea>
                        <div class="row"><input id="nsearch" placeholder="Cari catatan..."><button class="btn" id="nadd">Save</button><button class="chip" id="nexport">Export JSON</button></div>
                        <div class="stack" id="nlist"></div>
                    </div>
                </section>

                <section class="view" id="v-tools">
                    <div class="grid">
                        <div class="card c6 stack">
                            <div class="label">Input</div>
                            <select id="tool">
                                <option value="encrypt">AES-256-GCM Encrypt</option>
                                <option value="decrypt">AES-256-GCM Decrypt</option>
                                <option value="bcrypt">Bcrypt Hash</option>
                                <option value="verify">Bcrypt Verify (hash in the key column)</option>
                                <option value="hmac">HMAC-SHA256</option>
                                <option value="hash">Multi Hash</option>
                                <option value="b64enc">Base64 Encode</option>
                                <option value="b64dec">Base64 Decode</option>
                                <option value="urlenc">URL Encode</option>
                                <option value="urldec">URL Decode</option>
                                <option value="json">JSON Formatter</option>
                                <option value="jwt">JWT Decoder</option>
                                <option value="regex">Regex Tester (pattern in the key column)</option>
                                <option value="password">Password Generator (input = length)</option>
                                <option value="uuid">UUID v4</option>
                            </select>
                            <input id="key" placeholder="Key / regex pattern / hash" autocomplete="off">
                            <textarea id="xin" placeholder="Input text..."></textarea>
                            <div class="row"><button class="btn" id="run">Run</button><span class="mut" id="xms"></span></div>
                        </div>
                        <div class="card c6 stack">
                            <div class="label">Output <span><button class="chip" id="swap">Use as input</button> <button class="chip" id="copy">Copy</button></span></div>
                            <textarea id="xout" readonly style="min-height:260px"></textarea>
                        </div>
                    </div>
                </section>

                <section class="view" id="v-focus">
                    <div class="card stack" style="max-width:440px;margin:auto">
                        <div class="label">Pomodoro <span id="pcount">0 sesi</span></div>
                        <div class="timer" id="clock">25:00</div>
                        <div class="bar"><i id="pbar"></i></div>
                        <div class="row" style="justify-content:center">
                            <button class="chip on" data-min="25">Focus 25</button><button class="chip" data-min="5">Break 5</button><button class="chip" data-min="15">Break 15</button>
                        </div>
                        <div class="row" style="justify-content:center"><button class="btn" id="pstart">Start</button><button class="chip" id="preset">Reset</button></div>
                    </div>
                </section>

                <section class="view" id="v-system">
                    <div class="card">
                        <div class="label">Extensions PHP <span id="etotal"></span></div>
                        <div class="mut" id="sysline" style="margin-bottom:10px"></div>
                        <input id="esearch" placeholder="Search extensions...">
                        <div class="exts" id="egrid"></div>
                    </div>
                </section>
            </main>
        </div>

        <div id="pal">
            <div class="palbox"><input id="pin" placeholder="Type command..." autocomplete="off">
                <div id="plist"></div>
            </div>
        </div>
        <div id="toast" role="status"></div>

        <script nonce="<?= $nonce ?>">
            const CSRF = '<?= $_SESSION['csrf'] ?>';
            const $ = s => document.querySelector(s),
                $$ = s => [...document.querySelectorAll(s)];
            const el = (tag, cls = '', text = '') => {
                const e = document.createElement(tag);
                e.className = cls;
                e.textContent = text;
                return e;
            };
            const pref = {
                get: (k, d) => {
                    try {
                        return localStorage.getItem('ae_' + k) ?? d;
                    } catch {
                        return d;
                    }
                },
                set: (k, v) => {
                    try {
                        localStorage.setItem('ae_' + k, v);
                    } catch {}
                }
            };

            let toastT;

            function toast(m) {
                const t = $('#toast');
                t.textContent = m;
                t.classList.add('show');
                clearTimeout(toastT);
                toastT = setTimeout(() => t.classList.remove('show'), 2500);
            }
            async function api(name, data) {
                const r = await fetch('?api=' + name, data ? {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': CSRF
                    },
                    body: JSON.stringify(data)
                } : {});
                const j = await r.json().catch(() => ({
                    error: 'Invalid server response'
                }));
                if (r.status === 401) location.reload();
                if (!r.ok || j.error) {
                    toast(j.error || 'Gagal');
                    throw new Error(j.error);
                }
                return j;
            }

            /* tema & suara */
            let sfx = pref.get('sfx', '0') === '1',
                ac;

            function beep(f = 660) {
                if (!sfx) return;
                try {
                    ac ||= new AudioContext();
                    const o = ac.createOscillator(),
                        g = ac.createGain();
                    o.frequency.value = f;
                    g.gain.setValueAtTime(.04, ac.currentTime);
                    g.gain.exponentialRampToValueAtTime(.0001, ac.currentTime + .06);
                    o.connect(g).connect(ac.destination);
                    o.start();
                    o.stop(ac.currentTime + .06);
                } catch {}
            }
            const sfxLabel = () => $('#sfx').textContent = 'SFX: ' + (sfx ? 'ON' : 'OFF');
            sfxLabel();
            $('#sfx').onclick = () => {
                sfx = !sfx;
                pref.set('sfx', sfx ? '1' : '0');
                sfxLabel();
                beep(880);
            };

            function theme(t) {
                if (!['cyan', 'violet', 'emerald', 'amber'].includes(t)) return false;
                document.documentElement.dataset.theme = t;
                $$('.dot').forEach(d => d.classList.toggle('on', d.dataset.t === t));
                pref.set('theme', t);
                return true;
            }
            theme(pref.get('theme', 'cyan'));
            $$('.dot').forEach(d => d.onclick = () => {
                theme(d.dataset.t);
                beep();
            });
            if ($('#logout')) $('#logout').onclick = async () => {
                await api('logout', {});
                location.reload();
            };

            /* navigasi */
            const VIEWS = ['overview', 'tasks', 'notes', 'tools', 'focus', 'system'];

            function go(v) {
                if (!VIEWS.includes(v)) return false;
                $$('.view').forEach(s => s.classList.toggle('on', s.id === 'v-' + v));
                $$('.nav').forEach(b => b.classList.toggle('on', b.dataset.v === v));
                $('#title').textContent = v[0].toUpperCase() + v.slice(1);
                history.replaceState(null, '', '#' + v);
                if (v === 'system') loadExt();
                beep(520);
                return true;
            }
            $$('.nav').forEach(b => b.onclick = () => go(b.dataset.v));

            /* telemetri & grafik */
            const hist = {
                lat: [],
                load: []
            };

            function chart(canvas, data) {
                if (!canvas.clientWidth) return;
                const d = devicePixelRatio,
                    w = canvas.width = canvas.clientWidth * d,
                    h = canvas.height = canvas.clientHeight * d,
                    c = canvas.getContext('2d');
                if (data.length < 2) return;
                const max = Math.max(...data) * 1.2 || 1,
                    color = getComputedStyle(document.documentElement).getPropertyValue('--rgb');
                c.beginPath();
                data.forEach((v, i) => {
                    const x = i / 39 * w,
                        y = h - v / max * (h - 6 * d) - 3 * d;
                    i ? c.lineTo(x, y) : c.moveTo(x, y);
                });
                c.strokeStyle = `rgb(${color})`;
                c.lineWidth = 2 * d;
                c.stroke();
                c.lineTo((data.length - 1) / 39 * w, h);
                c.lineTo(0, h);
                c.fillStyle = `rgba(${color},.13)`;
                c.fill();
            }
            async function poll() {
                if (!document.hidden) try {
                    const t = performance.now(),
                        r = await fetch('?api=telemetry');
                    if (!r.ok) throw 0;
                    const d = await r.json(),
                        rtt = Math.round(performance.now() - t);
                    hist.lat.push(rtt);
                    if (d.load !== null) hist.load.push(d.load);
                    for (const k in hist)
                        if (hist[k].length > 40) hist[k].shift();
                    $('#status').textContent = `● ONLINE · ${rtt} ms · server ${d.time}`;
                    $('#php').textContent = d.php;
                    $('#sapi').textContent = d.sapi;
                    $('#os').textContent = d.os;
                    $('#mem').textContent = d.mem + ' MB';
                    $('#peak').textContent = `peak ${d.peak} MB · limit ${d.limit==='-1'?'unlimited':d.limit}`;
                    $('#disk').textContent = d.disk_pct + '%';
                    $('#dfree').textContent = d.disk_free + ' GB empty';
                    $('#dbar').style.width = d.disk_pct + '%';
                    $('#lat').textContent = rtt + ' ms';
                    $('#load').textContent = d.load ?? 'not available';
                    $('#sysline').textContent = `OPcache: ${d.opcache?'active':'inactive'} · ${d.ext} extensions · ${d.req} requests this session`;
                    chart($('#clat'), hist.lat);
                    chart($('#cload'), hist.load);
                } catch {
                    $('#status').textContent = '○ OFFLINE';
                }
                setTimeout(poll, 3000);
            }

            /* data: tasks & notes */
            let db = {
                notes: [],
                tasks: []
            };
            const update = d => {
                db = d;
                renderTasks();
                renderNotes();
            };
            const task = (o) => api('task', o).then(update),
                note = (o) => api('note', o).then(update);
            const btn = (label, title, fn) => {
                const b = el('button', 'ic', label);
                b.title = title;
                b.setAttribute('aria-label', title);
                b.onclick = fn;
                return b;
            };
            const COLS = ['todo', 'doing', 'done'];

            function renderTasks() {
                $$('.col').forEach(col => {
                    col.querySelectorAll('.item').forEach(x => x.remove());
                    db.tasks.filter(t => t.col === col.dataset.col).forEach(t => {
                        const i = el('div', 'item');
                        i.draggable = true;
                        i.ondragstart = e => e.dataTransfer.setData('text', t.id);
                        const acts = el('div');
                        acts.style.whiteSpace = 'nowrap';
                        const n = COLS.indexOf(t.col);
                        if (n > 0) acts.append(btn('←', 'Move Left', () => task({
                            op: 'move',
                            id: t.id,
                            col: COLS[n - 1]
                        })));
                        if (n < 2) acts.append(btn('→', 'Move Right', () => task({
                            op: 'move',
                            id: t.id,
                            col: COLS[n + 1]
                        })));
                        acts.append(btn('×', 'Delete', () => task({
                            op: 'delete',
                            id: t.id
                        })));
                        i.append(el('p', '', t.text), acts);
                        col.append(i);
                    });
                });
                const total = db.tasks.length,
                    done = db.tasks.filter(t => t.col === 'done').length,
                    pct = total ? Math.round(done / total * 100) : 0;
                $('#done').textContent = pct + '%';
                $('#dtext').textContent = `${done} of ${total} tasks`;
                $('#tbar').style.width = pct + '%';
            }
            $$('.col').forEach(c => {
                c.ondragover = e => {
                    e.preventDefault();
                    c.classList.add('over');
                };
                c.ondragleave = () => c.classList.remove('over');
                c.ondrop = e => {
                    e.preventDefault();
                    c.classList.remove('over');
                    task({
                        op: 'move',
                        id: e.dataTransfer.getData('text'),
                        col: c.dataset.col
                    });
                };
            });
            $('#kform').onsubmit = e => {
                e.preventDefault();
                const t = $('#kin').value.trim();
                if (t) task({
                    op: 'add',
                    text: t
                }).then(() => $('#kin').value = '');
            };

            function renderNotes() {
                const q = $('#nsearch').value.toLowerCase();
                const list = db.notes.filter(n => n.text.toLowerCase().includes(q)).sort((a, b) => b.pin - a.pin);
                $('#nlist').replaceChildren(...list.map(n => {
                    const i = el('div', 'item' + (n.pin ? ' pin' : '')),
                        left = el('div'),
                        acts = el('div');
                    acts.style.whiteSpace = 'nowrap';
                    left.append(el('p', '', n.text), el('div', 'mut', n.time));
                    acts.append(btn(n.pin ? '★' : '☆', 'Pin', () => note({
                            op: 'pin',
                            id: n.id
                        })),
                        btn('✎', 'Edit', () => {
                            const t = prompt('Edit notes:', n.text);
                            if (t?.trim()) note({
                                op: 'edit',
                                id: n.id,
                                text: t
                            });
                        }),
                        btn('×', 'Delete', () => {
                            if (confirm('Delete this note?')) note({
                                op: 'delete',
                                id: n.id
                            });
                        }));
                    i.append(left, acts);
                    return i;
                }));
                if (!list.length) $('#nlist').append(el('div', 'mut', 'No notes found.'));
            }
            const addNote = () => {
                const t = $('#nin').value.trim();
                if (t) note({
                    op: 'add',
                    text: t
                }).then(() => {
                    $('#nin').value = '';
                    toast('Note saved');
                });
            };
            $('#nadd').onclick = addNote;
            $('#nin').onkeydown = e => {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) addNote();
            };
            $('#nsearch').oninput = renderNotes;
            $('#nexport').onclick = () => {
                const a = el('a');
                a.href = URL.createObjectURL(new Blob([JSON.stringify(db, null, 2)], {
                    type: 'application/json'
                }));
                a.download = 'aether-backup.json';
                a.click();
                URL.revokeObjectURL(a.href);
            };

            /* toolbox */
            $('#run').onclick = async () => {
                try {
                    const r = await api('tool', {
                        tool: $('#tool').value,
                        text: $('#xin').value,
                        key: $('#key').value
                    });
                    $('#xout').value = r.result;
                    $('#xms').textContent = r.ms + ' ms';
                    beep(820);
                } catch {
                    $('#xout').value = '';
                    $('#xms').textContent = '';
                }
            };
            $('#copy').onclick = () => navigator.clipboard?.writeText($('#xout').value).then(() => toast('Copied to clipboard')).catch(() => toast('Failed to copy')) ?? toast('Clipboard not supported');
            $('#swap').onclick = () => {
                $('#xin').value = $('#xout').value;
                $('#xout').value = '';
            };

            /* terminal */
            const CMDS = ['help', 'sysinfo', 'neofetch', 'bench', 'calc', 'hash', 'uuid', 'passgen', 'ext', 'ip', 'date', 'todo', 'note', 'goto', 'theme', 'history', 'clear'];
            let past = [],
                pos = -1;

            function line(t, c = '') {
                const term = $('#term');
                term.append(el('div', c, t));
                term.scrollTop = term.scrollHeight;
            }
            async function run(cmd) {
                cmd = cmd.trim();
                if (!cmd) return;
                past.unshift(cmd);
                pos = -1;
                const [name, ...rest] = cmd.split(/\s+/), c = name.toLowerCase(), arg = rest.join(' ').toLowerCase();
                if (c === 'clear') return $('#term').replaceChildren();
                line('$ ' + cmd, 'l-cmd');
                if (c === 'history') return line(past.slice().reverse().join('\n'));
                if (c === 'goto') return go(arg) || line('Menu: ' + VIEWS.join(', '), 'l-warn');
                if (c === 'theme') return theme(arg) ? line('Theme changed.', 'l-success') : line('Options: cyan, violet, emerald, amber', 'l-warn');
                try {
                    const r = await api('terminal', {
                        cmd
                    });
                    line(r.output, 'l-' + r.type);
                    $('#ms').textContent = 'exec ' + r.ms + ' ms';
                    if (c === 'todo' || c === 'note') api('data').then(update);
                    beep(r.type === 'error' ? 240 : 680);
                } catch (e) {
                    line(e.message, 'l-error');
                }
            }
            $('#tform').onsubmit = e => {
                e.preventDefault();
                run($('#tin').value);
                $('#tin').value = '';
            };
            $('#tin').onkeydown = e => {
                const i = e.target;
                if (e.key === 'ArrowUp' && pos < past.length - 1) {
                    e.preventDefault();
                    i.value = past[++pos];
                }
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    pos = Math.max(-1, pos - 1);
                    i.value = pos < 0 ? '' : past[pos];
                }
                if (e.key === 'Tab' && i.value) {
                    const m = CMDS.filter(c => c.startsWith(i.value));
                    if (m.length) {
                        e.preventDefault();
                        if (m.length === 1) i.value = m[0] + ' ';
                        else line(m.join('  '));
                    }
                }
            };

            let mins = 25,
                left = 1500,
                end = 0,
                sessions = 0,
                tick;

            function paint() {
                const t = `${String(left/60|0).padStart(2,'0')}:${String(left%60).padStart(2,'0')}`;
                $('#clock').textContent = t;
                $('#pbar').style.width = (100 - left / (mins * 60) * 100) + '%';
                document.title = end ? t + ' · AETHER' : 'AETHER OS v3 || Native PHP Cyber-Deck';
            }

            function stop() {
                clearInterval(tick);
                end = 0;
                $('#pstart').textContent = 'Start';
            }

            function setMin(m) {
                stop();
                mins = m;
                left = m * 60;
                $$('[data-min]').forEach(b => b.classList.toggle('on', +b.dataset.min === m));
                paint();
            }
            $$('[data-min]').forEach(b => b.onclick = () => setMin(+b.dataset.min));
            $('#preset').onclick = () => setMin(mins);
            $('#pstart').onclick = () => {
                if (end) {
                    stop();
                    return paint();
                }
                if (!left) left = mins * 60;
                end = Date.now() + left * 1000;
                $('#pstart').textContent = 'Pause';
                tick = setInterval(() => {
                    left = Math.max(0, Math.round((end - Date.now()) / 1000));
                    if (!left) {
                        stop();
                        if (mins === 25) $('#pcount').textContent = ++sessions + ' sesi';
                        toast('Timeout!');
                        beep(990);
                    }
                    paint();
                }, 250);
            };

            /* extensions */
            let exts = [];

            function renderExt() {
                const q = $('#esearch').value.toLowerCase(),
                    f = exts.filter(e => e.name.toLowerCase().includes(q));
                $('#etotal').textContent = `${f.length} / ${exts.length}`;
                $('#egrid').replaceChildren(...f.map(e => {
                    const i = el('div', 'item');
                    i.append(el('span', '', e.name), el('span', 'mut', e.version));
                    return i;
                }));
            }
            async function loadExt() {
                if (!exts.length) exts = (await api('extensions')).extensions;
                renderExt();
            }
            $('#esearch').oninput = renderExt;

            /* command palette */
            const ACTIONS = [...VIEWS.map(v => ['Buka ' + v, () => go(v)]),
                ...['bench', 'neofetch', 'uuid', 'clear'].map(c => ['Jalankan ' + c, () => {
                    go('overview');
                    run(c);
                }]),
                ...['cyan', 'violet', 'emerald', 'amber'].map(t => ['Tema ' + t, () => theme(t)]),
                ...($('#logout') ? [
                    ['Logout', () => $('#logout').click()]
                ] : []),
                ['Start / Pause Pomodoro', () => {
                    go('focus');
                    $('#pstart').click();
                }]
            ];
            let found = [],
                sel = 0;

            function renderPal() {
                found = ACTIONS.filter(a => a[0].toLowerCase().includes($('#pin').value.toLowerCase())).slice(0, 9);
                sel = Math.max(0, Math.min(sel, found.length - 1));
                $('#plist').replaceChildren(...found.map((a, i) => {
                    const b = el('button', 'pi' + (i === sel ? ' on' : ''), a[0]);
                    b.onclick = () => pick(i);
                    return b;
                }));
            }

            function pal(open) {
                $('#pal').classList.toggle('open', open);
                if (open) {
                    $('#pin').value = '';
                    sel = 0;
                    renderPal();
                    $('#pin').focus();
                }
            }

            function pick(i) {
                if (found[i]) {
                    pal(false);
                    found[i][1]();
                }
            }
            $('#openpal').onclick = () => pal(true);
            $('#pal').onclick = e => {
                if (e.target.id === 'pal') pal(false);
            };
            $('#pin').oninput = () => {
                sel = 0;
                renderPal();
            };
            $('#pin').onkeydown = e => {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    sel++;
                    renderPal();
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    sel--;
                    renderPal();
                }
                if (e.key === 'Enter') pick(sel);
            };
            addEventListener('keydown', e => {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                    e.preventDefault();
                    pal(!$('#pal').classList.contains('open'));
                }
                if (e.key === 'Escape') pal(false);
            });

            /* latar konstelasi */
            (() => {
                const c = $('#bg'),
                    x = c.getContext('2d');
                let W, H, n = [];
                const size = () => {
                    W = c.width = innerWidth;
                    H = c.height = innerHeight;
                };
                size();
                addEventListener('resize', size);
                for (let i = 0; i < Math.min(60, W * H / 22000); i++) n.push([Math.random() * W, Math.random() * H, Math.random() * .4 - .2, Math.random() * .4 - .2]);
                const still = matchMedia('(prefers-reduced-motion:reduce)').matches;
                (function draw() {
                    x.clearRect(0, 0, W, H);
                    const col = getComputedStyle(document.documentElement).getPropertyValue('--rgb');
                    n.forEach((a, i) => {
                        a[0] = (a[0] + a[2] + W) % W;
                        a[1] = (a[1] + a[3] + H) % H;
                        x.fillStyle = `rgba(${col},.5)`;
                        x.fillRect(a[0], a[1], 2, 2);
                        for (const b of n.slice(i + 1)) {
                            const d = Math.hypot(a[0] - b[0], a[1] - b[1]);
                            if (d < 120) {
                                x.strokeStyle = `rgba(${col},${(1-d/120)*.13})`;
                                x.beginPath();
                                x.moveTo(a[0], a[1]);
                                x.lineTo(b[0], b[1]);
                                x.stroke();
                            }
                        }
                    });
                    if (!still) requestAnimationFrame(draw);
                })();
            })();

            api('data').then(update);
            go(location.hash.slice(1));
            poll();
        </script>
    <?php endif; ?>
</body>

</html>
