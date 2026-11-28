<?php
require __DIR__.'/db.php';
$viewer=currentUser();
$raw=$_GET['ids']??'';
if(!is_string($raw)||strlen($raw)>4440){http_response_code(400);exit;}
$ids=array_values(array_unique(explode(',',$raw)));
if(count($ids)>120||!$ids){http_response_code(400);exit;}
foreach($ids as $id){if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)){http_response_code(400);exit;}}
session_write_close();
$placeholders=implode(',',array_fill(0,count($ids),'?'));
$s=$pdo->prepare("SELECT id,status FROM assets WHERE owner_id=? AND id IN ($placeholders)");
$s->execute(array_merge([$viewer['userid']],$ids));
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
echo json_encode(['assets'=>$s->fetchAll()]);
