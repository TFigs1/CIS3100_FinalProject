<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/cloud.php';
function checkCloud($condition,string $description): void {if(!$condition){fwrite(STDERR,"FAIL: $description\n");exit(1);}echo "PASS: $description\n";}
$id='12345678-1234-4234-8234-123456789abc';
checkCloud(cloudObjectName($id)==='uploads/'.$id,'Original object uses the upload prefix');
checkCloud(cloudObjectName($id,true)==='previews/'.$id.'.jpg','Thumbnail uses a separate prefix');
try{cloudObjectName('invalid');checkCloud(false,'Invalid asset rejected');}catch(InvalidArgumentException $e){checkCloud(true,'Invalid asset rejected');}
checkCloud(responseCode(['HTTP/1.1 200 OK','Content-Type: image/jpeg'])===200,'Successful media response parsed');
checkCloud(responseCode(['HTTP/1.1 404 Not Found'])===404,'Missing object recognized');
checkCloud(responseCode([])===0,'Missing HTTP status rejected');
