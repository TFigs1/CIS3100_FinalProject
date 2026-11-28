<?php
require __DIR__.'/db.php';require __DIR__.'/includes/cloud.php';
$viewer=currentUser();$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)){http_response_code(404);exit;}
$s=$pdo->prepare('SELECT mime_type,metadata FROM assets WHERE id=? AND owner_id=?');$s->execute([$id,$viewer['userid']]);$asset=$s->fetch();
if(!$asset||!in_array($asset['mime_type'],['image/jpeg','image/png','image/webp','application/pdf'],true)){http_response_code(404);exit;}
$meta=json_decode($asset['metadata'],true)??[];
if(($meta['preview']['available']??false)!==true){http_response_code(404);exit;}
if(cloudMode()){$stream=cloudMediaStream($id,true);}elseif(getenv('ENV_MODE')==='local'){$path=rtrim(getenv('PREVIEW_DIR'),'/').'/'.$id.'.jpg';$stream=is_file($path)&&is_readable($path)?fopen($path,'rb'):false;}else{$stream=false;}
if(!$stream){http_response_code(404);exit;}
session_write_close();
header('Content-Type: image/jpeg');header('Content-Disposition: inline');header('Cache-Control: private, no-store');fpassthru($stream);fclose($stream);
