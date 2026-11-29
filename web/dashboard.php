<?php
require __DIR__.'/db.php';require __DIR__.'/includes/workspace.php';
$viewer=currentUser();$owner=(int)$viewer['userid'];

// Keep the homepage light: no vector columns, full transcripts, or AI calls.
// Both the project and cover selection remain scoped to the signed-in owner.
$s=$pdo->prepare("SELECT p.id,p.name,p.status,
    (SELECT count(*) FROM assets a WHERE a.project_id=p.id AND a.owner_id=p.owner_id) AS asset_count,
    COALESCE((SELECT json_agg(c ORDER BY c.cover_priority,c.created_at DESC,c.id) FROM (
        SELECT a.id,a.original_name,a.mime_type,a.status,a.size_bytes,a.created_at,
            json_build_object('preview',a.metadata->'preview','duration_seconds',a.metadata->'duration_seconds') AS metadata,
            CASE WHEN a.status='ready' AND a.metadata->'preview'->>'available'='true' THEN 0 ELSE 1 END AS cover_priority
        FROM assets a WHERE a.project_id=p.id AND a.owner_id=p.owner_id
        ORDER BY cover_priority,a.created_at DESC,a.id LIMIT 3
    ) c),'[]'::json) AS covers
    FROM projects p WHERE p.owner_id=? ORDER BY p.id DESC LIMIT 4");
$s->execute([$owner]);$projects=$s->fetchAll();
$s=$pdo->prepare("SELECT id,original_name,mime_type,status,size_bytes,
    json_build_object('preview',metadata->'preview','duration_seconds',metadata->'duration_seconds') AS metadata
    FROM assets WHERE owner_id=? ORDER BY created_at DESC,id LIMIT 12");
$s->execute([$owner]);$recent=$s->fetchAll();

function galleryMetadata(array $asset): array {
    $meta=$asset['metadata']??[];
    return is_array($meta)?$meta:(json_decode($meta,true)??[]);
}
function galleryPreview(array $asset): void {
    $meta=galleryMetadata($asset);$mime=$asset['mime_type'];
    if((str_starts_with($mime,'image/')||$mime==='application/pdf')&&($meta['preview']['available']??false)===true){assetPreview($asset,$meta);return;}
    $kind=str_starts_with($mime,'audio/')?'Audio':($mime==='application/pdf'?'PDF':(str_starts_with($mime,'image/')?'Image':'File'));
    $icon=$kind==='Audio'?'audio':($kind==='Image'?'assets':'file');
    echo '<div class="gallery-placeholder">'.workspaceIcon($icon).'<span>'.escape($kind).'</span></div>';
}
function galleryAssetOverview(array $asset): string {
    $meta=galleryMetadata($asset);$mime=$asset['mime_type'];
    if($mime==='application/pdf'){
        $pages=assetPageCount($meta);return $pages===null?'PDF document':$pages.' '.($pages===1?'page':'pages');
    }
    if(str_starts_with($mime,'audio/')){
        $duration=$meta['duration_seconds']??null;
        if((is_int($duration)||is_float($duration))&&is_finite((float)$duration)&&$duration>0&&$duration<=31536000){
            $seconds=(int)round($duration);$hours=intdiv($seconds,3600);$minutes=intdiv($seconds%3600,60);
            return $hours>0?sprintf('Audio · %d:%02d:%02d',$hours,$minutes,$seconds%60):sprintf('Audio · %d:%02d',$minutes,$seconds%60);
        }
        return 'Audio · '.number_format((int)$asset['size_bytes']/1024,1).' KB';
    }
    return str_starts_with($mime,'image/')?'Image':'File';
}

workspaceStart($viewer,'Gallery','Welcome back, '.$viewer['firstname'].'. Discover and organize your creative work.','dashboard');
?>
<div class="gallery-actions"><a class="btn btn-primary" href="assets.php#upload"><?= workspaceIcon('assets') ?> Upload assets</a><a class="btn btn-outline-primary" href="projects.php#create"><?= workspaceIcon('projects') ?> Create project</a></div>
<?php if(getenv('ENV_MODE')==='local'&&getenv('AI_PROVIDER')!=='vertex'):?><div class="studio-notice"><strong>Local processing mode.</strong> Files are verified asynchronously; AI analysis and semantic search require Vertex AI.</div><?php endif;?>

<section class="gallery-section" data-live-fragment="gallery-projects" aria-labelledby="gallery-projects-heading">
    <div class="gallery-section-heading"><h2 id="gallery-projects-heading">Your projects</h2><a class="work-link" href="projects.php">View all projects →</a></div>
    <?php if(!$projects):?><div class="empty-state"><strong>No projects yet</strong><p>Give your next collection or commission a place to live.</p><a class="btn btn-outline-primary" href="projects.php#create">Create your first project</a></div>
    <?php else:?><div class="gallery-projects">
        <?php foreach($projects as $project):$covers=json_decode($project['covers'],true)??[];$count=(int)$project['asset_count'];?>
        <a class="gallery-card" href="project_detail.php?id=<?= (int)$project['id'] ?>">
            <div class="gallery-cover gallery-cover-<?= count($covers) ?>" aria-hidden="true">
                <?php if(!$covers):?><div class="gallery-placeholder"><?= workspaceIcon('projects') ?><span>No linked assets</span></div>
                <?php else:foreach($covers as $cover):?><div class="gallery-cover-item" <?= liveAssetAttributes($cover) ?>><?php galleryPreview($cover);?></div><?php endforeach;endif;?>
            </div>
            <div class="gallery-card-body"><strong class="gallery-card-name"><?= escape($project['name']) ?></strong><div class="gallery-card-meta"><span><?= $count ?> <?= $count===1?'asset':'assets' ?></span><?= stateBadge($project['status']) ?></div></div>
        </a>
        <?php endforeach;?>
    </div><?php endif;?>
</section>

<section class="gallery-section" data-live-fragment="gallery-assets" aria-labelledby="gallery-assets-heading">
    <div class="gallery-section-heading"><h2 id="gallery-assets-heading">Recent assets</h2><a class="work-link" href="assets.php">View all assets →</a></div>
    <?php if(!$recent):?><div class="empty-state"><strong>Your gallery is empty</strong><p>Add images, PDFs or audio to make this space your own.</p><a class="btn btn-primary" href="assets.php#upload">Upload your first asset</a></div>
    <?php else:?><div class="gallery-assets">
        <?php foreach($recent as $asset):?>
        <a class="gallery-card" href="asset.php?id=<?= escape($asset['id']) ?>" <?= liveAssetAttributes($asset) ?>>
            <div class="gallery-tile-preview" aria-hidden="true"><?php galleryPreview($asset);?></div>
            <div class="gallery-card-body"><strong class="gallery-card-name"><?= escape($asset['original_name']) ?></strong><div class="gallery-card-meta"><span><?= escape(galleryAssetOverview($asset)) ?></span><?php if($asset['status']!=='ready')echo stateBadge($asset['status']);?></div></div>
        </a>
        <?php endforeach;?>
    </div><?php endif;?>
</section>
<?php workspaceEnd(); ?>
