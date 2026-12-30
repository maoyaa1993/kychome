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
    'note'    => $note,
    'ip'      => substr(sha1($ip), 0, 12),
    'ua'      => field(array('ua' => $_SERVER['HTTP_USER_AGENT'] ?? ''), 'ua', 200),
);

@file_put_contents(
    $dir . '/leads.jsonl',
    json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
    FILE_APPEND | LOCK_EX
);

/* optional notification — silently ignored if no mailbox exists yet */
@mail('hi@payer.ad', '[kychome.com lead] ' . $name . ' — ' . $country,
      json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
      'From: kychome.com <no-reply@kychome.com>');

out(200, array('ok' => true, 'id' => substr(sha1($row['ts'] . $email), 0, 8)));
