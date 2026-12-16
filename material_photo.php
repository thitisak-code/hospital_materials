<?php
require_once __DIR__.'/config.php';
checkAuth();
session_write_close();
$q=$pdo->prepare('SELECT photo FROM material_photos WHERE material_id=?');
$q->execute([(int)($_GET['id']??0)]);
$photo=$q->fetchColumn();
if (!$photo) { http_response_code(404); exit; }
header('Cache-Control: private, no-store');
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
echo $photo;
