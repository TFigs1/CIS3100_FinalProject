<?php
if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    if(getenv('ENV_MODE')==='gcp')header('Strict-Transport-Security: max-age=31536000');
}
require_once __DIR__.'/session_store.php';
require_once __DIR__.'/rate_limit.php';
require_once __DIR__.'/showcase.php';
function field(string $key): string { return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : ''; }
if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $error): void {
        error_log('StudioVault request error ('.get_class($error).')');
        http_response_code(503);
        require_once __DIR__ . '/view.php';
        pageStart('Temporarily unavailable', 'PLEASE TRY AGAIN', 'We could not complete your request', 'Please try again in a few minutes.');
        echo '<a class="btn btn-primary" href="index.php">Return to sign in</a>';
        pageEnd();
    });
}
function escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrfToken(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function validCsrf(): bool { return hash_equals(csrfToken(), field('csrf')); }
function csrfInput(): void { echo '<input type="hidden" name="csrf" value="' . escape(csrfToken()) . '">'; }
function redirect(string $path): void { header('Location: ' . $path, true, 303); exit; }
function rateAllowed(string $action, int $limit, int $seconds): bool {
    if(getenv('ENV_MODE')==='gcp'||getenv('RATE_LIMIT_BACKEND')==='database'){
        global $pdo;
        return persistentRateAllowed($pdo,$action,$limit,$seconds);
    }
    $now = time();
    $attempts = array_filter($_SESSION['rate'][$action] ?? [], fn($t) => $t > $now - $seconds);
    if (count($attempts) >= $limit) { return false; }
    $attempts[] = $now;
    $_SESSION['rate'][$action] = $attempts;
    return true;
}
function currentUser(): array {
    global $pdo;
    if (empty($_SESSION['userid'])) {
        $destination = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if (in_array($destination, ['admin.php', 'adminRegister.php'], true)) { $_SESSION['after_login'] = $destination; }
        redirect('login.php');
    }
    $preference = showcaseEnabled() ? ', studio_preference' : '';
    $stmt = $pdo->prepare('SELECT userID, FirstName, LastName, Email, EmailVerified, TotpSecret, Role, AdminRequested'.$preference.' FROM users WHERE userID = ?');
    $stmt->execute([$_SESSION['userid']]);
    $user = $stmt->fetch();
    if (!$user || !$user['emailverified'] || !$user['totpsecret']) { unset($_SESSION['userid']); redirect('login.php'); }
    return $user;
}
function requireAdmin(): array {
    $user = currentUser();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        require_once __DIR__ . '/view.php';
        pageStart('Access restricted', 'ADMINISTRATION', 'Administrator access required', 'Only approved administrators can view account records.');
        echo '<div class="alert alert-warning" role="alert">Your account does not have administrator access.</div><a class="btn btn-primary" href="adminRegister.php">Request administrator access</a><p class="mt-4"><a href="dashboard.php">Return to dashboard</a></p>';
        pageEnd(); exit;
    }
    return $user;
}
