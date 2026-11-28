<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/db.php';
function assertAuth(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);echo "PASS: $message\n";}
$sessionId=bin2hex(random_bytes(24));$key=hash('sha256',$sessionId);$scope='offline-test:'.bin2hex(random_bytes(16));$rateKey=hash('sha256',$scope);
$first=new StudioSessionStore(studioDatabase());$second=new StudioSessionStore(studioDatabase());
try{
    assertAuth(!$first->validateId($sessionId),'Unknown session is rejected by strict-mode validation');
    assertAuth($first->write($sessionId,'test|s:5:"hello";'),'Session persisted');$first->close();
    assertAuth($second->validateId($sessionId),'A separate database connection recognizes the session');
    assertAuth($second->read($sessionId)==='test|s:5:"hello";','Session payload survives the connection change');
    assertAuth($second->updateTimestamp($sessionId,'test|s:5:"hello";'),'Session expiry is refreshed');$second->close();
    $stmt=$pdo->prepare("UPDATE studio_sessions SET expires_at=now()-interval '1 second' WHERE session_key=?");$stmt->execute([$key]);
    assertAuth(!$first->validateId($sessionId),'Expired session is rejected');
    $first->write($sessionId,'test|s:5:"hello";');$first->destroy($sessionId);$first->close();
    assertAuth(!$second->validateId($sessionId),'Destroyed session is rejected');
    assertAuth(consumeRateLimit($pdo,$scope,2,60),'First rate-limited request allowed');
    assertAuth(consumeRateLimit(studioDatabase(),$scope,2,60),'Second connection shares the counter');
    assertAuth(!consumeRateLimit($pdo,$scope,2,60),'Third request denied');
    $stmt=$pdo->prepare("UPDATE studio_rate_limits SET expires_at=now()-interval '1 second' WHERE scope_key=?");$stmt->execute([$rateKey]);
    assertAuth(consumeRateLimit($pdo,$scope,2,60),'Expired rate window resets');
}finally{
    $first->close();$second->close();
    $pdo->prepare('DELETE FROM studio_sessions WHERE session_key=?')->execute([$key]);
    $pdo->prepare('DELETE FROM studio_rate_limits WHERE scope_key=?')->execute([$rateKey]);
}
