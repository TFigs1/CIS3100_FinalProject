<?php
require __DIR__.'/db.php';require __DIR__.'/includes/cloud.php';require_once __DIR__.'/includes/showcase.php'; $viewer=currentUser();
function finish(string $message,bool $ok=false,?string $id=null,?string $showcaseUrl=null): never {
    if(str_contains($_SERVER['HTTP_ACCEPT']??'','application/json')){header('Content-Type: application/json');http_response_code($ok?201:400);echo json_encode(['ok'=>$ok,'message'=>$message,'id'=>$id,'showcase_url'=>$showcaseUrl]);exit;}
    $_SESSION['studio_message']=$message; redirect($showcaseUrl??'assets.php');
}
if($_SERVER['REQUEST_METHOD']!=='POST'||!validCsrf()){finish('Invalid upload request.');}
if(!rateAllowed('upload',20,60)){finish('Too many uploads. Please wait a minute before trying again.');}
if(getenv('ENV_MODE')!=='local'&&!cloudMode()){finish('Storage mode is not configured.');}
$file=$_FILES['asset']??null;
if(!$file||$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])){finish('Upload failed. Choose a file up to 20 MB.');}
$size=filesize($file['tmp_name']); if(!$size||$size>20*1024*1024){finish('Invalid size.');}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if(!in_array($mime,['image/jpeg','image/png','image/webp','application/pdf','audio/mpeg','audio/wav','audio/x-wav','audio/mp4','audio/ogg'],true)){finish('Unsupported file type. Choose JPEG, PNG, WebP, PDF, MP3, WAV or OGG. M4A compatibility is not guaranteed.');}
$owner=(int)$viewer['userid']; $project=field('project_id');
if($project!==''){if(!ctype_digit($project)){finish('Invalid project.');}$check=$pdo->prepare('SELECT id FROM projects WHERE id=? AND owner_id=?');$check->execute([$project,$owner]);if(!$check->fetchColumn()){finish('Invalid project.');}}else{$project=null;}
$hex=bin2hex(random_bytes(16));$id=substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-'.dechex(8+random_int(0,3)).substr($hex,17,3).'-'.substr($hex,20,12);
$path=rtrim(getenv('UPLOAD_DIR'),'/').'/'.$id;$name=substr(basename(str_replace('\\','/',$file['name'])),0,240)?:'asset';
$moved=false;
try{
    $pdo->beginTransaction();
    $lock=$pdo->prepare('SELECT userid FROM users WHERE userid=? FOR UPDATE');$lock->execute([$owner]);
    $usage=$pdo->prepare('SELECT count(*) AS count,COALESCE(sum(size_bytes),0) AS bytes FROM assets WHERE owner_id=?');$usage->execute([$owner]);$used=$usage->fetch();
    $maxCount=max(1,(int)(getenv('MAX_ASSETS_PER_USER')?:100));$maxBytes=max(1,(int)(getenv('MAX_STORAGE_BYTES')?:524288000));
    if((int)$used['count'] >= $maxCount||(int)$used['bytes']+$size > $maxBytes){$pdo->rollBack();finish('Your workspace has reached its asset or storage limit.');}
    if(!cloudMode()){if(!move_uploaded_file($file['tmp_name'],$path)){$pdo->rollBack();finish('Unable to store file.');}$moved=true;}
    $stmt=$pdo->prepare('INSERT INTO assets(id,owner_id,project_id,original_name,mime_type,size_bytes,object_key) VALUES(?,?,?,?,?,?,?)');$stmt->execute([$id,$owner,$project,$name,$mime,$size,$id]);$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($moved)unlink($path);error_log('Could not queue asset');finish('Unable to queue asset.');}
if(cloudMode()){
    // Commit the owner-scoped record before finalizing the object. GCS, not the browser,
    // publishes the event that wakes the cloud worker. No AI request runs here.
    try{cloudUpload($id,$file['tmp_name'],$mime);}catch(Throwable $e){
        $s=$pdo->prepare("UPDATE assets SET status='failed',error_message='Cloud storage upload could not be confirmed',updated_at=NOW() WHERE id=? AND owner_id=? AND status='queued' AND object_generation IS NULL");$s->execute([$id,$owner]);
        error_log('Cloud storage upload could not be confirmed');finish('Storage upload could not be confirmed. Check the asset status before retrying.');
    }
}
$showcaseUrl = showcaseEnabled() && showcaseImageType($mime) && field('prepare_showcase') === 'yes'
    ? showcaseAssetUrl($id)
    : null;
finish('Asset uploaded and queued for background processing.',true,$id,$showcaseUrl);
