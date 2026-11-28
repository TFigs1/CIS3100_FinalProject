<?php
require 'db.php';
require 'totp.php';
if (!empty($totpUser['totpsecret'])) {
    header('Location: verify_2fa.php'); exit;
}
// Keep unconfirmed enrollment in this session; persist only after a valid code.
$_SESSION['totp_setup_secret'] ??= $ga->createSecret();
$secretKey = $_SESSION['totp_setup_secret'];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (totpCheck($secretKey, field('code'))) {
        $stmt = $pdo->prepare('UPDATE users SET TotpSecret = ? WHERE userID = ? AND TotpSecret IS NULL');
        $stmt->execute([$secretKey, $totpUser['userid']]);
        if ($stmt->rowCount() === 1) { totpComplete(); }
        header('Location: verify_2fa.php'); exit;
    }
    $message = 'Verification failed. Use the current six-digit code and check your device time.';
}
$appName = 'StudioVault';
$uri = 'otpauth://totp/' . rawurlencode($appName . ':' . $totpUser['email']) . '?' . http_build_query([
    'secret' => $secretKey, 'issuer' => $appName, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30
], '', '&', PHP_QUERY_RFC3986);

require_once __DIR__ . '/includes/view.php';
pageStart('Set up your authenticator', 'ACCOUNT SECURITY', 'Set up your authenticator', 'Add StudioVault to your authenticator app, then enter a code to finish setup.');
notice($message);
?>

<ol class="ps-3 text-body-secondary"><li class="mb-2">Open Google Authenticator, Microsoft Authenticator, or another compatible app.</li><li class="mb-2">Scan the QR code or enter the setup key manually.</li><li>Enter the current code below to confirm.</li></ol>
<div class="text-center mb-4"><div id="qrcode" aria-label="Authenticator setup QR code"></div></div>
<div class="rounded-3 border bg-light p-3 mb-4"><p class="small fw-semibold mb-1">Manual setup key</p><code class="setup-key"><?= escape($secretKey) ?></code><p class="small text-body-secondary mb-0 mt-2">Choose a time-based account. Keep this key private.</p></div>
<script src="qrcode.min.js"></script><script>new QRCode(document.getElementById('qrcode'), {text: <?= json_encode($uri, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, width: 200, height: 200});</script>
<form method="post"><input type="hidden" name="csrf" value="<?= escape($_SESSION['totp_csrf']) ?>">
<?php codeInput('code'); ?>
<button class="btn btn-primary w-100 py-3 fw-semibold" type="submit">Verify and complete setup</button></form>
<p class="text-center small mt-4 mb-0"><a href="logout.php">Cancel sign-in</a></p>
<?php pageEnd(); ?>
