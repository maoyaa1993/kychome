<?php
/**
 * kychome.com admin dashboard API — JSON for the /admin/leads/ page (plus a CSV export).
 * Auth: signed httpOnly cookie (see admin_lib.php). Session = 7 days. Two accounts: admin (can mark status) + read.
 */
include_once __DIR__ . '/admin_lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');

function out($code, $payload) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$action = isset($_GET['action']) ? (string)$_GET['action'] : '';
$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

$body = array();
if ($method === 'POST') {
    /* same-origin guard: our page sends X-Requested-With: fetch (a custom header cannot be set cross-site without CORS) */
    $xrw = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) : '';
    if ($xrw !== 'fetch') { out(400, array('ok' => false, 'error' => 'csrf')); }
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string)$_SERVER['HTTP_ORIGIN'] : '';
    if ($origin !== '') {
        $h = parse_url($origin, PHP_URL_HOST);
        if ($h !== 'kychome.com' && $h !== 'www.kychome.com') {
            out(403, array('ok' => false, 'error' => 'origin'));
        }
    }
    $raw = file_get_contents('php://input');
    if ($raw !== '') {
        $j = json_decode($raw, true);
        if (is_array($j)) { $body = $j; }
    }
    if (!$body && !empty($_POST)) { $body = $_POST; }
}

/* ---------------- auth ---------------- */
if ($action === 'login') {
    if ($method !== 'POST') { out(405, array('ok' => false, 'error' => 'method')); }
    $u = isset($body['u']) ? trim((string)$body['u']) : '';
    $p = isset($body['p']) ? (string)$body['p'] : '';
    $r = kh_login($u, $p);
    if (!$r['ok']) {
        out($r['error'] === 'locked' ? 429 : 401,
            array('ok' => false, 'error' => $r['error'], 'msg' => isset($r['msg']) ? $r['msg'] : '登录失败'));
    }
    out(200, array('ok' => true, 'user' => $r['user']));
}

if ($action === 'logout') {
    kh_clear_auth_cookie();
    out(200, array('ok' => true));
}

$user = kh_current_user();
if (!$user) { out(401, array('ok' => false, 'error' => 'auth', 'msg' => '没登录或登录已过期')); }

if ($action === 'me') {
    out(200, array('ok' => true, 'user' => $user));
}

/* ---------------- filters (shared by list + export) ---------------- */
function kh_arg($k) { return isset($_GET[$k]) ? trim((string)$_GET[$k]) : ''; }
function kh_is_date($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1; }
function kh_st_of($map, $id) {
    return (isset($map[$id]['s']) && is_string($map[$id]['s'])) ? $map[$id]['s'] : 'new';
}

function kh_filtered_leads() {
    $leads = kh_load_leads();
    $map   = kh_status_map();
    $from  = kh_arg('from');   if (!kh_is_date($from)) { $from = ''; }
    $to    = kh_arg('to');     if (!kh_is_date($to))   { $to = ''; }
    $src   = kh_arg('source');
    $ctry  = kh_arg('country');
    $q     = kh_arg('q');
    $st    = kh_arg('status');
    $out = array();
    foreach ($leads as $l) {
        $s = kh_st_of($map, $l['id']);
        if ($st !== '' && $s !== $st) { continue; }
        if ($from !== '' && $l['date'] < $from) { continue; }
        if ($to !== '' && $l['date'] > $to) { continue; }
        if ($src !== '' && $l['source'] !== $src) { continue; }
        if ($ctry === '__empty') {
            if ($l['country'] !== '') { continue; }
        } elseif ($ctry !== '' && $l['country'] !== $ctry) { continue; }
        if ($q !== '') {
            $hay = implode(' ', array($l['name'], $l['email'], $l['note'], $l['tg'], $l['country'], $l['role'], $l['source']));
            $hit = function_exists('mb_stripos') ? mb_stripos($hay, $q, 0, 'UTF-8') : stripos($hay, $q);
            if ($hit === false) { continue; }
        }
        $l['status'] = $s;
        $l['statusLabel'] = kh_status_label($s);
        $l['sourceLabel'] = kh_source_label($l['source']);
        $out[] = $l;
    }
    return $out;
}

function kh_stats() {
    $leads = kh_load_leads();
    $map   = kh_status_map();
    $now   = time();
    $today = kh_bj_date($now);
    $dow   = (int)gmdate('N', kh_bj_ts($now));           /* 1 = Monday */
    $weekStart = gmdate('Y-m-d', kh_bj_ts($now) - ($dow - 1) * 86400);
    $st = array('today' => 0, 'week' => 0, 'total' => 0, 'pending' => 0, 'invalid' => 0, 'deleted' => 0);
    foreach ($leads as $l) {
        $s = kh_st_of($map, $l['id']);
        if ($s === 'invalid') { $st['invalid']++; continue; }
        if ($s === 'deleted') { $st['deleted']++; continue; }
        $st['total']++;
        if ($l['date'] === $today) { $st['today']++; }
        if ($l['date'] >= $weekStart) { $st['week']++; }
        if ($s === 'new') { $st['pending']++; }
    }
    $st['weekStart'] = $weekStart;
    $st['todayDate'] = $today;
    return $st;
}

