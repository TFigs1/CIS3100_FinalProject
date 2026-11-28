<?php
require __DIR__.'/db.php';$viewer=currentUser();$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)){http_response_code(404);exit;}
$stmt=$pdo->prepare('SELECT * FROM assets WHERE id=? AND owner_id=?');$stmt->execute([$id,$viewer['userid']]);$asset=$stmt->fetch();
if(!$asset||getenv('ENV_MODE')!=='local'||$asset['object_key']!==$id){http_response_code(404);exit;}
$path=rtrim(getenv('UPLOAD_DIR'),'/').'/'.$id;if(!is_file($path)){http_response_code(404);exit;}
header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="asset"; filename*=UTF-8\'\''.rawurlencode($asset['original_name']));header('Content-Length: '.filesize($path));readfile($path);
