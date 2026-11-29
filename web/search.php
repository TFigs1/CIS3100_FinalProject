<?php
require __DIR__.'/db.php';require __DIR__.'/includes/workspace.php';require __DIR__.'/includes/search_relevance.php';require __DIR__.'/includes/cloud.php';$viewer=currentUser();$owner=(int)$viewer['userid'];
$enabled=getenv('AI_PROVIDER')==='vertex'&&(getenv('ENV_MODE')==='local'||cloudMode());$error='';$results=null;$related=[];$q='';$mode='text';$keyword=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    $mode=field('mode');$q=field('q');
    if(!$enabled){$error='Vertex AI is not enabled.';}
    elseif(!validCsrf()||!rateAllowed('smart_search',5,60)){$error='Please wait and try again.';}
    elseif(!in_array($mode,['text','crossmodal','image'],true)){$error='Choose a valid search type.';}
    else{
        $payload=['mode'=>$mode,'text'=>$mode==='image'?'':$q];
        if($mode==='image'){
            $file=$_FILES['query_image']??null;
            if(!$file||$file['error']===UPLOAD_ERR_NO_FILE){$error='Choose a reference image first.';}
            elseif(in_array($file['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)){$error='Reference images must be no larger than 20 MB.';}
            elseif($file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])){$error='The reference image could not be uploaded. Please try again.';}
            elseif(filesize($file['tmp_name'])<1||filesize($file['tmp_name'])>20*1024*1024){$error='Reference images must be between 1 byte and 20 MB.';}
            elseif(!in_array((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']),['image/jpeg','image/png','image/webp'],true)){$error='Unsupported reference image. Choose a JPEG, PNG or WebP file.';}
            else{$data=file_get_contents($file['tmp_name']);if($data===false)$error='Could not read the reference image.';else{$payload['image']=base64_encode($data);unset($data);}}
        }
        elseif($q===''||strlen($q)>1000){$error='Enter search text of up to 1000 bytes.';}
        if(!$error){
            if(cloudMode()){try{$body=cloudWorkerRequest($payload);}catch(Throwable $e){$body=[];}}
            else{$context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\n",'content'=>json_encode($payload,JSON_INVALID_UTF8_SUBSTITUTE),'timeout'=>120,'ignore_errors'=>true,'follow_location'=>0]]);$raw=@file_get_contents('http://ai-worker:8090/embed',false,$context);$body=$raw!==false?json_decode($raw,true):null;}
            $v=$body['vector']??null;
            $dim=$mode==='text'?768:1408;
            if(!is_array($v)||count($v)!==$dim||count(array_filter($v,fn($n)=>(is_float($n)||is_int($n))&&is_finite((float)$n)))!==$dim){$error=in_array($body['error']??'',['Invalid image size','Invalid query size'],true)?'The reference image is too large or invalid. Choose a JPEG, PNG or WebP up to 20 MB.':'Embedding service unavailable. Please try again later.';}
            else{
                $vector=json_encode($v);$col=$mode==='text'?'text_embedding':'multimodal_embedding';$keyword=isKeywordQuery($mode,$q);
                // Direct metadata evidence is useful for single-word text and cross-modal
                // searches. Project names do not imply asset content.
                $match="to_tsvector('english',concat_ws(' ',a.original_name,a.metadata->>'summary',a.metadata->>'tags',a.metadata->>'transcript')) @@ plainto_tsquery('english',?)";
                $includeDirect=$keyword||$mode==='crossmodal';
                $direct=$includeDirect?", ($match) AS direct_match":"";
                $order=$includeDirect?'direct_match DESC, ':'';
                // Reserve separate candidate pools: text-derived embeddings cannot
                // crowd actual image embeddings out of the nearest-neighbor list.
                $filters=$mode==='crossmodal'?[" AND a.mime_type LIKE 'image/%'"," AND a.mime_type NOT LIKE 'image/%'"]:[''];
                $candidates=[];
                foreach($filters as $filter){
                    $sql="SELECT a.*,p.name AS project_name,1-(a.$col <=> CAST(? AS vector)) AS similarity $direct FROM assets a LEFT JOIN projects p ON a.project_id=p.id AND a.owner_id=p.owner_id WHERE a.owner_id=? AND a.status='ready' AND a.$col IS NOT NULL $filter ORDER BY $order a.$col <=> CAST(? AS vector) LIMIT 20";
                    $s=$pdo->prepare($sql);$s->execute($includeDirect?[$vector,$q,$owner,$vector]:[$vector,$owner,$vector]);
                    $candidates=array_merge($candidates,$s->fetchAll());
                }
                [$results,$related]=partitionSearchResults($candidates,$keyword,$mode);
            }
        }
    }
}
workspaceStart($viewer,'Smart search','Find related media by meaning, visual similarity, or descriptive text.','search');
function renderSearchCard(array $asset,bool $direct=false): void {
    $meta=json_decode($asset['metadata'],true)??[];$pages=assetPageCount($meta);
?>
<article class="project-card search-result"><a class="search-preview-link" href="asset.php?id=<?= escape($asset['id']) ?>" aria-label="Open <?= escape($asset['original_name']) ?>"><?php assetPreview($asset,$meta);?></a><div class="search-result-content"><h3><a href="asset.php?id=<?= escape($asset['id']) ?>"><?= escape($asset['original_name']) ?></a></h3><p class="mb-2"><?= escape($meta['summary']??'No summary available.') ?></p><div class="search-result-meta"><?php if($direct):?><span class="state state-ready">Direct keyword match</span><?php endif;?><span class="subtext">Similarity: <?= number_format((float)$asset['similarity'],3) ?> · <?= escape($asset['project_name']??'Unassigned') ?><?= $pages!==null?' · '.$pages.' '.($pages===1?'page':'pages'):'' ?></span></div></div></article>
<?php }
?>
<?php if(!$enabled):?><div class="studio-notice"><strong>AI search is not enabled in the current local configuration.</strong> The library's keyword search remains available. Once Vertex AI is activated and assets are processed, this page supports text and image queries.</div><?php endif;?>
<section class="studio-card"><h2>Find related assets</h2><?php if($error):?><div class="alert alert-warning" role="alert"><?= escape($error) ?></div><?php endif;?><form method="post" enctype="multipart/form-data"><?php csrfInput();?><fieldset <?= $enabled?'':'disabled' ?>><div class="mb-3"><label for="mode" class="form-label">Search method</label><select class="form-select" id="mode" name="mode"><option value="text" <?= $mode==='text'?'selected':'' ?>>Semantic text (768 dimensions)</option><option value="crossmodal" <?= $mode==='crossmodal'?'selected':'' ?>>Text-to-image and text (1408 dimensions)</option><option value="image" <?= $mode==='image'?'selected':'' ?>>Image similarity (1408 dimensions)</option></select></div><div class="mb-3"><label class="form-label" for="q">Describe the asset</label><input class="form-control" name="q" id="q" maxlength="1000" value="<?= escape($q) ?>" placeholder="e.g. green glass vase with a narrow neck"></div><div class="mb-3"><label class="form-label" for="query_image">Reference image (image query only)</label><input class="form-control" type="file" id="query_image" name="query_image" accept="image/jpeg,image/png,image/webp" aria-describedby="query-help"><div class="form-text" id="query-help">For image similarity, select JPEG, PNG or WebP up to 20 MB and choose Image similarity.</div></div><button class="btn btn-primary">Search using AI</button></fieldset></form><a class="work-link d-inline-block mt-3" href="assets.php">Use keyword search instead →</a></section>
<?php if($results!==null):?><section class="studio-card"><div class="studio-toolbar"><h2><?= $keyword?'Direct matches':'Best matches' ?></h2><span class="subtext"><?= count($results) ?> <?= count($results)===1?'match':'matches' ?></span></div><p class="small"><?= $keyword?'Single-word text searches prioritize the asset description, tags, transcript and filename.':($mode==='crossmodal'?'Visual matches are ranked separately from text-indexed PDF and audio assets. Text-indexed assets need direct metadata evidence to appear here; use semantic text search for paraphrases.':'Only the strongest nearby candidates are shown first.') ?> Similarity is a relative vector score, not a percentage of certainty.</p><?php if(!$results):?><div class="empty-state"><strong><?= $related?($keyword?'No direct keyword matches':'No strong matches'):'No searchable assets yet' ?></strong><p><?= $related?'Try a different description, or explore the broader candidates below.':'Upload and analyze assets with Vertex AI first.' ?></p></div><?php else:?><?php foreach($results as $r)renderSearchCard($r,isDirectSearchMatch($r));?><?php endif;?>
<?php if($related):?><details class="search-related"><summary>Explore <?= count($related) ?> broader <?= count($related)===1?'candidate':'candidates' ?></summary><p class="small mt-3">These assets are nearby in the embedding space but may not directly match your query.</p><?php foreach($related as $r)renderSearchCard($r);?></details><?php endif;?></section><?php endif;?>
<script src="assets/search-form.js?v=20261128-8" defer></script><?php workspaceEnd(); ?>
