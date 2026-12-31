<?php
/**
 * kychome.com — lead dashboard page at /admin/leads/
 * Renders the login form for visitors without a valid cookie; the dashboard shell otherwise.
 * All data comes from /api/admin.php (same cookie). Never list or link this page publicly.
 */
include_once dirname(__DIR__, 2) . '/api/admin_lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
header('Content-Type: text/html; charset=utf-8');

$user = kh_current_user();
$cssV = @filemtime(__DIR__ . '/admin.css') ?: 1;
$jsV  = @filemtime(__DIR__ . '/admin.js') ?: 1;
$roleZh = ($user && $user['role'] === 'admin') ? '管理员' : '只读';
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?php echo $user ? '线索后台 · KYC之家' : '登录 · KYC之家后台'; ?></title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/admin/leads/admin.css?v=<?php echo $cssV; ?>">
</head>
<body class="adm<?php echo $user ? '' : ' adm-login'; ?>">

<?php if (!$user): ?>
<main class="login-wrap">
  <form class="login-card" id="login-form" autocomplete="on">
    <div class="login-brand">
      <img src="/assets/mark.svg" alt="" width="34" height="34" class="mk">
      <div><b>KYC之家</b><span>kychome.com · 线索后台</span></div>
    </div>
    <h1>登录后台</h1>
    <label class="fld">用户名
      <input id="login-u" name="u" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required>
    </label>
    <label class="fld">密码
      <input id="login-p" name="p" type="password" autocomplete="current-password" required>
    </label>
    <div class="login-err" id="login-err" role="alert" hidden></div>
    <button class="btn" type="submit" id="login-btn">登录</button>
    <p class="login-hint">登录后 7 天内免重新登录 · 仅站长与站务使用 · 忘记密码找站务重设</p>
  </form>
</main>

<?php else: ?>
<header class="adm-top">
  <div class="adm-top-in">
    <a class="adm-brand" href="/admin/leads/">
      <img src="/assets/mark.svg" alt="" width="26" height="26" class="mk">
      <b>KYC之家</b><span>线索后台</span>
    </a>
    <div class="adm-user">
      <span class="who"><?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?></span>
      <span class="role-badge role-<?php echo htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo $roleZh; ?></span>
      <button class="btn ghost sm" id="logout" type="button">退出</button>
    </div>
  </div>
</header>

<main class="adm-main">

  <section class="stats" id="stats" aria-label="线索统计">
    <div class="stat"><span class="k">今日新增</span><b class="v" data-el="stat-today">–</b><span class="s">北京时间</span></div>
    <div class="stat"><span class="k">本周新增</span><b class="v" data-el="stat-week">–</b><span class="s" data-el="stat-week-from"></span></div>
    <div class="stat"><span class="k">累计有效</span><b class="v" data-el="stat-total">–</b><span class="s" data-el="stat-invalid"></span></div>
    <div class="stat stat-hi"><span class="k">待处理</span><b class="v" data-el="stat-pending">–</b><span class="s">状态为「新」</span></div>
  </section>

  <section class="toolbar" aria-label="筛选">
    <div class="tb-row">
      <label class="tb-f">日期
        <span class="range"><input type="date" id="f-from" data-el="f-from"><i>→</i><input type="date" id="f-to" data-el="f-to"></span>
      </label>
      <label class="tb-f">来源
        <select id="f-source" data-el="f-source"><option value="">全部来源</option></select>
      </label>
      <label class="tb-f">国家 / 地区
        <select id="f-country" data-el="f-country"><option value="">全部国家</option></select>
      </label>
      <label class="tb-f">状态
        <select id="f-status" data-el="f-status">
          <option value="">全部（不含已删除）</option>
          <option value="new">新（待处理）</option>
          <option value="contacted">已联系</option>
          <option value="invalid">无效</option>
          <option value="deleted">已删除</option>
        </select>
      </label>
      <label class="tb-f tb-q">搜索
        <input type="search" id="f-q" data-el="f-q" placeholder="姓名 / 邮箱 / 备注 / TG" autocomplete="off">
      </label>
      <div class="tb-actions">
        <button class="btn ghost sm" id="f-reset" type="button">清空条件</button>
        <button class="btn sm" id="f-export" type="button">导出 CSV</button>
      </div>
    </div>
    <p class="tb-line" data-el="result-line"></p>
  </section>

  <div class="adm-note readnote" data-el="read-note" hidden>当前为只读账号：可以查看和导出，不能改线索状态。</div>

  <div class="state" data-el="loading">正在加载线索…</div>
  <div class="state err" data-el="error" hidden></div>
  <div class="state empty" data-el="empty" hidden>
    <b>还没有线索</b>
    <span>站点表单提交后会出现在这里（同时会发一条 Telegram 提醒）。没有筛选条件时才有这条提示。</span>
  </div>
  <div class="state empty" data-el="noresult" hidden>
    <b>没有符合条件的线索</b>
    <span>试试放宽日期范围，或点「清空条件」。</span>
  </div>

  <div id="list" class="days"></div>

  <footer class="adm-foot">
    <span data-el="now"></span>
    <span>数据源 <code>kychome_data/leads.jsonl</code> · 时间均为北京时间（UTC+8）</span>
  </footer>
