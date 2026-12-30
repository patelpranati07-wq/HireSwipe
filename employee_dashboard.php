<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employee') {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$employee = null;
$decisions = [];
$interviewsByDecision = [];
$pageError = '';

try {
    $stmt = $pdo->prepare('SELECT id, full_name, location, qualification, expected_salary, salary_currency FROM employees WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $employee = $stmt->fetch();

    if ($employee) {
        // Employer decisions are attached to the candidate profile, so show them
        // to the signed-in candidate (not just to the employer who made them).
        $stmt = $pdo->prepare(
            "SELECT d.id AS decision_id, d.decision, d.created_at AS decision_at, d.updated_at AS decision_updated_at,
                    d.employer_user_id, COALESCE(NULLIF(emp.company_name, ''), 'Employer') AS company_name,
                    emp.location AS company_location
             FROM employer_decisions d
             LEFT JOIN employers emp ON emp.user_id = d.employer_user_id
             WHERE d.employee_id = ?
             ORDER BY d.updated_at DESC, d.id DESC"
        );
        $stmt->execute([(int) $employee['id']]);
        $decisions = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT i.id, i.employer_user_id, i.scheduled_at, i.mode, i.location_or_link, i.notes, i.status,
                    i.created_at, j.title AS job_title, COALESCE(NULLIF(emp.company_name, ''), 'Employer') AS company_name
             FROM interviews i
             LEFT JOIN employers emp ON emp.user_id = i.employer_user_id
             LEFT JOIN job_posts j ON j.id = i.job_post_id
             WHERE i.employee_id = ?
             ORDER BY i.scheduled_at DESC, i.id DESC"
        );
        $stmt->execute([(int) $employee['id']]);
        foreach ($stmt->fetchAll() as $interview) {
            $interviewsByDecision[(int) $interview['employer_user_id']][] = $interview;
        }
    }
} catch (PDOException $e) {
    error_log('employee_dashboard.php: ' . $e->getMessage());
    $pageError = 'We could not load your application updates right now. Please refresh the page.';
}

