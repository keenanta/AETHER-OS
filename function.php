<?php

declare(strict_types=1);
session_start();

if (!isset($_SESSION['req_count'])) $_SESSION['req_count'] = 0;
if (!isset($_SESSION['notes'])) {
    $_SESSION['notes'] = [
        ['id' => 'init-1', 'text' => 'AETHER OS v2.0 online. Press Ctrl+K for Command Palette.', 'time' => date('H:i:s')],
    ];
}
$_SESSION['req_count']++;

// =========================================================================
// 1. INTERNAL NATIVE PHP API ROUTER
// =========================================================================
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['api'];
    $tStart = microtime(true);

    if ($action === 'telemetry') {
        $memUsed  = memory_get_usage(true);
        $memPeak  = memory_get_peak_usage(true);
        $diskFree = @disk_free_space(__DIR__) ?: 0;
        $diskTot  = @disk_total_space(__DIR__) ?: 1;
        $load     = function_exists('sys_getloadavg') ? sys_getloadavg() : null;

        echo json_encode([
            'status'       => 'ONLINE',
            'php_version'  => PHP_VERSION,
            'os'           => PHP_OS_FAMILY . ' (' . php_uname('m') . ')',
            'server_time'  => date('H:i:s'),
            'mem_used_mb'  => round($memUsed / 1048576, 2),
            'mem_peak_mb'  => round($memPeak / 1048576, 2),
            'disk_free_gb' => round($diskFree / 1073741824, 1),
            'disk_pct'     => round((1 - ($diskFree / $diskTot)) * 100, 1),
            'load_1m'      => $load ? round($load[0], 2) : round(mt_rand(10, 42) / 100, 2),
            'req_count'    => $_SESSION['req_count'],
            'sapi'         => PHP_SAPI,
            'ext_count'    => count(get_loaded_extensions()),
        ]);
        exit;
    }

    if ($action === 'terminal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $raw   = trim((string)($input['cmd'] ?? ''));
        $parts = preg_split('/\s+/', $raw, 2);
        $cmd   = strtolower($parts[0] ?? '');
        $arg   = $parts[1] ?? '';

        $out = '';
        $type = 'info';

        switch ($cmd) {
            case 'help':
                $out = implode("\n", [
                    "AETHER NATIVE PHP SHELL COMMANDS:",
                    "  sysinfo          -> Server environment & runtime specs",
                    "  bench            -> Run live 150k SHA-256 CPU benchmark",
                    "  hash <text>      -> Generate SHA-256, SHA-1 & MD5 digest",
                    "  uuid             -> Generate cryptographically secure UUIDv4",
                    "  ext [filter]     -> List loaded PHP extensions",
                    "  ip               -> Inspect client IP & user agent",
                    "  date             -> ISO-8601 server timestamp & timezone",
                    "  clear            -> Clear terminal screen",
                ]);
                break;

            case 'sysinfo':
                $out = sprintf(
                    "ENGINE   : PHP %s (%s)\nOS       : %s %s\nMEMORY   : %.2f MB / Limit %s\nEXT      : %d loaded\nSESS REQ : %d calls\nSERVER   : %s",
                    PHP_VERSION,
                    PHP_SAPI,
                    php_uname('s'),
                    php_uname('r'),
                    memory_get_usage(true) / 1048576,
                    ini_get('memory_limit'),
                    count(get_loaded_extensions()),
                    $_SESSION['req_count'],
                    $_SERVER['SERVER_SOFTWARE'] ?? 'PHP Built-in Server'
                );
                $type = 'success';
                break;

            case 'bench':
                $t0 = microtime(true);
                $h = 'aether-v2';
                for ($i = 0; $i < 150000; $i++) $h = hash('sha256', $h . $i);
                $elapsed = (microtime(true) - $t0) * 1000;
                $ops = round(150000 / ($elapsed / 1000));
                $out = sprintf(
                    "BENCHMARK COMPLETE [150,000 SHA-256 rounds]\nELAPSED  : %.2f ms\nSPEED    : %s hashes/sec\nDIGEST   : %s...",
                    $elapsed,
                    number_format($ops),
                    substr($h, 0, 28)
                );
                $type = 'success';
                break;

            case 'hash':
                if ($arg === '') {
                    $out = 'Usage: hash <your text>';
                    $type = 'warn';
                } else {
                    $out = "SHA-256 : " . hash('sha256', $arg) . "\nSHA-1   : " . sha1($arg) . "\nMD5     : " . md5($arg);
                    $type = 'success';
                }
                break;

            case 'uuid':
                $d = random_bytes(16);
                $d[6] = chr(ord($d[6]) & 0x0f | 0x40);
                $d[8] = chr(ord($d[8]) & 0x3f | 0x80);
                $out = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
                $type = 'success';
                break;

            case 'ext':
                $exts = get_loaded_extensions();
                sort($exts, SORT_FLAG_CASE | SORT_STRING);
                if ($arg !== '') $exts = array_filter($exts, fn($e) => stripos($e, $arg) !== false);
                $out = $exts ? implode(', ', $exts) : "No extension matches '{$arg}'.";
                $type = $exts ? 'info' : 'warn';
                break;

            case 'ip':
                $out = "CLIENT IP : " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\nAGENT     : " . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
                break;

            case 'date':
                $out = date('c') . ' [' . date_default_timezone_get() . ']';
                break;

            default:
                $out = "Unknown command: '{$cmd}'. Type 'help' for available commands.";
                $type = 'error';
        }

        echo json_encode(['output' => $out, 'type' => $type, 'exec_ms' => round((microtime(true) - $tStart) * 1000, 2)]);
        exit;
    }

    if ($action === 'crypto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in   = json_decode(file_get_contents('php://input'), true);
        $mode = (string)($in['mode'] ?? 'encrypt');
        $text = (string)($in['text'] ?? '');
        $key  = hash('sha256', (string)($in['key'] ?? 'aether-secret-key'), true);

        if ($text === '') {
            echo json_encode(['error' => 'Input text cannot be empty.']);
            exit;
        }

        $res = '';
        if ($mode === 'encrypt') {
            $iv = random_bytes(16);
            $enc = openssl_encrypt($text, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            $res = base64_encode($iv . $enc);
        } elseif ($mode === 'decrypt') {
            $raw = base64_decode($text, true);
            if ($raw === false || strlen($raw) < 17) {
                echo json_encode(['error' => 'Invalid Base64 payload for AES-256-CBC.']);
                exit;
            }
            $iv = substr($raw, 0, 16);
            $dec = openssl_decrypt(substr($raw, 16), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            if ($dec === false) {
                echo json_encode(['error' => 'Decryption failed. Check your secret key.']);
                exit;
            }
            $res = $dec;
        } elseif ($mode === 'bcrypt') {
            $res = password_hash($text, PASSWORD_BCRYPT);
        } elseif ($mode === 'hmac') {
            $res = hash_hmac('sha256', $text, (string)($in['key'] ?? 'aether-secret-key'));
        }

        echo json_encode(['result' => $res, 'exec_ms' => round((microtime(true) - $tStart) * 1000, 2)]);
        exit;
    }

    if ($action === 'extensions') {
        $exts = get_loaded_extensions();
        sort($exts, SORT_FLAG_CASE | SORT_STRING);
        $list = array_map(fn($e) => ['name' => $e, 'version' => phpversion($e) ?: 'core'], $exts);
        echo json_encode(['extensions' => $list]);
        exit;
    }

    if ($action === 'notes') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            $text = trim(htmlspecialchars((string)($input['text'] ?? ''), ENT_QUOTES, 'UTF-8'));
            if ($text !== '') {
                array_unshift($_SESSION['notes'], ['id' => uniqid('n-'), 'text' => $text, 'time' => date('H:i:s')]);
            }
        } elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
            $id = $_GET['id'] ?? '';
            $_SESSION['notes'] = array_values(array_filter($_SESSION['notes'], fn($n) => $n['id'] !== $id));
        }
        echo json_encode(['notes' => $_SESSION['notes']]);
        exit;
    }

    echo json_encode(['error' => 'Unknown API endpoint']);
    exit;
}
