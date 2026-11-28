<?php
require_once __DIR__ . '/includes/app.php';
function studioDatabase(): PDO {
    return new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_NAME'), getenv('DB_USER'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
}
try {
    $pdo = studioDatabase();
    $persistent=PHP_SAPI!=='cli'&&(getenv('ENV_MODE')==='gcp'||getenv('SESSION_BACKEND')==='database');
    initializeStudioSession($persistent?studioDatabase():null);
} catch (PDOException $e) { error_log('Database unavailable'); http_response_code(503); exit('Database temporarily unavailable.'); }
if (isset($_SESSION['userid'])) {
    $check=$pdo->prepare('SELECT authversion FROM users WHERE userid=?'); $check->execute([$_SESSION['userid']]); $version=$check->fetchColumn();
    if ($version===false || (int)$version!==(int)($_SESSION['auth_version']??0)) { $_SESSION=[]; session_regenerate_id(true); redirect('login.php'); }
}
