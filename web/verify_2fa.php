<?php
require 'db.php';
require 'totp.php';
if (empty($totpUser['totpsecret'])) { header('Location: setup_2fa.php'); exit; }
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (totpCheck($totpUser['totpsecret'], field('pin'))) { totpComplete(); }
    $message = 'Access denied: Invalid or expired authenticator code.';
}

require_once __DIR__ . '/includes/view.php';
pageStart('Verify your sign-in', 'ACCOUNT SECURITY', 'Verify your sign-in', 'Enter the current six-digit code from your authenticator app. Codes change every 30 seconds.');
notice($message);
?>
<form method="post"><input type="hidden" name="csrf" value="<?= escape($_SESSION['totp_csrf']) ?>">
<?php codeInput('pin'); ?>
<button class="btn btn-primary w-100 py-3 fw-semibold" type="submit">Verify authenticator code</button></form>
<p class="text-center small mt-4 mb-0"><a href="logout.php">Cancel sign-in</a></p>
<?php pageEnd(); ?>