function candidate_date(?string $value): string
{
    if (!$value) return 'Not provided';
    $time = strtotime($value);
    return $time ? date('D, d M Y · g:i A', $time) : 'Not provided';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title>Candidate Dashboard — HireSwipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--bg:#12141a;--panel:#1b1e27;--panel2:#222633;--border:#303543;--text:#f2f0ea;--muted:#a0a6b4;--amber:#e8a33d;--teal:#2bb3a3;--red:#e47777;--blue:#80aef5}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font-family:Inter,system-ui,sans-serif}a{color:inherit;text-decoration:none}
header{display:flex;align-items:center;justify-content:space-between;padding:18px clamp(18px,5vw,64px);border-bottom:1px solid var(--border);background:#151821}
.wordmark{font-family:'Space Grotesk',sans-serif;font-weight:700;font-size:20px}.wordmark span{color:var(--amber)}header a{color:var(--muted);font-size:14px}header a:hover{color:var(--text)}
main{max-width:1080px;margin:auto;padding:42px 22px 70px}.eyebrow{color:var(--teal);font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase}h1,h2,h3{font-family:'Space Grotesk',sans-serif}h1{font-size:clamp(27px,4vw,36px);margin:8px 0}.sub{color:var(--muted);margin:0 0 28px;line-height:1.6}
.profile-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:38px}.stat,.application,.interview,.empty,.notice{background:var(--panel);border:1px solid var(--border);border-radius:16px}.stat{padding:19px}.label{font-size:12px;color:var(--muted);margin-bottom:8px}.value{font-family:'Space Grotesk',sans-serif;font-weight:600;font-size:17px;overflow-wrap:anywhere}
.section-head{display:flex;justify-content:space-between;align-items:end;gap:12px;margin:38px 0 16px}.section-head h2{font-size:23px;margin:0}.section-head p{color:var(--muted);font-size:13px;margin:6px 0 0}.applications{display:grid;gap:14px}.application{padding:20px}.app-top{display:flex;justify-content:space-between;align-items:flex-start;gap:14px}.company{font-size:18px;font-weight:700;font-family:'Space Grotesk',sans-serif}.meta{font-size:13px;color:var(--muted);margin-top:5px}.pill{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}.accepted{background:rgba(43,179,163,.14);color:#63d7c8}.rejected{background:rgba(228,119,119,.14);color:#ff9999}.pending{background:rgba(128,174,245,.14);color:#a9c8ff}.message{margin:17px 0 0;padding:14px 15px;border-radius:12px;background:var(--panel2);color:#d8dce5;font-size:14px;line-height:1.6}.interview{margin-top:12px;padding:16px;border-color:#356c66;background:rgba(43,179,163,.07)}.interview h3{font-size:16px;margin:0 0 12px;color:#75dfd1}.details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.detail{font-size:13px;color:var(--muted);line-height:1.55}.detail strong{display:block;color:var(--text);font-size:13px;margin-bottom:2px}.detail a{color:#8cc7ff;text-decoration:underline;overflow-wrap:anywhere}.empty{padding:24px;color:var(--muted);line-height:1.6}.notice{padding:14px 16px;margin-bottom:20px;border-color:#6e5935;color:#f0ce91;background:rgba(232,163,61,.08)}.actions{margin-top:14px}.btn{display:inline-block;background:var(--amber);color:#1b1e27;padding:10px 15px;border-radius:10px;font-size:13px;font-weight:700}.footnote{color:var(--muted);font-size:12px;margin-top:12px}
@media(max-width:700px){main{padding-top:30px}.profile-grid{grid-template-columns:1fr 1fr}.app-top{flex-direction:column}.details{grid-template-columns:1fr}}@media(max-width:430px){.profile-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<header><div class="wordmark">Hire<span>swipe</span></div><a href="logout.php">Sign out&nbsp; →</a></header>
<main>
  <div class="eyebrow">Candidate workspace</div>
  <h1>Welcome back<?= $employee ? ', ' . htmlspecialchars($employee['full_name'], ENT_QUOTES, 'UTF-8') : '' ?>.</h1>
  <p class="sub">Your profile, employer decisions and interview updates are all in one place.</p>

  <?php if ($pageError): ?><div class="notice"><?= htmlspecialchars($pageError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

  <?php if ($employee): ?>
  <div class="profile-grid">
    <div class="stat"><div class="label">Location</div><div class="value"><?= htmlspecialchars($employee['location'] ?: '—', ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="stat"><div class="label">Qualification</div><div class="value"><?= htmlspecialchars($employee['qualification'] ?: '—', ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="stat"><div class="label">Expected salary</div><div class="value"><?= !empty($employee['expected_salary']) ? htmlspecialchars(($employee['salary_currency'] ?: 'INR') . ' ' . number_format((float)$employee['expected_salary']), ENT_QUOTES, 'UTF-8') : 'Not specified' ?></div></div>
  </div>

  <div class="section-head"><div><h2>Application updates</h2><p>See what employers decided after reviewing your candidate profile.</p></div></div>
  <?php if (!$decisions): ?>
    <div class="empty">You don't have any employer decisions yet. Your profile is available for employers to review. When an employer accepts or rejects your profile, the update will appear here.</div>
  <?php else: ?>
    <div class="applications">
    <?php foreach ($decisions as $decision): ?>
      <?php $isAccepted = $decision['decision'] === 'accepted'; $employerInterviews = $interviewsByDecision[(int)$decision['employer_user_id']] ?? []; ?>
      <article class="application">
        <div class="app-top">
          <div><div class="company"><?= htmlspecialchars($decision['company_name'], ENT_QUOTES, 'UTF-8') ?></div><div class="meta"><?= htmlspecialchars($decision['company_location'] ?: 'Employer review', ENT_QUOTES, 'UTF-8') ?> · Updated <?= htmlspecialchars(candidate_date($decision['decision_updated_at']), ENT_QUOTES, 'UTF-8') ?></div></div>
          <span class="pill <?= $isAccepted ? 'accepted' : 'rejected' ?>"><?= $isAccepted ? '✓ Accepted' : '✕ Not selected' ?></span>
        </div>
        <?php if ($isAccepted): ?>
          <div class="message">Good news! This employer has accepted your candidate profile. Check the interview details below. If no interview is listed yet, the employer may schedule one soon.</div>
          <?php if ($employerInterviews): foreach ($employerInterviews as $iv): ?>
            <div class="interview">
              <h3>Interview <?= $iv['status'] === 'scheduled' ? 'details' : 'update' ?> · <?= htmlspecialchars(ucfirst($iv['status']), ENT_QUOTES, 'UTF-8') ?></h3>
              <div class="details">
                <div class="detail"><strong>Date &amp; time</strong><?= htmlspecialchars(candidate_date($iv['scheduled_at']), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="detail"><strong>Interview type</strong><?= htmlspecialchars(['video'=>'Video call','phone'=>'Phone call','in_person'=>'In person'][$iv['mode']] ?? $iv['mode'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php if (!empty($iv['job_title'])): ?><div class="detail"><strong>Position</strong><?= htmlspecialchars($iv['job_title'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if (!empty($iv['location_or_link'])): ?><div class="detail"><strong>Meeting link / location</strong><?php if ($iv['mode'] === 'video' && filter_var($iv['location_or_link'], FILTER_VALIDATE_URL)): ?><a href="<?= htmlspecialchars($iv['location_or_link'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Open meeting link</a><?php else: ?><?= htmlspecialchars($iv['location_or_link'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?></div><?php endif; ?>
                <?php if (!empty($iv['notes'])): ?><div class="detail"><strong>Employer message</strong><?= nl2br(htmlspecialchars($iv['notes'], ENT_QUOTES, 'UTF-8')) ?></div><?php endif; ?>
              </div>
            </div>
          <?php endforeach; else: ?>
            <div class="message">Interview not scheduled yet. Please check this dashboard again for updates.</div>
          <?php endif; ?>
        <?php else: ?>
          <div class="message">Thank you for your interest. This employer has decided not to move forward with your profile at this time. You can continue exploring other opportunities.</div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="footnote">Application decisions and interview information are refreshed whenever you open this dashboard.</div>
  <?php else: ?>
    <div class="empty">Your candidate profile could not be found. Please contact the site administrator.</div>
  <?php endif; ?>
</main>
</body>
</html>
