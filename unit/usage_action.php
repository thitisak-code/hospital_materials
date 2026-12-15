<?php
require_once __DIR__.'/../config.php';
checkAuth();
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/usage_service.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); throw new RuntimeException('ใช้การส่งแบบ POST'); }
    verifyFormToken();
    $unit=usageUnit($_SESSION,$_POST['unit_id']??null);
    usageSchema($pdo);
    if (($_POST['action']??'')==='confirm') {
        $items=json_decode($_POST['items']??'',true,512,JSON_THROW_ON_ERROR);
        if(!is_array($items)) throw new RuntimeException('ตะกร้าไม่ถูกต้อง');
        $no=createUsage($pdo,$_SESSION,$unit,$items,(string)($_POST['used_by']??''),(string)($_POST['tags']??''),(string)($_POST['purpose']??''),(string)($_POST['request_key']??''));
        echo json_encode(['success'=>true,'usage_no'=>$no]);
    } else {
        $qty=filter_var($_POST['quantity']??null,FILTER_VALIDATE_INT);
        if($qty===false) throw new RuntimeException('จำนวนไม่ถูกต้อง');
        reverseUsage($pdo,$_SESSION,$unit,(int)($_POST['usage_id']??0),$qty,(string)($_POST['action']??''),(string)($_POST['reason']??''));
        echo json_encode(['success'=>true]);
    }
} catch(Throwable $e) {
    if(http_response_code()<400) http_response_code(422);
    if($e instanceof PDOException) { error_log($e->getMessage()); $message='บันทึกไม่สำเร็จ กรุณาลองใหม่'; } else $message=$e->getMessage();
    echo json_encode(['success'=>false,'message'=>$message]);
}
