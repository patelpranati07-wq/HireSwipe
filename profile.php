<?php
require __DIR__ . '/layout.php';

$uid        = require_employer();
$errors     = [];
$pwErrors   = [];
$setupError = '';

const SETUP_MESSAGE = 'The profile needs a database update. Run migration_v3.sql on your database, then reload this page.';

// ---------------------------------------------------------------- current profile
$employer = [];
try {
    $stmt = $pdo->prepare('SELECT * FROM employers WHERE user_id = :uid ORDER BY id LIMIT 1');
    $stmt->execute([':uid' => $uid]);
    $employer = $stmt->fetch() ?: [];
} catch (PDOException $ex) {
    error_log('profile.php: ' . $ex->getMessage());
}

$form = [
    'company_name' => $employer['company_name'] ?? '',
    'industry'     => $employer['industry'] ?? '',
    'location'     => $employer['location'] ?? '',
    'website'      => $employer['website'] ?? '',
    'about'        => $employer['about'] ?? '',
];

// ---------------------------------------------------------------- actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('profile.php');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $form = [
            'company_name' => trim($_POST['company_name'] ?? ''),
            'industry'     => trim($_POST['industry'] ?? ''),
            'location'     => trim($_POST['location'] ?? ''),
            'website'      => trim($_POST['website'] ?? ''),
            'about'        => trim($_POST['about'] ?? ''),
        ];

        if ($form['company_name'] === '' || mb_strlen($form['company_name']) > 255) $errors['company_name'] = 'Enter your company name.';
        if ($form['industry'] === '' || mb_strlen($form['industry']) > 100)         $errors['industry'] = 'Enter your industry.';
        if ($form['location'] === '' || mb_strlen($form['location']) > 255)         $errors['location'] = 'Enter your location.';
        if (mb_strlen($form['about']) > 2000)                                       $errors['about'] = 'Keep this under 2000 characters.';

        if ($form['website'] !== '') {
            $site = preg_match('#^https?://#i', $form['website']) ? $form['website'] : 'https://' . $form['website'];
            if (mb_strlen($site) > 255 || !filter_var($site, FILTER_VALIDATE_URL)) {
                $errors['website'] = 'Enter a valid website address, like https://example.com';
            } else {
                $form['website'] = $site;
            }
        }

        // Logo: optional upload, or tick "remove".
        $newLogo    = null;
        $removeLogo = !empty($_POST['remove_logo']);
        if (!$errors && isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $logoError = null;
            $newLogo   = save_uploaded_image($_FILES['logo'], 'logos', $logoError);
            if ($newLogo === null) {
                $errors['logo'] = $logoError;
            }
        }

        if (!$errors) {
            try {
                $oldLogo = $employer['company_logo_url'] ?? null;
                $logo    = $newLogo ?? ($removeLogo ? null : $oldLogo);

                if ($employer) {
                    $stmt = $pdo->prepare(
                        'UPDATE employers SET company_name = :name, industry = :industry, location = :location,
                                website = :website, about = :about, company_logo_url = :logo
                         WHERE id = :id AND user_id = :uid'
                    );
                    $stmt->execute([
                        ':name' => $form['company_name'], ':industry' => $form['industry'], ':location' => $form['location'],
                        ':website' => $form['website'] === '' ? null : $form['website'],
                        ':about' => $form['about'] === '' ? null : $form['about'],
                        ':logo' => $logo, ':id' => $employer['id'], ':uid' => $uid,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO employers (user_id, company_name, company_logo_url, website, about, location, industry, job_details)
                         VALUES (:uid, :name, :logo, :website, :about, :location, :industry, '{}')"
                    );
                    $stmt->execute([
                        ':uid' => $uid, ':name' => $form['company_name'], ':logo' => $logo,
                        ':website' => $form['website'] === '' ? null : $form['website'],
                        ':about' => $form['about'] === '' ? null : $form['about'],
                        ':location' => $form['location'], ':industry' => $form['industry'],
                    ]);
                }

                if ($oldLogo && ($newLogo !== null || $removeLogo)) {
                    delete_uploaded_file($oldLogo, 'logos');
                }
                flash_set('success', 'Profile saved.');
                redirect('profile.php');
            } catch (PDOException $ex) {
                error_log('profile.php: ' . $ex->getMessage());
                if ($newLogo) {
                    delete_uploaded_file($newLogo, 'logos');
                }
                $setupError = SETUP_MESSAGE;
            }
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute([':id' => $uid]);
        $hash = (string) $stmt->fetchColumn();

        if ($current === '' || !password_verify($current, $hash)) {
            $pwErrors['current_password'] = 'That is not your current password.';
        }
        if (!preg_match('/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/', $new)) {
            $pwErrors['new_password'] = 'Password must start with a capital letter and include a number and a special symbol (min 8 characters).';
        }
        if ($confirm !== $new) {
            $pwErrors['confirm_password'] = 'Passwords do not match.';
        }

        if (!$pwErrors) {
            $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $stmt->execute([':hash' => password_hash($new, PASSWORD_DEFAULT), ':id' => $uid]);
            session_regenerate_id(true);
            flash_set('success', 'Password changed.');
            redirect('profile.php');
        }
    }
}

