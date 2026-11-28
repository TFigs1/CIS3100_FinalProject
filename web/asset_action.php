<?php
require __DIR__.'/db.php';$viewer=currentUser();$owner=(int)$viewer['userid'];$id=field('id');
require __DIR__.'/includes/cloud_retry.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||!validCsrf()||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)){http_response_code(400);exit('Invalid request.');}
$s=$pdo->prepare('SELECT id FROM assets WHERE id=? AND owner_id=?');$s->execute([$id,$owner]);if(!$s->fetchColumn()){http_response_code(404);exit('Asset unavailable.');}
$message='Invalid action.';
if(field('action')==='assign'){$project=field('project_id');$valid=$project==='';if(ctype_digit($project)){$s=$pdo->prepare('SELECT id FROM projects WHERE id=? AND owner_id=?');$s->execute([$project,$owner]);$valid=(bool)$s->fetchColumn();}if($valid){$s=$pdo->prepare('UPDATE assets SET project_id=?,updated_at=NOW() WHERE id=? AND owner_id=?');$s->execute([$project===''?null:$project,$id,$owner]);$message='Project assignment saved.';}else{$message='Project unavailable.';}}
if(field('action')==='retry'&&getenv('ENV_MODE')==='local'){$s=$pdo->prepare("UPDATE assets SET status='queued',attempts=0,lease_until=NULL,error_message=NULL,metadata='{}'::jsonb,updated_at=NOW() WHERE id=? AND owner_id=? AND status='failed'");$s->execute([$id,$owner]);$message=$s->rowCount()?'Asset returned to the processing queue.':'Only failed assets can be retried.';}
if(field('action')==='retry'&&cloudMode()){
    $message=rateAllowed('asset_retry',5,60)?recoverCloudAsset($pdo,$id,$owner):'Too many recovery requests. Please try again in a minute.';
    $_SESSION['asset_analysis_notice']=['id'=>$id,'message'=>$message];redirect('asset.php?id='.$id.'#processing-results');
}
if(field('action')==='analyze'){
    $ok=false;
    if(getenv('ENV_MODE')==='local'&&getenv('AI_PROVIDER')==='vertex'){
        $s=$pdo->prepare("UPDATE assets SET status='queued',attempts=0,lease_until=NULL,error_message=NULL,updated_at=NOW() WHERE id=? AND owner_id=? AND status='ready' AND metadata->>'processing_mode'='local_metadata_only'");
        $s->execute([$id,$owner]);$ok=$s->rowCount()===1;$message=$ok?'Analysis queued.':'Asset is already analyzing, analyzed, or unavailable.';
    }else{$message='Vertex AI is not available in the current configuration.';}
    if(str_contains($_SERVER['HTTP_ACCEPT']??'','application/json')){header('Content-Type: application/json; charset=utf-8');http_response_code($ok?200:409);echo json_encode(['ok'=>$ok,'message'=>$message]);exit;}
    if(!$ok)$_SESSION['asset_analysis_notice']=['id'=>$id,'message'=>$message];
    redirect('asset.php?id='.$id.'#processing-results');
}
$_SESSION['studio_message']=$message;redirect('asset.php?id='.$id);
