<?php
declare(strict_types=1);
require_once __DIR__.'/app.php';
function showcasePreferenceField(string $selected): void {
    ?>
    <div class="mb-3">
        <label for="studio-preference" class="form-label">What brings you to StudioVault?</label>
        <select name="studio_preference" id="studio-preference" class="form-select" aria-describedby="studio-preference-help">
            <option value="artist" <?= $selected === 'artist' ? 'selected' : '' ?>>I’m primarily an artist</option>
            <option value="buyer" <?= $selected === 'buyer' ? 'selected' : '' ?>>I’m primarily a buyer</option>
        </select>
        <div id="studio-preference-help" class="form-text">Artists start in their private workspace. Buyers start in the public Showcase. Both can use every StudioVault feature available to their account.</div>
    </div>
    <?php
}
function showcaseStart(string $title, bool $signedIn): void {
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    $message = $_SESSION['showcase_message'] ?? '';
    unset($_SESSION['showcase_message']);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= escape($title) ?> | StudioVault Showcase</title><link rel="icon" href="assets/studiovault-mark.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/showcase.css"></head>
<body><a class="skip" href="#content">Skip to content</a>
<header class="showcase-header"><nav aria-label="Showcase"><a class="brand" href="showcase.php">StudioVault <span>Showcase</span></a>
<div><?php if ($signedIn): ?><a href="showcase_manage.php">My Showcase</a><a href="dashboard.php">Private workspace</a>
<?php else: ?><a href="login.php">Sign in</a><a href="register.php">Create an account</a><?php endif; ?></div></nav></header>
<main id="content" class="showcase-main"><p class="eyebrow">Independent creative services</p><h1><?= escape($title) ?></h1>
<?php if ($message !== ''): ?><p class="showcase-note" role="status"><?= escape($message) ?></p><?php endif;
}
function showcaseEnd(): void {
    echo '</main><footer class="showcase-footer">StudioVault Showcase · Public portfolio previews only. No payments are collected.</footer></body></html>';
}
