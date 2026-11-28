<?php
/** Fixed-window, atomic PostgreSQL throttling across application replicas. */
function consumeRateLimit(PDO $pdo,string $scope,int $limit,int $seconds): bool {
    $key=hash('sha256',$scope);
    $s=$pdo->prepare("INSERT INTO studio_rate_limits(scope_key,hits,expires_at) VALUES(?,1,now()+make_interval(secs=>CAST(? AS integer)))
        ON CONFLICT(scope_key) DO UPDATE SET hits=CASE WHEN studio_rate_limits.expires_at<=now() THEN 1 ELSE LEAST(studio_rate_limits.hits+1,CAST(? AS integer)) END,
        expires_at=CASE WHEN studio_rate_limits.expires_at<=now() THEN EXCLUDED.expires_at ELSE studio_rate_limits.expires_at END RETURNING hits");
    $s->execute([$key,$seconds,$limit+1]);return (int)$s->fetchColumn()<=$limit;
}
function persistentRateAllowed(PDO $pdo,string $action,int $limit,int $seconds): bool {
    if(random_int(1,100)===1)$pdo->exec("DELETE FROM studio_rate_limits WHERE expires_at<now()-interval '1 day'");
    $account=$_SESSION['userid']??$_SESSION['2fa_pending_userID']??null;
    if($account!==null&&$action!=='login')return consumeRateLimit($pdo,$action.':account:'.$account,$limit,$seconds);
    // Do not trust arbitrary client-supplied forwarding headers. A proxy peer may
    // be shared, so use a broader peer limit and a separate per-email limit.
    $peer=$_SERVER['REMOTE_ADDR']??'unknown';
    $email=strtolower(trim(is_string($_POST['email']??null)?$_POST['email']:''));
    $peerOk=consumeRateLimit($pdo,$action.':peer:'.$peer,max(30,$limit*5),$seconds);
    if(!$peerOk)return false;
    if(strlen($email)<=255&&filter_var($email,FILTER_VALIDATE_EMAIL))return consumeRateLimit($pdo,$action.':email:'.$email,$limit,$seconds);
    return consumeRateLimit($pdo,$action.':anonymous:'.$peer,$limit,$seconds);
}
