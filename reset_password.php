<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$success = false;
$reset = null;
if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!$reset) {
        $error = 'This reset link is invalid, expired, or already used. Please request a new link.';
    } elseif (!preg_match('/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/', $password)) {
        $error = 'Password must start with a capital letter and include a number and special symbol (minimum 8 characters).';
    } elseif ($password !== $confirm) {
        $error = 'The password confirmation does not match.';
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$reset['id']]);
            $pdo->commit();
            $success = true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $error = 'Unable to update your password right now. Please try again.';
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set a new password | HireSwipe</title><link rel="stylesheet" href="assets/css/app.css"><style>
.auth-wrap{min-height:100vh;display:grid;place-items:center;padding:28px}.auth-card{width:min(100%,460px);background:var(--panel);border:1px solid var(--border);border-radius:22px;padding:34px;box-shadow:var(--shadow)}.auth-card h1{margin:18px 0 8px;font-size:29px}.auth-card p{color:var(--muted);line-height:1.6}.auth-card label{display:block;margin:18px 0 7px;color:var(--muted);font-size:13px}.auth-card input{width:100%;padding:13px 14px;border:1px solid var(--border);border-radius:11px;background:var(--panel-2);color:var(--text)}.auth-card button{width:100%;margin-top:20px;padding:13px;border:0;border-radius:11px;background:var(--brand);color:white;font-weight:700;cursor:pointer}.auth-card a{color:var(--brand)}.notice{padding:13px;border-radius:11px;background:#e9f7f1;color:#176b55}.error{padding:12px;border-radius:10px;background:#fff0ed;color:#a33b2b;margin:14px 0}
</style></head><body><main class="auth-wrap"><section class="auth-card"><a href="login.php">← Back to sign in</a><h1>Create a new password.</h1><?php if ($success): ?><div class="notice">Your password has been updated. You can now <a href="login.php">sign in</a>.</div><?php elseif (!$reset): ?><div class="error">This reset link is invalid, expired, or already used. <a href="forgot_password.php">Request a new link</a>.</div><?php else: ?><p>Choose a strong password you have not used here before.</p><?php if ($error): ?><div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post"><input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"><label for="password">New password</label><input id="password" type="password" name="password" minlength="8" required autocomplete="new-password"><label for="confirm_password">Confirm new password</label><input id="confirm_password" type="password" name="confirm_password" minlength="8" required autocomplete="new-password"><p>Password must start with a capital letter and contain a number and a special symbol.</p><button type="submit">Update password</button></form><?php endif; ?></section></main></body></html>
