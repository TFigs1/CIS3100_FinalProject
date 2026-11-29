<?php
require_once __DIR__ . '/app.php';
function pageStart(string $title, string $section, string $heading, string $description, bool $wide = false): void {
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= escape($title) ?> | StudioVault</title>
<link rel="icon" type="image/svg+xml" href="assets/studiovault-mark.svg?v=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
<link href="assets/app.css?v=20261128-3" rel="stylesheet"><link href="assets/auth.css?v=20261128-3" rel="stylesheet"></head><body class="studio-auth">
<a class="auth-skip" href="#auth-content">Skip to content</a><main class="auth-main" id="auth-content"><div class="auth-layout <?= $wide ? 'auth-wide' : '' ?>">
<?php if (!$wide): ?><aside class="auth-brand-panel" aria-label="About StudioVault">
<a href="login.php" class="auth-brand" aria-label="StudioVault sign in"><img class="auth-brand-symbol" src="assets/studiovault-mark.svg?v=1" width="46" height="46" alt="" aria-hidden="true"><span>StudioVault<small>Creative workspace</small></span></a>
<div class="auth-brand-copy"><p class="auth-kicker">For the work you create</p><h2>Make room for<br>your best work.</h2><p>One private workspace for your images, documents, audio, and commissions.</p></div>
<ul class="auth-benefits"><li><span aria-hidden="true">01</span><div><strong>Your asset library</strong><small>Organize and find your media.</small></div></li><li><span aria-hidden="true">02</span><div><strong>Your projects</strong><small>Keep creative commissions together.</small></div></li><li><span aria-hidden="true">03</span><div><strong>Your account, protected</strong><small>Verified email and two-factor authentication.</small></div></li></ul>
<p class="auth-brand-footer">StudioVault &middot; Create with confidence.</p></aside><?php endif; ?>
<section class="auth-form-panel" aria-labelledby="page-title"><p class="auth-kicker"><?= escape($section) ?></p><h1 id="page-title"><?= escape($heading) ?></h1><p class="auth-description"><?= escape($description) ?></p>
<?php }
function notice(string $message, string $type = 'danger'): void { if ($message !== '') { echo '<div class="alert alert-' . escape($type) . '" role="alert">' . escape($message) . '</div>'; } }
function codeInput(string $name = 'code'): void { ?>
<div class="mb-4"><label class="form-label" for="auth-code">Six-digit authenticator code</label><input class="form-control code-input" id="auth-code" name="<?= escape($name) ?>" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-describedby="code-help" required><div class="form-text" id="code-help">Enter the current code from your authenticator app.</div></div>
<?php }
function pageEnd(): void { ?></section></div><footer class="auth-footer">StudioVault &middot; Your creative workspace</footer></main><script src="assets/auth.js?v=20261128-3" defer></script></body></html><?php }