</main>

<template id="tpl-day">
  <section class="day">
    <h2 class="day-h"><span class="day-d" data-el="day-label"></span><span class="day-n" data-el="day-count"></span></h2>
    <div class="day-list" data-el="day-list"></div>
  </section>
</template>

<template id="tpl-lead">
  <article class="lead" data-el="lead">
    <div class="lead-top">
      <button class="lead-main" type="button" data-el="toggle" aria-expanded="false">
        <span class="l-time" data-el="l-time"></span>
        <span class="l-name" data-el="l-name"></span>
        <span class="l-mail" data-el="l-mail"></span>
        <span class="l-country" data-el="l-country"></span>
        <span class="l-src" data-el="l-src"></span>
        <span class="l-st st" data-el="l-status"></span>
        <span class="l-caret" aria-hidden="true">▾</span>
      </button>
      <div class="lead-act">
        <select class="st-sel" data-el="status-select" aria-label="标记状态">
          <option value="new">新</option>
          <option value="contacted">已联系</option>
          <option value="invalid">无效</option>
          <option value="deleted">删除</option>
        </select>
      </div>
    </div>
    <div class="lead-body" data-el="body" hidden>
      <dl class="kv">
        <div><dt>邮箱</dt><dd data-el="b-email"></dd></div>
        <div><dt>TG / WhatsApp</dt><dd data-el="b-tg"></dd></div>
        <div><dt>国家 / 地区</dt><dd data-el="b-country"></dd></div>
        <div><dt>类型 / 身份</dt><dd data-el="b-role"></dd></div>
        <div><dt>来源</dt><dd data-el="b-source"></dd></div>
        <div><dt>时间</dt><dd data-el="b-when"></dd></div>
        <div><dt>IP / UA</dt><dd data-el="b-ip" class="mono small"></dd></div>
      </dl>
      <div class="note-wrap" data-el="note-wrap" hidden>
        <h3>备注</h3>
        <div class="note-clip" data-el="note-clip"><p class="note-txt" data-el="note-clip-txt"></p></div>
        <button class="note-more" type="button" data-el="note-more" hidden></button>
        <div class="note-full" data-el="note-full" hidden></div>
      </div>
      <div class="lead-foot"><span class="mono small" data-el="b-id"></span></div>
    </div>
  </article>
</template>

<script>window.KH_USER = <?php echo json_encode($user, JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="/admin/leads/admin.js?v=<?php echo $jsV; ?>"></script>
<?php endif; ?>

<?php if (!$user): ?>
<script src="/admin/leads/admin.js?v=<?php echo $jsV; ?>"></script>
<?php endif; ?>
</body>
</html>
