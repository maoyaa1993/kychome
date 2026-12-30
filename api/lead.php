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


/* Telegram notification — config lives in the hosting account home (kychome_tg_config.php),
   legacy _data/tg_config.php also tried. Sends ALL lead fields, retries once, logs result to _data/tg.log. */
function tg_notify($row, $leads_file = '') {
    $log = dirname(__DIR__) . '/_data/tg.log';
    $cands = array(
        dirname(__DIR__, 4) . '/kychome_tg_config.php',
        dirname(__DIR__) . '/_data/tg_config.php',
    );
    $cfg = null;
    foreach ($cands as $cf) {
        if (is_file($cf)) { $c2 = @include($cf); if (is_array($c2)) { $cfg = $c2; break; } }
    }
    if (!is_array($cfg) || empty($cfg['bot_token']) || empty($cfg['chat_id'])) {
        @file_put_contents($log, date('c') . " skip (no config)\n", FILE_APPEND);
        return false;
    }
    $g = function ($k) use ($row) { return (isset($row[$k]) && $row[$k] !== '') ? (string)$row[$k] : ''; };
    $cut = function ($s, $n) {
        $len = function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
        if ($len <= $n) { return $s; }
        return (function_exists('mb_substr') ? mb_substr($s, 0, $n, 'UTF-8') : substr($s, 0, $n)) . '…（已截断）';
    };
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

    $src = isset($row['source']) ? $row['source'] : 'site';
    $titles = array(
        'partners-zh' => '新线索 · 合作伙伴（中文站）',
        'partners-en' => '新线索 · Partners (EN)',
        'recruit-en'  => '新线索 · 招募本地董事 (EN)',
        'contact-zh'  => '新线索 · 联系入口（中文站）',
        'contact-en'  => '新线索 · Contact (EN)',
    );
    $label = isset($titles[$src]) ? $titles[$src] : ('新线索 · ' . $src);

    /* today's lead count (Beijing date, UTC+8) from the leads file */
    $today_cnt = 0; $total_cnt = 0;
    if ($leads_file !== '' && is_file($leads_file)) {
        $today = gmdate('Y-m-d', time() + 8 * 3600);
        $fh = @fopen($leads_file, 'r');
        if ($fh) {
            while (($ln = fgets($fh)) !== false) {
                $ln = trim($ln);
                if ($ln === '') { continue; }
                $total_cnt++;
                $r = json_decode($ln, true);
                if (is_array($r) && isset($r['ts'])) {
                    $tt = strtotime($r['ts']);
                    if ($tt !== false && gmdate('Y-m-d', $tt + 8 * 3600) === $today) { $today_cnt++; }
                }
            }
            fclose($fh);
        }
    }
    $out = array('🔔 <b>' . $e($label) . '</b>', '');
    foreach (array('name' => '姓名', 'email' => '邮箱', 'tg' => 'TG / WA',
                   'country' => '国家 / 地区', 'role' => '类型 / 身份') as $k => $lab) {
        $v = $g($k);
        if ($v === '') { continue; }
        $out[] = '<b>' . $e($lab) . '</b>  ' . $e($v);
    }
    $note = $g('note');
    if ($note !== '') {
        $out[] = '';
        $out[] = '<b>备注</b>';
        $out[] = $e($cut($note, 1800));
    }
    $t = strtotime($g('ts'));
    $when = ($t === false) ? $g('ts') : (gmdate('Y-m-d H:i', $t + 8 * 3600) . ' 北京时间');
    $out[] = '';
    $out[] = '<b>来源</b> ' . $e($src) . ' · 语言 ' . $e($g('lang') !== '' ? $g('lang') : '-');
    $out[] = '<b>时间</b> ' . $e($when);
    $out[] = '📊 <b>今日新增线索</b> ' . $today_cnt . ' 条 · 累计 ' . $total_cnt . ' 条';
    $ua = $g('ua');
    $out[] = '<b>IP</b> ' . $e($g('ip')) . ($ua !== '' ? ' · UA ' . $e($cut($ua, 160)) : '');
    $text = $cut(implode("\n", $out), 3900);

    $url = 'https://api.telegram.org/bot' . $cfg['bot_token'] . '/sendMessage';
    $okok = false; $mid = ''; $res = null;
    for ($try = 1; $try <= 2; $try++) {
        if ($try === 1) {
            $payload = json_encode(array(
                'chat_id' => $cfg['chat_id'], 'text' => $text,
                'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            /* fallback: plain text without parse_mode, so a formatting issue never blocks delivery */
            $plain = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
            $payload = json_encode(array(
                'chat_id' => $cfg['chat_id'], 'text' => $plain,
                'disable_web_page_preview' => true,
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
            ));
            $res = curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(array('http' => array(
                'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
                'content' => $payload, 'timeout' => 5, 'ignore_errors' => true,
            )));
            $res = @file_get_contents($url, false, $ctx);
        }
        $j = is_string($res) ? json_decode($res, true) : null;
        if (is_array($j) && !empty($j['ok'])) {
            $okok = true;
            $mid = isset($j['result']['message_id']) ? $j['result']['message_id'] : '';
            break;
        }
        if ($try < 2) { usleep(600000); }
    }
    @file_put_contents($log, date('c') . ' ' . ($okok ? ('ok msg_id=' . $mid . ' src=' . $src . ' today=' . $today_cnt . ' total=' . $total_cnt)
        : ('fail ' . substr(is_string($res) ? $res : 'no-response', 0, 200))) . "\n", FILE_APPEND);
    return $okok;
}

tg_notify($row, $leads_file);

/* optional notification — silently ignored if no mailbox exists yet */
@mail('hi@payer.ad', '[kychome.com lead] ' . $name . ' — ' . $country,
      json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
      'From: kychome.com <no-reply@kychome.com>');

out(200, array('ok' => true, 'id' => substr(sha1($row['ts'] . $email), 0, 8)));
