<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';

// Only signed-in users can see the home page
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

ini_set('display_errors', '1');
error_reporting(E_ALL);

try {
    $stmt = $pdo->prepare('SELECT email, role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
} catch (Throwable $e) {
    die('Home page error: ' . htmlspecialchars($e->getMessage()));
}

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$isEmployer = $user['role'] === 'employer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title>Home — Hireswipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root{
    --bg:#12141a; --panel:#1b1e27; --border:#2a2e3a;
    --text:#f2f0ea; --muted:#8b91a1; --amber:#e8a33d; --teal:#2bb3a3;
  }
  *{ box-sizing:border-box; }
  body{ margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; min-height:100vh; }
  header{ display:flex; align-items:center; justify-content:space-between; padding:20px 40px; border-bottom:1px solid var(--border); }
  .wordmark{ font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:18px; }
  .wordmark span{ color:var(--amber); }
  .who{ display:flex; align-items:center; gap:16px; font-size:13.5px; color:var(--muted); }
  .who a{ color:var(--text); text-decoration:none; border:1px solid var(--border); padding:7px 14px; border-radius:8px; }
  .who a:hover{ border-color:var(--amber); }
  main{ max-width:760px; margin:0 auto; padding:64px 24px; }
  h1{ font-family:'Space Grotesk',sans-serif; font-size:32px; margin:0 0 8px; }
  .sub{ color:var(--muted); margin:0 0 36px; font-size:15px; }
  .grid{ display:grid; grid-template-columns:repeat(2,1fr); gap:16px; }
  .tile{ background:var(--panel); border:1px solid var(--border); border-radius:14px; padding:24px; }
  .tile h3{ font-family:'Space Grotesk',sans-serif; margin:0 0 6px; font-size:17px; }
  .tile p{ margin:0; color:var(--muted); font-size:13.5px; line-height:1.5; }
  .home-quote{display:block;margin-top:12px;color:var(--brand);font-weight:600;}
  @media (max-width:600px){ .grid{ grid-template-columns:1fr; } header{ padding:16px 20px; } }
</style>
</head>
<body>
  <header>
    <div class="wordmark">Hire<span>swipe</span></div>
    <div class="who">
      <span><?= htmlspecialchars($user['email']) ?></span>
      <a href="logout.php">Sign out</a>
    </div>
  </header>

  <main>
    <h1>Welcome to Hireswipe</h1>
    <p class="sub">You're signed in as <?= $isEmployer ? 'an employer' : 'a job seeker' ?>. <span class="home-quote">Build a path worth showing up for.</span></p>

    <div class="grid">
      <?php if ($isEmployer): ?>
        <div class="tile"><h3>Browse candidates</h3><p>Swipe through candidates that match your open position.</p></div>
        <div class="tile"><h3>Post a job</h3><p>Add position, salary, employment type and job details.</p></div>
      <?php else: ?>
        <div class="tile"><h3>Browse jobs</h3><p>Swipe through jobs that match your skills and expected salary.</p></div>
        <div class="tile"><h3>My profile</h3><p>Update your qualification, experience, CV and picture.</p></div>
      <?php endif; ?>
      <div class="tile"><h3>Matches</h3><p>Jobs and people who liked you back will show up here.</p></div>
      <div class="tile"><h3>Settings</h3><p>Manage your account details.</p></div>
    </div>
  </main>
</body>
</html>
