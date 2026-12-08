<?php
declare(strict_types=1);
require_once __DIR__.'/includes/showcase.php';
requireShowcase();
require __DIR__.'/db.php';
require_once __DIR__.'/includes/showcase_view.php';
$member = currentUser();
$owner = (int)$member['userid'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrf()) { http_response_code(403); exit('Request expired. Please reload the page.'); }
    $action = field('action');
    $target = 'showcase_manage.php';
    $message = 'The action could not be completed.';
    if ($action === 'publish') {
        $title = showcaseText(field('title'), 100);
        $alias = showcaseText(field('creator_label'), 60);
        $description = showcaseText(field('description'), 500);
        $asset = field('asset');
        if ($title !== null && $alias !== null && $description !== null && showcaseId($asset) && field('public_consent') === 'yes') {
            $id = showcasePublish($pdo,$owner,$asset,$title,$alias,$description,field('accepts_inquiries')==='yes');
            $message = $id ? 'Published to the public Showcase.' : 'Only an eligible image from your own library can be published.';
            if ($id) { $target = showcaseAssetUrl($asset); }
        } else { $message = 'Select an image, enter all public fields, and explicitly confirm public sharing.'; }
    } elseif ($action === 'unpublish' && showcaseId($id = field('listing'))) {
        if (showcaseUnpublish($pdo,$owner,$id)) { $message = 'Unpublished. New visits cannot view this listing or its preview.'; }
    } elseif (in_array($action,['accept','decline'],true) && showcaseId($id = field('inquiry'))) {
        $input = field('response');
        $reply = $input === '' ? null : showcaseText($input,750);
        if ($input !== '' && $reply === null) {
            $message = 'Keep the optional reply to 750 characters or fewer.';
        } elseif (showcaseDecide($pdo,$owner,$id,$action==='accept',$reply)) {
            $message = $action==='accept' ? 'Accepted. A new private commission project was created.' : 'Inquiry declined.';
        }
        $target .= '#inbox';
    }
    $_SESSION['showcase_message'] = $message;
    redirect($target);
}

$listings = showcaseOwnedListings($pdo,$owner);
$selected = $_GET['asset'] ?? null;
if ($selected !== null && !showcaseId($selected)) { http_response_code(404); exit('Asset unavailable.'); }
$selectedAsset = $selected === null ? null : showcaseStatement($pdo,
    'SELECT id,original_name,status FROM assets WHERE id=? AND owner_id=?',[$selected,$owner])->fetch();
if ($selected !== null && !$selectedAsset) { http_response_code(404); exit('Asset unavailable.'); }
$editing = null;
foreach ($listings as $listing) {
    if ($listing['asset_id'] === $selected || $listing['id'] === ($_GET['edit'] ?? null)) { $editing = $listing; break; }
}
$selected ??= $editing['asset_id'] ?? null;
$assets = showcaseEligibleAssets($pdo,$owner,$selected);
$ready = $selected === null || ($assets[0]['id'] ?? null) === $selected;
showcaseStart('My Showcase',true);
?>
<p>This is separate from your private workspace. Only the preview and the public text you enter are visible to visitors. New uploads stay private.</p>
<section id="publish" class="showcase-panel"><h2><?= $editing ? 'Edit listing' : 'Publish a work' ?></h2>
<?php if (!$ready): ?>
<p>A ready JPEG, PNG or WebP preview is required to publish.</p>
<?php if ($selectedAsset && in_array($selectedAsset['status'], ['queued','processing'], true)): ?>
<p>Your image is processing. <a href="<?= escape(showcaseAssetUrl($selected)) ?>">Check again</a> once the preview is ready.</p>
<?php endif; ?>
<a href="asset.php?id=<?= escape($selected) ?>">View asset status</a>
<?php elseif (!$assets): ?><p>No eligible images are available. Upload a JPEG, PNG, or WebP in the <a href="assets.php">Asset library</a> and wait for its preview.</p>
<?php else: ?><form method="post" action="showcase_manage.php">
<?php csrfInput(); ?><input type="hidden" name="action" value="publish">
<?php if ($selected !== null): ?>
<input type="hidden" name="asset" value="<?= escape($selected) ?>">
<p><strong><?= escape($assets[0]['original_name']) ?></strong> · <?= (int)($editing['visible'] ?? 0) ? 'Public' : 'Private' ?></p>
<?php else: ?>
<label for="publish-asset">Ready image from your private library</label>
<select name="asset" id="publish-asset" required><option value="">Choose an image</option>
<?php foreach($assets as $asset): ?><option value="<?= escape($asset['id']) ?>"><?= escape($asset['original_name']) ?></option><?php endforeach; ?></select>
<?php endif; ?>
<label for="publish-title">Public title</label><input name="title" id="publish-title" maxlength="100" required value="<?= escape($editing['title']??'') ?>">
<label for="publish-alias">Public creator name</label><input name="creator_label" id="publish-alias" maxlength="60" required value="<?= escape($editing['creator_label']??'') ?>">
<label for="publish-description">Public description</label><textarea name="description" id="publish-description" maxlength="500" rows="4" required><?= escape($editing['description']??'') ?></textarea>
<label class="check"><input type="checkbox" name="accepts_inquiries" value="yes" <?= (int)($editing['accepting']??0) ? 'checked' : '' ?>> Accept commission inquiries from registered members</label>
<label class="check"><input type="checkbox" name="public_consent" value="yes" required> I have permission to share this work and want the preview and public text visible to anyone.</label>
<button class="showcase-button" type="submit">Publish preview</button><?php if ($editing): ?> <a href="showcase_manage.php#publish">Cancel editing</a><?php endif; ?>
</form><?php endif; ?>
<?php if ((int)($editing['visible'] ?? 0)): ?>
<form method="post" action="showcase_manage.php">
<?php csrfInput(); ?><input type="hidden" name="listing" value="<?= escape($editing['id']) ?>">
<button class="showcase-secondary" name="action" value="unpublish">Make private</button>
</form>
<?php endif; ?></section>