/* ---------------- list ---------------- */
if ($action === 'list') {
    $all = kh_filtered_leads();
    $matched = count($all);
    $cap = 400;
    $shown = array_slice($all, 0, $cap);

    $wdays = array(0 => '周日', 1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六');
    $today = kh_bj_date(time());
    $yday  = kh_bj_date(time() - 86400);
    $days = array();
    $idx = array();
    foreach ($shown as $l) {
        $d = $l['date'];
        if (!isset($idx[$d])) {
            $t = strtotime($d . ' 00:00:00 UTC');
            $w = ($t !== false) ? (int)gmdate('w', $t) : 0;
            $label = ($d === $today) ? '今天' : (($d === $yday) ? '昨天' : $d);
            $idx[$d] = count($days);
            $days[] = array('date' => $d, 'label' => $label, 'wd' => $wdays[$w], 'count' => 0, 'leads' => array());
        }
        $i = $idx[$d];
        $days[$i]['count']++;
        $days[$i]['leads'][] = array(
            'id' => $l['id'], 'time' => $l['time'], 'date' => $l['date'],
            'source' => $l['source'], 'sourceLabel' => $l['sourceLabel'], 'lang' => $l['lang'],
            'name' => $l['name'], 'email' => $l['email'], 'tg' => $l['tg'],
            'country' => $l['country'], 'role' => $l['role'],
            'note' => (function_exists('mb_substr') ? mb_substr($l['note'], 0, 4000, 'UTF-8') : substr($l['note'], 0, 4000)),
            'ip' => $l['ip'], 'ua' => $l['ua'],
            'status' => $l['status'], 'statusLabel' => $l['statusLabel'],
        );
    }

    /* facets across all leads (the list shows every status, so counts must too) */
    $srcN = array(); $ctryN = array(); $emptyCt = 0;
    foreach (kh_load_leads() as $l) {
        $sk = $l['source'];
        $srcN[$sk] = isset($srcN[$sk]) ? $srcN[$sk] + 1 : 1;
        if ($l['country'] !== '') {
            $ck = $l['country'];
            $ctryN[$ck] = isset($ctryN[$ck]) ? $ctryN[$ck] + 1 : 1;
        } else {
            $emptyCt++;
        }
    }
    $sources = array();
    foreach ($srcN as $k => $n) { $sources[] = array('value' => $k, 'label' => kh_source_label($k), 'n' => $n); }
    $countries = array();
    foreach ($ctryN as $k => $n) { $countries[] = array('value' => $k, 'n' => $n); }
    usort($countries, function ($a, $b) { return $b['n'] - $a['n']; });
    if ($emptyCt > 0) { $countries[] = array('value' => '__empty', 'n' => $emptyCt); }

    out(200, array(
        'ok' => true,
        'user' => $user,
        'now' => kh_bj_now(),
        'stats' => kh_stats(),
        'matched' => $matched,
        'shown' => count($shown),
        'days' => $days,
        'facets' => array('sources' => $sources, 'countries' => $countries),
        'statuses' => kh_statuses(),
        'hasFile' => is_file(kh_leads_file()),
    ));
}

/* ---------------- mark status (admin only) ---------------- */
if ($action === 'status') {
    if ($method !== 'POST') { out(405, array('ok' => false, 'error' => 'method')); }
    if ($user['role'] !== 'admin') {
        out(403, array('ok' => false, 'error' => 'readonly', 'msg' => '只读账号不能改状态'));
    }
    $id = isset($body['id']) ? (string)$body['id'] : '';
    $s  = isset($body['s']) ? (string)$body['s'] : '';
    $all = kh_statuses();
    if (!isset($all[$s])) { out(422, array('ok' => false, 'error' => 'status')); }
    $found = false;
    foreach (kh_load_leads() as $l) { if ($l['id'] === $id) { $found = true; break; } }
    if (!$found) { out(404, array('ok' => false, 'error' => 'notfound')); }
    kh_set_status($id, $s, $user['name']);
    out(200, array('ok' => true, 'id' => $id, 'status' => $s, 'label' => $all[$s]));
}

/* ---------------- CSV export of the current filter ---------------- */
if ($action === 'export') {
    $rows = kh_filtered_leads();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kychome-leads-' . gmdate('Ymd', kh_bj_ts(time())) . '.csv"');
    header('Cache-Control: no-store');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, array('ID', '北京时间', '日期', '时间', '状态', '来源', '语言', '姓名', '邮箱', 'TG/WhatsApp', '国家/地区', '类型/身份', '备注', 'IP', 'UA'));
    foreach ($rows as $r) {
        $when = gmdate('Y-m-d H:i', kh_bj_ts($r['ts']));
        $cells = array(
            $r['id'], $when, $r['date'], $r['time'], $r['statusLabel'], $r['sourceLabel'], $r['lang'],
            $r['name'], $r['email'], $r['tg'], $r['country'], $r['role'],
            str_replace(array("\r\n", "\r"), "\n", $r['note']), $r['ip'], $r['ua'],
        );
        $cells = array_map('kh_csv_cell', $cells);
        fputcsv($o, $cells);
    }
    fclose($o);
    exit;
}

out(404, array('ok' => false, 'error' => 'unknown_action'));

function kh_csv_cell($v) {
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t", $v[0]) !== false) { $v = "'" . $v; }
    return $v;
}
