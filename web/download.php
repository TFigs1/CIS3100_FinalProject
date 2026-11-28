<?php
require __DIR__.'/db.php';require __DIR__.'/includes/cloud.php';$viewer=currentUser();$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)){http_response_code(404);exit;}
$stmt=$pdo->prepare('SELECT * FROM assets WHERE id=? AND owner_id=?');$stmt->execute([$id,$viewer['userid']]);$asset=$stmt->fetch();
if(!$asset||$asset['object_key']!==$id){http_response_code(404);exit;}
if(cloudMode()){$stream=cloudMediaStream($id,false,$asset['object_generation']??null);}elseif(getenv('ENV_MODE')==='local'){$path=rtrim(getenv('UPLOAD_DIR'),'/').'/'.$id;$stream=is_file($path)?fopen($path,'rb'):false;}else{$stream=false;}
if(!$stream){http_response_code(404);exit;}session_write_close();
header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="asset"; filename*=UTF-8\'\''.rawurlencode($asset['original_name']));header('Content-Length: '.(int)$asset['size_bytes']);fpassthru($stream);fclose($stream);