$ctx        = employer_context($pdo, $uid);
$industries = known_industries($pdo);
$logoUrl    = safe_image_url($employer['company_logo_url'] ?? null);

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="err">' . e($errors[$key]) . '</div>' : '';
}

$css = <<<'CSS'
  .logo-row{ display:flex; align-items:center; gap:16px; margin-bottom:6px; }
  .logo-box{
    width:72px; height:72px; border-radius:18px; background:var(--panel-2); color:var(--amber); flex:none;
    display:flex; align-items:center; justify-content:center; font-family:'Space Grotesk',sans-serif; font-weight:700;
    font-size:24px; position:relative; overflow:hidden;
  }
  .logo-box img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .logo-row .field{ flex:1; margin:0; min-width:0; }
  .account-line{ color:var(--muted); font-size:14px; margin:0 0 16px; overflow-wrap:anywhere; }
  .account-line b{ color:var(--text); }
CSS;

employer_head('Profile', $css);
employer_topbar($ctx, 'profile');
?>
<main class="page narrow">
  <div class="page-head">
    <div>
      <h1>Profile</h1>
      <p>How your company appears on Hireswipe.</p>
    </div>
  </div>

  <?php flash_render(); ?>
  <?php if ($setupError): ?><div class="notice"><?= e($setupError) ?></div><?php endif; ?>

  <section class="panel">
    <h2>Company profile</h2>
    <form method="POST" action="profile.php" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile">

      <div class="logo-row">
        <div class="logo-box"><?= e(initials($form['company_name'] ?: $ctx['company'])) ?><?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Company logo" onerror="this.remove()"><?php endif; ?></div>
        <div class="field">
          <label for="logo">Company logo (JPG, PNG or WebP, max 2 MB)</label>
          <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/webp">
          <?= field_error($errors, 'logo') ?>
        </div>
      </div>
      <?php if ($logoUrl): ?>
        <label class="check" style="margin-bottom:14px"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>
      <?php endif; ?>

      <div class="field">
        <label for="company_name">Company name</label>
        <input type="text" id="company_name" name="company_name" value="<?= e($form['company_name']) ?>" maxlength="255">
        <?= field_error($errors, 'company_name') ?>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="industry">Industry</label>
          <input type="text" id="industry" name="industry" value="<?= e($form['industry']) ?>" maxlength="100" list="industry-list">
          <datalist id="industry-list"><?php foreach ($industries as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?></datalist>
          <?= field_error($errors, 'industry') ?>
        </div>
        <div class="field">
          <label for="location">Location</label>
          <input type="text" id="location" name="location" value="<?= e($form['location']) ?>" maxlength="255" placeholder="Ahmedabad, India">
          <?= field_error($errors, 'location') ?>
        </div>
      </div>

      <div class="field">
        <label for="website">Website (optional)</label>
        <input type="text" id="website" name="website" value="<?= e($form['website']) ?>" maxlength="255" placeholder="https://example.com">
        <?= field_error($errors, 'website') ?>
      </div>

      <div class="field">
        <label for="about">About your company (optional)</label>
        <textarea id="about" name="about" maxlength="2000" placeholder="What does your company do?"><?= e($form['about']) ?></textarea>
        <?= field_error($errors, 'about') ?>
      </div>

      <div class="form-actions"><button class="btn-primary" type="submit">Save profile</button></div>
    </form>
  </section>

  <section class="panel">
    <h2>Account</h2>
    <p class="account-line">Signed in as <b><?= e($ctx['email']) ?></b></p>

    <form method="POST" action="profile.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">

      <div class="field">
        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" autocomplete="current-password">
        <?= field_error($pwErrors, 'current_password') ?>
      </div>
      <div class="form-grid">
        <div class="field">
          <label for="new_password">New password</label>
          <input type="password" id="new_password" name="new_password" autocomplete="new-password">
          <?= field_error($pwErrors, 'new_password') ?>
        </div>
        <div class="field">
          <label for="confirm_password">Confirm new password</label>
          <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
          <?= field_error($pwErrors, 'confirm_password') ?>
        </div>
      </div>
      <div class="field"><div class="hint">Starts with a capital letter, includes a number and a special symbol, min 8 characters.</div></div>

      <div class="form-actions"><button class="btn-primary" type="submit">Change password</button></div>
    </form>
  </section>
</main>
<?php employer_scripts(); ?>
</body>
</html>
