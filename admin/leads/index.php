<?php
/**
 * kychome.com — lead dashboard at /admin/leads/ (design: frontend-engineer, build/admin-ui/).
 * Server-rendered: login form (POST to self) or the dashboard shell (data from /api/admin.php).
 * Credentials/config live in the hosting account home (kychome_admin_config.php); nothing secret in git.
 */
include_once dirname(__DIR__, 2) . '/api/admin_lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
header('Content-Type: text/html; charset=utf-8');

$user = kh_current_user();
$loginErr = '';
$self = isset($_SERVER['REQUEST_URI']) ? strtok((string)$_SERVER['REQUEST_URI'], '?') : '/admin/leads/';

if ((isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET') === 'POST') {
    if (isset($_POST['logout'])) {
        kh_clear_auth_cookie();
        header('Location: ' . $self, true, 303);
        exit;
    }
    if (isset($_POST['username']) || isset($_POST['password'])) {
        $r = kh_login(trim((string)(isset($_POST['username']) ? $_POST['username'] : '')), (string)(isset($_POST['password']) ? $_POST['password'] : ''));
        if (!empty($r['ok'])) {
            header('Location: ' . $self, true, 303);
            exit;
        }
        $loginErr = isset($r['msg']) ? $r['msg'] : '登录失败，请重试';
        $user = null;
    }
}

$isRead = ($user && $user['role'] !== 'admin');
$cssV = @filemtime(__DIR__ . '/admin.css') ?: 1;
$jsV  = @filemtime(__DIR__ . '/admin.js') ?: 1;
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?php echo $user ? '线索后台 — KYC之家' : '线索后台 · 登录 — KYC之家'; ?></title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/admin/leads/admin.css?v=<?php echo $cssV; ?>">
</head>

<?php if (!$user): ?>
<body class="login-body">

<header class="login-top">
  <a class="brand" href="https://kychome.com/" aria-label="返回 KYC之家 首页">
    <svg class="mk" width="28" height="28" viewBox="0 0 32 32" aria-hidden="true">
      <rect x="1" y="1" width="30" height="30" rx="8" fill="#0E5A4A"/>
      <path d="M8.2 16.6 16 9.2 23.8 16.6" fill="none" stroke="#FAF8F2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M11.8 21.4 14.9 24.4 20.4 18.4" fill="none" stroke="#C9B68C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <b>KYC之家</b><span>kychome.com</span>
  </a>
</header>

<main class="login-main">
  <section class="login-card" aria-labelledby="login-h">
    <span class="eyebrow">KYC Home · 内部工具</span>
    <h1 id="login-h">线索后台</h1>
    <p class="lede">登录后查看并标记每日提交的线索。</p>

    <div class="alert" role="alert" data-el="login-error"<?php echo $loginErr === '' ? ' hidden' : ''; ?>>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><path d="M12 16.5h.01"/></svg>
      <span data-el="login-error-msg"><?php echo $h($loginErr !== '' ? $loginErr : '用户名或密码不对，请重试。'); ?></span>
    </div>

    <form class="form" method="post" action="<?php echo $h($self); ?>" autocomplete="on">
      <div class="field">
        <label for="f-username">用户名</label>
        <input id="f-username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required placeholder="输入用户名" value="<?php echo $h(isset($_POST['username']) ? $_POST['username'] : ''); ?>">
      </div>
      <div class="field">
        <label for="f-password">密码</label>
        <input id="f-password" name="password" type="password" autocomplete="current-password" required placeholder="输入密码">
      </div>
      <button class="btn" type="submit" data-el="login-submit"><span>登录</span></button>
    </form>

    <div class="login-meta">
      <span>登录状态保留 7 天</span>
      <span>公共设备请用后点「退出」</span>
    </div>
  </section>
</main>

<footer class="login-foot">
  © 2026 KYC之家 · 仅限授权人员使用 · <a href="https://kychome.com/" style="color:inherit;text-decoration:underline;text-underline-offset:3px">返回主站</a>
</footer>

</body>
</html>
<?php
    exit;
endif;
?>

<body<?php echo $isRead ? ' class="is-readonly"' : ''; ?>>

<!-- ════════════ 顶栏 ════════════ -->
<header class="adm-bar">
  <div class="in">
    <a class="brand" href="https://kychome.com/" aria-label="返回 KYC之家 首页">
      <svg class="mk" width="28" height="28" viewBox="0 0 32 32" aria-hidden="true">
        <rect x="1" y="1" width="30" height="30" rx="8" fill="#0E5A4A"/>
        <path d="M8.2 16.6 16 9.2 23.8 16.6" fill="none" stroke="#FAF8F2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M11.8 21.4 14.9 24.4 20.4 18.4" fill="none" stroke="#C9B68C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <b>KYC之家</b><span>kychome.com</span>
    </a>
    <span class="bar-sep" aria-hidden="true"></span>
    <span class="bar-title"><b>线索后台</b> /admin/leads/</span>
    <div class="bar-right">
      <span class="ro-badge" data-el="readonly-badge">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        只读账号
      </span>
      <span class="acct">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.6-4 4.4-6 8-6s6.4 2 8 6"/></svg>
        <span>登录为</span><b data-el="account-name"><?php echo $h($user['name']); ?></b>
      </span>
      <form method="post" action="<?php echo $h($self); ?>" class="logout-form">
        <button class="btn ghost sm" type="submit" name="logout" value="1" data-el="logout">退出</button>
      </form>
    </div>
  </div>
</header>

<main class="adm-main">

  <!-- ════════════ 页头 ════════════ -->
  <div class="page-head">
    <div>
      <h1>每日线索</h1>
      <p class="sub">北京时间 UTC+8 · 来源 kychome.com 表单</p>
    </div>
    <div class="acts">
      <button class="btn" type="button" data-el="export-csv">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 11 5 5 5-5"/><path d="M4 20h16"/></svg>
        导出 CSV
      </button>
    </div>
  </div>

  <!-- ════════════ 顶部数字条 ════════════ -->
  <section class="stats" aria-label="线索统计" data-el="stats">
    <div class="stat">
      <span class="k"><i></i>今日新增</span>
      <b data-el="stat-today">–</b>
      <span class="d">按北京时间自然日</span>
    </div>
    <div class="stat">
      <span class="k"><i></i>本周新增</span>
      <b data-el="stat-week">–</b>
      <span class="d" data-el="stat-week-note">周一 00:00 起</span>
    </div>
    <div class="stat">
      <span class="k"><i></i>累计</span>
      <b data-el="stat-total">–</b>
      <span class="d" data-el="stat-total-note">不含无效 / 已删除</span>
    </div>
    <div class="stat is-pending">
      <span class="k"><i></i>待处理</span>
      <b data-el="stat-pending">–</b>
      <span class="d">状态 = 新</span>
    </div>
  </section>

  <!-- ════════════ 筛选 ════════════ -->
  <section class="filters" aria-label="筛选线索">
    <div class="fhead">
      <span class="t">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18"/><path d="M6 12h12"/><path d="M10 19h4"/></svg>
        筛选
      </span>
      <span class="n"><span data-el="result-line">当前显示 <b data-el="result-count">–</b> 条</span></span>
    </div>
    <form class="f-grid" data-el="filters" method="get" action="<?php echo $h($self); ?>">
      <div class="field f-from">
        <label for="f-from">开始日期</label>
        <input id="f-from" type="date" name="from" data-el="filter-from">
      </div>
      <div class="field f-to">
        <label for="f-to">结束日期</label>
        <input id="f-to" type="date" name="to" data-el="filter-to">
      </div>
      <div class="field f-source">
        <label for="f-source">来源</label>
        <select id="f-source" name="source" data-el="filter-source">
          <option value="">全部来源</option>
        </select>
      </div>
      <div class="field f-country">
        <label for="f-country">国家 / 地区</label>
        <select id="f-country" name="country" data-el="filter-country">
          <option value="">全部国家</option>
        </select>
      </div>
      <div class="field f-q">
        <label for="f-q">搜索</label>
        <div class="search-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input id="f-q" type="search" name="q" data-el="filter-q" placeholder="姓名 / 邮箱 / 备注 / TG" autocomplete="off">
        </div>
      </div>
      <div class="f-acts">
        <button class="btn" type="submit" data-el="filter-apply">筛选</button>
        <button class="btn ghost" type="button" data-el="filter-reset">重置</button>
      </div>
    </form>
  </section>

  <!-- ════════════ 列表区 + 4 种状态块 ════════════ -->

  <div class="state state-loading" data-el="state-loading" hidden role="status" aria-live="polite">
    <div class="loading-note"><i></i>正在加载线索…</div>
    <div class="skel" aria-hidden="true">
      <div class="skel-row"><div class="row"><span class="sk w1" style="height:13px"></span><span class="sk w2"></span></div><span class="sk w3"></span></div>
      <div class="skel-row"><div class="row"><span class="sk w1" style="height:13px"></span><span class="sk w2"></span></div><span class="sk w3"></span></div>
      <div class="skel-row"><div class="row"><span class="sk w1" style="height:13px"></span><span class="sk w2"></span></div><span class="sk w3"></span></div>
    </div>
  </div>

  <div class="state state-empty" data-el="state-empty" hidden>
    <span class="ico">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 13h4l2 3h4l2-3h4"/><path d="M5 5h14l1 8v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-5z"/></svg>
    </span>
    <p class="t">还没有线索</p>
    <p class="d">别急，新线索还在路上。访客在 kychome.com 提交联系或合作表单后，会出现在这里。</p>
    <div class="actions">
      <button class="btn ghost sm" type="button" data-el="refresh">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>
        刷新看看
      </button>
    </div>
  </div>

  <div class="state state-muted state-noresult" data-el="state-noresult" hidden>
    <span class="ico">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="M8.5 11h5"/></svg>
    </span>
    <p class="t">没有符合筛选条件的线索</p>
    <p class="d">换个日期范围，或者把来源 / 国家 / 关键词清空再试。</p>
    <div class="actions">
      <button class="btn ghost sm" type="button" data-el="filter-reset-2">清空筛选</button>
    </div>
  </div>

  <div class="state state-error" data-el="state-error" hidden role="alert">
    <span class="ico">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2.5 20h19z"/><path d="M12 10v4"/><path d="M12 17h.01"/></svg>
    </span>
    <p class="t">线索没加载出来</p>
    <p class="d" data-el="error-msg">接口没有返回数据，可能是网络或服务器临时问题。你的登录状态还在，重试一下就行。</p>
    <div class="actions">
      <button class="btn sm" type="button" data-el="retry">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>
        重试
      </button>
    </div>
  </div>

  <div class="list" data-el="list" aria-live="polite"></div>

  <p class="mono" style="margin-top:26px;font-size:11px;color:var(--ink-3)">数据更新于 <span data-el="now">–</span> · 数据源 kychome_data/leads.jsonl · 状态由站长手工标记（只读账号仅可查看 / 导出）</p>
</main>

<div class="toast" data-el="toast" role="status" aria-live="polite" hidden>
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
  <span data-el="toast-msg">已保存</span>
</div>

<!-- ════════════ JS 用模板 ════════════ -->
<template data-tpl="day-group">
  <section class="day" data-el="day-group" data-date="">
    <header class="day-head">
      <span class="dt" data-el="day-title"></span>
      <span class="cnt" data-el="day-count"></span>
      <span class="ln"></span>
    </header>
    <div class="day-rows" data-el="day-rows"></div>
  </section>
</template>

<template data-tpl="lead-row">
  <article class="lead" data-el="lead-row" data-id="" data-status="new" data-source="">
    <time class="lead-time"></time>
    <div class="lead-who">
      <span class="lead-name"></span>
      <a class="lead-email"></a>
    </div>
    <div class="lead-meta">
      <span class="tag-src"></span>
      <span class="country"></span>
    </div>
    <div class="lead-status" data-el="status-control">
      <div class="st-set" role="group" aria-label="标记状态">
        <button type="button" class="st-btn" data-status="new" aria-pressed="false"><i class="dot"></i>新</button>
        <button type="button" class="st-btn" data-status="contacted" aria-pressed="false"><i class="dot"></i>已联系</button>
        <button type="button" class="st-btn" data-status="invalid" aria-pressed="false"><i class="dot"></i>无效</button>
        <button type="button" class="st-btn" data-status="deleted" aria-pressed="false"><i class="dot"></i>删除</button>
        <svg class="lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
      </div>
    </div>
    <div class="lead-note">
      <div class="note-line">
        <span class="msgsrc">备注</span>
        <p class="note-txt"></p>
      </div>
    </div>
  </article>
</template>

<script>window.KH_USER = <?php echo json_encode(array('name' => $user['name'], 'role' => $user['role']), JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="/admin/leads/admin.js?v=<?php echo $jsV; ?>"></script>
</body>
</html>
