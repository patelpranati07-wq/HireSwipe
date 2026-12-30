<?php
require __DIR__ . '/lib.php';

$uid = require_employer();

$perPage = 50; // Load plenty of candidates for smooth card stack
$page    = max(1, (int) ($_GET['page'] ?? 1));

// ---- Filters from query string ----
$q        = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$location = mb_substr(trim((string) ($_GET['location'] ?? '')), 0, 100);
$industry = mb_substr(trim((string) ($_GET['industry'] ?? '')), 0, 100);
$expOptions = [1 => '1+ years', 2 => '2+ years', 3 => '3+ years', 5 => '5+ years', 10 => '10+ years'];
$minExp = (isset($_GET['min_exp']) && isset($expOptions[(int) $_GET['min_exp']])) ? (int) $_GET['min_exp'] : null;

$hasFilters = ($q !== '' || $location !== '' || $industry !== '' || $minExp !== null);

$setupError  = '';
$employer    = [];
$candidates  = [];
$total       = 0;
$industries  = [];
$counts      = ['accepted' => 0, 'rejected' => 0];
$notifTotal  = 0;
$notifItems  = [];

try {
    // ---- Employer profile for header ----
    $stmt = $pdo->prepare('SELECT company_name, company_logo_url, location FROM employers WHERE user_id = :uid ORDER BY id LIMIT 1');
    $stmt->execute([':uid' => $uid]);
    $employer = $stmt->fetch() ?: [];

    // ---- Discovery query: Undecided candidates only ----
    $where  = ['NOT EXISTS (SELECT 1 FROM employer_decisions d WHERE d.employer_user_id = :uid AND d.employee_id = e.id)'];
    $params = [':uid' => $uid];

    if ($q !== '') {
        $where[] = '(e.full_name LIKE :q1 OR e.qualification LIKE :q2 OR CAST(e.skills AS CHAR) LIKE :q3 OR CAST(e.industries AS CHAR) LIKE :q4)';
        $like = like_term($q);
        $params += [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
    }
    if ($location !== '') {
        $where[] = 'e.location LIKE :location';
        $params[':location'] = like_term($location);
    }
    if ($industry !== '') {
        $where[] = 'JSON_CONTAINS(e.industries, JSON_QUOTE(:industry))';
        $params[':industry'] = $industry;
    }
    if ($minExp !== null) {
        $where[] = 'e.experience_years >= :min_exp';
        $params[':min_exp'] = $minExp;
    }
    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $whereSql");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT e.id, e.full_name, e.location, e.qualification, e.experience_years, e.expected_salary,
                e.salary_currency, e.industries, e.skills, e.picture_url
         FROM employees e
         WHERE $whereSql
         ORDER BY e.created_at DESC, e.id DESC
         LIMIT :limit"
    );
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $candidates = $stmt->fetchAll();

    // ---- Available industries ----
    $seen = [];
    foreach ($pdo->query('SELECT industries FROM employees WHERE industries IS NOT NULL LIMIT 5000') as $row) {
        foreach (json_list($row['industries']) as $name) {
            $seen[mb_strtolower($name)] = $name;
        }
    }
    natcasesort($seen);
    $industries = array_values($seen);

    // ---- Decision Counts ----
    $stmt = $pdo->prepare('SELECT decision, COUNT(*) AS total FROM employer_decisions WHERE employer_user_id = :uid GROUP BY decision');
    $stmt->execute([':uid' => $uid]);
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['decision']] = (int) $row['total'];
    }

    // ---- Notifications ----
    $notifWhere = 'e.created_at >= (NOW() - INTERVAL 7 DAY) AND NOT EXISTS (SELECT 1 FROM employer_decisions d WHERE d.employer_user_id = :uid AND d.employee_id = e.id)';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $notifWhere");
    $stmt->execute([':uid' => $uid]);
    $notifTotal = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT e.full_name, e.location, e.created_at FROM employees e WHERE $notifWhere ORDER BY e.created_at DESC, e.id DESC LIMIT 5");
    $stmt->execute([':uid' => $uid]);
    $notifItems = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('employer_dashboard.php: ' . $ex->getMessage());
    $setupError = 'Database setup issue: ' . $ex->getMessage();
}

