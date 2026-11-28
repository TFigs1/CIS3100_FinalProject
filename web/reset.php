<?php
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/includes/view.php';
$message = ''; $success = false;
$email = field('email');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { $message = 'Your form expired. Please try again.'; }
    elseif (!rateAllowed('reset', 8, 900)) { $message = 'Too many requests. Please try again in 15 minutes.'; }
    elseif (field('action') === 'request') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $message = 'Enter a valid email address.'; }
        else {
            $stmt = $pdo->prepare('SELECT userID, FirstName FROM users WHERE LOWER(Email) = LOWER(?) AND EmailVerified = 1');
            $stmt->execute([$email]); $user = $stmt->fetch();
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('UPDATE users SET PasswordResetToken = ?, PasswordResetExpiresAt = (NOW() + make_interval(mins => 15)) WHERE userID = ?')->execute([hash('sha256', $token), $user['userid']]);
                sendSystemMail($email, $user['firstname'], 'Reset your StudioVault password', '<p>Enter this reset code on the StudioVault password reset page within 15 minutes:</p><p><strong>' . $token . '</strong></p><p>If you did not request this, ignore this email.</p>');
            }
            $message = 'If a verified account matches that email, we have sent a reset code. Check your inbox and spam folder.'; $success = true;
        }
    } else {
        $password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-f0-9]{64}$/D', field('token'))) { $message = 'Enter your email address and the complete reset code from your email.'; }
        elseif (strlen($password) < 12 || strlen($password) > 72) { $message = 'Use a password between 12 and 72 characters.'; }
        elseif ($password !== $confirmation) { $message = 'The passwords do not match.'; }
        else {
            $stmt = $pdo->prepare('UPDATE users SET Password = ?, AuthVersion = AuthVersion + 1, Status = 0, PasswordResetToken = NULL, PasswordResetExpiresAt = NULL WHERE LOWER(Email) = LOWER(?) AND PasswordResetToken = ? AND PasswordResetExpiresAt > NOW()');
            $stmt->execute([password_hash($password, PASSWORD_BCRYPT), $email, hash('sha256', field('token'))]);
            if ($stmt->rowCount()) {
                $_SESSION = []; session_regenerate_id(true);
                $message = 'Password updated successfully. Sign in with your new password and authenticator.'; $success = true;
            } else { $message = 'Invalid or expired reset code. Request a new code and try again.'; }
        }
    }
}
pageStart('Reset password', 'ACCOUNT RECOVERY', 'Reset your password', 'Request a reset code by email, then choose a new password.');
notice($message, $success ? 'success' : 'danger');
?>
<form method="post" class="mb-4"><?php csrfInput(); ?><input type="hidden" name="action" value="request">
<label for="request-email" class="form-label">Email address</label><input class="form-control mb-3" type="email" id="request-email" name="email" autocomplete="email" maxlength="255" value="<?= escape($email) ?>" required>
<button class="btn btn-outline-primary w-100" type="submit">Send reset code</button></form>
<hr class="my-4"><h2 class="h5 mb-3">Already have a reset code?</h2>
<form method="post"><?php csrfInput(); ?><input type="hidden" name="action" value="reset">
<div class="mb-3"><label for="reset-email" class="form-label">Email address</label><input class="form-control" type="email" id="reset-email" name="email" autocomplete="email" value="<?= escape($email) ?>" required></div>
<div class="mb-3"><label for="reset-token" class="form-label">Reset code from your email</label><input class="form-control font-monospace" id="reset-token" name="token" maxlength="64" autocomplete="one-time-code" required><div class="form-text">Your code expires after 15 minutes and can be used once.</div></div>
<div class="mb-3"><label for="new-password" class="form-label">New password</label><input class="form-control" type="password" id="new-password" name="new_password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="password-help" required><div class="form-text" id="password-help">Use between 12 and 72 characters.</div></div>
<div class="mb-4"><label for="confirm-password" class="form-label">Confirm new password</label><input class="form-control" type="password" id="confirm-password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
<button class="btn btn-primary w-100 py-3 fw-semibold" type="submit">Update password</button></form>
<p class="text-center small mt-4 mb-0"><a href="login.php">Return to sign in</a></p>
<?php pageEnd(); ?>
