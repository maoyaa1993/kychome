<?php
/**
 * kychome.com lead intake — accepts POST (form-encoded or JSON), stores to ../_data/leads.jsonl
 * No credentials in this file. The _data directory is denied by its own .htaccess.
 */
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

function out($code, $payload) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, array('ok' => false, 'error' => 'method'));
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $host = parse_url($origin, PHP_URL_HOST);
    if ($host !== 'kychome.com' && $host !== 'www.kychome.com') {
        out(403, array('ok' => false, 'error' => 'origin'));
    }
}

$raw = file_get_contents('php://input');
$in = array();
if ($raw !== '' && substr(ltrim($raw), 0, 1) === '{') {
    $j = json_decode($raw, true);
    if (is_array($j)) { $in = $j; }
}
if (!$in && !empty($_POST)) { $in = $_POST; }

/* honeypot: bots fill it, humans never see it */
if (!empty($in['website'])) {
    out(200, array('ok' => true));
}

function field($arr, $k, $max) {
    $v = isset($arr[$k]) ? (string)$arr[$k] : '';
    $v = trim($v);
    if (function_exists('mb_substr')) { $v = mb_substr($v, 0, $max); } else { $v = substr($v, 0, $max); }
    return $v;
}

$name    = field($in, 'name', 120);
$email   = field($in, 'email', 190);
$country = field($in, 'country', 60);
$role    = field($in, 'role', 120);
$tg      = field($in, 'tg', 120);
$note    = field($in, 'note', 2000);
$lang    = field($in, 'lang', 5);
$source  = field($in, 'source', 40);
if ($lang === '')   { $lang = 'en'; }
if ($source === '') { $source = 'site'; }

if ($name === '') {
    out(422, array('ok' => false, 'error' => 'name'));
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out(422, array('ok' => false, 'error' => 'email'));
}

$ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$dir = dirname(__DIR__) . '/_data';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }

/* crude rate limit: 6 submissions per IP per hour */
$rl   = $dir . '/rl_' . substr(sha1($ip), 0, 16) . '.txt';
$now  = time();
$hits = array();
if (is_file($rl)) {
    foreach (explode(',', (string)@file_get_contents($rl)) as $t) {
        $t = (int)$t;
        if ($t > $now - 3600) { $hits[] = $t; }
    }
}
if (count($hits) >= 6) {
    out(429, array('ok' => false, 'error' => 'rate_limited'));
}
$hits[] = $now;
@file_put_contents($rl, implode(',', $hits));

$row = array(
    'ts'      => gmdate('c'),
    'lang'    => $lang,
    'source'  => $source,
    'name'    => $name,
    'email'   => $email,
    'country' => $country,
    'role'    => $role,
    'tg'      => $tg,
    'note'    => $note,
    'ip'      => substr(sha1($ip), 0, 12),
    'ua'      => field(array('ua' => $_SERVER['HTTP_USER_AGENT'] ?? ''), 'ua', 200),
);

/* store leads outside public_html when possible: git deploys may clean untracked files in public_html */
$homedir = dirname(__DIR__, 4) . '/kychome_data';
if (!is_dir($homedir)) { @mkdir($homedir, 0755, true); }
$leads_file = is_dir($homedir) ? ($homedir . '/leads.jsonl') : ($dir . '/leads.jsonl');
@file_put_contents(
    $leads_file,
    json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
    FILE_APPEND | LOCK_EX
);


/* Telegram notification — reads ../_data/tg_config.php (kept on the server only, never in git).
   Return array('bot_token' => '123:AA...', 'chat_id' => '123456789'). Missing file = silently skipped. */
function tg_notify($row) {
    /* config lives in the hosting account home (outside public_html, survives git deploys);
       legacy location _data/tg_config.php is also tried. */
    $cands = array(
        dirname(__DIR__, 4) . '/kychome_tg_config.php',
        dirname(__DIR__) . '/_data/tg_config.php',
    );
    $cfg = null;
    foreach ($cands as $cf) {
        if (is_file($cf)) { $c2 = @include($cf); if (is_array($c2)) { $cfg = $c2; break; } }
    }
    if (!is_array($cfg) || empty($cfg['bot_token']) || empty($cfg['chat_id'])) {
        @file_put_contents(dirname(__DIR__) . '/_data/tg.log', date('c') . " skip (no config)
", FILE_APPEND);
        return false;
    }
    $lines = array(
        'New lead — kychome.com',
        'Name: '    . $row['name'],
        'Email: '   . $row['email'],
        'Country: ' . ($row['country'] !== '' ? $row['country'] : '-'),
        'Role: '    . ($row['role'] !== '' ? $row['role'] : '-'),
        'TG/WA: '   . ((isset($row['tg']) && $row['tg'] !== '') ? $row['tg'] : '-'),
        'Note: '    . ($row['note'] !== '' ? $row['note'] : '-'),
        'Source: '  . $row['source'] . ' / ' . $row['lang'],
        'Time: '    . $row['ts'],
    );
    $payload = json_encode(array(
        'chat_id' => $cfg['chat_id'],
        'text' => implode("\n", $lines),
        'disable_web_page_preview' => true,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $url = 'https://api.telegram.org/bot' . $cfg['bot_token'] . '/sendMessage';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
        ));
        $ok = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(array('http' => array(
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 4,
            'ignore_errors' => true,
        )));
        $ok = @file_get_contents($url, false, $ctx);
    }
    $okok = $ok !== false;
    if (is_string($ok)) {
        $j = json_decode($ok, true);
        if (is_array($j) && empty($j['ok'])) { $okok = false; }
    }
    @file_put_contents(dirname(__DIR__) . '/_data/tg.log', date('c') . ' ' . ($okok ? 'ok' : 'fail ' . substr(is_string($ok) ? $ok : '', 0, 200)) . "\n", FILE_APPEND);
    return $okok;
}

tg_notify($row);

/* optional notification — silently ignored if no mailbox exists yet */
@mail('hi@payer.ad', '[kychome.com lead] ' . $name . ' — ' . $country,
      json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
      'From: kychome.com <no-reply@kychome.com>');

out(200, array('ok' => true, 'id' => substr(sha1($row['ts'] . $email), 0, 8)));
