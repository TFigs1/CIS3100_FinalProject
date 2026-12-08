<?php
require_once __DIR__.'/app.php';

function showcaseUploadOption(): void {
    if (!showcaseEnabled()) { return; }
    echo '<label class="form-check-label"><input class="form-check-input me-2" type="checkbox" name="prepare_showcase" value="yes">Prepare Showcase listings for these images</label>';
}

function showcaseProjectFields(array $listing = []): void {
    ?>
    <div class="mb-3"><label class="form-label" for="public-title">Public title</label><input class="form-control" id="public-title" name="public_title" maxlength="120" value="<?= escape($listing['title'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="public-description">Public description</label><textarea class="form-control" id="public-description" name="public_description" rows="3" maxlength="500"><?= escape($listing['description'] ?? '') ?></textarea></div>
    <label class="form-check-label mb-3"><input class="form-check-input me-2" type="checkbox" name="project_public" value="yes">Share this project’s public title, description, and published works in Showcase</label>
    <?php
}
function workspaceIcon(string $name): string {
    $paths=match($name){
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'assets'=>'<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m3 17 6-6 4 4 3-3 5 5"/>',
        'search'=>'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'projects'=>'<path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'admin'=>'<path d="M12 3 20 6v6c0 4-4 7-8 9-4-2-8-5-8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'logout'=>'<path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5M10 12h11m-4-4 4 4-4 4"/>',
        'toggle'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-12-3 4 3 4"/>',
        'audio'=>'<path d="M3 10v4m4-7v10m5-14v18m5-14v10m4-7v4"/>',
        default=>'<path d="M6 3h8l4 4v14H6zM14 3v5h4M9 13h6m-6 4h6"/>'
    };
    return '<svg class="workspace-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$paths.'</svg>';
}
function workspaceStart(array $viewer,string $title,string $description,string $active): void {
    $items=['dashboard'=>'Gallery','assets'=>'Asset library','search'=>'Smart search','projects'=>'Projects','profile'=>'My account'];
    if (showcaseEnabled() && ($viewer['studio_preference'] ?? '') === 'buyer') {
        $items = ['showcase'=>'Public Showcase'] + $items;
    }
    $adminPage=$viewer['role']==='admin'?'admin.php':'adminRegister.php';
    $adminLabel=($viewer['role']==='admin'?'Administration':'Admin access').($viewer['adminrequested']&&$viewer['role']!=='admin'?' · Pending':'');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= escape($title) ?> | StudioVault</title>
<link rel="icon" type="image/svg+xml" href="assets/studiovault-mark.svg?v=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous"><link rel="stylesheet" href="assets/app.css?v=20261128-3"><link rel="stylesheet" href="assets/studio.css?v=20261128-7"><link rel="stylesheet" href="assets/workspace-polish.css?v=1"></head><body class="studio-body">
<a class="skip-link" href="#main-content">Skip to content</a><div class="studio-shell"><aside class="studio-sidebar"><div class="studio-sidebar-head"><a class="studio-brand" href="dashboard.php" aria-label="StudioVault gallery" title="StudioVault gallery"><img class="brand-symbol" src="assets/studiovault-mark.svg?v=1" width="42" height="42" alt="" aria-hidden="true"><span class="brand-text">StudioVault <small>CREATIVE WORKSPACE</small></span></a><button class="sidebar-toggle" type="button" aria-label="Collapse sidebar" aria-expanded="true" aria-controls="studio-navigation" title="Collapse sidebar" hidden><?= workspaceIcon('toggle') ?><span class="toggle-label">Collapse sidebar</span></button></div><nav aria-label="Main navigation" class="studio-nav" id="studio-navigation"><p class="nav-label">Workspace</p>
<?php foreach($items as $page=>$label): ?><a href="<?= $page ?>.php" aria-label="<?= escape($label) ?>" title="<?= escape($label) ?>" <?= $active===$page?'aria-current="page"':'' ?>><?= workspaceIcon($page) ?><span class="nav-text"><?= escape($label) ?></span></a><?php endforeach; ?>
<?php if (showcaseEnabled()): ?><a href="showcase_manage.php" aria-label="My Showcase" title="My Showcase"><?= workspaceIcon('assets') ?><span class="nav-text">My Showcase</span></a><?php if (!isset($items['showcase'])): ?><a href="showcase.php" aria-label="Public Showcase" title="Public Showcase"><?= workspaceIcon('dashboard') ?><span class="nav-text">Public Showcase</span></a><?php endif; ?><?php endif; ?>
<p class="nav-label">Account</p><a href="<?= $adminPage ?>" aria-label="<?= escape($adminLabel) ?>" title="<?= escape($adminLabel) ?>" <?= $active==='admin'?'aria-current="page"':'' ?>><?= workspaceIcon('admin') ?><span class="nav-text"><?= escape($adminLabel) ?></span></a><a href="logout.php" aria-label="Sign out" title="Sign out"><?= workspaceIcon('logout') ?><span class="nav-text">Sign out</span></a></nav><div class="sidebar-identity" title="<?= escape($viewer['firstname'].' '.$viewer['lastname'].' · '.ucfirst($viewer['role'])) ?>"><span class="avatar"><?= escape(strtoupper(substr($viewer['firstname'],0,1).substr($viewer['lastname'],0,1))) ?></span><div class="identity-text"><strong><?= escape($viewer['firstname'].' '.$viewer['lastname']) ?></strong><small><?= escape(ucfirst($viewer['role'])) ?> · 2FA enabled</small></div></div></aside>
<main id="main-content" class="studio-main"><header class="studio-heading"><p class="eyebrow">Your creative studio</p><h1><?= escape($title) ?></h1><p><?= escape($description) ?></p></header>
<?php
    $message=$_SESSION['studio_message']??''; unset($_SESSION['studio_message']);
    if($message!=='') echo '<div class="studio-notice" role="status">'.escape($message).'</div>';
}
function workspaceEnd(): void { echo '<footer class="studio-footer">StudioVault &middot; Make room for your best work.</footer></main></div><script src="assets/workspace.js?v=1" defer></script><script src="assets/live-status.js?v=20261128-7" defer></script></body></html>'; }
function stateBadge(string $status): string {
    $active=in_array($status,['queued','processing'],true);
    return '<span class="state state-'.escape($status).'">'.($active?'<span class="state-spinner" aria-hidden="true"></span>':'').escape(ucwords(str_replace('_',' ',$status))).'</span>';
}
function liveAssetAttributes(array $asset): string {return 'data-live-id="'.escape($asset['id']).'" data-live-state="'.escape($asset['status']).'"';}
function projectOptions(array $projects,?string $selected=null): void {
    echo '<option value="">No project</option>'; foreach($projects as $p) echo '<option value="'.(int)$p['id'].'" '.((string)$p['id']===$selected?'selected':'').'>'.escape($p['name']).'</option>';
}
function ownedProjects(PDO $pdo,int $owner): array {$s=$pdo->prepare('SELECT * FROM projects WHERE owner_id=? ORDER BY id DESC');$s->execute([$owner]);return $s->fetchAll();}
function assetPreview(array $asset,array $meta,bool $large=false): void {
    $preview=$meta['preview']??[];$mime=$asset['mime_type'];$isImage=str_starts_with($mime,'image/');$isPdf=$mime==='application/pdf';$isAudio=str_starts_with($mime,'audio/');
    $kind=$isImage?'Image':($isPdf?'PDF':($isAudio?'Audio':'File'));
    $description=$isPdf?'First page of '.$asset['original_name']:'Preview of '.$asset['original_name'];
    $hasPreview=($isImage||$isPdf)&&($preview['available']??false)===true;
    $class=$large?'asset-preview asset-preview-large':'asset-preview';
    echo '<div class="'.escape($class).'">';
    if($hasPreview){echo '<img src="preview.php?id='.escape($asset['id']).'" alt="'.escape($large?$description:'').'" loading="lazy" decoding="async" width="384" height="384">';}
    else{echo '<span class="preview-placeholder" aria-label="'.escape($kind).' file">'.escape($kind).'</span>';}
    echo '</div>';
}
function assetPageCount(array $meta): ?int {$n=$meta['preview']['page_count']??null;return is_int($n)&&$n>0?$n:null;}
function assetTable(array $assets): void {
    echo '<div data-live-fragment="assets-table" class="live-assets">';
    if(!$assets){echo '<div class="empty-state"><strong>No assets found</strong><p>Upload a new file or change your filters.</p><a class="btn btn-primary" href="assets.php#upload">Upload an asset</a></div></div>';return;}
?>
<?php $active=count(array_filter($assets,fn($a)=>in_array($a['status'],['queued','processing'],true))); ?>
<?php if($active):?><p class="live-note" role="status"><span class="state-spinner" aria-hidden="true"></span> <?= $active ?> <?= $active===1?'asset is':'assets are' ?> awaiting completion. Results update automatically.</p><?php endif;?>
<div class="asset-table-scroll" tabindex="0" role="region" aria-label="Asset table; scroll horizontally if needed"><table class="studio-table"><thead><tr><th>Asset</th><th>Project</th><th>Status</th><th>Summary</th></tr></thead><tbody><?php foreach($assets as $asset): $meta=json_decode($asset['metadata'],true)??[];$pages=assetPageCount($meta);$summary=$asset['status']==='queued'?'Waiting for the worker to start.':($asset['status']==='processing'?'Analyzing or verifying this file.':($asset['error_message']??($meta['summary']??'No summary available.'))); ?><tr <?= liveAssetAttributes($asset) ?>><td><div class="asset-cell"><a class="preview-link" href="asset.php?id=<?= escape($asset['id']) ?>" aria-label="Open <?= escape($asset['original_name']) ?>"><?php assetPreview($asset,$meta);?></a><div class="asset-cell-info"><a class="asset-name" href="asset.php?id=<?= escape($asset['id']) ?>"><?= escape($asset['original_name']) ?></a><small class="subtext"><?= escape($asset['mime_type']) ?> · <?= number_format($asset['size_bytes']/1024,1) ?> KB<?= $pages!==null?' · '.$pages.' '.($pages===1?'page':'pages'):'' ?></small><?php if (showcaseEnabled() && showcaseImageType($asset['mime_type'])): ?><small><a class="work-link" href="<?= escape(showcaseAssetUrl($asset['id'])) ?>">Showcase visibility</a></small><?php endif; ?></div></div></td><td><?= escape($asset['project_name']??'Unassigned') ?></td><td><?= stateBadge($asset['status']) ?></td><td><div class="asset-summary"><?= escape($summary) ?></div></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php }
