<?php
declare(strict_types=1);
require_once __DIR__.'/includes/showcase.php';
requireShowcase();
require __DIR__.'/db.php';
require_once __DIR__.'/includes/showcase_view.php';
$id = $_GET['work'] ?? null;
$projectId = $_GET['project'] ?? null;
if (($id !== null && !showcaseId($id)) || ($projectId !== null && !showcaseId($projectId)) ||
    ($id !== null && $projectId !== null)) { http_response_code(404); exit('Listing unavailable.'); }
$query = is_string($_GET['q'] ?? null) ? showcaseText($_GET['q'], 120) ?? '' : '';
$member = isset($_SESSION['userid']) ? currentUser() : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($id === null) { http_response_code(404); exit('Work unavailable.'); }
    if (!$member) { redirect('login.php'); }
    if (!validCsrf()) { http_response_code(403); exit('Request expired. Please reload the page.'); }
    $brief = showcaseText(field('brief'), 1500);
    if ($brief === null) {
        $_SESSION['showcase_message'] = 'Enter a project brief of 1 to 1,500 characters.';
    } elseif (!rateAllowed('showcase-inquiry', 8, 3600)) {
        $_SESSION['showcase_message'] = 'Too many requests. Please try again later.';
    } elseif (showcaseRequest($pdo, (int)$member['userid'], $id, $brief)) {
        $_SESSION['showcase_message'] = 'Inquiry sent to the creator. Track it in your Showcase workspace.';
        redirect('showcase_manage.php#sent-inquiries');
    } else {
        $_SESSION['showcase_message'] = 'This work cannot receive the request. It may be closed, your own work, or already requested.';
    }
    redirect('showcase.php?work='.$id);
}
$work = $id === null ? null : showcasePublic($pdo, $id);
$project = $projectId === null ? null : showcasePublicProjects($pdo, $projectId);
if (($id !== null && !$work) || ($projectId !== null && !$project)) {
    http_response_code(404);
    showcaseStart('Work unavailable', (bool)$member);
    echo '<p>This item is not currently shared.</p><a href="showcase.php">Back to the public gallery</a>';
    showcaseEnd(); exit;
}
showcaseStart($work['title'] ?? $project['title'] ?? 'Discover independent creative work', (bool)$member);
$public = $work ? [] : showcasePublic($pdo, null, $project ? '' : $query, $project ? (int)$project['project_id'] : null);
$publicProjects = $work || $project ? [] : showcasePublicProjects($pdo, null, $query);
?>
<?php if (!$work): ?>
<?php if ($project): ?>
<a href="showcase.php">Back to Showcase</a>
<p class="showcase-text"><?= escape($project['description']) ?></p>
<h2>Published works</h2>
<?php else: ?>
<p>Browse image previews that creators have chosen to share. Registered members can request custom work on listings that welcome inquiries.</p>
<form class="showcase-panel" method="get" action="showcase.php" role="search">
    <label for="showcase-search">Search public works and projects</label>
    <input id="showcase-search" type="search" name="q" value="<?= escape($query) ?>" maxlength="120" placeholder="Title, creator, or description">
    <button class="showcase-button" type="submit">Search</button>
    <?php if ($query !== ''): ?><a href="showcase.php">Clear search</a><?php endif; ?>
</form>
<?php if (!$public && !$publicProjects && $query !== ''): ?><p class="showcase-empty">No public works or projects match your search.</p><?php endif; ?>
<?php if ($publicProjects): ?>
<h2>Public projects</h2>
<div class="showcase-grid">
<?php foreach ($publicProjects as $collection): ?>
<article class="showcase-card"><div class="showcase-card-body">
    <h3><a href="showcase.php?project=<?= escape($collection['id']) ?>"><?= escape($collection['title']) ?></a></h3>
    <p class="showcase-text"><?= escape($collection['description']) ?></p>
</div></article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($public): ?><h2>Public works</h2><?php endif; ?>
<?php endif; ?>
<div class="showcase-grid">
<?php foreach($public as $listing): ?>
<article class="showcase-card">
    <img src="showcase_photo.php?work=<?= escape($listing['id']) ?>" alt="" width="384" height="384" loading="lazy" decoding="async">
    <div class="showcase-card-body"><h2><a href="showcase.php?work=<?= escape($listing['id']) ?>"><?= escape($listing['title']) ?></a></h2>
    <p><?= escape($listing['creator_label']) ?></p><p><?= escape($listing['description']) ?></p>
    <span class="showcase-state"><?= (int)$listing['accepting'] ? 'Open for commissions' : 'Portfolio only' ?></span></div>
</article>
<?php endforeach; ?>
</div>
<?php if (!$public && ($project || ($query === '' && !$publicProjects))): ?>
<p class="showcase-empty"><?= $project ? 'This project has no published works yet.' : 'No public works yet.' ?></p>
<?php endif; ?>
<?php else: ?>
<a href="showcase.php">Back to the public gallery</a>
<div class="showcase-detail"><img src="showcase_photo.php?work=<?= escape($work['id']) ?>" alt="<?= escape($work['title']) ?>" width="384" height="384">
<section><h2>About this work</h2><p>By <?= escape($work['creator_label']) ?></p>
<p class="showcase-text"><?= escape($work['description']) ?></p>
<?php if (!(int)$work['accepting']): ?><p>This listing is not accepting commission inquiries.</p>
<?php elseif (!$member): ?><a class="showcase-button" href="login.php">Sign in to request a commission</a><p>New to StudioVault? <a href="register.php">Create an account</a>.</p>
<?php else: ?><form method="post" action="showcase.php?work=<?= escape($work['id']) ?>">
<?php csrfInput(); ?><label for="inquiry-brief">Tell the creator what you’d like</label>
<p id="brief-help">Describe the work, rough timeline, and optional budget. Don’t include payment details or other sensitive information.</p>
<textarea id="inquiry-brief" name="brief" required maxlength="1500" rows="6" aria-describedby="brief-help"></textarea>
<button class="showcase-button" type="submit">Send one commission inquiry</button></form>
<p>This is a request, not a purchase or booking. StudioVault does not take payment.</p>
<?php endif; ?></section></div>
<?php endif; showcaseEnd(); ?>
