<?php
require __DIR__.'/db.php';require __DIR__.'/includes/workspace.php';$viewer=currentUser();$owner=(int)$viewer['userid'];$id=$_GET['id']??'';
if(!is_string($id)||!ctype_digit($id)){http_response_code(404);exit('Project unavailable.');}$s=$pdo->prepare('SELECT * FROM projects WHERE id=? AND owner_id=?');$s->execute([$id,$owner]);$project=$s->fetch();if(!$project){http_response_code(404);exit('Project unavailable.');}
$s=$pdo->prepare('SELECT a.*,p.name AS project_name FROM assets a JOIN projects p ON a.project_id=p.id AND a.owner_id=p.owner_id WHERE a.project_id=? AND a.owner_id=? ORDER BY a.created_at DESC LIMIT 100');$s->execute([$id,$owner]);$assets=$s->fetchAll();
$listing = showcaseEnabled() ? showcaseProjectListing($pdo, $owner, (int)$id) : [];
workspaceStart($viewer,$project['name'],'Commission and project details','projects');
?>
<div class="studio-actions mb-3"><a class="btn btn-outline-secondary" href="projects.php">← Projects</a><?= stateBadge($project['status']) ?></div>
<div class="studio-grid"><section class="studio-card"><h2>Project settings</h2><form method="post" action="project.php"><?php csrfInput();?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="edit"><div class="mb-3"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="<?= escape($project['name']) ?>" maxlength="120" required></div><div class="mb-3"><label class="form-label" for="client">Client</label><input class="form-control" id="client" name="client" value="<?= escape($project['client']??'') ?>" maxlength="120"></div><div class="mb-3"><label class="form-label" for="due_date">Due date</label><input class="form-control" type="date" id="due_date" name="due_date" value="<?= escape($project['due_date']??'') ?>"></div><div class="mb-3"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach(['planned','in_progress','completed'] as $s):?><option value="<?= $s ?>" <?= $project['status']===$s?'selected':'' ?>><?= escape(ucwords(str_replace('_',' ',$s))) ?></option><?php endforeach;?></select></div><button class="btn btn-primary">Save changes</button></form></section>
<section class="studio-card"><h2>Upload directly to project</h2><p>Choose up to 10 files, 20 MB each. New assets will be linked to this commission automatically.</p><form action="upload.php" method="post" enctype="multipart/form-data" data-batch-upload><?php csrfInput();?><input type="hidden" name="project_id" value="<?= (int)$id ?>"><label class="form-label" for="asset">Media files</label><input type="file" class="form-control mb-3" id="asset" name="asset" accept="image/jpeg,image/png,image/webp,application/pdf,audio/*" required><?php if(showcaseEnabled()):?><p><?php showcaseUploadOption();?></p><?php endif;?><button type="submit" class="btn btn-primary">Upload</button><p class="mt-3 mb-2" aria-live="polite" data-upload-summary></p><ul class="batch-results" data-upload-results></ul><a class="btn btn-outline-secondary mt-3" href="project_detail.php?id=<?= (int)$id ?>" data-upload-refresh hidden>Refresh project</a><noscript><small>JavaScript is disabled. You can still upload one file at a time.</small></noscript></form></section></div><script src="assets/batch-upload.js?v=showcase-1" defer></script>
<?php if (showcaseEnabled()): ?>
<section class="studio-card" id="showcase-visibility">
<div class="studio-toolbar"><h2>Showcase visibility</h2><span class="state"><?= !empty($listing['visible']) ? 'Public' : 'Private' ?></span></div>
<p>Only the public title, description, and individually published works appear here. Client information, deadlines, and private assets stay in your workspace.</p>
<form method="post" action="project.php">
<?php csrfInput(); ?><input type="hidden" name="id" value="<?= (int)$id ?>">
<?php showcaseProjectFields($listing); ?>
<div><button class="btn btn-primary" name="action" value="publish">Publish project</button></div>
</form>
<?php if (!empty($listing['visible'])): ?>
<div class="studio-actions mt-3">
<a class="work-link" href="showcase.php?project=<?= escape($listing['id']) ?>">View public project</a>
<form method="post" action="project.php">
<?php csrfInput(); ?><input type="hidden" name="id" value="<?= (int)$id ?>">
<button class="btn btn-outline-secondary" name="action" value="unpublish">Make project private</button>
</form>
</div>
<p class="mt-2 mb-0">Individually published works remain in Showcase until you make them private.</p>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="studio-card"><div class="studio-toolbar"><h2>Linked assets</h2><a href="assets.php?project=<?= (int)$id ?>" class="work-link">View in library →</a></div><?php assetTable($assets);?></section><?php workspaceEnd(); ?>
