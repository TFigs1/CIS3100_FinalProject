<?php
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/includes/view.php';
$message = ''; $verified = false; $sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { $message = 'Your form expired. Please try again.'; }
    elseif (!rateAllowed('email-verification', 10, 900)) { $message = 'Too many attempts. Please try again in 15 minutes.'; }
    elseif (field('action') === 'resend') {
        $email = field('email');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $message = 'Enter a valid email address.'; }
        else {
            $stmt = $pdo->prepare('SELECT userID, FirstName FROM users WHERE LOWER(Email) = LOWER(?) AND EmailVerified = 0'); $stmt->execute([$email]);
            if ($user = $stmt->fetch()) {
                $token = bin2hex(random_bytes(16));
                $pdo->prepare('UPDATE users SET EmailVerificationToken = ?, EmailVerificationExpiresAt = (NOW() + make_interval(mins => 30)) WHERE userID = ? AND EmailVerified = 0')->execute([$token, $user['userid']]);
                sendSystemMail($email, $user['firstname'], 'Verify your StudioVault account', '<p>Enter this verification code on the StudioVault email verification page within 30 minutes:</p><p><strong>' . $token . '</strong></p>');
            }
            $message = 'If an unverified account matches, a new code has been sent. Check your inbox and spam folder.'; $sent = true;
        }
    } else {
        $token = field('token');
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) { $message = 'Enter the complete verification code from your email.'; }
        else {
            $stmt = $pdo->prepare('UPDATE users SET EmailVerified = 1, EmailVerificationToken = NULL, EmailVerificationExpiresAt = NULL WHERE EmailVerificationToken = ? AND EmailVerified = 0 AND EmailVerificationExpiresAt > NOW()');
            $stmt->execute([$token]);
            $verified = $stmt->rowCount() === 1;
            if (!$verified) { $message = 'Invalid or expired verification code. Request a new code below.'; }
        }
    }
}
pageStart('Email verification', 'EMAIL VERIFICATION', $verified ? 'Your email has been verified' : 'Verify your email', $verified ? 'Your account is ready. Sign in to set up or verify your authenticator.' : 'Enter the code from your verification email to activate your account.');
notice($message, $sent ? 'success' : 'danger');
if ($verified): ?>
<a href="login.php" class="btn btn-primary w-100 py-3 fw-semibold">Go to log in</a>
<?php else: ?>
<form method="post"><?php csrfInput(); ?><input type="hidden" name="action" value="verify">
<div class="mb-4"><label for="token" class="form-label">Verification code</label><input class="form-control font-monospace" id="token" name="token" maxlength="32" autocomplete="one-time-code" aria-describedby="token-help" required><div id="token-help" class="form-text">Paste the 32-character code from your email. It expires after 30 minutes.</div></div>
<button class="btn btn-primary w-100 py-3 fw-semibold" type="submit">Verify email address</button></form>
<hr class="my-4"><h2 class="h5 mb-3">Need a new code?</h2>
<form method="post"><?php csrfInput(); ?><input type="hidden" name="action" value="resend">
<label for="resend-email" class="form-label">Email address</label><input class="form-control mb-3" id="resend-email" type="email" name="email" autocomplete="email" required>
<button class="btn btn-outline-primary w-100" type="submit">Resend verification code</button></form>
<p class="text-center small mt-4 mb-0"><a href="login.php">Return to sign in</a></p>
<?php endif; pageEnd(); ?>
