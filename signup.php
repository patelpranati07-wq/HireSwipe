<?php
require __DIR__ . '/compat.php';
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';

// Which kind of account: ?role=employer or ?role=employee
$role = $_GET['role'] ?? $_POST['role'] ?? 'employer';
if (!in_array($role, ['employer', 'employee'], true)) {
    $role = 'employer';
}
$isEmployer = ($role === 'employer');

$employmentTypes = [
    'full_time'  => 'Full-time',
    'part_time'  => 'Part-time',
    'contract'   => 'Contract',
    'internship' => 'Internship',
    'freelance'  => 'Freelance',
    'remote'     => 'Remote',
];

$errors = [];
$old    = $_POST;

function old($key) {
    global $old;
    return htmlspecialchars($old[$key] ?? '');
}
function err($key) {
    global $errors;
    return isset($errors[$key])
        ? '<div class="field-error show">' . htmlspecialchars($errors[$key]) . '</div>'
        : '';
}

/** Validates and stores an uploaded profile picture. Returns its relative URL, or null (with $error set). */
function save_profile_picture(array $file, ?string &$error): ?string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The image could not be uploaded. Try a smaller file.';
        return null;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'The image must be 2 MB or smaller.';
        return null;
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $info    = @getimagesize($file['tmp_name']);
    if (!$info || !isset($allowed[$info[2]])) {
        $error = 'Use a JPG, PNG or WebP image.';
        return null;
    }
    $dir = __DIR__ . '/uploads/profiles';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $error = 'The server cannot save images yet (uploads/profiles is not writable).';
        return null;
    }
    // Random name + extension chosen from the detected image type, never from the upload.
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$info[2]];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The server cannot save images yet (uploads/profiles is not writable).';
        return null;
    }
    return 'uploads/profiles/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $location = trim($_POST['location'] ?? '');

    // Email
    if ($email === '') {
        $errors['email'] = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, like example@gmail.com.';
    }

    // Password: starts with a capital letter, has a number, has a special symbol, 8+ chars
    if ($password === '') {
        $errors['password'] = 'Enter a password.';
    } elseif (!preg_match('/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/', $password)) {
        $errors['password'] = 'Password must start with a capital letter and include a number and a special symbol (min 8 characters).';
    }

    if ($confirm !== $password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if ($location === '') {
        $errors['location'] = 'Enter your location.';
    }

    if ($isEmployer) {
        $companyName    = trim($_POST['company_name'] ?? '');
        $industry       = trim($_POST['industry'] ?? '');
        $position       = trim($_POST['position'] ?? '');
        $employmentType = $_POST['employment_type'] ?? '';
        $salaryMin      = trim($_POST['salary_min'] ?? '');
        $salaryMax      = trim($_POST['salary_max'] ?? '');

        if ($companyName === '') $errors['company_name'] = 'Enter your company name.';
        if ($industry === '')    $errors['industry']     = 'Enter your industry.';
        if ($position === '')    $errors['position']     = 'Enter the position you are hiring for.';
        if (!isset($employmentTypes[$employmentType])) {
            $errors['employment_type'] = 'Choose an employment type.';
        }
        if ($salaryMin !== '' && !is_numeric($salaryMin)) $errors['salary_min'] = 'Enter a number.';
        if ($salaryMax !== '' && !is_numeric($salaryMax)) $errors['salary_max'] = 'Enter a number.';
        if (!isset($errors['salary_min']) && !isset($errors['salary_max'])
            && $salaryMin !== '' && $salaryMax !== '' && (float)$salaryMax < (float)$salaryMin) {
            $errors['salary_max'] = 'Maximum salary must be at least the minimum.';
        }
    } else {
        $fullName = trim($_POST['full_name'] ?? '');
        $dob      = trim($_POST['date_of_birth'] ?? '');
        $industry = trim($_POST['industry'] ?? '');

        $qualification  = trim($_POST['qualification'] ?? '');
        $experience     = trim($_POST['experience_years'] ?? '');
        $expectedSalary = trim($_POST['expected_salary'] ?? '');
        $skillsRaw      = trim($_POST['skills'] ?? '');

        if ($fullName === '') $errors['full_name'] = 'Enter your full name.';
        if ($qualification === '') $errors['qualification'] = 'Enter your highest qualification.';

        if ($experience === '') $experience = '0';
        if (!is_numeric($experience) || (float) $experience < 0 || (float) $experience > 60) {
            $errors['experience_years'] = 'Enter your years of experience (0 to 60).';
        }
        if ($expectedSalary !== '' && (!is_numeric($expectedSalary) || (float) $expectedSalary < 0)) {
            $errors['expected_salary'] = 'Enter a number.';
        }

        // "PHP, MySQL, Laravel" -> ["PHP","MySQL","Laravel"]
        $skills = [];
        foreach (explode(',', $skillsRaw) as $skill) {
            $skill = mb_substr(trim($skill), 0, 40);
            if ($skill !== '' && !in_array($skill, $skills, true)) {
                $skills[] = $skill;
            }
        }
        $skills = array_slice($skills, 0, 15);

        $dobDate = DateTime::createFromFormat('Y-m-d', $dob);
        if (!$dobDate || $dobDate->format('Y-m-d') !== $dob) {
            $errors['date_of_birth'] = 'Enter your date of birth.';
        } elseif ($dobDate->diff(new DateTime('today'))->y < 18) {
            $errors['date_of_birth'] = 'You must be at least 18 years old.';
        }
    }

    $pictureUrl = null;
    if (!$errors && !$isEmployer && isset($_FILES['picture']) && $_FILES['picture']['error'] !== UPLOAD_ERR_NO_FILE) {
        $pictureError = null;
        $pictureUrl   = save_profile_picture($_FILES['picture'], $pictureError);
        if ($pictureUrl === null) {
            $errors['picture'] = $pictureError;
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, role, is_verified)
                 VALUES (:email, :hash, :role, 1)'
            );
            $stmt->execute([
                ':email' => $email,
                ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ':role'  => $role,
            ]);
            $userId = (int) $pdo->lastInsertId();

            if ($isEmployer) {
                $stmt = $pdo->prepare(
                    'INSERT INTO employers
                        (user_id, company_name, location, industry, position, employment_type, salary_min, salary_max, job_details)
                     VALUES
                        (:uid, :company, :location, :industry, :position, :etype, :smin, :smax, :details)'
                );
                $stmt->execute([
                    ':uid'      => $userId,
                    ':company'  => $companyName,
                    ':location' => $location,
                    ':industry' => $industry,
                    ':position' => $position,
                    ':etype'    => $employmentType,
                    ':smin'     => $salaryMin === '' ? null : $salaryMin,
                    ':smax'     => $salaryMax === '' ? null : $salaryMax,
                    ':details'  => '{}',
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO employees
                        (user_id, full_name, date_of_birth, location, qualification, experience_years,
                         expected_salary, industries, skills, picture_url)
                     VALUES
                        (:uid, :name, :dob, :location, :qualification, :experience,
                         :salary, :industries, :skills, :picture)'
                );
                $stmt->execute([
                    ':uid'           => $userId,
                    ':name'          => $fullName,
                    ':dob'           => $dob,
                    ':location'      => $location,
                    ':qualification' => $qualification,
                    ':experience'    => $experience,
                    ':salary'        => $expectedSalary === '' ? null : $expectedSalary,
                    ':industries'    => json_encode($industry === '' ? [] : [$industry], JSON_UNESCAPED_UNICODE),
                    ':skills'        => json_encode($skills, JSON_UNESCAPED_UNICODE),
                    ':picture'       => $pictureUrl,
                ]);
            }

            $pdo->commit();
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($pictureUrl) {
                @unlink(__DIR__ . '/' . $pictureUrl);
            }
            if ($e->getCode() === '23000') {
                $errors['email'] = 'An account with this email already exists.';
            } else {
                $errors['form'] = 'Could not create your account: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title>Join Hireswipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root{
    --bg:#12141a; --panel:#1b1e27; --border:#2a2e3a;
    --text:#f2f0ea; --muted:#8b91a1; --amber:#e8a33d; --teal:#2bb3a3;
  }
  *{ box-sizing:border-box; }
  body{
    margin:0; background:var(--bg); color:var(--text);
    font-family:'Inter',system-ui,sans-serif; min-height:100vh;
    display:flex; align-items:center; justify-content:center; padding:32px 20px;
  }
  .wrap{ width:100%; max-width:520px; }
  .wordmark{ font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:20px; margin-bottom:28px; }
  .wordmark span{ color:var(--amber); }
  h1{ font-family:'Space Grotesk',sans-serif; font-size:28px; margin:0 0 6px; }
  .sub{ color:var(--muted); font-size:14px; margin:0 0 24px; }
  .tabs{ display:flex; gap:10px; margin-bottom:26px; }
  .tabs a{
    flex:1; text-align:center; padding:11px; border-radius:10px; border:1px solid var(--border);
    color:var(--muted); text-decoration:none; font-size:14px;
  }
  .tabs a.active{ border-color:var(--amber); color:var(--amber); background:rgba(232,163,61,0.08); }
  .grid{ display:grid; grid-template-columns:1fr 1fr; gap:0 16px; }
  .field{ margin-bottom:16px; }
  .field.full{ grid-column:1 / -1; }
  label{ display:block; font-size:13px; color:var(--muted); margin-bottom:7px; }
  input, select{
    width:100%; padding:12px 14px; background:var(--panel); border:1px solid var(--border);
    border-radius:10px; color:var(--text); font-size:14.5px; font-family:inherit; outline:none;
  }
  input:focus, select:focus{ border-color:var(--amber); }
  input::placeholder{ color:#5b6070; }
  .hint{ color:var(--muted); font-size:12px; margin-top:6px; }
  .field-error{ color:#f0a3a3; font-size:12.5px; margin-top:6px; }
  .error{
    background:rgba(214,88,88,0.12); border:1px solid rgba(214,88,88,0.35); color:#f0a3a3;
    font-size:13.5px; padding:11px 14px; border-radius:10px; margin-bottom:18px;
  }
  .submit{
    width:100%; padding:13px; border:none; border-radius:10px; background:var(--amber);
    color:#17130a; font-weight:600; font-size:15px; font-family:inherit; cursor:pointer; margin-top:6px;
  }
  .submit:hover{ filter:brightness(1.08); }
  .bottom{ margin-top:22px; text-align:center; color:var(--muted); font-size:13.5px; }
  .bottom a{ color:var(--text); }
  @media (max-width:560px){ .grid{ grid-template-columns:1fr; } }
</style>
</head>
<body>
  <div class="wrap">
    <div class="wordmark">Hire<span>swipe</span></div>
    <h1>Create your account</h1>
    <p class="sub"><?= $isEmployer ? 'Introduce your team and the talent you hope to welcome.' : 'Share your strengths and find a role where they can make an impact.' ?></p>

    <div class="tabs">
      <a href="signup.php?role=employer" class="<?= $isEmployer ? 'active' : '' ?>">I'm an employer</a>
      <a href="signup.php?role=employee" class="<?= !$isEmployer ? 'active' : '' ?>">I'm a job seeker</a>
    </div>

    <?php if (isset($errors['form'])): ?>
      <div class="error"><?= htmlspecialchars($errors['form']) ?></div>
    <?php endif; ?>

    <form method="POST" action="signup.php?role=<?= $role ?>" enctype="multipart/form-data">
      <input type="hidden" name="role" value="<?= $role ?>">

      <div class="grid">
        <?php if ($isEmployer): ?>
          <div class="field full">
            <label for="company_name">Company name</label>
            <input type="text" id="company_name" name="company_name" value="<?= old('company_name') ?>" placeholder="Acme Pvt Ltd">
            <?= err('company_name') ?>
          </div>
          <div class="field">
            <label for="industry">Industry</label>
            <input type="text" id="industry" name="industry" value="<?= old('industry') ?>" placeholder="Software">
            <?= err('industry') ?>
          </div>
          <div class="field">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" value="<?= old('location') ?>" placeholder="Ahmedabad, India">
            <?= err('location') ?>
          </div>
          <div class="field">
            <label for="position">Position hiring for</label>
            <input type="text" id="position" name="position" value="<?= old('position') ?>" placeholder="Backend Developer">
            <?= err('position') ?>
          </div>
          <div class="field">
            <label for="employment_type">Employment type</label>
            <select id="employment_type" name="employment_type">
              <option value="">Choose...</option>
              <?php foreach ($employmentTypes as $value => $label): ?>
                <option value="<?= $value ?>" <?= (($old['employment_type'] ?? '') === $value) ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
            <?= err('employment_type') ?>
          </div>
          <div class="field">
            <label for="salary_min">Salary min (optional)</label>
            <input type="text" id="salary_min" name="salary_min" value="<?= old('salary_min') ?>" placeholder="300000">
            <?= err('salary_min') ?>
          </div>
          <div class="field">
            <label for="salary_max">Salary max (optional)</label>
            <input type="text" id="salary_max" name="salary_max" value="<?= old('salary_max') ?>" placeholder="600000">
            <?= err('salary_max') ?>
          </div>
        <?php else: ?>
          <div class="field full">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" value="<?= old('full_name') ?>" placeholder="Your full name">
            <?= err('full_name') ?>
          </div>
          <div class="field">
            <label for="date_of_birth">Date of birth</label>
            <input type="date" id="date_of_birth" name="date_of_birth" value="<?= old('date_of_birth') ?>">
            <?= err('date_of_birth') ?>
          </div>
          <div class="field">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" value="<?= old('location') ?>" placeholder="Ahmedabad, India">
            <?= err('location') ?>
          </div>
          <div class="field">
            <label for="industry">Preferred industry (optional)</label>
            <input type="text" id="industry" name="industry" value="<?= old('industry') ?>" placeholder="Software">
          </div>
          <div class="field">
            <label for="qualification">Qualification</label>
            <input type="text" id="qualification" name="qualification" value="<?= old('qualification') ?>" placeholder="B.Tech Computer Science">
            <?= err('qualification') ?>
          </div>
          <div class="field">
            <label for="experience_years">Experience (years)</label>
            <input type="text" id="experience_years" name="experience_years" value="<?= old('experience_years') ?>" placeholder="0">
            <?= err('experience_years') ?>
          </div>
          <div class="field">
            <label for="expected_salary">Expected salary (INR, optional)</label>
            <input type="text" id="expected_salary" name="expected_salary" value="<?= old('expected_salary') ?>" placeholder="600000">
            <?= err('expected_salary') ?>
          </div>
          <div class="field full">
            <label for="skills">Skills (comma separated, optional)</label>
            <input type="text" id="skills" name="skills" value="<?= old('skills') ?>" placeholder="PHP, MySQL, Laravel">
          </div>
          <div class="field full">
            <label for="picture">Profile picture (optional, JPG/PNG/WebP, max 2 MB)</label>
            <input type="file" id="picture" name="picture" accept="image/jpeg,image/png,image/webp">
            <?= err('picture') ?>
          </div>
        <?php endif; ?>

        <div class="field full">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= old('email') ?>" placeholder="you@company.com">
          <?= err('email') ?>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="••••••••">
          <?= err('password') ?>
        </div>
        <div class="field">
          <label for="confirm_password">Confirm password</label>
          <input type="password" id="confirm_password" name="confirm_password" placeholder="••••••••">
          <?= err('confirm_password') ?>
        </div>
        <div class="field full">
          <div class="hint">Password starts with a capital letter, includes a number and a special symbol, min 8 characters.</div>
        </div>
      </div>

      <button type="submit" class="submit">Create account</button>
    </form>

    <div class="bottom">Already have an account? <a href="login.php">Sign in</a></div>
  </div>
</body>
</html>
