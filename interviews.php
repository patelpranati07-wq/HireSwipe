<?php
require __DIR__ . '/layout.php';

$uid        = require_employer();
$modes      = ['video' => 'Video call', 'phone' => 'Phone call', 'in_person' => 'In person'];
$errors     = [];
$setupError = '';
$accepted   = [];
$openJobs   = [];
$interviews = [];

const SETUP_MESSAGE = 'Interviews need a database update. Run migration_v3.sql on your database, then reload this page.';

$form = [
    'employee_id'      => (int) ($_GET['candidate'] ?? 0) ?: '',
    'job_post_id'      => '',
    'scheduled_at'     => '',
    'mode'             => 'video',
    'location_or_link' => '',
    'notes'            => '',
];

// Candidates this employer accepted: the only people who can be invited.
function accepted_candidate_ids(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare(
        "SELECT employee_id FROM employer_decisions WHERE employer_user_id = :uid AND decision = 'accepted'"
    );
    $stmt->execute([':uid' => $uid]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// ---------------------------------------------------------------- actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('interviews.php');
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'schedule') {
            $form = [
                'employee_id'      => (int) ($_POST['employee_id'] ?? 0) ?: '',
                'job_post_id'      => (int) ($_POST['job_post_id'] ?? 0) ?: '',
                'scheduled_at'     => trim($_POST['scheduled_at'] ?? ''),
                'mode'             => $_POST['mode'] ?? 'video',
                'location_or_link' => trim($_POST['location_or_link'] ?? ''),
                'notes'            => trim($_POST['notes'] ?? ''),
            ];

            // Candidate must be one this employer accepted.
            if ($form['employee_id'] === '' || !in_array((int) $form['employee_id'], accepted_candidate_ids($pdo, $uid), true)) {
                $errors['employee_id'] = 'Choose one of your accepted candidates.';
            }

            // Optional job post must belong to this employer.
            if ($form['job_post_id'] !== '') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM job_posts WHERE id = :id AND employer_user_id = :uid');
                $stmt->execute([':id' => $form['job_post_id'], ':uid' => $uid]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors['job_post_id'] = 'Choose one of your job posts.';
                }
            }

            // Date and time must be real and in the future.
            $when = DateTime::createFromFormat('Y-m-d\TH:i', $form['scheduled_at']);
            if (!$when || $when->format('Y-m-d\TH:i') !== $form['scheduled_at']) {
                $errors['scheduled_at'] = 'Pick a date and time.';
            } elseif ($when->getTimestamp() <= time()) {
                $errors['scheduled_at'] = 'Pick a time in the future.';
            }

            if (!isset($modes[$form['mode']])) {
                $form['mode'] = 'video';
                $errors['mode'] = 'Choose how the interview will happen.';
            }

            if (mb_strlen($form['location_or_link']) > 500) {
                $errors['location_or_link'] = 'That is too long (500 characters max).';
            } elseif ($form['mode'] === 'video' && $form['location_or_link'] !== ''
                      && !preg_match('#^https?://\S+$#i', $form['location_or_link'])) {
                $errors['location_or_link'] = 'Enter the full meeting link, starting with https://';
            }
            if (mb_strlen($form['notes']) > 1000) {
                $errors['notes'] = 'Keep notes under 1000 characters.';
            }

            if (!$errors) {
                $stmt = $pdo->prepare(
                    'INSERT INTO interviews (employer_user_id, employee_id, job_post_id, scheduled_at, mode, location_or_link, notes)
                     VALUES (:uid, :eid, :job, :at, :mode, :loc, :notes)'
                );
                $stmt->execute([
                    ':uid'   => $uid,
                    ':eid'   => (int) $form['employee_id'],
                    ':job'   => $form['job_post_id'] === '' ? null : (int) $form['job_post_id'],
                    ':at'    => $when->format('Y-m-d H:i:s'),
                    ':mode'  => $form['mode'],
                    ':loc'   => $form['location_or_link'] === '' ? null : $form['location_or_link'],
                    ':notes' => $form['notes'] === '' ? null : $form['notes'],
                ]);
                flash_set('success', 'Interview scheduled for ' . format_dt($when->format('Y-m-d H:i:s')) . '.');
                redirect('interviews.php');
            }
        } elseif (in_array($action, ['complete', 'cancel'], true)) {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare(
                "UPDATE interviews SET status = :status
                 WHERE id = :id AND employer_user_id = :uid AND status = 'scheduled'"
            );
            $stmt->execute([
                ':status' => $action === 'complete' ? 'completed' : 'cancelled',
                ':id'     => $id,
                ':uid'    => $uid,
            ]);
            flash_set('success', $action === 'complete' ? 'Interview marked as completed.' : 'Interview cancelled.');
            redirect('interviews.php');
        }
    } catch (PDOException $ex) {
        error_log('interviews.php: ' . $ex->getMessage());
        $setupError = SETUP_MESSAGE;
    }
}

