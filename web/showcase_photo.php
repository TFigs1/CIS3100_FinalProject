<?php
declare(strict_types=1);
require_once __DIR__.'/includes/showcase.php';
requireShowcase();
require __DIR__.'/db.php';
require_once __DIR__.'/includes/cloud.php';

$id = $_GET['work'] ?? null;
if (!showcaseId($id)) { http_response_code(404); exit; }
$asset = showcaseMediaId($pdo, $id);
if ($asset === null || !showcaseId($asset)) { http_response_code(404); exit; }
$stream = false;
if (cloudMode()) {
    $stream = cloudMediaStream($asset, true); // Explicit preview flag. Never return the original.
} elseif (getenv('ENV_MODE') === 'local' && ($dir = getenv('PREVIEW_DIR'))) {
    $path = rtrim($dir, '/').'/'.$asset.'.jpg';
    if (is_file($path) && is_readable($path)) { $stream = fopen($path, 'rb'); }
}
if (!is_resource($stream)) { http_response_code(404); exit; }
session_write_close();
header('Content-Type: image/jpeg');
header('Content-Disposition: inline');
header('Cache-Control: no-store');
fpassthru($stream);
fclose($stream);
