<?php
/**
 * kychome.com — admin (lead dashboard) shared library: config, cookie auth, lead + status store, TG send.
 * No credentials here: users + HMAC secret live in the hosting account home (kychome_admin_config.php).
 * Data lives in the account home too (kychome_data/) because git auto-deploy wipes untracked files in public_html.
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
@date_default_timezone_set('UTC');

if (!defined('KH_COOKIE')) { define('KH_COOKIE', 'kyc_adm'); }
if (!defined('KH_COOKIE_DAYS')) { define('KH_COOKIE_DAYS', 7); }

function kh_home() { return dirname(__DIR__, 4); }            /* /home/u341757963 */

function kh_cfg() {
    static $loaded = false, $cfg = null;
    if ($loaded) { return $cfg; }
    $loaded = true;
    $cands = array(
        kh_home() . '/kychome_admin_config.php',
        dirname(__DIR__) . '/_data/admin_config.php',
    );
    foreach ($cands as $f) {
        if (is_file($f)) {
            $c = @include $f;
            if (is_array($c) && !empty($c['secret']) && !empty($c['users']) && is_array($c['users'])) {
                $cfg = $c;
                return $cfg;
            }
        }
    }
    $cfg = null;
    return null;
}

function kh_data_dir() {
    $d = kh_home() . '/kychome_data';
    if (!is_dir($d)) { @mkdir($d, 0755, true); }
    return $d;
}

function kh_leads_file() {
    $home = kh_home() . '/kychome_data/leads.jsonl';
    if (is_file($home)) { return $home; }
    $legacy = dirname(__DIR__) . '/_data/leads.jsonl';
    if (is_file($legacy)) { return $legacy; }
    return $home;
}

function kh_status_file() { return kh_data_dir() . '/leads_status.json'; }

function kh_source_label($s) {
    $m = array(
        'contact-zh'  => '联系（中文站）',
        'contact-en'  => '联系（英文站）',
        'partners-zh' => '合作伙伴（中文站）',
        'partners-en' => '合作伙伴（英文站）',
        'recruit-en'  => '招募本地董事（英文）',
        'site'        => '未分类（site）',
    );
    if (isset($m[$s])) { return $m[$s]; }
    return ($s === '') ? '未分类' : $s;
}

function kh_statuses() {
    return array('new' => '新', 'contacted' => '已联系', 'invalid' => '无效', 'deleted' => '删除');
}

function kh_status_label($s) {
    $m = kh_statuses();
    return isset($m[$s]) ? $m[$s] : $s;
}

/* ---- Beijing (UTC+8) helpers, independent of server TZ ---- */
function kh_bj_ts($ts) { return (int)$ts + 8 * 3600; }
function kh_bj_date($ts) { return gmdate('Y-m-d', kh_bj_ts($ts)); }
function kh_bj_time($ts) { return gmdate('H:i', kh_bj_ts($ts)); }
function kh_bj_now() { return gmdate('Y-m-d H:i', kh_bj_ts(time())) . ' 北京时间'; }

/* ---- leads ---- */
function kh_load_leads() {
    $out = array();
    $f = kh_leads_file();
    if (!is_file($f)) { return $out; }
    $fh = @fopen($f, 'r');
    if (!$fh) { return $out; }
    while (($ln = fgets($fh)) !== false) {
        $raw = trim($ln);
        if ($raw === '') { continue; }
        $r = json_decode($raw, true);
        if (!is_array($r)) { continue; }
        $ts = isset($r['ts']) ? strtotime($r['ts']) : false;
        if ($ts === false) { $ts = 0; }
        $out[] = array(
            'id'      => substr(sha1($raw), 0, 12),
            'ts'      => $ts,
            'date'    => kh_bj_date($ts),
            'time'    => kh_bj_time($ts),
            'source'  => isset($r['source']) ? (string)$r['source'] : 'site',
            'lang'    => isset($r['lang']) ? (string)$r['lang'] : '',
            'name'    => isset($r['name']) ? (string)$r['name'] : '',
            'email'   => isset($r['email']) ? (string)$r['email'] : '',
            'tg'      => isset($r['tg']) ? (string)$r['tg'] : '',
            'country' => isset($r['country']) ? (string)$r['country'] : '',
            'role'    => isset($r['role']) ? (string)$r['role'] : '',
            'note'    => isset($r['note']) ? (string)$r['note'] : '',
            'ip'      => isset($r['ip']) ? (string)$r['ip'] : '',
            'ua'      => isset($r['ua']) ? (string)$r['ua'] : '',
        );
    }
    fclose($fh);
    usort($out, function ($a, $b) { return $b['ts'] - $a['ts']; });
    return $out;
}

