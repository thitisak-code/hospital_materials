<?php
/**
 * หน้าสแกน QR Code / เบิกวัสดุของหน่วย (QR Scanner & Quick Requisition)
 * ระบบจัดการวัสดุ โรงพยาบาลมหาสารคาม
 */
require_once __DIR__ . '/../config.php';
checkAuth();

require_once __DIR__.'/../includes/usage_service.php';
try { $current_unit_id=usageUnit($_SESSION,$_GET['unit_id']??null); }
catch(RuntimeException $e) { http_response_code(403); exit(h($e->getMessage())); }
if ($_SESSION['role'] === 'super_admin' && isset($_GET['unit_id'])) {
    $current_unit_id = (int)$_GET['unit_id'];
}

// AJAX API Endpoint: ค้นหาข้อมูลพัสดุตามรหัส QR Code แบบ Real-time
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_material') {
    header('Content-Type: application/json; charset=utf-8');
    $code = trim($_GET['code'] ?? '');

    if (empty($code)) {
        echo json_encode(['success' => false, 'message' => 'ไม่ได้รับรหัสพัสดุ']);
        exit;
    }

    // ค้นหาข้อมูลวัสดุ รองรับทั้งรหัสบาร์โค้ด, รหัสพัสดุ, หรือ ID
    $stmt = $pdo->prepare("SELECT * FROM materials WHERE barcode = ? OR material_code = ? OR material_id = ? LIMIT 1");
    $stmt->execute([$code, $code, is_numeric($code) ? (int)$code : 0]);
    $material = $stmt->fetch();

    if (!$material) {
        echo json_encode(['success' => false, 'message' => "ไม่พบข้อมูลพัสดุรหัส [{$code}] ในระบบ"]);
        exit;
    }

    $mat_id = (int)$material['material_id'];

    // สต็อกในหน่วยงานปัจจุบัน
    $unit_stock_stmt = $pdo->prepare("SELECT quantity FROM unit_stocks WHERE unit_id = ? AND material_id = ?");
    $unit_stock_stmt->execute([$current_unit_id, $mat_id]);
    $my_stock = (int)$unit_stock_stmt->fetchColumn();

    // สต็อกในคลังกลาง (Unit ID = 1)
    $central_stock_stmt = $pdo->prepare("SELECT quantity FROM unit_stocks WHERE unit_id = 1 AND material_id = ?");
    $central_stock_stmt->execute([$mat_id]);
    $central_stock = (int)$central_stock_stmt->fetchColumn();

    $other_units = [];
    echo json_encode([
        'success'       => true,
        'material'      => $material,
        'my_stock'      => $my_stock,
        'central_stock' => $central_stock,
        'other_units'   => $other_units
    ]);
    exit;
}

// ข้อมูลหน่วยงานปัจจุบัน
$unit_stmt = $pdo->prepare("SELECT * FROM units WHERE unit_id = ?");
$unit_stmt->execute([$current_unit_id]);
$current_unit = $unit_stmt->fetch();


if (!$current_unit) { http_response_code(404); exit('ไม่พบหน่วยงาน'); }
require __DIR__.'/scan_cart_view.php';
