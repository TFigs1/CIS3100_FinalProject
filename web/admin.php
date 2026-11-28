<?php
require __DIR__ . '/db.php';
require __DIR__ . '/includes/view.php';
require __DIR__ . '/includes/workspace.php';
$admin = requireAdmin(); $message = ''; $success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { $message = 'Your form expired. Please try again.'; }
    elseif (!ctype_digit(field('user_id'))) { $message = 'Choose a valid account.'; }
    elseif ((int)field('user_id') === (int)$admin['userid']) { $message = 'You cannot change your own administrator access here.'; }
    else {
        $id = (int)field('user_id');
        if (field('action') === 'approve') {
            $stmt = $pdo->prepare("UPDATE users SET Role = 'admin', AdminRequested = 0 WHERE userID = ? AND AdminRequested = 1 AND EmailVerified = 1 AND TotpSecret IS NOT NULL");
        } elseif (in_array(field('action'), ['revoke', 'reject'], true)) {
            $stmt = $pdo->prepare("UPDATE users SET Role = 'user', AdminRequested = 0 WHERE userID = ?");
        } else { $stmt = null; }
        if ($stmt) { $stmt->execute([$id]); $success = $stmt->rowCount() === 1; }
        $message = $success ? 'Account access updated.' : 'No eligible account changed. Refresh the page and try again.';
    }
}
$users = $pdo->query('SELECT userID, FirstName, LastName, Email, Role, AdminRequested, Status, EmailVerified, (TotpSecret IS NOT NULL) AS HasAuthenticator, RegDatetime, LoginDatetime, LogoutDatetime FROM users ORDER BY AdminRequested DESC, RegDatetime DESC')->fetchAll();
workspaceStart($admin,'Administration','Review access requests and manage approved administrators.','admin');
echo '<section class="studio-card">';
notice($message, $success ? 'success' : 'danger');
?>
<nav class="d-flex gap-3 flex-wrap mb-4" aria-label="Administration"><a href="admin.php">Refresh accounts</a><a href="dashboard.php">Dashboard</a><a href="logout.php">Sign out</a></nav>
<div class="row g-3 mb-4"><div class="col-sm-4"><div class="border rounded-3 p-3"><strong class="h3 d-block"><?= count($users) ?></strong>Total accounts</div></div><div class="col-sm-4"><div class="border rounded-3 p-3"><strong class="h3 d-block"><?= count(array_filter($users, fn($u) => $u['adminrequested'])) ?></strong>Pending access requests</div></div><div class="col-sm-4"><div class="border rounded-3 p-3"><strong class="h3 d-block"><?= count(array_filter($users, fn($u) => $u['role'] === 'admin')) ?></strong>Administrators</div></div></div>
<p class="small text-body-secondary d-md-none">Swipe the account table horizontally to see security, activity, and access controls.</p>
<div class="table-responsive" role="region" aria-label="User accounts" tabindex="0"><table class="table table-hover align-middle"><caption>Account access and activity.</caption><thead class="table-light"><tr><th scope="col">Account</th><th scope="col">Access</th><th scope="col">Security</th><th scope="col">Activity</th><th scope="col">Manage access</th></tr></thead><tbody>
<?php foreach ($users as $user): ?>
<tr><td><strong><?= escape($user['firstname'] . ' ' . $user['lastname']) ?></strong><br><?= escape($user['email']) ?><br><small class="text-body-secondary">#<?= (int)$user['userid'] ?></small></td>
<td><span class="badge <?= $user['role'] === 'admin' ? 'text-bg-primary' : 'text-bg-secondary' ?>"><?= escape(ucfirst($user['role'])) ?></span><?php if ($user['adminrequested']): ?><br><span class="badge text-bg-warning mt-2">Approval requested</span><?php endif; ?></td>
<td><?= $user['emailverified'] ? 'Email verified' : 'Email pending' ?><br><small class="text-body-secondary"><?= $user['hasauthenticator'] ? 'Authenticator enabled' : 'Authenticator not set up' ?></small></td>
<td><span class="badge <?= $user['status'] ? 'text-bg-success' : 'text-bg-light' ?>"><?= $user['status'] ? 'Signed in' : 'Signed out' ?></span><br><small>Registered: <?= escape($user['regdatetime']) ?><br>Last sign-in: <?= escape($user['logindatetime'] ?? 'Never') ?><br>Last sign-out: <?= escape($user['logoutdatetime'] ?? 'Never') ?></small></td>
<td class="table-actions"><?php if ((int)$user['userid'] === (int)$admin['userid']): ?><span class="text-body-secondary">Your account</span>
<?php elseif ($user['role'] === 'admin' || $user['adminrequested']): ?><form method="post" class="d-flex flex-wrap gap-2"><?php csrfInput(); ?><input type="hidden" name="user_id" value="<?= (int)$user['userid'] ?>">
<?php if ($user['role'] === 'admin'): ?><button class="btn btn-outline-danger btn-sm" name="action" value="revoke">Revoke admin</button>
<?php else: ?><button class="btn btn-primary btn-sm" name="action" value="approve" <?= !$user['emailverified'] || !$user['hasauthenticator'] ? 'disabled' : '' ?>>Approve</button><button class="btn btn-outline-secondary btn-sm" name="action" value="reject">Decline</button><?php endif; ?></form>
<?php else: ?><span class="text-body-secondary">No pending request</span><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$users): ?><tr><td colspan="5">No accounts to display.</td></tr><?php endif; ?>
</tbody></table></div>
<?php echo '</section>'; workspaceEnd(); ?>
