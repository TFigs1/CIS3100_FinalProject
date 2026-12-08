<?php
require_once __DIR__ . '/GoogleAuthenticator.php';
header('Cache-Control: no-store');
if (!isset($_SESSION['2fa_pending_userID']) || time() - ($_SESSION['2fa_started'] ?? 0) > 600 || ($_SESSION['2fa_attempts'] ?? 0) >= 10) {
    unset($_SESSION['2fa_pending_userID'], $_SESSION['totp_setup_secret']);
    header('Location: login.php');
    exit;
}
$preference = showcaseEnabled() ? ', studio_preference' : '';
$stmt = $pdo->prepare('SELECT userID, Email, FirstName, EmailVerified, TotpSecret, AuthVersion'.$preference.' FROM users WHERE userID = ?');
$stmt->execute([$_SESSION['2fa_pending_userID']]);
$totpUser = $stmt->fetch();
if (!$totpUser || !$totpUser['emailverified'] || (int)$totpUser['authversion'] !== (int)($_SESSION['2fa_auth_version'] ?? 0)) {
    unset($_SESSION['2fa_pending_userID'], $_SESSION['totp_setup_secret']);
    header('Location: login.php');
    exit;
}
$ga = new PHPGangsta_GoogleAuthenticator();
$_SESSION['totp_csrf'] ??= bin2hex(random_bytes(24));
function totpCheck(string $secret, string $code): bool {
    global $ga;
    $_SESSION['2fa_attempts'] = ($_SESSION['2fa_attempts'] ?? 0) + 1;
    return hash_equals($_SESSION['totp_csrf'], field('csrf'))
        && rateAllowed('totp',10,600)
        && preg_match('/^[0-9]{6}$/D', $code) && $ga->verifyCode($secret, $code, 1);
}
function totpComplete(): void {
    global $pdo, $totpUser;
    $stmt = $pdo->prepare('UPDATE users SET LoginDatetime = NOW(), Status = 1, TwoFactorPin = NULL, TwoFactorCreatedAt = NULL WHERE userID = ?');
    $stmt->execute([$totpUser['userid']]);
    $destination = $_SESSION['after_login'] ?? '';
    if (!in_array($destination, ['admin.php', 'adminRegister.php'], true)) { $destination = showcaseHome($totpUser); }
    session_regenerate_id(true);
    $_SESSION = ['userid' => $totpUser['userid'], 'firstname' => $totpUser['firstname'], 'auth_version' => (int)$totpUser['authversion']];
    header('Location: ' . $destination);
    exit;
}
