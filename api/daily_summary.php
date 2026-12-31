<?php
/**
 * kychome.com — daily lead summary to Telegram (run by a Hostinger cron: hourly at :00; it only acts between
 * 09:00 and 09:59 Beijing time, so the server's cron timezone does not matter).
 * CLI only. Flags: --force (send regardless of hour + guard), for verification.
 * Log: public_html/_data/daily.log ; guard: kychome_data/daily_summary.json
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
include_once __DIR__ . '/admin_lib.php';

$force = in_array('--force', isset($argv) ? $argv : array(), true);
$logf = dirname(__DIR__) . '/_data/daily.log';

function dlog($line) {
    global $logf;
    @file_put_contents($logf, gmdate('c') . ' ' . $line . "\n", FILE_APPEND);
}

$bjh = gmdate('H', kh_bj_ts(time()));
if (!$force && $bjh !== '09') { exit; }        /* quiet every hour except 09:xx Beijing */

$guardf = kh_data_dir() . '/daily_summary.json';
$guard = array();
if (is_file($guardf)) {
    $g = json_decode((string)@file_get_contents($guardf), true);
    if (is_array($g)) { $guard = $g; }
}
$today = kh_bj_date(time());
$lastTs = isset($guard['last_ts']) ? (int)$guard['last_ts'] : 0;
if (!$force && isset($guard['last_date']) && $guard['last_date'] === $today) { exit; }   /* already sent today */
if (time() - $lastTs < ($force ? 300 : 3600)) { exit; }                                   /* loop guard */

$leads = kh_load_leads();
$map   = kh_status_map();
$since = time() - 86400;

$new24 = 0; $pending = 0; $total = 0; $invalid = 0; $todayN = 0;
$items = array();
$todayDate = kh_bj_date(time());
foreach ($leads as $l) {
    $s = (isset($map[$l['id']]['s']) && is_string($map[$l['id']]['s'])) ? $map[$l['id']]['s'] : 'new';
    if ($s === 'invalid') { $invalid++; continue; }
    if ($s === 'deleted') { continue; }
    $total++;
    if ($s === 'new') { $pending++; }
    if ($l['date'] === $todayDate) { $todayN++; }
    if ($l['ts'] >= $since) {
        $new24++;
        if (count($items) < 8) {
            $items[] = $l['time'] . ' · ' . ($l['name'] !== '' ? $l['name'] : '（无姓名）') . ' · ' . kh_source_label($l['source']);
        }
    }
}

if ($new24 === 0) {
    dlog('skip new24=0 pending=' . $pending . ' total=' . $total);
    @file_put_contents($guardf, json_encode(array('last_date' => $today, 'last_ts' => time())), LOCK_EX);
    exit;
}

$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$lines = array();
$lines[] = '📋 <b>kychome.com 线索日报</b> · ' . $e($today);
$lines[] = '过去 24 小时新增 <b>' . $new24 . '</b> 条（今日 ' . $todayN . ' 条）';
$lines[] = '待处理（状态=新）<b>' . $pending . '</b> 条 · 累计有效 ' . $total . ' 条';
foreach ($items as $it) { $lines[] = '• ' . $e($it); }
if ($new24 > count($items)) { $lines[] = '…还有 ' . ($new24 - count($items)) . ' 条'; }
$lines[] = '';
$lines[] = '查看后台：https://kychome.com/admin/leads/';

$r = kh_tg_send(implode("\n", $lines));
if (!empty($r['ok'])) {
    dlog('ok msg_id=' . (isset($r['msg_id']) ? $r['msg_id'] : '') . ' new24=' . $new24 . ' pending=' . $pending . ' total=' . $total);
    @file_put_contents($guardf, json_encode(array('last_date' => $today, 'last_ts' => time())), LOCK_EX);
} else {
    dlog('fail ' . (isset($r['res']) ? $r['res'] : 'unknown') . ' new24=' . $new24);
}
