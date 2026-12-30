<?php
// Shared layout for every employer page: header, navigation, bell and profile menu.
require_once __DIR__ . '/lib.php';

/** Everything the header needs: company name/logo and the notification bell. */
function employer_context(PDO $pdo, int $uid): array
{
    $ctx = [
        'company'       => 'Your company',
        'logo'          => null,
        'email'         => $_SESSION['email'] ?? '',
        'newCandidates' => 0,
        'newItems'      => [],
        'interviews'    => [],
        'badge'         => 0,
    ];

    try {
        $stmt = $pdo->prepare('SELECT company_name, company_logo_url FROM employers WHERE user_id = :uid ORDER BY id LIMIT 1');
        $stmt->execute([':uid' => $uid]);
        if ($row = $stmt->fetch()) {
            if (!empty($row['company_name'])) {
                $ctx['company'] = $row['company_name'];
            }
            $ctx['logo'] = safe_image_url($row['company_logo_url']);
        }

        // Candidates who joined in the last 7 days and are still undecided.
        $where = 'e.created_at >= (NOW() - INTERVAL 7 DAY)
                  AND NOT EXISTS (SELECT 1 FROM employer_decisions d WHERE d.employer_user_id = :uid AND d.employee_id = e.id)';
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $where");
        $stmt->execute([':uid' => $uid]);
        $ctx['newCandidates'] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT e.full_name, e.location, e.created_at FROM employees e
             WHERE $where ORDER BY e.created_at DESC, e.id DESC LIMIT 4"
        );
        $stmt->execute([':uid' => $uid]);
        $ctx['newItems'] = $stmt->fetchAll();
    } catch (PDOException $ex) {
        error_log('employer_context: ' . $ex->getMessage());
    }

    // Next interviews (table exists after migration_v3.sql).
    try {
        $stmt = $pdo->prepare(
            "SELECT i.scheduled_at, i.mode, e.full_name
             FROM interviews i JOIN employees e ON e.id = i.employee_id
             WHERE i.employer_user_id = :uid AND i.status = 'scheduled' AND i.scheduled_at >= :now
             ORDER BY i.scheduled_at ASC LIMIT 3"
        );
        $stmt->execute([':uid' => $uid, ':now' => date('Y-m-d H:i:s')]);
        $ctx['interviews'] = $stmt->fetchAll();
    } catch (PDOException $ex) {
    }

    $ctx['badge'] = $ctx['newCandidates'] + count($ctx['interviews']);
    return $ctx;
}

