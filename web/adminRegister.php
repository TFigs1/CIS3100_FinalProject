<?php
require __DIR__ . '/db.php';
require __DIR__ . '/includes/view.php';
require __DIR__ . '/includes/workspace.php';
$user = currentUser(); $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { $message = 'Your form expired. Please try again.'; }
    elseif ($user['role'] !== 'admin') {
        $pdo->prepare('UPDATE users SET AdminRequested = 1 WHERE userID = ?')->execute([$user['userid']]);
        $user['adminrequested'] = 1;
    }
}
workspaceStart($user,'Administrator access','Use your verified account to request administrator access. An administrator must approve the request.','admin');
echo '<section class="studio-card">';
notice($message);
if ($user['role'] === 'admin'): ?>
<div class="alert alert-success" role="status">You already have administrator access.</div><a class="btn btn-primary" href="admin.php">Open administration</a>
<?php elseif ($user['adminrequested']): ?>
<div class="alert alert-info" role="status">Your request is awaiting approval. You can continue using your account.</div>
<?php else: ?>
<p class="rounded-3 border bg-light p-3">Requesting access for <strong><?= escape($user['email']) ?></strong></p>
<form method="post"><?php csrfInput(); ?><button class="btn btn-primary w-100 py-3" type="submit">Request access</button></form>
<?php endif; ?>
<p class="mt-4 mb-0"><a href="dashboard.php">Return to dashboard</a> &middot; <a href="logout.php">Sign out</a></p>
<?php echo '</section>'; workspaceEnd(); ?>