/* ---- status sidecar: {"<lead id>": {"s": "contacted", "at": "<ISO>", "by": "<user>"}} ---- */
function kh_status_map() {
    $f = kh_status_file();
    if (!is_file($f)) { return array(); }
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : array();
}

function kh_set_status($id, $s, $by) {
    $map = kh_status_map();
    if ($s === 'new') {
        unset($map[$id]);
    } else {
        $map[$id] = array('s' => $s, 'at' => gmdate('c'), 'by' => (string)$by);
    }
    $json = json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    @file_put_contents(kh_status_file(), $json, LOCK_EX);
    return true;
}

/* ---- cookie auth: base64url(json).hmac, payload {u, r, e (exp), p (pw fingerprint)} ---- */
function kh_b64e($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function kh_b64d($s) {
    $s = strtr((string)$s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) { $s .= str_repeat('=', 4 - $pad); }
    return base64_decode($s);
}
function kh_sign($payload, $secret) { return hash_hmac('sha256', $payload, $secret); }
function kh_is_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

function kh_make_token($cfg, $uname) {
    $u = $cfg['users'][$uname];
    $body = array(
        'u' => $uname,
        'r' => $u['role'],
        'e' => time() + KH_COOKIE_DAYS * 86400,
        'p' => substr($u['hash'], 0, 8),
    );
    $p = kh_b64e(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $p . '.' . kh_sign($p, $cfg['secret']);
}

function kh_set_auth_cookie($tok) {
    $exp = time() + KH_COOKIE_DAYS * 86400;
    if (PHP_VERSION_ID >= 70300) {
        setcookie(KH_COOKIE, $tok, array(
            'expires' => $exp, 'path' => '/', 'secure' => kh_is_https(),
            'httponly' => true, 'samesite' => 'Lax',
        ));
    } else {
        setcookie(KH_COOKIE, $tok, $exp, '/', '', kh_is_https(), true);
    }
}

function kh_clear_auth_cookie() {
    if (PHP_VERSION_ID >= 70300) {
        setcookie(KH_COOKIE, '', array(
            'expires' => time() - 86400, 'path' => '/', 'secure' => kh_is_https(),
            'httponly' => true, 'samesite' => 'Lax',
        ));
    } else {
        setcookie(KH_COOKIE, '', time() - 86400, '/', '', kh_is_https(), true);
    }
}

/** @return array|null  array('name'=>..,'role'=>'admin'|'read') */
function kh_current_user() {
    $cfg = kh_cfg();
    if (!$cfg || empty($_COOKIE[KH_COOKIE])) { return null; }
    $parts = explode('.', (string)$_COOKIE[KH_COOKIE]);
    if (count($parts) !== 2) { return null; }
    list($p, $sig) = $parts;
    if (!hash_equals(kh_sign($p, $cfg['secret']), (string)$sig)) { return null; }
    $b = json_decode((string)kh_b64d($p), true);
    if (!is_array($b) || empty($b['u']) || empty($b['e'])) { return null; }
    if ((int)$b['e'] < time()) { return null; }
    if (!isset($cfg['users'][$b['u']])) { return null; }
    $u = $cfg['users'][$b['u']];
    if (substr($u['hash'], 0, 8) !== (isset($b['p']) ? (string)$b['p'] : '')) { return null; }
    return array('name' => (string)$b['u'], 'role' => (string)$u['role']);
}

/* ---- login with a crude per-IP throttle: 6 failures / 15 min ---- */
function kh_guard_file() { return kh_data_dir() . '/login_guard.json'; }

function kh_guard_load() {
    $f = kh_guard_file();
    if (!is_file($f)) { return array(); }
    $j = json_decode((string)@file_get_contents($f), true);
    if (!is_array($j)) { return array(); }
    $cut = time() - 900;
    $out = array();
    foreach ($j as $k => $arr) {
        $keep = array();
        foreach ((array)$arr as $t) { if ((int)$t > $cut) { $keep[] = (int)$t; } }
        if ($keep) { $out[$k] = $keep; }
    }
    return $out;
}

function kh_guard_save($g) {
    @file_put_contents(kh_guard_file(), json_encode($g), LOCK_EX);
}

/** @return array ok|error|msg|user */
function kh_login($uname, $pass) {
    $cfg = kh_cfg();
    if (!$cfg) { return array('ok' => false, 'error' => 'config', 'msg' => '后台还没配置好，请联系管理员'); }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
    $key = 'ip_' . substr(sha1($ip), 0, 12);
    $g = kh_guard_load();
    if (isset($g[$key]) && count($g[$key]) >= 6) {
        return array('ok' => false, 'error' => 'locked', 'msg' => '尝试太多次了，请 15 分钟后再试');
    }
    $user = isset($cfg['users'][$uname]) ? $cfg['users'][$uname] : null;
    $ok = false;
    if (is_array($user)) {
        $calc = hash_pbkdf2('sha256', (string)$pass, (string)$user['salt'], (int)$user['iter'], 64);
        $ok = hash_equals((string)$user['hash'], $calc);
    }
    if (!$ok) {
        $g[$key][] = time();
        kh_guard_save($g);
        return array('ok' => false, 'error' => 'bad', 'msg' => '用户名或密码不对');
    }
    unset($g[$key]);
    kh_guard_save($g);
    kh_set_auth_cookie(kh_make_token($cfg, $uname));
    kh_login_alert($uname, $user);
    return array('ok' => true, 'user' => array('name' => $uname, 'role' => (string)$user['role']));
}

/* ---- login alert: every successful login pings the owner on Telegram (best effort, 1 try, never blocks login) ---- */
function kh_login_alert($uname, $user) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'unknown';
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
    $ua = function_exists('mb_substr') ? mb_substr($ua, 0, 160, 'UTF-8') : substr($ua, 0, 160);
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $role = isset($user['role']) ? (string)$user['role'] : '';
    $lines = array();
    $lines[] = '🔐 <b>线索后台登录</b>';
    $lines[] = '账号 <b>' . $e($uname) . '</b> · 权限 ' . $e($role === 'admin' ? '管理员' : '只读');
    $lines[] = '时间 ' . kh_bj_now();
    $lines[] = 'IP ' . $e($ip);
    if ($ua !== '') { $lines[] = 'UA ' . $e($ua); }
    $lines[] = '不是你本人？马上改密码并告诉我。';
    $r = kh_tg_send(implode("\n", $lines), 1);
    $tail = !empty($r['ok'])
        ? ('ok msg_id=' . (isset($r['msg_id']) ? $r['msg_id'] : ''))
        : ('fail ' . (isset($r['res']) ? substr((string)$r['res'], 0, 120) : 'unknown'));
    @file_put_contents(dirname(__DIR__) . '/_data/tg.log', gmdate('c') . ' login-alert ' . $tail . ' user=' . $uname . "\n", FILE_APPEND);
    return $r;
}

/* ---- Telegram (same bot config as api/lead.php: kychome_tg_config.php in account home) ---- */
function kh_tg_send($text_html, $tries = 2) {
    $cands = array(
        kh_home() . '/kychome_tg_config.php',
        dirname(__DIR__) . '/_data/tg_config.php',
    );
    $cfg = null;
    foreach ($cands as $f) {
        if (is_file($f)) {
            $c = @include $f;
            if (is_array($c) && !empty($c['bot_token']) && !empty($c['chat_id'])) { $cfg = $c; break; }
        }
    }
    if (!$cfg) { return array('ok' => false, 'res' => 'no tg config'); }
    $url = 'https://api.telegram.org/bot' . $cfg['bot_token'] . '/sendMessage';
    $res = null;
    for ($try = 1; $try <= $tries; $try++) {
        if ($try === 1) {
            $payload = json_encode(array(
                'chat_id' => $cfg['chat_id'], 'text' => $text_html,
                'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $plain = html_entity_decode(strip_tags($text_html), ENT_QUOTES, 'UTF-8');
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
            return array('ok' => true, 'msg_id' => isset($j['result']['message_id']) ? $j['result']['message_id'] : '');
        }
        if ($try < $tries) { usleep(600000); }
    }
    return array('ok' => false, 'res' => substr(is_string($res) ? $res : 'no-response', 0, 200));
}