$companyName = $employer['company_name'] ?? 'Your company';
$logoUrl     = safe_image_url($employer['company_logo_url'] ?? null);
$userEmail   = $_SESSION['email'] ?? '';
$csrf        = csrf_token();

$filterParams = array_filter(['q' => $q, 'location' => $location, 'industry' => $industry, 'min_exp' => $minExp], fn($v) => $v !== '' && $v !== null);
$backQuery = http_build_query($filterParams);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title>Candidate Swipe — Hireswipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{
    --bg:#0f1117; --panel:#181b24; --panel-2:#202432; --border:#282d3c;
    --text:#f3f4f8; --muted:#8f96a8; --amber:#e8a33d; --teal:#2bb3a3; --red:#e06666;
  }
  *{ box-sizing:border-box; margin:0; padding:0; }
  body{ background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; min-height:100vh; display:flex; flex-direction:column; overflow-x:hidden; }
  a{ color:inherit; text-decoration:none; }
  svg{ display:block; }

  /* ---------- Header ---------- */
  .topbar{
    position:sticky; top:0; z-index:40; display:flex; align-items:center; gap:16px;
    padding:12px 28px; background:rgba(15,17,23,0.92); backdrop-filter:blur(10px);
    border-bottom:1px solid var(--border);
  }
  .brand{ font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:20px; white-space:nowrap; }
  .brand span{ color:var(--amber); }
  .search{ flex:1; display:flex; gap:10px; max-width:640px; margin:0 auto; }
  .input-wrap{ position:relative; flex:1; }
  .input-wrap svg{ position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--muted); pointer-events:none; }
  .input-wrap input{
    width:100%; padding:9px 12px 9px 36px; background:var(--panel); border:1px solid var(--border);
    border-radius:10px; color:var(--text); font:inherit; font-size:13.5px; outline:none;
  }
  .input-wrap input:focus{ border-color:var(--amber); }
  .btn-search{ padding:9px 16px; border:none; border-radius:10px; background:var(--amber); color:#17130a; font:inherit; font-weight:600; font-size:13.5px; cursor:pointer; }

  .actions{ display:flex; align-items:center; gap:10px; margin-left:auto; }
  .menu{ position:relative; }
  .icon-btn, .profile-btn{ display:flex; align-items:center; gap:8px; background:var(--panel); border:1px solid var(--border); color:var(--text); border-radius:10px; cursor:pointer; font:inherit; }
  .icon-btn{ width:38px; height:38px; justify-content:center; position:relative; }
  .badge{ position:absolute; top:-5px; right:-5px; min-width:18px; height:18px; padding:0 5px; border-radius:999px; background:var(--amber); color:#17130a; font-size:11px; font-weight:700; display:flex; align-items:center; justify-content:center; }
  .profile-btn{ padding:4px 10px 4px 4px; }
  .pname{ font-size:13.5px; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mini-avatar{ width:30px; height:30px; border-radius:8px; background:var(--panel-2); color:var(--amber); display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; overflow:hidden; position:relative; }
  .mini-avatar img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .dropdown{ display:none; position:absolute; right:0; top:calc(100% + 8px); width:300px; background:var(--panel); border:1px solid var(--border); border-radius:12px; box-shadow:0 18px 40px -16px rgba(0,0,0,0.7); overflow:hidden; z-index:50; }
  .menu.open .dropdown{ display:block; }
  .dropdown h4{ padding:12px 16px 8px; font-size:12px; color:var(--muted); font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
  .notif{ padding:10px 16px; border-top:1px solid var(--border); font-size:13px; }
  .notif small{ display:block; color:var(--muted); margin-top:2px; font-size:11.5px; }
  .notif-empty{ padding:16px; color:var(--muted); font-size:13px; }
  .profile-info{ padding:12px 16px; }
  .profile-info strong{ display:block; font-size:14px; }
  .profile-info span{ color:var(--muted); font-size:12px; word-break:break-all; }
  .menu-link{ display:block; padding:11px 16px; border-top:1px solid var(--border); font-size:13.5px; }
  .menu-link:hover{ background:var(--panel-2); color:var(--amber); }

  /* ---------- Subnav ---------- */
  .subnav{ display:flex; gap:6px; padding:0 28px; background:var(--bg); border-bottom:1px solid var(--border); overflow-x:auto; }
  .subnav a{ padding:12px 18px; color:var(--muted); font-size:14px; font-weight:500; border-bottom:2px solid transparent; margin-bottom:-1px; }
  .subnav a:hover{ color:var(--text); }
  .subnav a.active{ color:var(--amber); border-bottom-color:var(--amber); font-weight:600; }

  /* ---------- Filter bar ---------- */
  .filterbar{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; padding:14px 28px 0; max-width:1200px; width:100%; margin:0 auto; }
  .filterbar select{ padding:8px 12px; background:var(--panel); border:1px solid var(--border); border-radius:10px; color:var(--text); font:inherit; font-size:13px; outline:none; }
  .filterbar select:focus{ border-color:var(--amber); }
  .stats{ margin-left:auto; display:flex; gap:8px; }
  .chip{ font-size:12.5px; padding:5px 12px; border-radius:999px; border:1px solid var(--border); color:var(--muted); background:var(--panel); }
  .chip.ok b{ color:var(--teal); }
  .chip.no b{ color:var(--red); }

  /* ---------- CENTERED TINDER SWIPE STACK ---------- */
  main.deck-area{
    flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center;
    padding:20px 20px 50px; position:relative; min-height:560px;
  }
  .deck-wrapper{ position:relative; width:100%; max-width:440px; height:500px; margin:0 auto; perspective:1000px; }

  /* Card Stack item */
  .swipe-card{
    position:absolute; inset:0; width:100%; height:100%;
    background:var(--panel); border:1.5px solid var(--border); border-radius:24px;
    padding:26px 24px 22px; display:flex; flex-direction:column; justify-content:space-between;
    box-shadow:0 18px 45px -12px rgba(0,0,0,0.65);
    user-select:none; touch-action:pan-y; cursor:grab;
    transition:transform 0.4s cubic-bezier(0.18, 0.89, 0.32, 1.28), opacity 0.35s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    will-change:transform, opacity;
  }
  .swipe-card:active{ cursor:grabbing; }

  /* Depth stacking layers */
  .swipe-card.pos-0{ z-index:3; transform:scale(1) translate3d(0, 0, 0); opacity:1; }
  .swipe-card.pos-1{ z-index:2; transform:scale(0.94) translate3d(0, 16px, 0); opacity:0.85; pointer-events:none; }
  .swipe-card.pos-2{ z-index:1; transform:scale(0.88) translate3d(0, 32px, 0); opacity:0.6; pointer-events:none; }
  .swipe-card.pos-hidden{ display:none; }

  /* Swipe Fly-out Animations */
  .swipe-card.fly-right{
    transform:translate3d(140%, -20px, 0) rotate(26deg) !important;
    opacity:0 !important;
    box-shadow:0 10px 40px rgba(43, 179, 163, 0.4);
    pointer-events:none;
  }
  .swipe-card.fly-left{
    transform:translate3d(-140%, -20px, 0) rotate(-26deg) !important;
    opacity:0 !important;
    box-shadow:0 10px 40px rgba(224, 102, 102, 0.4);
    pointer-events:none;
  }

  /* Stamp Badges (LIKE / NOPE) */
  .stamp{
    position:absolute; top:28px; padding:6px 16px; border-radius:8px; font-family:'Space Grotesk',sans-serif;
    font-size:20px; font-weight:800; letter-spacing:2px; text-transform:uppercase; opacity:0;
    transform:scale(0.8); pointer-events:none; transition:opacity 0.15s ease, transform 0.15s ease;
  }
  .stamp.accept{ right:24px; border:3px solid var(--teal); color:var(--teal); transform:rotate(14deg); }
  .stamp.reject{ left:24px; border:3px solid var(--red); color:var(--red); transform:rotate(-14deg); }

  /* Card Body Content */
  .card-header{ display:flex; align-items:center; gap:16px; margin-bottom:16px; }
  .card-avatar{
    width:72px; height:72px; border-radius:20px; background:var(--panel-2); color:var(--amber);
    display:flex; align-items:center; justify-content:center; font-family:'Space Grotesk',sans-serif;
    font-weight:700; font-size:26px; flex:none; position:relative; overflow:hidden; border:2px solid var(--border);
  }
  .card-avatar img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .card-meta{ min-width:0; }
  .card-meta h2{ font-family:'Space Grotesk',sans-serif; font-size:22px; font-weight:700; margin-bottom:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .tag-ind{ display:inline-block; font-size:12px; font-weight:600; color:var(--teal); background:rgba(43,179,163,0.12); padding:3px 9px; border-radius:6px; }

  .card-details{ display:grid; gap:10px; margin:14px 0; font-size:14px; color:var(--muted); background:var(--panel-2); padding:14px; border-radius:14px; }
  .detail-row{ display:flex; align-items:center; gap:10px; }
  .detail-row svg{ color:#6c7385; flex:none; }
  .detail-row b{ color:var(--text); font-weight:600; }

  .card-skills{ margin-top:auto; padding-top:10px; }
  .skills-title{ font-size:11.5px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); margin-bottom:8px; font-weight:600; }
  .skills-list{ display:flex; flex-wrap:wrap; gap:6px; max-height:68px; overflow:hidden; }
  .skill-pill{ font-size:12px; padding:4px 10px; border-radius:999px; background:var(--bg); border:1px solid var(--border); color:var(--text); }

  /* Action Buttons below centered deck */
  .deck-controls{ display:flex; align-items:center; justify-content:center; gap:24px; margin-top:24px; z-index:10; }
  .btn-action{
    width:62px; height:62px; border-radius:50%; border:none; display:flex; align-items:center; justify-content:center;
    cursor:pointer; transition:transform 0.2s cubic-bezier(0.18, 0.89, 0.32, 1.28), box-shadow 0.2s ease, filter 0.2s ease;
    box-shadow:0 10px 24px -6px rgba(0,0,0,0.5); outline:none;
  }
  .btn-action:hover{ transform:scale(1.1); filter:brightness(1.1); }
  .btn-action:active{ transform:scale(0.92); }
  .btn-action.btn-reject{ background:#26181b; border:2px solid rgba(224,102,102,0.4); color:var(--red); }
  .btn-action.btn-reject:hover{ border-color:var(--red); box-shadow:0 10px 30px rgba(224,102,102,0.3); }
  .btn-action.btn-accept{ background:#102824; border:2px solid rgba(43,179,163,0.4); color:var(--teal); width:70px; height:70px; }
  .btn-action.btn-accept:hover{ border-color:var(--teal); box-shadow:0 10px 30px rgba(43,179,163,0.35); }
  .deck-hint{ font-size:12.5px; color:var(--muted); margin-top:14px; text-align:center; }
  .deck-hint kbd{ background:var(--panel); border:1px solid var(--border); padding:2px 6px; border-radius:4px; font-size:11px; }

  /* Empty Deck State */
  .empty-deck{
    width:100%; max-width:440px; height:460px; margin:0 auto; background:var(--panel);
    border:2px dashed var(--border); border-radius:24px; display:flex; flex-direction:column;
    align-items:center; justify-content:center; text-align:center; padding:30px;
  }
  .empty-deck svg{ color:var(--amber); margin-bottom:16px; }
  .empty-deck h3{ font-family:'Space Grotesk',sans-serif; font-size:22px; margin-bottom:8px; }
  .empty-deck p{ color:var(--muted); font-size:14px; margin-bottom:20px; line-height:1.5; }
  .empty-deck a.btn-refresh{ padding:10px 20px; background:var(--amber); color:#17130a; border-radius:10px; font-weight:600; font-size:14px; }

  /* Toasts */
  .toasts{ position:fixed; bottom:22px; left:50%; transform:translateX(-50%); display:grid; gap:8px; z-index:100; width:max-content; max-width:92vw; }
  .toast{ background:var(--panel-2); border:1px solid var(--border); padding:10px 18px; border-radius:10px; font-size:13.5px; box-shadow:0 12px 30px -12px rgba(0,0,0,.7); }
  .toast.ok{ border-color:rgba(43,179,163,.6); color:var(--teal); }
  .toast.bad{ border-color:rgba(224,102,102,.6); color:var(--red); }
</style>
</head>
<body>

<header class="topbar">
  <a class="brand" href="employer_dashboard.php">Hire<span>swipe</span></a>

  <form class="search" method="GET" action="employer_dashboard.php">
    <div class="input-wrap">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <input name="q" type="search" value="<?= e($q) ?>" placeholder="Search name, skill or qualification...">
    </div>
    <div class="input-wrap">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
      <input name="location" type="search" value="<?= e($location) ?>" placeholder="Location...">
    </div>
    <button class="btn-search" type="submit">Search</button>
  </form>

  <div class="actions">
    <div class="menu" id="bellMenu">
      <button class="icon-btn" type="button" data-menu-toggle aria-label="Notifications">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
        <?php if ($notifTotal > 0): ?><span class="badge"><?= $notifTotal ?></span><?php endif; ?>
      </button>
      <div class="dropdown">
        <h4>New candidates this week</h4>
        <?php if (!$notifItems): ?>
          <div class="notif-empty">You're all caught up.</div>
        <?php else: ?>
          <?php foreach ($notifItems as $n): ?>
            <div class="notif"><?= e($n['full_name']) ?> joined<small><?= e($n['location']) ?> · <?= e(time_ago($n['created_at'])) ?></small></div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="menu" id="profileMenu">
      <button class="profile-btn" type="button" data-menu-toggle>
        <span class="mini-avatar"><?= e(initials($companyName)) ?><?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt=""><?php endif; ?></span>
        <span class="pname"><?= e($companyName) ?></span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="dropdown">
        <div class="profile-info">
          <strong><?= e($companyName) ?></strong>
          <span><?= e($userEmail) ?></span>
        </div>
        <a class="menu-link" href="profile.php">Edit Profile</a>
        <a class="menu-link" href="logout.php">Sign out</a>
      </div>
    </div>
  </div>
</header>

<nav class="subnav" aria-label="Employer sections">
  <a href="employer_dashboard.php" class="active">Home</a>
  <a href="jobs.php">Job posts</a>
  <a href="interviews.php">Interviews</a>
  <a href="profile.php">Profile</a>
</nav>

<div class="filterbar">
  <select name="industry" onchange="location.href='employer_dashboard.php?industry=' + encodeURIComponent(this.value)">
    <option value="">All industries</option>
    <?php foreach ($industries as $name): ?>
      <option value="<?= e($name) ?>" <?= $name === $industry ? 'selected' : '' ?>><?= e($name) ?></option>
    <?php endforeach; ?>
  </select>

  <select name="min_exp" onchange="location.href='employer_dashboard.php?min_exp=' + encodeURIComponent(this.value)">
    <option value="">Any experience</option>
    <?php foreach ($expOptions as $years => $label): ?>
      <option value="<?= $years ?>" <?= $minExp === $years ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>

  <div class="stats">
    <span class="chip ok">Accepted <b id="count-accepted"><?= $counts['accepted'] ?></b></span>
    <span class="chip no">Rejected <b id="count-rejected"><?= $counts['rejected'] ?></b></span>
  </div>
</div>

<main class="deck-area">
  <?php if ($setupError): ?>
    <div style="background:rgba(224,102,102,0.1); border:1px solid rgba(224,102,102,0.3); color:#f0a3a3; padding:14px; border-radius:12px; margin-bottom:20px;">
      <?= e($setupError) ?>
    </div>
  <?php endif; ?>

  <div class="deck-wrapper" id="deckWrapper" <?= empty($candidates) ? 'style="display:none;"' : '' ?>>
    <?php
    $idx = 0;
    foreach ($candidates as $c):
        $inds   = json_list($c['industries']);
        $skills = json_list($c['skills']);
        $pic    = safe_image_url($c['picture_url']);
        $posClass = $idx === 0 ? 'pos-0' : ($idx === 1 ? 'pos-1' : ($idx === 2 ? 'pos-2' : 'pos-hidden'));
    ?>
      <article class="swipe-card <?= $posClass ?>" data-id="<?= (int) $c['id'] ?>" data-name="<?= e($c['full_name']) ?>">
        <div class="stamp accept">ACCEPT</div>
        <div class="stamp reject">REJECT</div>

        <div>
          <div class="card-header">
            <div class="card-avatar">
              <?= e(initials($c['full_name'])) ?>
              <?php if ($pic): ?><img src="<?= e($pic) ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?>
            </div>
            <div class="card-meta">
              <h2><?= e($c['full_name']) ?></h2>
              <?php if ($inds): ?>
                <span class="tag-ind"><?= e(implode(' · ', array_slice($inds, 0, 2))) ?></span>
              <?php endif; ?>
            </div>
          </div>

          <div class="card-details">
            <div class="detail-row">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 2 2 3 6 3s6-1 6-3v-5"/></svg>
              <span><b><?= e($c['qualification'] ?: 'Graduate') ?></b></span>
            </div>
            <div class="detail-row">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
              <span><b><?= e(format_experience($c['experience_years'])) ?></b> experience</span>
            </div>
            <div class="detail-row">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M9 9h5a2 2 0 0 1 0 4H9l5 4"/></svg>
              <span><b><?= e(format_salary($c['expected_salary'], $c['salary_currency'])) ?></b> expected</span>
            </div>
            <div class="detail-row">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              <span><?= e($c['location']) ?></span>
            </div>
          </div>
        </div>

        <div class="card-skills">
          <div class="skills-title">Skills & Expertise</div>
          <div class="skills-list">
            <?php if ($skills): ?>
              <?php foreach (array_slice($skills, 0, 7) as $skill): ?>
                <span class="skill-pill"><?= e($skill) ?></span>
              <?php endforeach; ?>
            <?php else: ?>
              <span style="font-size:12.5px; color:var(--muted)">General profile</span>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php
        $idx++;
    endforeach;
    ?>
  </div>

  <div class="empty-deck" id="emptyDeck" <?= !empty($candidates) ? 'style="display:none;"' : '' ?>>
    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
    <h3>All caught up!</h3>
    <p>You have reviewed all available candidates. New candidates will appear here as they join.</p>
    <a href="employer_dashboard.php" class="btn-refresh">Refresh Feed</a>
  </div>

  <div class="deck-controls" id="deckControls" <?= empty($candidates) ? 'style="display:none;"' : '' ?>>
    <button class="btn-action btn-reject" id="btnReject" title="Reject (Swipe Left)" aria-label="Reject candidate">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
    </button>
    <button class="btn-action btn-accept" id="btnAccept" title="Accept (Swipe Right)" aria-label="Accept candidate">
      <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M20 6 9 17l-5-5"/></svg>
    </button>
  </div>
  <div class="deck-hint" id="deckHint" <?= empty($candidates) ? 'style="display:none;"' : '' ?>>
    Swipe card or press <kbd>←</kbd> to Reject, <kbd>→</kbd> to Accept
  </div>
</main>

<div class="toasts" id="toasts" aria-live="polite"></div>

<script>
(function () {
  const csrfToken = <?= json_encode($csrf) ?>;
  const deck = document.getElementById('deckWrapper');
  const emptyDeck = document.getElementById('emptyDeck');
  const deckControls = document.getElementById('deckControls');
  const deckHint = document.getElementById('deckHint');
  const toasts = document.getElementById('toasts');

  // Simple toast alert
  function toast(message, kind) {
    const el = document.createElement('div');
    el.className = 'toast ' + (kind || '');
    el.textContent = message;
    toasts.appendChild(el);
    setTimeout(() => el.remove(), 2800);
  }

  // Dropdown toggles
  document.querySelectorAll('.menu').forEach(menu => {
    const toggle = menu.querySelector('[data-menu-toggle]');
    if (!toggle) return;
    toggle.addEventListener('click', e => {
      e.stopPropagation();
      menu.classList.toggle('open');
    });
  });
  document.addEventListener('click', () => {
    document.querySelectorAll('.menu').forEach(m => m.classList.remove('open'));
  });

  // Re-index remaining cards in stack
  function updateStack() {
    const cards = deck.querySelectorAll('.swipe-card:not(.fly-left):not(.fly-right)');
    if (cards.length === 0) {
      deck.style.display = 'none';
      if (deckControls) deckControls.style.display = 'none';
      if (deckHint) deckHint.style.display = 'none';
      if (emptyDeck) emptyDeck.style.display = 'flex';
      return;
    }

    cards.forEach((card, index) => {
      card.className = 'swipe-card';
      if (index === 0) {
        card.classList.add('pos-0');
        initCardDrag(card);
      } else if (index === 1) {
        card.classList.add('pos-1');
      } else if (index === 2) {
        card.classList.add('pos-2');
      } else {
        card.classList.add('pos-hidden');
      }
    });
  }

  // Send Decision to Backend decision.php
  async function saveDecision(employeeId, decision, candidateName) {
    const formData = new FormData();
    formData.append('csrf', csrfToken);
    formData.append('employee_id', employeeId);
    formData.append('decision', decision);

    try {
      const res = await fetch('decision.php', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
      });
      const data = await res.json().catch(() => ({}));
      if (res.status === 401) { window.location = 'login.php'; return; }
      if (!res.ok || !data.ok) throw new Error(data.error || 'Decision could not be saved.');

      if (data.counts) {
        document.getElementById('count-accepted').textContent = data.counts.accepted;
        document.getElementById('count-rejected').textContent = data.counts.rejected;
      }
      toast((decision === 'accepted' ? 'Accepted ' : 'Rejected ') + candidateName, decision === 'accepted' ? 'ok' : 'bad');
    } catch (err) {
      toast(err.message, 'bad');
    }
  }

  // Trigger swipe card exit
  function swipeTopCard(direction) {
    const topCard = deck.querySelector('.swipe-card.pos-0');
    if (!topCard || topCard.dataset.swiping) return;
    topCard.dataset.swiping = 'true';

    const empId = topCard.dataset.id;
    const name = topCard.dataset.name;
    const decision = direction === 'right' ? 'accepted' : 'rejected';

    topCard.classList.add(direction === 'right' ? 'fly-right' : 'fly-left');
    saveDecision(empId, decision, name);

    setTimeout(() => {
      topCard.remove();
      updateStack();
    }, 380);
  }

  // Touch and Mouse Drag Logic for Tinder Card
  function initCardDrag(card) {
    if (card._hasDragEvents) return;
    card._hasDragEvents = true;

    let isDragging = false;
    let startX = 0;
    let currentX = 0;
    const acceptStamp = card.querySelector('.stamp.accept');
    const rejectStamp = card.querySelector('.stamp.reject');

    const onStart = (clientX) => {
      if (card.dataset.swiping) return;
      isDragging = true;
      startX = clientX;
      card.style.transition = 'none';
    };

    const onMove = (clientX) => {
      if (!isDragging) return;
      currentX = clientX - startX;
      const rotate = currentX * 0.08;
      card.style.transform = `translate3d(${currentX}px, 0, 0) rotate(${rotate}deg)`;

      // Show Stamp feedback
      if (currentX > 30) {
        acceptStamp.style.opacity = Math.min(1, (currentX - 30) / 70);
        rejectStamp.style.opacity = 0;
        card.style.borderColor = 'var(--teal)';
      } else if (currentX < -30) {
        rejectStamp.style.opacity = Math.min(1, Math.abs(currentX + 30) / 70);
        acceptStamp.style.opacity = 0;
        card.style.borderColor = 'var(--red)';
      } else {
        acceptStamp.style.opacity = 0;
        rejectStamp.style.opacity = 0;
        card.style.borderColor = '';
      }
    };

    const onEnd = () => {
      if (!isDragging) return;
      isDragging = false;
      card.style.transition = '';
      acceptStamp.style.opacity = 0;
      rejectStamp.style.opacity = 0;

      const threshold = 100;
      if (currentX > threshold) {
        swipeTopCard('right');
      } else if (currentX < -threshold) {
        swipeTopCard('left');
      } else {
        card.style.transform = '';
        card.style.borderColor = '';
      }
      currentX = 0;
    };

    // Mouse Listeners
    card.addEventListener('mousedown', e => {
      if (e.target.closest('button, a')) return;
      onStart(e.clientX);
    });
    window.addEventListener('mousemove', e => onMove(e.clientX));
    window.addEventListener('mouseup', () => onEnd());

    // Touch Listeners
    card.addEventListener('touchstart', e => {
      if (e.target.closest('button, a')) return;
      onStart(e.touches[0].clientX);
    }, { passive: true });
    card.addEventListener('touchmove', e => {
      if (isDragging) onMove(e.touches[0].clientX);
    }, { passive: true });
    card.addEventListener('touchend', () => onEnd());
  }

  // Buttons click binding
  document.getElementById('btnReject')?.addEventListener('click', () => swipeTopCard('left'));
  document.getElementById('btnAccept')?.addEventListener('click', () => swipeTopCard('right'));

  // Keyboard shortcut binding
  window.addEventListener('keydown', e => {
    if (['input', 'textarea', 'select'].includes(document.activeElement?.tagName.toLowerCase())) return;
    if (e.key === 'ArrowLeft') swipeTopCard('left');
    if (e.key === 'ArrowRight') swipeTopCard('right');
  });

  // Initial setup
  updateStack();
})();
</script>
</body>
</html>