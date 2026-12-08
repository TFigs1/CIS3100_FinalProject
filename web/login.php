<?php
require 'db.php';

$message = '';
$email = is_string($_POST['email'] ?? null)
    ? trim($_POST['email'])
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validCsrf()) {
    $message = 'Your form expired. Please try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !rateAllowed('login', 10, 900)) {
    $message = 'Too many sign-in attempts. Please try again in 15 minutes.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    unset(
        $_SESSION['userid'],
        $_SESSION['firstname'],
        $_SESSION['2fa_pending_userID'],
        $_SESSION['totp_setup_secret']
    );

    $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(Email) = LOWER(?)');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    if ($user && password_verify($password, $user['password'])) {
        if (!$user['emailverified']) {
            $message = 'Login blocked: Verify your email before logging in. Visit email verification to request a new code.';
        } else {
            session_regenerate_id(true);
            $_SESSION['2fa_pending_userID'] = $user['userid'];
            $_SESSION['2fa_started'] = time();
            $_SESSION['2fa_auth_version'] = (int)$user['authversion'];
            $_SESSION['2fa_attempts'] = 0;

            header('Location: ' . (
                empty($user['totpsecret'])
                    ? 'setup_2fa.php'
                    : 'verify_2fa.php'
            ));
            exit;
        }
    } else {
        $message = 'Invalid email or password.';
    }
}
?>
<?php
require_once __DIR__.'/includes/view.php';
pageStart('Sign in','ACCOUNT ACCESS','Welcome back.','Sign in to your StudioVault workspace.');
notice($message);
?>
<form method="post"><?php csrfInput(); ?>
  <div class="mb-3"><label for="email" class="form-label">Email address</label><input type="email" id="email" name="email" class="form-control" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" value="<?= escape($email) ?>" required></div>
  <div class="mb-4"><label for="password" class="form-label">Password</label><div class="input-group"><input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required><button type="button" class="btn btn-outline-secondary password-toggle" aria-controls="password" aria-label="Show password" aria-pressed="false" data-toggle-password hidden>Show</button></div><p class="text-end mt-2 mb-0"><a href="reset.php" class="small">Forgot your password?</a></p></div>
  <div class="verification-note mb-4 small"><strong class="d-block mb-1">Two-factor authentication</strong>After entering your password, complete the verification step using your authenticator app.</div>
  <button type="submit" class="btn btn-primary w-100 py-3">Sign in</button>
</form>
<div class="auth-secondary text-center"><p class="small mb-2">New to StudioVault? <a href="register.php">Create an account</a></p><p class="small mb-0"><a href="verify_email.php">Verify email or resend a code</a></p></div>
<nav class="auth-footer-links mt-3" aria-label="Administrator access"><a href="admin.php">Administration</a><a href="adminRegister.php">Request administrator access</a></nav>
<?php if (getenv('STUDIO_SHOWCASE') === '1'): ?><p class="small text-center mt-3"><a href="showcase.php">Browse the public StudioVault Showcase</a></p><?php endif; ?>
<?php pageEnd(); ?>

