<?php
require_once __DIR__.'/app.php';
function workspaceStart(array $viewer,string $title,string $description,string $active): void {
    $items=['dashboard'=>'Overview','assets'=>'Asset library','search'=>'Smart search','projects'=>'Projects','profile'=>'My account'];
    $adminPage=$viewer['role']==='admin'?'admin.php':'adminRegister.php';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= escape($title) ?> | StudioVault</title>
<link rel="icon" type="image/svg+xml" href="assets/studiovault-mark.svg?v=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous"><link rel="stylesheet" href="assets/app.css?v=20261128-3"><link rel="stylesheet" href="assets/studio.css?v=20261128-7"></head><body class="studio-body">
<a class="skip-link" href="#main-content">Skip to content</a><div class="studio-shell"><aside class="studio-sidebar"><a class="studio-brand" href="dashboard.php"><img class="brand-symbol" src="assets/studiovault-mark.svg?v=1" width="42" height="42" alt="" aria-hidden="true"><span>StudioVault <small>CREATIVE WORKSPACE</small></span></a><nav aria-label="Main navigation" class="studio-nav"><p class="nav-label">Workspace</p>
<?php foreach($items as $page=>$label): ?><a href="<?= $page ?>.php" <?= $active===$page?'aria-current="page"':'' ?>><?= escape($label) ?></a><?php endforeach; ?>
<p class="nav-label">Account</p><a href="<?= $adminPage ?>" <?= $active==='admin'?'aria-current="page"':'' ?>><?= $viewer['role']==='admin'?'Administration':'Admin access' ?><?= $viewer['adminrequested'] && $viewer['role']!=='admin'?' · Pending':'' ?></a><a href="logout.php">Sign out</a></nav><div class="sidebar-identity"><span class="avatar"><?= escape(strtoupper(substr($viewer['firstname'],0,1).substr($viewer['lastname'],0,1))) ?></span><div><strong><?= escape($viewer['firstname'].' '.$viewer['lastname']) ?></strong><small><?= escape(ucfirst($viewer['role'])) ?> · 2FA enabled</small></div></div></aside>
<main id="main-content" class="studio-main"><div class="studio-topline"><span>StudioVault / <?= escape($title) ?></span><span class="mode-pill"><span class="mode-dot"></span><?= getenv('ENV_MODE')==='local'?'Local workspace':'Cloud workspace' ?></span></div><header class="studio-heading"><p class="eyebrow">Your creative studio</p><h1><?= escape($title) ?></h1><p><?= escape($description) ?></p></header>
<?php
    $message=$_SESSION['studio_message']??''; unset($_SESSION['studio_message']);
    if($message!=='') echo '<div class="studio-notice" role="status">'.escape($message).'</div>';
}
function workspaceEnd(): void { echo '<footer class="studio-footer">StudioVault &middot; Make room for your best work.</footer></main></div><script src="assets/live-status.js?v=20261128-6" defer></script></body></html>'; }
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
<div class="asset-table-scroll" tabindex="0" role="region" aria-label="Asset table; scroll horizontally if needed"><table class="studio-table"><thead><tr><th>Asset</th><th>Project</th><th>Status</th><th>Summary</th></tr></thead><tbody><?php foreach($assets as $asset): $meta=json_decode($asset['metadata'],true)??[];$pages=assetPageCount($meta);$summary=$asset['status']==='queued'?'Waiting for the worker to start.':($asset['status']==='processing'?'Analyzing or verifying this file.':($asset['error_message']??($meta['summary']??'No summary available.'))); ?><tr <?= liveAssetAttributes($asset) ?>><td><div class="asset-cell"><a class="preview-link" href="asset.php?id=<?= escape($asset['id']) ?>" aria-label="Open <?= escape($asset['original_name']) ?>"><?php assetPreview($asset,$meta);?></a><div class="asset-cell-info"><a class="asset-name" href="asset.php?id=<?= escape($asset['id']) ?>"><?= escape($asset['original_name']) ?></a><small class="subtext"><?= escape($asset['mime_type']) ?> · <?= number_format($asset['size_bytes']/1024,1) ?> KB<?= $pages!==null?' · '.$pages.' '.($pages===1?'page':'pages'):'' ?></small></div></div></td><td><?= escape($asset['project_name']??'Unassigned') ?></td><td><?= stateBadge($asset['status']) ?></td><td><div class="asset-summary"><?= escape($summary) ?></div></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php }