/** Opens the HTML document and prints the shared styles. */
function employer_head(string $title, string $extraCss = ''): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title><?= e($title) ?> — Hireswipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root{
    --bg:#12141a; --panel:#1b1e27; --panel-2:#222633; --border:#2a2e3a;
    --text:#f2f0ea; --muted:#8b91a1; --amber:#e8a33d; --teal:#2bb3a3; --red:#e06666;
  }
  *{ box-sizing:border-box; }
  html,body{ margin:0; }
  body{ background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; min-height:100vh; }
  a{ color:inherit; }
  .sr-only{ position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; }
  svg{ display:block; }

  /* ---------- Header ---------- */
  .topbar{
    position:sticky; top:0; z-index:20; display:flex; align-items:center; gap:16px;
    padding:12px 28px; background:rgba(18,20,26,0.92); backdrop-filter:blur(8px);
    border-bottom:1px solid var(--border);
  }
  .brand{ font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:19px; text-decoration:none; white-space:nowrap; }
  .brand span{ color:var(--amber); }
  .search{ flex:1; display:flex; gap:10px; max-width:760px; margin:0 auto; }
  .input-wrap{ position:relative; flex:1; min-width:0; }
  .input-wrap svg{ position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--muted); pointer-events:none; }
  .input-wrap input{
    width:100%; padding:10px 12px 10px 38px; background:var(--panel); border:1px solid var(--border);
    border-radius:10px; color:var(--text); font:inherit; font-size:14px; outline:none;
  }
  .input-wrap input:focus{ border-color:var(--amber); }
  .input-wrap input::placeholder{ color:#5b6070; }
  .btn-primary{
    display:inline-block; padding:10px 18px; border:none; border-radius:10px; background:var(--amber); color:#17130a;
    font:inherit; font-weight:600; font-size:14px; cursor:pointer; text-decoration:none; text-align:center;
  }
  .btn-primary:hover{ filter:brightness(1.08); }
  .btn-ghost{
    display:inline-block; padding:8px 14px; border-radius:10px; background:transparent; color:var(--text);
    border:1px solid var(--border); font:inherit; font-size:13px; cursor:pointer; text-decoration:none; text-align:center;
  }
  .btn-ghost:hover{ border-color:var(--amber); color:var(--amber); }
  .btn-danger{ color:var(--red); border-color:rgba(224,102,102,0.45); }
  .btn-danger:hover{ border-color:var(--red); color:var(--red); background:rgba(224,102,102,0.1); }
  .actions{ display:flex; align-items:center; gap:10px; margin-left:auto; }

  .menu{ position:relative; }
  .icon-btn, .profile-btn{
    display:flex; align-items:center; gap:8px; background:var(--panel); border:1px solid var(--border);
    color:var(--text); border-radius:10px; cursor:pointer; font:inherit;
  }
  .icon-btn{ width:40px; height:40px; justify-content:center; position:relative; }
  .icon-btn:hover, .profile-btn:hover{ border-color:var(--amber); }
  .badge{
    position:absolute; top:-6px; right:-6px; min-width:18px; height:18px; padding:0 5px; border-radius:999px;
    background:var(--amber); color:#17130a; font-size:11px; font-weight:700; display:flex; align-items:center; justify-content:center;
  }
  .profile-btn{ padding:4px 10px 4px 4px; }
  .pname{ font-size:13.5px; max-width:140px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mini-avatar{
    width:30px; height:30px; border-radius:8px; background:var(--panel-2); color:var(--amber);
    display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; overflow:hidden; position:relative;
  }
  .mini-avatar img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .dropdown{
    display:none; position:absolute; right:0; top:calc(100% + 8px); width:300px; background:var(--panel);
    border:1px solid var(--border); border-radius:12px; box-shadow:0 18px 40px -16px rgba(0,0,0,0.7); overflow:hidden; z-index:30;
  }
  .menu.open .dropdown{ display:block; }
  .dropdown h4{ margin:0; padding:14px 16px 8px; font-size:12px; color:var(--muted); font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
  .notif{ padding:10px 16px; border-top:1px solid var(--border); font-size:13.5px; }
  .notif small{ display:block; color:var(--muted); margin-top:2px; font-size:12px; }
  .notif-empty{ padding:18px 16px 20px; color:var(--muted); font-size:13.5px; }
  .notif-link{ display:block; padding:11px 16px; border-top:1px solid var(--border); font-size:13px; color:var(--amber); text-decoration:none; }
  .notif-link:hover{ background:var(--panel-2); }
  .profile-info{ padding:14px 16px; }
  .profile-info strong{ display:block; font-size:14.5px; }
  .profile-info span{ color:var(--muted); font-size:12.5px; word-break:break-all; }
  .menu-link{ display:block; padding:12px 16px; border-top:1px solid var(--border); text-decoration:none; font-size:14px; }
  .menu-link:hover{ background:var(--panel-2); color:var(--amber); }

  /* ---------- Section navigation ---------- */
  .subnav{ display:flex; gap:4px; padding:0 28px; border-bottom:1px solid var(--border); overflow-x:auto; }
  .subnav a{
    padding:12px 16px; color:var(--muted); text-decoration:none; font-size:14px; white-space:nowrap;
    border-bottom:2px solid transparent; margin-bottom:-1px;
  }
  .subnav a:hover{ color:var(--text); }
  .subnav a.active{ color:var(--amber); border-bottom-color:var(--amber); }

  /* ---------- Page building blocks ---------- */
  .page{ max-width:1120px; margin:0 auto; padding:28px 28px 70px; }
  .page.narrow{ max-width:780px; }
  .page-head{ display:flex; align-items:flex-end; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:22px; }
  .page-head h1{ font-family:'Space Grotesk',sans-serif; font-size:26px; margin:0 0 4px; }
  .page-head p{ color:var(--muted); margin:0; font-size:14px; }
  .panel{ background:var(--panel); border:1px solid var(--border); border-radius:16px; padding:22px; }
  .panel h2{ font-family:'Space Grotesk',sans-serif; font-size:18px; margin:0 0 16px; }
  .panel + .panel{ margin-top:20px; }
  .two-col{ display:grid; grid-template-columns:1fr 380px; gap:22px; align-items:start; }
  .stack-list{ display:grid; gap:14px; }

  .form-grid{ display:grid; grid-template-columns:1fr 1fr; gap:0 14px; }
  .form-grid .full{ grid-column:1 / -1; }
  .field{ margin-bottom:14px; }
  .field label{ display:block; font-size:13px; color:var(--muted); margin-bottom:6px; }
  .field input[type=text], .field input[type=url], .field input[type=email], .field input[type=password],
  .field input[type=number], .field input[type=datetime-local], .field input[type=file], .field select, .field textarea{
    width:100%; padding:11px 13px; background:var(--bg); border:1px solid var(--border); border-radius:10px;
    color:var(--text); font:inherit; font-size:14px; outline:none;
  }
  .field input:focus, .field select:focus, .field textarea:focus{ border-color:var(--amber); }
  .field input::placeholder, .field textarea::placeholder{ color:#5b6070; }
  .field textarea{ min-height:110px; resize:vertical; }
  .field .hint{ color:var(--muted); font-size:12px; margin-top:6px; }
  .field .err{ color:#f0a3a3; font-size:12.5px; margin-top:6px; }
  .form-actions{ display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:6px; }
  .check{ display:flex; align-items:center; gap:8px; font-size:13.5px; color:var(--muted); }

  .flash, .notice{ padding:12px 16px; border-radius:12px; font-size:14px; line-height:1.5; margin-bottom:18px; }
  .flash.success{ background:rgba(43,179,163,0.12); border:1px solid rgba(43,179,163,0.4); color:#7fdcd0; }
  .flash.error, .notice{ background:rgba(224,102,102,0.1); border:1px solid rgba(224,102,102,0.35); color:#f0a3a3; }

  .pill{ display:inline-block; font-size:11.5px; font-weight:600; padding:3px 10px; border-radius:999px; border:1px solid var(--border); color:var(--muted); white-space:nowrap; }
  .pill.open, .pill.completed{ color:var(--teal); border-color:rgba(43,179,163,0.5); background:rgba(43,179,163,0.08); }
  .pill.scheduled, .pill.due{ color:var(--amber); border-color:rgba(232,163,61,0.5); background:rgba(232,163,61,0.08); }
  .pill.cancelled{ color:var(--red); border-color:rgba(224,102,102,0.45); background:rgba(224,102,102,0.08); }
  .tag-list{ display:flex; flex-wrap:wrap; gap:6px; }
  .skill{ font-size:12px; padding:4px 10px; border-radius:999px; background:var(--panel-2); border:1px solid var(--border); }
  .empty-box{ text-align:center; padding:40px 20px; color:var(--muted); border:1px dashed var(--border); border-radius:16px; font-size:14px; }
  .empty-box a{ color:var(--amber); }

  .toasts{ position:fixed; bottom:22px; left:50%; transform:translateX(-50%); display:grid; gap:8px; z-index:50; width:max-content; max-width:92vw; }
  .toast{ background:var(--panel-2); border:1px solid var(--border); padding:11px 18px; border-radius:10px; font-size:14px; box-shadow:0 12px 30px -12px rgba(0,0,0,.7); }
  .toast.ok{ border-color:rgba(43,179,163,.6); }
  .toast.bad{ border-color:rgba(224,102,102,.6); }

  @media (max-width:900px){
    .topbar{ flex-wrap:wrap; padding:12px 16px; }
    .search{ order:3; flex:1 1 100%; max-width:none; }
    .subnav{ padding:0 12px; }
    .page{ padding:20px 16px 60px; }
    .two-col{ grid-template-columns:1fr; }
    .two-col .col-form{ order:-1; }
  }
  @media (max-width:520px){
    .search{ flex-wrap:wrap; }
    .search .btn-primary{ width:100%; }
    .pname{ display:none; }
    .profile-btn{ padding:4px; }
    .dropdown{ width:min(300px, 88vw); }
    .form-grid{ grid-template-columns:1fr; }
  }
<?= $extraCss ?>
</style>
</head>
<body>
<?php
}

/** Header (brand, optional search, bell, profile menu) plus the section navigation. */
function employer_topbar(array $ctx, string $active, string $searchHtml = ''): void
{
    $nav = [
        'home'       => ['Home',       'employer_dashboard.php'],
        'jobs'       => ['Job posts',  'jobs.php'],
        'interviews' => ['Interviews', 'interviews.php'],
        'profile'    => ['Profile',    'profile.php'],
    ];
    ?>
<header class="topbar">
  <a class="brand" href="employer_dashboard.php">Hire<span>swipe</span></a>

  <?= $searchHtml ?>

  <div class="actions">
    <div class="menu" id="bellMenu">
      <button class="icon-btn" type="button" aria-label="Notifications" aria-expanded="false" data-menu-toggle>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
        <?php if ($ctx['badge'] > 0): ?><span class="badge"><?= $ctx['badge'] > 99 ? '99+' : (int) $ctx['badge'] ?></span><?php endif; ?>
      </button>
      <div class="dropdown">
        <?php if (!$ctx['newItems'] && !$ctx['interviews']): ?>
          <div class="notif-empty">You're all caught up.</div>
        <?php endif; ?>

        <?php if ($ctx['interviews']): ?>
          <h4>Upcoming interviews</h4>
          <?php foreach ($ctx['interviews'] as $iv): ?>
            <div class="notif"><?= e($iv['full_name']) ?><small><?= e(format_dt($iv['scheduled_at'])) ?></small></div>
          <?php endforeach; ?>
          <a class="notif-link" href="interviews.php">View all interviews →</a>
        <?php endif; ?>

        <?php if ($ctx['newItems']): ?>
          <h4>New candidates this week</h4>
          <?php foreach ($ctx['newItems'] as $n): ?>
            <div class="notif"><?= e($n['full_name']) ?> joined<small><?= e($n['location']) ?> · <?= e(time_ago($n['created_at'])) ?></small></div>
          <?php endforeach; ?>
          <?php if ($ctx['newCandidates'] > count($ctx['newItems'])): ?>
            <div class="notif"><small>+ <?= $ctx['newCandidates'] - count($ctx['newItems']) ?> more in your feed</small></div>
          <?php endif; ?>
          <a class="notif-link" href="employer_dashboard.php">Review candidates →</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="menu" id="profileMenu">
      <button class="profile-btn" type="button" aria-label="Employer profile" aria-expanded="false" data-menu-toggle>
        <span class="mini-avatar"><?= e(initials($ctx['company'])) ?><?php if ($ctx['logo']): ?><img src="<?= e($ctx['logo']) ?>" alt="" onerror="this.remove()"><?php endif; ?></span>
        <span class="pname"><?= e($ctx['company']) ?></span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="dropdown">
        <div class="profile-info">
          <strong><?= e($ctx['company']) ?></strong>
          <span><?= e($ctx['email']) ?></span>
        </div>
        <a class="menu-link" href="profile.php">Edit profile</a>
        <a class="menu-link" href="logout.php">Sign out</a>
      </div>
    </div>
  </div>
</header>

<nav class="subnav" aria-label="Employer sections">
  <?php foreach ($nav as $key => [$label, $href]): ?>
    <a href="<?= e($href) ?>" class="<?= $key === $active ? 'active' : '' ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php
}

/** Toast container + menu behaviour. Defines window.hsToast(message, kind). */
function employer_scripts(): void
{
    ?>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script>
(function () {
  const menus = document.querySelectorAll('.menu');
  function closeMenus(except) {
    menus.forEach(m => {
      if (m !== except) {
        m.classList.remove('open');
        const t = m.querySelector('[data-menu-toggle]');
        if (t) t.setAttribute('aria-expanded', 'false');
      }
    });
  }
  menus.forEach(menu => {
    const toggle = menu.querySelector('[data-menu-toggle]');
    toggle.addEventListener('click', ev => {
      ev.stopPropagation();
      const open = !menu.classList.contains('open');
      closeMenus(menu);
      menu.classList.toggle('open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  document.addEventListener('click', ev => { if (!ev.target.closest('.menu')) closeMenus(); });
  document.addEventListener('keydown', ev => { if (ev.key === 'Escape') closeMenus(); });

  const toasts = document.getElementById('toasts');
  window.hsToast = function (message, kind) {
    const el = document.createElement('div');
    el.className = 'toast ' + (kind || '');
    el.textContent = message;
    toasts.appendChild(el);
    setTimeout(() => el.remove(), 3200);
  };
})();
</script>
<?php
}