// ---------------------------------------------------------------- data for the page
try {
    $stmt = $pdo->prepare(
        "SELECT e.id, e.full_name FROM employees e
         JOIN employer_decisions d ON d.employee_id = e.id AND d.employer_user_id = :uid AND d.decision = 'accepted'
         ORDER BY e.full_name"
    );
    $stmt->execute([':uid' => $uid]);
    $accepted = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT id, title FROM job_posts WHERE employer_user_id = :uid AND status = 'open' ORDER BY title");
    $stmt->execute([':uid' => $uid]);
    $openJobs = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT i.*, e.full_name, e.picture_url, e.location AS candidate_location,
                u.email AS candidate_email, j.title AS job_title
         FROM interviews i
         JOIN employees e ON e.id = i.employee_id
         JOIN users u ON u.id = e.user_id
         LEFT JOIN job_posts j ON j.id = i.job_post_id
         WHERE i.employer_user_id = :uid
         ORDER BY i.scheduled_at DESC LIMIT 200"
    );
    $stmt->execute([':uid' => $uid]);
    $interviews = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('interviews.php: ' . $ex->getMessage());
    $setupError = SETUP_MESSAGE;
}

// Upcoming = scheduled and not yet started. Everything else goes to History.
$now      = time();
$upcoming = [];
$history  = [];
foreach ($interviews as $iv) {
    if ($iv['status'] === 'scheduled' && strtotime($iv['scheduled_at']) >= $now) {
        $upcoming[] = $iv;
    } else {
        $history[] = $iv;
    }
}
$upcoming = array_reverse($upcoming); // soonest first

$ctx = employer_context($pdo, $uid);

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="err">' . e($errors[$key]) . '</div>' : '';
}

/** One interview row, used for both lists. */
function render_interview(array $iv, array $modes, int $now): void
{
    $isDue  = $iv['status'] === 'scheduled' && strtotime($iv['scheduled_at']) < $now;
    $pill   = $isDue ? 'due' : $iv['status'];
    $label  = $isDue ? 'Needs update' : ucfirst($iv['status']);
    $detail = trim((string) $iv['location_or_link']);
    $pic    = safe_image_url($iv['picture_url']);
    ?>
    <article class="panel iv">
      <div class="iv-top">
        <div class="iv-avatar"><?= e(initials($iv['full_name'])) ?><?php if ($pic): ?><img src="<?= e($pic) ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?></div>
        <div class="iv-who">
          <h3><?= e($iv['full_name']) ?></h3>
          <div class="job-meta">
            <span><?= e($iv['candidate_email']) ?></span>
            <?php if ($iv['job_title']): ?><span>For: <?= e($iv['job_title']) ?></span><?php endif; ?>
          </div>
        </div>
        <span class="pill <?= e($pill) ?>"><?= e($label) ?></span>
      </div>

      <div class="iv-when"><?= e(format_dt($iv['scheduled_at'])) ?> · <?= e($modes[$iv['mode']] ?? $iv['mode']) ?></div>

      <?php if ($detail !== ''): ?>
        <div class="job-meta">
          <?php if (preg_match('#^https?://#i', $detail)): ?>
            <a href="<?= e($detail) ?>" target="_blank" rel="noopener noreferrer"><?= e($detail) ?></a>
          <?php else: ?>
            <span><?= e($detail) ?></span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if (trim((string) $iv['notes']) !== ''): ?><p class="job-desc"><?= nl2br(e($iv['notes'])) ?></p><?php endif; ?>

      <?php if ($iv['status'] === 'scheduled'): ?>
        <div class="job-actions">
          <form method="POST" action="interviews.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?= (int) $iv['id'] ?>">
            <button class="btn-ghost" type="submit">Mark completed</button>
          </form>
          <form method="POST" action="interviews.php" onsubmit="return confirm('Cancel this interview?');">
            <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $iv['id'] ?>">
            <button class="btn-ghost btn-danger" type="submit">Cancel</button>
          </form>
        </div>
      <?php endif; ?>
    </article>
    <?php
}

