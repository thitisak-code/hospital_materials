<?php
require_once __DIR__.'/../config.php';
checkAuth();
require_once __DIR__.'/../includes/usage_service.php';
try {
    $current_unit_id=usageUnit($_SESSION,$_GET['unit_id']??null);
} catch (RuntimeException $e) {
    http_response_code(403);
    exit(h($e->getMessage()));
}
$central=false;
require __DIR__.'/../includes/requisitions.php';