<section class="showcase-panel"><h2>My listings</h2>
<?php if (!$listings): ?><p>No listings created yet.</p><?php endif; ?>
<ul class="showcase-list"><?php foreach ($listings as $listing): ?><li><div><strong><?= escape($listing['title']) ?></strong>
<p><?= (int)$listing['visible']?'Public':'Unpublished' ?> · <?= (int)$listing['accepting']?'Inquiries open':'Inquiries closed' ?></p>
<a href="showcase_manage.php?edit=<?= escape($listing['id']) ?>#publish">Edit listing</a>
<?php if ((int)$listing['visible']): ?> · <a href="showcase.php?work=<?= escape($listing['id']) ?>">View publicly</a><?php endif; ?></div>
<?php if ((int)$listing['visible']): ?><form method="post"><?php csrfInput(); ?><input name="listing" type="hidden" value="<?= escape($listing['id']) ?>"><button class="showcase-secondary" name="action" value="unpublish">Unpublish</button></form><?php endif; ?>
</li><?php endforeach; ?></ul>
<p>Unpublishing stops new visits and requests. It cannot revoke copies people already saved. Existing inquiries remain private and available here.</p></section>

<section id="inbox" class="showcase-panel"><h2>Commission inbox</h2>
<?php $inbox=showcaseInbox($pdo,$owner); if (!$inbox): ?><p>No incoming commission inquiries.</p><?php endif; ?>
<ul class="showcase-list"><?php foreach($inbox as $row): ?><li><div><strong><?= escape($row['title']) ?></strong> <span class="showcase-state"><?= escape(ucfirst($row['state'])) ?></span>
<p class="showcase-text"><?= escape($row['brief']) ?></p>
<?php if ($row['creator_response'] !== null): ?><p class="showcase-text"><strong>Your reply:</strong> <?= escape($row['creator_response']) ?></p><?php endif; ?>
<?php if ($row['project_id']!==null): ?><a href="project_detail.php?id=<?= (int)$row['project_id'] ?>">Open private commission project</a><?php endif; ?></div>
<?php if($row['state']==='pending'): ?><form method="post"><?php csrfInput(); ?><input name="inquiry" type="hidden" value="<?= escape($row['id']) ?>"><label for="reply-<?= escape($row['id']) ?>">Optional private reply</label><textarea id="reply-<?= escape($row['id']) ?>" name="response" maxlength="750" rows="3"></textarea><button class="showcase-button" name="action" value="accept">Accept and create project</button> <button class="showcase-secondary" name="action" value="decline">Decline</button></form><?php endif; ?>
</li><?php endforeach; ?></ul></section>

<section id="sent-inquiries" class="showcase-panel"><h2>My sent inquiries</h2>
<?php $sent=showcaseOutbox($pdo,$owner); if (!$sent): ?><p>No commission inquiries sent.</p><?php endif; ?>
<ul class="showcase-list"><?php foreach($sent as $row): ?><li><div><strong><?= escape($row['title']) ?></strong> by <?= escape($row['creator_label']) ?> <span class="showcase-state"><?= escape(ucfirst($row['state'])) ?></span><p class="showcase-text"><?= escape($row['brief']) ?></p><?php if ($row['creator_response'] !== null): ?><p class="showcase-text"><strong>Creator reply:</strong> <?= escape($row['creator_response']) ?></p><?php endif; ?></div></li><?php endforeach; ?></ul></section>
<?php showcaseEnd(); ?>