$css = <<<'CSS'
  .iv-top{ display:flex; align-items:center; gap:14px; }
  .iv-avatar{
    width:46px; height:46px; border-radius:12px; background:var(--panel-2); color:var(--amber); flex:none;
    display:flex; align-items:center; justify-content:center; font-family:'Space Grotesk',sans-serif; font-weight:700;
    position:relative; overflow:hidden;
  }
  .iv-avatar img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .iv-who{ flex:1; min-width:0; }
  .iv h3{ font-family:'Space Grotesk',sans-serif; font-size:17px; margin:0 0 3px; }
  .iv-when{ margin:14px 0 6px; font-weight:600; font-size:15px; }
  .job-meta{ color:var(--muted); font-size:13.5px; display:flex; flex-wrap:wrap; gap:4px 14px; }
  .job-meta a{ color:var(--amber); overflow-wrap:anywhere; }
  .job-desc{ color:var(--muted); font-size:13.5px; line-height:1.55; margin:8px 0 0; overflow-wrap:anywhere; }
  .job-actions{ display:flex; gap:8px; flex-wrap:wrap; margin-top:14px; }
  .job-actions form{ margin:0; }
  .section-title{ font-family:'Space Grotesk',sans-serif; font-size:16px; color:var(--muted); margin:26px 0 12px; font-weight:600; }
  .section-title:first-child{ margin-top:0; }
  .col-form{ position:sticky; top:132px; }
  @media (max-width:900px){ .col-form{ position:static; } }
CSS;

employer_head('Interviews', $css);
employer_topbar($ctx, 'interviews');
?>
<main class="page">
  <div class="page-head">
    <div>
      <h1>Interviews</h1>
      <p><?= count($upcoming) ?> upcoming · schedule interviews with candidates you have accepted</p>
    </div>
  </div>

  <?php flash_render(); ?>
  <?php if ($setupError): ?><div class="notice"><?= e($setupError) ?></div><?php endif; ?>

  <?php if (!$setupError || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
  <div class="two-col">
    <section aria-label="Your interviews">
      <div class="section-title">Upcoming</div>
      <div class="stack-list">
        <?php if (!$upcoming): ?>
          <div class="empty-box">No upcoming interviews. Schedule one using the form.</div>
        <?php endif; ?>
        <?php foreach ($upcoming as $iv) { render_interview($iv, $modes, $now); } ?>
      </div>

      <?php if ($history): ?>
        <div class="section-title">History</div>
        <div class="stack-list">
          <?php foreach ($history as $iv) { render_interview($iv, $modes, $now); } ?>
        </div>
      <?php endif; ?>
    </section>

    <aside class="panel col-form" id="schedule-form">
      <h2>Schedule an interview</h2>

      <?php if (!$accepted): ?>
        <div class="empty-box">
          You have no accepted candidates yet.<br>
          <a href="employer_dashboard.php">Review candidates</a> and accept the ones you like.
        </div>
      <?php else: ?>
        <form method="POST" action="interviews.php" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="schedule">

          <div class="field">
            <label for="employee_id">Candidate</label>
            <select id="employee_id" name="employee_id">
              <option value="">Choose a candidate…</option>
              <?php foreach ($accepted as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (string) $form['employee_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'employee_id') ?>
          </div>

          <div class="field">
            <label for="job_post_id">For which job (optional)</label>
            <select id="job_post_id" name="job_post_id">
              <option value="">Not linked to a job post</option>
              <?php foreach ($openJobs as $j): ?>
                <option value="<?= (int) $j['id'] ?>" <?= (string) $form['job_post_id'] === (string) $j['id'] ? 'selected' : '' ?>><?= e($j['title']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'job_post_id') ?>
          </div>

          <div class="form-grid">
            <div class="field">
              <label for="scheduled_at">Date and time</label>
              <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="<?= e($form['scheduled_at']) ?>" min="<?= e(date('Y-m-d\TH:i')) ?>">
              <?= field_error($errors, 'scheduled_at') ?>
            </div>
            <div class="field">
              <label for="mode">How</label>
              <select id="mode" name="mode">
                <?php foreach ($modes as $value => $label): ?>
                  <option value="<?= e($value) ?>" <?= $form['mode'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <?= field_error($errors, 'mode') ?>
            </div>
          </div>

          <div class="field">
            <label for="location_or_link">Meeting link, phone or address (optional)</label>
            <input type="text" id="location_or_link" name="location_or_link" value="<?= e($form['location_or_link']) ?>" maxlength="500" placeholder="https://meet.google.com/…">
            <?= field_error($errors, 'location_or_link') ?>
          </div>

          <div class="field">
            <label for="notes">Notes for the candidate (optional)</label>
            <textarea id="notes" name="notes" maxlength="1000" placeholder="Anything they should prepare or know?"><?= e($form['notes']) ?></textarea>
            <?= field_error($errors, 'notes') ?>
          </div>

          <div class="form-actions">
            <button class="btn-primary" type="submit">Schedule interview</button>
          </div>
          <div class="field"><div class="hint" style="margin-top:12px">Times use the <?= e(APP_TIMEZONE) ?> time zone.</div></div>
        </form>
      <?php endif; ?>
    </aside>
  </div>
  <?php endif; ?>
</main>
<?php employer_scripts(); ?>
</body>
</html>
