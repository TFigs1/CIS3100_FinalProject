<?php
require __DIR__.'/db.php';require __DIR__.'/includes/workspace.php';$viewer=currentUser();
require_once __DIR__.'/includes/showcase_view.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && showcaseEnabled() && field('action') === 'preference') {
    $preference = showcasePreference(field('studio_preference'));
    if (validCsrf() && $preference !== null) {
        $pdo->prepare('UPDATE users SET studio_preference=? WHERE userid=?')->execute([$preference,$viewer['userid']]);
        $_SESSION['studio_message'] = 'Starting page preference saved.';
    } else {
        $_SESSION['studio_message'] = 'Choose a valid preference and try again.';
    }
    redirect('profile.php');
}
if($_SERVER['REQUEST_METHOD']==='POST'){$first=field('firstname');$last=field('lastname');if(!validCsrf()||$first===''||$last===''||strlen($first)>100||strlen($last)>100){$_SESSION['studio_message']='Enter valid names and try again.';}else{$s=$pdo->prepare('UPDATE users SET firstname=?,lastname=? WHERE userid=?');$s->execute([$first,$last,$viewer['userid']]);$_SESSION['firstname']=$first;$_SESSION['studio_message']='Profile updated.';}redirect('profile.php');}
workspaceStart($viewer,'My account','Manage your StudioVault identity and review your account security.','profile');
?>
<div class="studio-grid"><section class="studio-card"><h2>Profile information</h2><form method="post"><?php csrfInput();?><div class="mb-3"><label for="firstname" class="form-label">First name</label><input class="form-control" id="firstname" name="firstname" value="<?= escape($viewer['firstname']) ?>" maxlength="100" required></div><div class="mb-3"><label for="lastname" class="form-label">Last name</label><input class="form-control" id="lastname" name="lastname" value="<?= escape($viewer['lastname']) ?>" maxlength="100" required></div><div class="mb-3"><label class="form-label" for="email">Email (verified)</label><input class="form-control" id="email" value="<?= escape($viewer['email']) ?>" readonly></div><button class="btn btn-primary">Save profile</button></form></section><section class="studio-card"><h2>Security and access</h2><dl class="detail-list"><div><dt>Email verification</dt><dd><?= stateBadge('ready') ?> Verified</dd></div><div><dt>Two-factor authentication</dt><dd>Enabled</dd></div><div><dt>Account role</dt><dd><?= escape(ucfirst($viewer['role'])) ?></dd></div><div><dt>Administrator request</dt><dd><?= $viewer['role']==='admin'?'Approved':($viewer['adminrequested']?'Pending':'Not requested') ?></dd></div></dl><div class="studio-actions mt-4"><a class="btn btn-outline-secondary" href="<?= $viewer['role']==='admin'?'admin.php':'adminRegister.php' ?>">Manage access</a><a class="btn btn-outline-secondary" href="reset.php">Reset password</a></div></section></div>
<?php if (showcaseEnabled()): ?>
<section class="studio-card"><h2>Starting page</h2><form method="post">
<?php csrfInput(); ?><input type="hidden" name="action" value="preference">
<?php showcasePreferenceField($viewer['studio_preference']); ?>
<button class="btn btn-primary">Save preference</button>
</form></section>
<?php endif; workspaceEnd(); ?>
