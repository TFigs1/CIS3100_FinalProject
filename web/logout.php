<?php
require __DIR__ . '/db.php';
require __DIR__ . '/includes/view.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { http_response_code(403); $message = 'Your form expired. Please try again.'; }
    else {
        if (isset($_SESSION['userid'])) {
            $pdo->prepare('UPDATE users SET LogoutDatetime = NOW(), Status = 0 WHERE userID = ?')->execute([$_SESSION['userid']]);
        }
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'], 'httponly' => true, 'samesite' => 'Lax']);
        session_destroy(); redirect(showcaseEnabled() ? 'index.php' : 'login.php');
    }
}
pageStart('Sign out', 'YOUR SESSION', 'Ready to sign out?', 'Confirm below to end this session. You can sign in again whenever you are ready.');
notice($message ?? '');
?>
<form method="post"><?php csrfInput(); ?><button class="btn btn-primary w-100 py-3" type="submit">Sign out</button></form>
<p class="text-center small mt-4 mb-0"><a href="<?= isset($_SESSION['userid']) ? 'dashboard.php' : 'login.php' ?>">Keep this session</a></p>
<?php pageEnd(); ?>
