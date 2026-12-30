<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';

// Store only hashed, single-use reset tokens. The table is created automatically.
$pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_password_resets_user (user_id),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$message = '';
$resetUrl = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $hash = hash('sha256', $token);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$user['id']]);
            $insert = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
            $insert->execute([$user['id'], $hash]);
            $resetUrl = 'reset_password.php?token=' . urlencode($token);
        }
        // Keep the response generic so the page does not disclose whether an account exists.
        $message = 'If an account matches that email, a password reset link has been prepared. On this local XAMPP version, use the link shown below.';
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Recover access | HireSwipe</title><link rel="stylesheet" href="assets/css/app.css"><style>
.auth-wrap{min-height:100vh;display:grid;place-items:center;padding:28px}.auth-card{width:min(100%,460px);background:var(--panel);border:1px solid var(--border);border-radius:22px;padding:34px;box-shadow:var(--shadow)}.auth-card h1{margin:0 0 8px;font-size:29px}.auth-card p{color:var(--muted);line-height:1.6}.auth-card label{display:block;margin:22px 0 7px;color:var(--muted);font-size:13px}.auth-card input{width:100%;padding:13px 14px;border:1px solid var(--border);border-radius:11px;background:var(--panel-2);color:var(--text)}.auth-card button{width:100%;margin-top:18px;padding:13px;border:0;border-radius:11px;background:var(--brand);color:white;font-weight:700;cursor:pointer}.auth-card a{color:var(--brand)}.notice{padding:13px;border-radius:11px;margin-top:16px;background:#e9f7f1;color:#176b55;overflow-wrap:anywhere}.error{padding:12px;border-radius:10px;background:#fff0ed;color:#a33b2b;margin-top:14px}
</style></head><body><main class="auth-wrap"><section class="auth-card"><a href="login.php">← Back to sign in</a><h1>Let's get you back in.</h1><p>Enter the email address linked to your HireSwipe account. We'll prepare a secure, one-time reset link.</p><?php if ($error): ?><div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post"><label for="email">Email address</label><input id="email" type="email" name="email" required autocomplete="email" placeholder="you@example.com"><button type="submit">Create reset link</button></form><?php if ($message): ?><div class="notice"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?><?php if ($resetUrl): ?><p><a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>">Continue to reset password</a></p><?php endif; ?></div><?php endif; ?></section></main></body></html>
