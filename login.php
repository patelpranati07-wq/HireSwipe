<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';

$error      = '';
$emailError = '';
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Email must look like example@gmail.com
    if ($email === '') {
        $emailError = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailError = 'Enter a valid email address, like example@gmail.com.';
    }

    // Password: starts with an uppercase letter, has a number, has a special symbol, 8+ chars
    $passwordPattern = '/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/';
    if ($password === '') {
        $passwordError = 'Enter your password.';
    } elseif (!preg_match($passwordPattern, $password)) {
        $passwordError = 'Password must start with a capital letter and include a number and a special symbol (min 8 characters).';
    }

    if ($emailError === '' && $passwordError === '') {
        $stmt = $pdo->prepare('SELECT id, email, password_hash, role FROM users WHERE email = :email');
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->execute();
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = "That email or password doesn't match our records.";
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];
            session_write_close();

            header('Location: ' . ($user['role'] === 'employer' ? 'employer_dashboard.php' : 'employee_dashboard.php'));
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<!-- login.php version 4 -->
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css">
<title>Sign in — Hireswipe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root{
    --bg: #12141a;
    --panel: #1b1e27;
    --panel-hi: #22263202;
    --border: #2a2e3a;
    --text: #f2f0ea;
    --muted: #8b91a1;
    --amber: #e8a33d;
    --teal: #2bb3a3;
  }
  *{ box-sizing: border-box; }
  html,body{ height:100%; margin:0; }
  body{
    background: var(--bg);
    color: var(--text);
    font-family: 'Inter', system-ui, sans-serif;
    display:flex;
    min-height:100vh;
  }
  .brand-pane{
    flex: 1.05;
    position: relative;
    padding: 56px 64px;
    display:flex;
    flex-direction:column;
    justify-content:space-between;
    background:
      radial-gradient(560px 420px at 78% 18%, rgba(232,163,61,0.16), transparent 60%),
      radial-gradient(520px 420px at 12% 90%, rgba(43,179,163,0.14), transparent 60%),
      var(--bg);
    border-right: 1px solid var(--border);
    overflow:hidden;
  }
  .wordmark{
    font-family:'Space Grotesk', sans-serif;
    font-weight:700;
    font-size: 20px;
    letter-spacing: -0.01em;
  }
  .wordmark span{ color: var(--amber); }

  .pitch{ max-width: 380px; }
  .pitch h1{
    font-family:'Space Grotesk', sans-serif;
    font-size: 40px;
    line-height: 1.12;
    font-weight: 600;
    letter-spacing: -0.01em;
    margin: 0 0 14px;
  }
  .pitch p{
    color: var(--muted);
    font-size: 15px;
    line-height: 1.6;
    margin:0;
  }

  /* Decorative swipe-card stack */
  .stack{
    position: relative;
    height: 210px;
    margin: 40px 0 8px;
  }
  .card{
    position:absolute;
    width: 260px;
    height: 168px;
    border-radius: 14px;
    padding: 18px 20px;
    background: var(--panel);
    border: 1px solid var(--border);
    box-shadow: 0 18px 40px -20px rgba(0,0,0,0.7);
  }
  .card .role{
    font-size: 11px;
    color: var(--muted);
    margin-bottom: 6px;
  }
  .card .title{
    font-family:'Space Grotesk', sans-serif;
    font-size: 17px;
    font-weight: 600;
  }
  .card .meta{
    margin-top: 12px;
    font-size: 12.5px;
    color: var(--muted);
  }
  .card.back-2{ transform: translate(28px, 26px) rotate(6deg); opacity:0.55; }
  .card.back-1{ transform: translate(14px, 13px) rotate(3deg); opacity:0.8; }
  .card.front{ border-color: rgba(232,163,61,0.5); }
  .card.front .title{ color: var(--amber); }

  .foot-note{ color: var(--muted); font-size: 13px; }

  .form-pane{
    flex: 1;
    display:flex;
    align-items:center;
    justify-content:center;
    padding: 40px 32px;
  }
  .form-card{ width: 100%; max-width: 360px; }
  .form-card h2{
    font-family:'Space Grotesk', sans-serif;
    font-size: 26px;
    font-weight: 600;
    margin: 0 0 6px;
  }
  .form-card .sub{
    color: var(--muted);
    font-size: 14px;
    margin: 0 0 32px;
  }

  .field{ margin-bottom: 18px; }
  .field label{
    display:block;
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 7px;
  }
  .field input{
    width:100%;
    padding: 12px 14px;
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 10px;
    color: var(--text);
    font-size: 14.5px;
    font-family: inherit;
    outline: none;
    transition: border-color .15s ease;
  }
  .field input:focus{ border-color: var(--amber); }
  .field input::placeholder{ color: #5b6070; }

  .error{
    background: rgba(214,88,88,0.12);
    border: 1px solid rgba(214,88,88,0.35);
    color: #f0a3a3;
    font-size: 13.5px;
    padding: 11px 14px;
    border-radius: 10px;
    margin-bottom: 18px;
  }

  .success{
    background: rgba(43,179,163,0.12);
    border: 1px solid rgba(43,179,163,0.4);
    color: #7fdcd0;
    font-size: 13.5px;
    padding: 11px 14px;
    border-radius: 10px;
    margin-bottom: 18px;
  }

  .field-error{
    color: #f0a3a3;
    font-size: 12.5px;
    margin-top: 6px;
    display: none;
  }
  .field-error.show{ display: block; }
  .field input.invalid{ border-color: #d65858; }
  .hint{
    color: var(--muted);
    font-size: 12px;
    margin-top: 6px;
  }

  .submit{
    width:100%;
    padding: 13px;
    border: none;
    border-radius: 10px;
    background: var(--amber);
    color: #17130a;
    font-weight: 600;
    font-size: 15px;
    font-family: inherit;
    cursor: pointer;
    transition: filter .15s ease;
  }
  .submit:hover{ filter: brightness(1.08); }

  .divider-row{
    display:flex;
    align-items:center;
    gap: 12px;
    color: var(--muted);
    font-size: 12.5px;
    margin: 26px 0;
  }
  .divider-row::before, .divider-row::after{
    content:'';
    flex:1;
    height:1px;
    background: var(--border);
  }

  .role-links{
    display:flex;
    gap: 12px;
  }
  .role-links a{
    flex:1;
    text-align:center;
    padding: 11px;
    border-radius: 10px;
    border: 1px solid var(--border);
    color: var(--text);
    text-decoration: none;
    font-size: 13.5px;
  }
  .role-links a:hover{ border-color: var(--teal); color: var(--teal); }

  .bottom-line{
    margin-top: 26px;
    font-size: 13.5px;
    color: var(--muted);
    text-align:center;
  }
  .bottom-line a{ color: var(--text); }

  @media (max-width: 860px){
    .brand-pane{ display:none; }
    .form-pane{ padding: 24px; }
  }
</style>
</head>
<body>

  <div class="brand-pane">
    <div class="wordmark">Hire<span>swipe</span></div>

    <div class="pitch">
      <h1>Good work begins with the right connection.</h1>
      <p>A thoughtful match can change the direction of a career. Discover people and roles that move forward together.</p>

      <div class="stack">
        <div class="card back-2">
          <div class="role">Candidate</div>
          <div class="title">Backend Engineer</div>
          <div class="meta">Ahmedabad · Full-time</div>
        </div>
        <div class="card back-1">
          <div class="role">Candidate</div>
          <div class="title">Product Designer</div>
          <div class="meta">Remote · Contract</div>
        </div>
        <div class="card front">
          <div class="role">Candidate</div>
          <div class="title">Data Analyst</div>
          <div class="meta">Pune · Full-time</div>
        </div>
      </div>
      <div class="foot-note">“The right opportunity meets the right ambition.”</div>
    </div>

    <div class="foot-note">© <?= date('Y') ?> Hireswipe</div>
  </div>

  <div class="form-pane">
    <div class="form-card">
      <h2>Sign in</h2>
      <p class="sub">Enter your account details to continue.</p>

      <?php if (isset($_GET['registered'])): ?>
        <div class="success">Account created. Sign in to open your dashboard.</div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="login.php" id="loginForm" novalidate>
        <div class="field">
          <label for="email">Email</label>
          <input
            type="email"
            id="email"
            name="email"
            placeholder="you@company.com"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
            required>
          <div class="field-error <?= $emailError ? 'show' : '' ?>" id="emailError">
            <?= htmlspecialchars($emailError) ?>
          </div>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="••••••••"
            required>
          <div class="hint">Starts with a capital letter, includes a number and a special symbol, min 8 characters.</div>
          <div class="field-error <?= $passwordError ? 'show' : '' ?>" id="passwordError">
            <?= htmlspecialchars($passwordError) ?>
          </div>
        </div>
        <button type="submit" class="submit">Sign in</button>
      </form>

      <div class="divider-row">new here</div>

      <div class="role-links">
        <a href="signup.php?role=employer">Join as employer</a>
        <a href="signup.php?role=employee">Join as candidate</a>
      </div>

      <div class="bottom-line">Forgot your password? <a href="forgot_password.php">Reset it</a></div>
    </div>
  </div>

  <script>
    const form          = document.getElementById('loginForm');
    const emailInput    = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const emailError    = document.getElementById('emailError');
    const passwordError = document.getElementById('passwordError');

    // Same rule as the PHP side: starts with a capital letter,
    // has a number, has a special symbol, 8+ characters.
    const passwordPattern = /^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/;

    function setFieldState(input, errorEl, isValid, message) {
      if (isValid) {
        input.classList.remove('invalid');
        errorEl.classList.remove('show');
        errorEl.textContent = '';
      } else {
        input.classList.add('invalid');
        errorEl.textContent = message;
        errorEl.classList.add('show');
      }
    }

    function validateEmail() {
      const value = emailInput.value.trim();
      if (value === '') {
        setFieldState(emailInput, emailError, false, 'Enter your email address.');
        return false;
      }
      const isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
      setFieldState(emailInput, emailError, isValid, 'Enter a valid email address, like example@gmail.com.');
      return isValid;
    }

    function validatePassword() {
      const value = passwordInput.value;
      if (value === '') {
        setFieldState(passwordInput, passwordError, false, 'Enter your password.');
        return false;
      }
      const isValid = passwordPattern.test(value);
      setFieldState(
        passwordInput,
        passwordError,
        isValid,
        'Password must start with a capital letter and include a number and a special symbol (min 8 characters).'
      );
      return isValid;
    }

    emailInput.addEventListener('blur', validateEmail);
    passwordInput.addEventListener('blur', validatePassword);

    form.addEventListener('submit', function (e) {
      const emailOk    = validateEmail();
      const passwordOk = validatePassword();
      if (!emailOk || !passwordOk) {
        e.preventDefault();
      }
    });
  </script>

</body>
</html>
