<?php
/**
 * หน้าสแกน QR Code / เบิกวัสดุของหน่วย (QR Scanner & Quick Requisition)
 * ระบบจัดการวัสดุ โรงพยาบาลมหาสารคาม
 */
require_once __DIR__ . '/../config.php';
$scanCode=is_string($_GET['code']??null)?trim($_GET['code']):'';
if (!isset($_SESSION['user_id']) && !isset($_GET['ajax']) && $scanCode!=='' && mb_strlen($scanCode)<=100) {
    header('Location: '.BASE_URL.'/login.php?error=unauthorized&scan_code='.rawurlencode($scanCode));
    exit;
}
checkAuth();
header('Cache-Control: private, no-store');

require_once __DIR__.'/../includes/usage_service.php';
if ((warehouseManager() || $_SESSION['role']==='super_admin') && !isset($_GET['unit_id']) && !isset($_GET['ajax'])) {
    $choices=$pdo->query('SELECT unit_id,unit_name,unit_code FROM units WHERE unit_id<>1 ORDER BY unit_name');
    ?>
    <!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>เลือกหน่วยงานเบิกใช้</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/app.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
    <link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
</head><body>
    <?php require __DIR__.'/../includes/navigation.php'; ?>
    <main class="container py-4" style="max-width:760px">
    <section class="card p-4">
    <a class="link-success" href="usage_history.php">← กลับสู่คลังกลาง</a><h1 class="h4 mt-4">เลือกหน่วยงานที่จะเบิกใช้</h1>
    <?php if ($scanCode!==''): ?><p class="text-muted text-break">รหัสพัสดุ <?= h($scanCode) ?></p><?php endif ?>
    <input class="form-control my-3" id="chooseUnit" type="search" placeholder="ค้นหาชื่อหรือรหัสหน่วยงาน" aria-label="ค้นหาหน่วยงาน">
    <div class="list-group">
    <?php foreach ($choices as $choice): ?>
        <a class="list-group-item list-group-item-action py-3" href="?unit_id=<?= (int)$choice['unit_id'] ?>&amp;code=<?= rawurlencode($scanCode) ?>"><?= h($choice['unit_code'].' · '.$choice['unit_name']) ?></a>
    <?php endforeach ?>
    </div><p class="text-muted" id="emptyUnits" hidden>ไม่พบหน่วยงาน</p></section></main>
    <script>
    const choices=[...document.querySelectorAll('main .list-group-item')];
    document.getElementById('chooseUnit').oninput=function(){
        choices.forEach(a=>a.hidden=!a.textContent.toLowerCase().includes(this.value.trim().toLowerCase()));
        document.getElementById('emptyUnits').hidden=choices.some(a=>!a.hidden);
    };
    </script></body></html>
    <?php exit;
}
try { $current_unit_id=usageUnit($_SESSION,$_GET['unit_id']??null); }
catch(RuntimeException $e) { http_response_code(403); exit(h($e->getMessage())); }

// AJAX API Endpoint: ค้นหาข้อมูลพัสดุตามรหัส QR Code แบบ Real-time
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_material') {
    header('Content-Type: application/json; charset=utf-8');
    $code = $scanCode;

    if ($code==='') {
        echo json_encode(['success' => false, 'message' => 'ไม่ได้รับรหัสพัสดุ']);
        exit;
    }

    // ค้นหาข้อมูลวัสดุ รองรับทั้งรหัสบาร์โค้ด, รหัสพัสดุ, หรือ ID
    $stmt = $pdo->prepare("SELECT * FROM materials WHERE barcode = ? OR material_code = ? OR material_id = ?
        ORDER BY CASE WHEN material_code=? THEN 0 WHEN barcode=? THEN 1 ELSE 2 END LIMIT 1");
    $stmt->execute([$code, $code, ctype_digit($code) ? (int)$code : 0,$code,$code]);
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
    $supplyId=(int)hubForUnit($pdo,$current_unit_id)['warehouse_id'];
    $central_stock_stmt = $pdo->prepare('SELECT quantity FROM unit_stocks WHERE unit_id=1 AND material_id=?');
    $central_stock_stmt->execute([$mat_id]);
    $central_stock = (int)$central_stock_stmt->fetchColumn();

    $other_units = [];
    echo json_encode([
        'success'       => true,
        'material'      => $material,
        'my_stock'      => $my_stock,
        'today'         => date('Y-m-d'),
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
