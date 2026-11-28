<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/db.php';
foreach (array_slice($argv,1) as $arg) {
    if (str_starts_with($arg,'--admin=')) {
        $stmt=$pdo->prepare("UPDATE users SET role='admin',adminrequested=0 WHERE LOWER(email)=LOWER(?) AND emailverified=1 AND totpsecret IS NOT NULL");
        $stmt->execute([substr($arg,8)]); echo $stmt->rowCount() ? "Administrator granted.\n" : "No eligible verified account.\n";
    }
}
