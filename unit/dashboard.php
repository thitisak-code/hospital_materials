<?php
/**
 * ทะเบียนพัสดุประจำหน่วยงาน
 * การเบิกใช้ภายในหน่วยงานและการขอเบิกจากคลังกลาง
 * สแกน QR Code ใบเบิก และการยืม-คืนข้ามแผนก
 * ระบบจัดการวัสดุ โรงพยาบาลมหาสารคาม
 */
require_once __DIR__ . '/../config.php';
checkAuth();
require_once __DIR__.'/../includes/request_security.php';

// ตรวจสอบ unit_id ที่กำลังเปิดดู
if ($_SESSION['role'] === 'super_admin' && isset($_GET['unit_id'])) {
    $current_unit_id = (int)$_GET['unit_id'];
} else {
    $current_unit_id = (int)($_SESSION['unit_id'] ?? 0);
}

if ($current_unit_id === 1 && $_SESSION['role'] === 'super_admin' && !isset($_GET['unit_id'])) {
    header("Location: " . BASE_URL . "/admin/dashboard.php");
    exit;
}

// ดึงข้อมูลหน่วยงานปัจจุบัน
$unit_stmt = $pdo->prepare("SELECT * FROM units WHERE unit_id = ?");
$unit_stmt->execute([$current_unit_id]);
$current_unit = $unit_stmt->fetch();

if (!$current_unit) {
    die("ไม่พบข้อมูลหน่วยงาน");
}

// ดึงหมวดหมู่ทั้งหมด
$categories_stmt = $pdo->query("SELECT * FROM categories ORDER BY category_id ASC");
$categories = $categories_stmt->fetchAll();

// ดึงรายการหน่วยงานอื่น สำหรับขอยืมพัสดุ
$other_units = $pdo->query("SELECT * FROM units WHERE unit_id != {$current_unit_id} AND unit_id != 1 ORDER BY unit_id ASC")->fetchAll();

// ดึงข้อมูลวัสดุทั้งหมด พร้อมสต็อกในหน่วยงานนี้ และสต็อกคลังกลาง
$stocks_stmt = $pdo->prepare("
    SELECT m.*, 
           COALESCE(us.quantity, 0) AS unit_stock,
           COALESCE(central_s.quantity, 0) AS central_stock
    FROM materials m
    LEFT JOIN unit_stocks us ON m.material_id = us.material_id AND us.unit_id = ?
    LEFT JOIN unit_stocks central_s ON m.material_id = central_s.material_id AND central_s.unit_id = 1
    ORDER BY m.material_id ASC
");
$stocks_stmt->execute([$current_unit_id]);
$materials = $stocks_stmt->fetchAll();
require_once __DIR__.'/../includes/material_photo.php';
if (empty($photoUnavailable)) markMaterialPhotos($pdo,$materials);


// สถิติห้องพัสดุ
$total_types = count($materials);
$low_stock_count = $empty_count = 0;
foreach ($materials as $m) {
    if ((int)$m['unit_stock'] <= 0) {
        $empty_count++;
    } elseif ((int)$m['unit_stock'] <= (int)$m['min_stock']) {
        $low_stock_count++;
    }
}

// ดึงประวัติใบขอเบิกพัสดุของหน่วยงานนี้ (Requisitions)
$my_reqs_stmt = $pdo->prepare("
    SELECT r.*, COUNT(ri.item_id) AS total_items, SUM(ri.quantity_requested) AS total_qty_req,
           usr.full_name AS requester_name, u_app.full_name AS approver_name
    FROM requisitions r
    JOIN users usr ON r.user_id = usr.user_id
    LEFT JOIN users u_app ON r.approved_by = u_app.user_id
    LEFT JOIN requisition_items ri ON r.requisition_id = ri.requisition_id
    WHERE r.unit_id = ?
    GROUP BY r.requisition_id
    ORDER BY r.requisition_id DESC
");
$my_reqs_stmt->execute([$current_unit_id]);
$my_requisitions = $my_reqs_stmt->fetchAll();

// แยกรายการใบขอเบิกของหน่วย: รอคลังกลางจ่าย, อนุมัติแล้ว, ไม่อนุมัติ (ไม่รวมกัน)
$my_pending_reqs   = [];
$my_completed_reqs = [];
$my_rejected_reqs  = [];
foreach ($my_requisitions as $mr) {
    if ($mr['status'] === 'pending') {
        $my_pending_reqs[] = $mr;
    } elseif ($mr['status'] === 'completed' || $mr['status'] === 'approved') {
        $my_completed_reqs[] = $mr;
    } else {
        $my_rejected_reqs[] = $mr;
    }
}

// ดึงประวัติการนำพัสดุออกจากห้องไปใช้งาน (Unit Usages)
require_once __DIR__.'/../includes/usage_service.php';
require_once __DIR__.'/../includes/usage_history_data.php';
usageSchema($pdo);
$my_usages=[];
foreach (historyPage($pdo,(int)$current_unit_id,false,[],30)['rows'] as $usageLine) {
    $my_usages[$usageLine['doc_ref']][]=$usageLine;
}

// รายการยืม-คืนของหน่วยนี้
require_once __DIR__.'/../includes/borrow_availability.php';
$borrowEnabled = borrowAvailable($pdo);
if ($borrowEnabled) {
$my_borrows_stmt = $pdo->prepare("
    SELECT b.*, m.material_code, m.material_name, m.unit_unit, u_l.unit_name AS lender_name
    FROM item_borrows b
    JOIN materials m ON b.material_id = m.material_id
    JOIN units u_l ON b.lender_unit_id = u_l.unit_id
    WHERE b.borrower_unit_id = ?
    ORDER BY b.borrow_id DESC
");
$my_borrows_stmt->execute([$current_unit_id]);
$my_borrows = $my_borrows_stmt->fetchAll();
}

$req_enabled = getSetting('requisition_enabled', '1') === '1';
$closed_reason = getSetting('requisition_closed_reason', 'ระบบปิดรับการเบิกพัสดุชั่วคราวเพื่อตรวจนับสต็อกประจำงวด');
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>คลังพัสดุประจำหน่วยงาน | <?= h($current_unit['unit_name']) ?></title>
    <!-- Fonts -->
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --mhk-primary: #0f766e;
            --mhk-primary-dark: #115e59;
            --mhk-primary-light: #ccfbf1;
        }
        body {
            font-family: 'Sarabun', sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
        }
        h1, h2, h3, h4, h5, .nav-link, .btn {
            font-family: 'Prompt', sans-serif;
        }
        /* Floating Buttons (Desktop) */
        .floating-cart-btn {
            position: fixed;
            bottom: 25px;
            right: 25px;
            z-index: 1050;
            border-radius: 50px;
            padding: 14px 24px;
            box-shadow: 0 8px 24px rgba(15, 118, 110, 0.35);
            display: none;
            animation: bounceIn 0.3s ease;
        }
        .floating-use-btn {
            position: fixed;
            bottom: 25px;
            left: 25px;
            z-index: 1050;
            border-radius: 50px;
            padding: 14px 24px;
            box-shadow: 0 8px 24px rgba(220, 38, 38, 0.35);
            display: none;
            animation: bounceIn 0.3s ease;
        }
        @keyframes bounceIn {
            0% { transform: scale(0.8); opacity: 0; }
            100% { transform: scale(1); opacity: 1; }
        }
        .nav-tabs .nav-link.active {
            color: var(--mhk-primary);
            border-bottom: 3px solid var(--mhk-primary);
            font-weight: 600;
        }

        /* Mobile Bottom Navigation Bar (สำหรับโทรศัพท์มือถือ) */
        .mobile-bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 64px;
            background: #ffffff;
            border-top: 1px solid #e2e8f0;
            box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.08);
            z-index: 1040;
            display: none;
            justify-content: space-around;
            align-items: center;
            padding: 0 4px;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .bottom-nav-item {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #64748b;
            font-size: 0.72rem;
            font-weight: 500;
            padding: 6px 2px;
            position: relative;
            background: none;
            border: none;
            outline: none;
            transition: color 0.15s ease;
        }
        .bottom-nav-item:hover, .bottom-nav-item:active, .bottom-nav-item.active {
            color: var(--mhk-primary);
        }
        .bottom-nav-item i {
            font-size: 1.25rem;
            margin-bottom: 2px;
        }
        .bottom-nav-badge {
            position: absolute;
            top: 2px;
            right: 18%;
            background: #ef4444;
            color: #ffffff;
            font-size: 0.65rem;
            font-weight: 700;
            border-radius: 10px;
            padding: 1px 5px;
            min-width: 16px;
            text-align: center;
            line-height: 1.2;
            box-shadow: 0 2px 5px rgba(239, 68, 68, 0.35);
        }
        .bottom-nav-scan-btn {
            position: relative;
            top: -12px;
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: #ffffff !important;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 18px rgba(245, 158, 11, 0.45);
            border: 3px solid #ffffff;
            transition: transform 0.15s ease;
            text-decoration: none;
        }
        .bottom-nav-scan-btn:active {
            transform: scale(0.92);
        }
        .bottom-nav-scan-btn i {
            font-size: 1.45rem;
            margin-bottom: 0;
        }

        /* Responsive Breakpoints สำหรับมือถือ */
        @media (max-width: 991px) {
            .mobile-bottom-nav {
                display: flex !important;
            }
            body {
                padding-bottom: 78px !important;
            }
            .floating-cart-btn, .floating-use-btn {
                display: none !important;
            }
        }
    </style>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/app.css?v=20261102">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/unit-stock.css?v=2">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/usage-cart.css?v=1">
<script defer src="<?= BASE_URL ?>/assets/unit-stock.js?v=2"></script>
<script src="<?= BASE_URL ?>/assets/app.js?v=20261102" defer></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
<style>
#requisitionCartModal table{width:100%;min-width:0;table-layout:fixed}
#requisitionCartModal td,#requisitionCartModal th,#requisitionCartModal .badge,#requisitionCartModal .input-group-text{white-space:normal;overflow-wrap:anywhere;min-width:0}
#requisitionCartModal .input-group-text{max-width:50%}
@media(max-width:991px){
#requisitionCartModal .table-responsive{overflow:visible}
#requisitionCartModal table,#cartItemsTableBody{display:block;border:0;margin:0}
#requisitionCartModal thead{display:none}
#cartItemsTableBody tr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) 40px;align-items:center;gap:8px;padding:12px;border:1px solid #d6e6e5;border-radius:14px;margin-bottom:10px}
#cartItemsTableBody tr td{display:block;padding:0;border:0;text-align:left!important;box-shadow:none}
#cartItemsTableBody td:first-child{grid-column:1/3}
#cartItemsTableBody td:last-child{grid-area:1/3}
#cartItemsTableBody td:nth-child(3){grid-column:2/4}
#cartItemsTableBody td:nth-child(2):before,#cartItemsTableBody td:nth-child(3):before{display:block;font-size:13px;font-weight:500;color:#496377;margin-bottom:4px;content:"คลังกลางมี"}
#cartItemsTableBody td:nth-child(3):before{content:"จำนวนที่ขอเบิก"}
#cartItemsTableBody input,#cartItemsTableBody button{min-height:42px}
}
</style>
</head>
<body>

<?php renderLoadingScreen(); ?>

<!-- Navbar (Top Header) -->
<?php require __DIR__ . '/../includes/navigation.php'; ?>

<!-- Mobile Bottom Navigation Bar (เมนูด้านล่างสำหรับโทรศัพท์มือถือ) -->
<nav class="mobile-bottom-nav d-lg-none">
    <!-- 1. พัสดุประจำหน่วย -->
    <a href="#materialsSection" class="bottom-nav-item active">
        <?= uiIcon('box') ?>
        <span>ทะเบียน</span>
    </a>

    <!-- 2. เบิกใช้ในหน่วยงาน -->
    <button type="button" class="bottom-nav-item text-primary" data-bs-toggle="modal" data-bs-target="#multiUseModal">
        <span id="mobileBottomUseBadge" class="bottom-nav-badge d-none">0</span>
        <?= uiIcon('refill') ?>
        <span>ตะกร้า</span>
    </button>

    <!-- 3. สแกน QR ด่วน (ปุ่มลอยตรงกลาง) -->
    <a href="<?= BASE_URL ?>/unit/scan.php<?= h($navUnitQuery) ?>" class="bottom-nav-scan-btn shadow" title="สแกน QR Code">
        <?= uiIcon('qr') ?>
    </a>

    <!-- 4. ใบขอเบิกคลังกลาง -->
    <button type="button" class="bottom-nav-item text-success" onclick="openCartModal()">
        <span id="mobileBottomReqBadge" class="bottom-nav-badge d-none">0</span>
        <?= uiIcon('cart') ?>
        <span>ใบขอเบิก</span>
    </button>

    <!-- 5. เมนู / ประวัติ -->
    <button type="button" class="bottom-nav-item" data-bs-toggle="offcanvas" data-bs-target="#unitMobileMenu">
        <?= uiIcon('menu') ?>
        <span>เมนู</span>
    </button>
</nav>

<div class="container-fluid px-lg-4 py-4">

    <!-- Flash Message -->
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show border-0 rounded-4 shadow-sm mb-4" role="alert">
            <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> me-2"></i>
            <?= h($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ประกาศปิดรับเบิกพัสดุชั่วคราว (ถ้า Super Admin ตั้งค่าปิดไว้) -->
    <?php if (!$req_enabled): ?>
        <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-4 d-flex align-items-center gap-3 p-3">
            <div class="p-3 bg-warning bg-opacity-25 text-dark rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                <i class="fa-solid fa-triangle-exclamation fa-xl"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-1 text-dark">ประกาศ: คลังกลางปิดรับใบขอเบิกพัสดุชั่วคราว</h5>
                <p class="mb-0 text-dark small"><?= nl2br(h($closed_reason)) ?></p>
            </div>
        </div>
    <?php endif; ?>

    <header class="unit-heading">
        <div>
            <div class="unit-context">คลังพัสดุประจำหน่วยงาน <span><?= h($current_unit['unit_code']) ?></span></div>
            <h1><?= h($current_unit['unit_name']) ?></h1>
            <div class="unit-contact">
                <?php if (!empty($current_unit['location'])): ?><span><i class="fa-solid fa-location-dot"></i> <?= h($current_unit['location']) ?></span><?php endif ?>
                <?php if (!empty($current_unit['phone'])): ?><span><i class="fa-solid fa-phone"></i> <?= h($current_unit['phone']) ?></span><?php endif ?>
            </div>
        </div>
        <div class="unit-tools">
            <a href="<?= BASE_URL ?>/unit/scan.php<?= h($navUnitQuery) ?>"><i class="fa-solid fa-qrcode"></i> สแกนรหัส</a>
            <button type="button" data-bs-toggle="modal" data-bs-target="#multiUseModal"><i class="fa-solid fa-clipboard-list"></i> ตะกร้าเบิกใช้ <b id="multiUseCountBadge">0</b></button>
            <button type="button" class="unit-primary" onclick="openCartModal()"><i class="fa-solid fa-file-invoice"></i> ใบขอเบิกคลังกลาง <b id="cartCountBadge">0</b></button>
        </div>
    </header>
    <div class="unit-metrics" role="group" aria-label="กรองตามสถานะคงคลัง">
        <?php foreach ([
            'all'=>['พัสดุทั้งหมด',$total_types,'M3 7l9-5 9 5v10l-9 5-9-5z M3 7l9 5 9-5 M12 12v10 M7.5 4.5l9 5'],
            'normal'=>['สูงกว่าเกณฑ์ขั้นต่ำ',$total_types-$low_stock_count-$empty_count,'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0 M7.5 12l3 3 6-6'],
            'low'=>['ถึงหรือต่ำกว่าเกณฑ์',$low_stock_count,'M10.3 4a2 2 0 0 1 3.4 0l8.1 14a2 2 0 0 1-1.7 3H3.9a2 2 0 0 1-1.7-3z M12 9v5 M12 17v.1'],
            'out'=>['หมดคลัง',$empty_count,'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0 M8 12h8']
        ] as $key=>[$label,$number,$icon]): ?>
        <button type="button" data-state="<?= $key ?>" aria-pressed="<?= $key==='all'?'true':'false' ?>">
            <i aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $icon ?>"/></svg></i>
            <span><?= $label ?><strong><?= number_format($number) ?> <small>รายการ</small></strong></span>
        </button>
        <?php endforeach ?>
    </div>

    <div id="useFeedback" role="status" hidden></div>
    <section id="materialsSection" aria-labelledby="registerTitle">
        <div class="register-head">
            <h2 id="registerTitle">ทะเบียนพัสดุคงคลัง</h2>
            <a href="#requisitions_tab" id="pendingLink"><i class="fa-regular fa-clock"></i> ใบขอเบิกรอจ่าย <?= count($my_pending_reqs) ?> ฉบับ <i class="fa-solid fa-angle-right"></i></a>
        </div>
        <div class="register-filters">
            <label class="register-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input id="cardSearchInput" type="search" class="form-control" aria-label="ค้นหาชื่อ รหัสพัสดุ หรือบาร์โค้ด" placeholder="ค้นหาชื่อ รหัส หรือบาร์โค้ด">
            </label>
            <select id="cardCategoryFilter" class="form-select" aria-label="หมวดหมู่พัสดุ">
                <option value="">ทุกหมวดหมู่</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= h($cat['category_name']) ?>"><?= h($cat['category_name']) ?></option>
                <?php endforeach ?>
            </select>
            <select id="registerOrder" class="form-select" aria-label="เรียงลำดับพัสดุ">
                <option value="code">เรียงตามรหัส</option>
                <option value="name">เรียงตามชื่อ</option>
                <option value="qty">คงเหลือน้อยก่อน</option>
                <option value="desc">คงเหลือมากก่อน</option>
            </select>
            <button type="button" id="clearRegister">ล้างตัวกรอง</button>
        </div>
        <table class="stock-register" aria-labelledby="registerTitle">
            <thead><tr>
                <th scope="col">รหัสพัสดุ</th><th scope="col">ชื่อพัสดุ / หมวดหมู่</th>
                <th scope="col">คงเหลือในหน่วย</th><th scope="col">ขั้นต่ำ</th><th scope="col">คลังกลาง</th>
                <th scope="col">สถานะ</th><th scope="col">การดำเนินการ</th>
            </tr></thead>
            <tbody id="materialsGrid">
            <?php foreach ($materials as $m):
                $qty=(int)$m['unit_stock'];
                $min=(int)$m['min_stock'];
                $central=(int)$m['central_stock'];
                $state=$qty<=0?'out':($qty<=$min?'low':'normal');
                $status=['out'=>'หมดคลัง','low'=>$qty===$min?'ถึงขั้นต่ำ':'ต่ำกว่าขั้นต่ำ','normal'=>'ปกติ'][$state];
            ?>
                <tr data-id="<?= (int)$m['material_id'] ?>" data-state="<?= $state ?>" data-qty="<?= $qty ?>"
                    data-name="<?= h($m['material_name']) ?>" data-code="<?= h($m['material_code']) ?>"
                    data-category="<?= h($m['category']) ?>" data-barcode="<?= h($m['barcode']??'') ?>"
                    data-unit="<?= h($m['unit_unit']) ?>" data-central="<?= $central ?>" data-lot="<?= h($m['lot_no']??'') ?>" data-expiry="<?= h($m['exp_date']??'') ?>">
                    <td class="stock-code"><?= h($m['material_code']) ?></td>
                    <th scope="row"><?php photoThumb($m) ?><?= h($m['material_name']) ?><small><?= h($m['category']) ?></small></th>
                    <td class="stock-qty"><span>คงเหลือ</span><b><?= number_format($qty) ?></b> <?= h($m['unit_unit']) ?></td>
                    <td class="stock-min"><span>ขั้นต่ำ</span><?= number_format($min) ?></td>
                    <td class="stock-central"><span>คลังกลาง</span><?= number_format($central) ?></td>
                    <td class="stock-status"><span><?= $status ?></span></td>
                    <td class="stock-controls">
                        <div class="stock-actions">
                            <button type="button" data-task="use" <?= $qty<=0?'disabled':'' ?>>เบิกใช้</button>
                            <button type="button" data-task="request" <?= $req_enabled?'':'disabled' ?>><?= $req_enabled?'ขอเบิกคลังกลาง':'ปิดรับใบเบิก' ?></button>
                            <div class="dropdown">
                                <button type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="ตัวเลือกเพิ่มเติมสำหรับ <?= h($m['material_name']) ?>" title="ตัวเลือกเพิ่มเติม"><span aria-hidden="true">•••</span></button>
                                <div class="dropdown-menu dropdown-menu-end">
                                    <button type="button" class="dropdown-item" data-task="history"><i class="fa-solid fa-clock-rotate-left"></i> ประวัติรับ–จ่าย</button>
                                    <button type="button" class="dropdown-item" data-task="borrow" <?= $borrowEnabled?'':'disabled title="'.h(BORROW_UNAVAILABLE).'"' ?>><i class="fa-solid fa-handshake"></i> ขอยืมจากหน่วยอื่น<?= $borrowEnabled?'':' (หยุดชั่วคราว)' ?></button>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <div id="stockEmpty" hidden>ไม่พบพัสดุที่ตรงกับเงื่อนไข</div>
        <footer class="register-footer">
            <span id="stockResults" role="status"></span>
            <div>
                <select id="pageSize" aria-label="จำนวนรายการต่อหน้า">
                    <?php foreach ([10,25,50,100] as $size): ?><option value="<?= $size ?>"><?= $size ?> รายการ</option><?php endforeach ?>
                </select>
                <button type="button" id="stockPrev" aria-label="หน้าก่อนหน้า">‹</button>
                <span id="stockPage"></span>
                <button type="button" id="stockNext" aria-label="หน้าถัดไป">›</button>
            </div>
        </footer>
    </section>


<!-- Section: Tabs for Requisitions History, Usages Log, and Inter-unit Borrows -->
    <div class="card p-4 bg-white" id="history_tabs">
        <h2 class="stock-history-title">ประวัติการดำเนินงาน</h2>
        <ul class="nav nav-tabs mb-4" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#requisitions_tab" type="button">
                    <i class="fa-solid fa-file-invoice me-1 text-primary"></i> ใบขอเบิกคลังกลาง (<?= count($my_requisitions) ?>)
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#usages_tab" type="button">
                    <i class="fa-solid fa-clipboard-check me-1 text-success"></i> ประวัติการเบิกใช้ (<?= count($my_usages) ?>)
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#borrow_tabs" type="button">
                    <i class="fa-solid fa-handshake me-1 text-warning"></i> ประวัติยืมจากหน่วยอื่น (<?= $borrowEnabled ? count($my_borrows) : 'หยุดชั่วคราว' ?>)
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <!-- Tab 1: Requisitions History (แยกสถานะ จ่ายแล้ว กับ ยังไม่จ่าย ออกจากกัน) -->
            <div class="tab-pane fade show active" id="requisitions_tab">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark">ใบขอเบิกพัสดุจากคลังกลาง</h5>
                        <p class="text-muted small mb-0">ตรวจสอบสถานะและพิมพ์ใบขอเบิกตามเลขที่เอกสาร</p>
                    </div>
                    <button class="btn btn-sm btn-success rounded-3 shadow-sm" onclick="openCartModal()">
                        <i class="fa-solid fa-plus me-1"></i> สร้างใบขอเบิก
                    </button>
                </div>

                <!-- Sub-nav Tabs แยกสถานะ -->
                <ul class="nav nav-pills mb-3 border-bottom pb-2 gap-2" id="unitReqSubTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active rounded-pill px-3 py-1 fw-semibold small" id="unit-pending-btn" data-bs-toggle="pill" data-bs-target="#unit-sub-pending" type="button">
                            <i class="fa-solid fa-clock text-warning me-1"></i> รอจ่ายพัสดุ
                            <span class="badge bg-warning text-dark rounded-pill ms-1"><?= count($my_pending_reqs) ?></span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill px-3 py-1 fw-semibold small" id="unit-completed-btn" data-bs-toggle="pill" data-bs-target="#unit-sub-completed" type="button">
                            <i class="fa-solid fa-circle-check text-success me-1"></i> อนุมัติแล้ว
                            <span class="badge bg-success rounded-pill ms-1"><?= count($my_completed_reqs) ?></span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill px-3 py-1 fw-semibold small" id="unit-rejected-btn" data-bs-toggle="pill" data-bs-target="#unit-sub-rejected" type="button">
                            <i class="fa-solid fa-ban text-danger me-1"></i> ไม่อนุมัติ
                            <span class="badge bg-danger rounded-pill ms-1"><?= count($my_rejected_reqs) ?></span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="unitReqSubTabsContent">
                    <!-- Sub 1: รอจ่ายพัสดุ -->
                    <div class="tab-pane fade show active" id="unit-sub-pending">
                        <?php if (empty($my_pending_reqs)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="fa-solid fa-circle-check fa-2x text-success opacity-50 mb-2"></i>
                                <p class="mb-0">ไม่มีใบขอเบิกที่ค้างรอคลังกลางจ่าย</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 140px;">เลขที่ใบเบิก</th>
                                            <th>วันที่ส่งขอ</th>
                                            <th>ผู้ทำรายการ</th>
                                            <th class="text-center">จำนวนรายการ</th>
                                            <th class="text-center">จำนวนรวม</th>
                                            <th class="text-center">สถานะ</th>
                                            <th class="text-center" style="width: 200px;">การดำเนินการ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($my_pending_reqs as $mr): ?>
                                            <tr>
                                                <td><span class="badge bg-dark font-monospace fs-6"><?= h($mr['requisition_no']) ?></span></td>
                                                <td><small><?= thaiDate($mr['request_date']) ?></small></td>
                                                <td><small class="text-muted"><?= h($mr['requester_name']) ?></small></td>
                                                <td class="text-center fw-bold"><?= number_format($mr['total_items']) ?> รายการ</td>
                                                <td class="text-center fw-bold text-teal" style="color: var(--mhk-primary);"><?= number_format($mr['total_qty_req']) ?></td>
                                                <td class="text-center"><span class="badge bg-warning text-dark"><i class="fa-solid fa-clock me-1"></i> รอคลังกลางจ่าย</span></td>
                                                <td class="text-center">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-dark" onclick="openReqQr('<?= h($mr['requisition_no']) ?>')" title="แสดง QR Code นำไปให้คลังสแกนจ่าย">
                                                            <i class="fa-solid fa-qrcode me-1"></i> QR
                                                        </button>
                                                        <a href="<?= BASE_URL ?>/report_pdf.php?type=requisition&req_id=<?= $mr['requisition_id'] ?>" target="_blank" class="btn btn-outline-danger" title="พิมพ์ใบเบิก (PDF)">
                                                            <i class="fa-solid fa-file-pdf me-1"></i> พิมพ์
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Sub 2: อนุมัติแล้ว -->
                    <div class="tab-pane fade" id="unit-sub-completed">
                        <?php if (empty($my_completed_reqs)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="fa-regular fa-folder-open fa-2x text-secondary opacity-50 mb-2"></i>
                                <p class="mb-0">ยังไม่มีใบขอเบิกที่อนุมัติแล้ว</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 140px;">เลขที่ใบเบิก</th>
                                            <th>วันที่เบิกขอ</th>
                                            <th>ผู้อนุมัติจ่าย / วันที่ได้รับ</th>
                                            <th class="text-center">จำนวนรายการ</th>
                                            <th class="text-center">จำนวนรวม</th>
                                            <th class="text-center">สถานะ</th>
                                            <th class="text-center" style="width: 160px;">การดำเนินการ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($my_completed_reqs as $mr): ?>
                                            <tr>
                                                <td><span class="badge bg-secondary font-monospace fs-6"><?= h($mr['requisition_no']) ?></span></td>
                                                <td><small><?= thaiDate($mr['request_date']) ?></small></td>
                                                <td>
                                                    <div class="fw-semibold text-dark"><i class="fa-solid fa-user-check me-1 text-success"></i> <?= h($mr['approver_name'] ?? 'คลังกลาง') ?></div>
                                                    <small class="text-muted"><?= thaiDate($mr['approved_date'] ?? $mr['request_date']) ?></small>
                                                </td>
                                                <td class="text-center fw-bold"><?= number_format($mr['total_items']) ?> รายการ</td>
                                                <td class="text-center fw-bold text-success"><?= number_format($mr['total_qty_req']) ?></td>
                                                <td class="text-center"><span class="badge bg-success"><i class="fa-solid fa-circle-check me-1"></i> อนุมัติแล้ว</span></td>
                                                <td class="text-center">
                                                    <a href="<?= BASE_URL ?>/report_pdf.php?type=requisition&req_id=<?= $mr['requisition_id'] ?>" target="_blank" class="btn btn-sm btn-outline-danger" title="พิมพ์ใบเบิก (PDF)">
                                                        <i class="fa-solid fa-file-pdf me-1"></i> พิมพ์ใบเบิก
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Sub 3: ไม่อนุมัติ -->
                    <div class="tab-pane fade" id="unit-sub-rejected">
                        <?php if (empty($my_rejected_reqs)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="fa-regular fa-circle-check fa-2x text-secondary opacity-50 mb-2"></i>
                                <p class="mb-0">ไม่มีรายการใบเบิกที่ถูกไม่อนุมัติ</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 140px;">เลขที่ใบเบิก</th>
                                            <th>วันที่ส่งขอ</th>
                                            <th>ผู้ทำรายการ</th>
                                            <th class="text-center">จำนวนรายการ</th>
                                            <th class="text-center">สถานะ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($my_rejected_reqs as $mr): ?>
                                            <tr>
                                                <td><span class="badge bg-dark font-monospace fs-6"><?= h($mr['requisition_no']) ?></span></td>
                                                <td><small><?= thaiDate($mr['request_date']) ?></small></td>
                                                <td><small class="text-muted"><?= h($mr['requester_name']) ?></small></td>
                                                <td class="text-center fw-bold"><?= number_format($mr['total_items']) ?> รายการ</td>
                                                <td class="text-center"><span class="badge bg-danger"><i class="fa-solid fa-ban me-1"></i> ไม่อนุมัติ</span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Usages Log -->
            <div class="tab-pane fade" id="usages_tab">
                <a class="btn btn-success mb-3" href="usage_history.php?unit_id=<?= $current_unit_id ?>">ประวัติทั้งหมด / คืนพัสดุ / ยกเลิก</a>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0 text-dark">ประวัติการเบิกใช้พัสดุ 30 ใบล่าสุด</h5>
                </div>

                <?php if (empty($my_usages)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fa-solid fa-notes-medical fa-3x mb-2 text-secondary opacity-50"></i>
                        <p>ยังไม่มีบันทึกการนำพัสดุออกไปใช้งาน</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($my_usages as $ref=>$lines): $first=$lines[0]; ?>
                    <div class="border rounded-3 p-3 mb-2 bg-white" style="overflow-wrap:anywhere">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <strong class="text-success"><?= h($ref) ?></strong>
                            <?php if ($first['tags']): ?><span class="text-secondary"><?= h($first['tags']) ?></span><?php endif ?>
                            <a class="btn btn-sm btn-success ms-auto" target="_blank" rel="noopener" href="usage_pdf.php?unit_id=<?= (int)$current_unit_id ?>&amp;id=<?= (int)$first['usage_id'] ?>">PDF ทั้งใบ</a>
                        </div>
                        <small><?= h(thaiDate($first['used_at'])) ?> · <?= h($first['used_by']) ?> · <?= h($first['patient_or_purpose']??'') ?></small>
                        <details class="mt-2"><summary>พัสดุ <?= count($lines) ?> รายการ · <?= h($first['material_name']) ?><?= count($lines)>1?' และอื่น ๆ':'' ?></summary>
                        <?php foreach ($lines as $u): ?>
                            <div class="d-flex justify-content-between gap-2 border-top py-2">
                                <span><?= h($u['material_code'].' · '.$u['material_name']) ?></span>
                                <strong><?= (int)$u['quantity'] ?> <?= h($u['unit_unit']) ?><?= $u['returned_quantity']?' (คืน/ยกเลิก '.(int)$u['returned_quantity'].')':'' ?></strong>
                            </div>
                        <?php endforeach ?>
                        </details>
                    </div>
                    <?php endforeach ?>
                <?php endif; ?>
            </div>

            <!-- Tab 3: Inter-unit Borrows -->
            <div class="tab-pane fade" id="borrow_tabs">
                <?php if (!$borrowEnabled): ?>
                <div class="alert alert-warning" role="alert"><?= h(BORROW_UNAVAILABLE) ?></div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>รหัสยืม</th>
                                <th>พัสดุ</th>
                                <th>หน่วยงานผู้ให้ยืม</th>
                                <th class="text-center">จำนวน</th>
                                <th>วันที่ยืม</th>
                                <th class="text-center">สถานะ</th>
                                <th class="text-center">การดำเนินการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($my_borrows as $b): ?>
                                <tr>
                                    <td class="font-monospace fw-bold">#BR-<?= str_pad($b['borrow_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                    <td><strong class="text-dark"><?= h($b['material_name']) ?></strong></td>
                                    <td><span class="badge bg-light text-dark border"><?= h($b['lender_name']) ?></span></td>
                                    <td class="text-center fw-bold"><?= number_format($b['quantity']) ?> <?= h($b['unit_unit']) ?></td>
                                    <td><small><?= thaiDate($b['borrow_date']) ?></small></td>
                                    <td class="text-center">
                                        <span class="badge bg-info text-dark"><?= h($b['status']) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($b['status'] === 'approved'): ?>
                                            <form method="POST" action="borrow_action.php" onsubmit="return confirm('ยืนยันส่งคืนพัสดุ?');">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(24)) ?>">
                                                <input type="hidden" name="action" value="return_item">
                                                <input type="hidden" name="borrow_id" value="<?= $b['borrow_id'] ?>">
                                                <input type="hidden" name="current_unit_id" value="<?= $current_unit_id ?>">
                                                <button type="submit" class="btn btn-sm btn-success rounded-3"><i class="fa-solid fa-rotate-left me-1"></i> ส่งคืน</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Floating Cart Button -->
<button class="btn btn-success btn-lg floating-cart-btn" id="floatingCartBtn" onclick="openCartModal()">
    <i class="fa-solid fa-cart-shopping me-2"></i> ใบขอเบิกคลังกลาง (<span id="floatingCartCount">0</span> รายการ)
</button>

<!-- Floating Multi-Use Cart Button -->
<button class="btn btn-primary btn-lg floating-use-btn" id="floatingUseBtn" data-bs-toggle="modal" data-bs-target="#multiUseModal">
    <i class="fa-solid fa-hand-holding-medical me-2"></i> ตะกร้าเบิกใช้ (<span id="floatingUseCount">0</span> รายการ)
</button>

<!-- ==================== MODALS ==================== -->

<!-- Modal: ตะกร้าขอเบิกพัสดุหลายรายการ (Multi-item Requisition Cart Modal) -->
<div class="modal fade" id="requisitionCartModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-teal text-white" style="background-color: var(--mhk-primary);">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-file-circle-plus me-2"></i> ใบขอเบิกพัสดุจากคลังกลาง</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="borrow_action.php">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(24)) ?>">
                <input type="hidden" name="action" value="create_requisition">
                <input type="hidden" name="unit_id" value="<?= $current_unit_id ?>">

                <div class="modal-body p-4">
                    <?php if (!$req_enabled): ?>
                        <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-3 d-flex align-items-center gap-2">
                            <i class="fa-solid fa-lock fa-lg text-warning"></i>
                            <div>
                                <strong>คลังกลางปิดรับใบเบิกชั่วคราว:</strong> <?= h($closed_reason) ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <p class="text-muted small mb-3">
                        หน่วยงาน <strong><?= h($current_unit['unit_name']) ?></strong> · ระบุจำนวนที่ต้องการเบิกในแต่ละรายการ
                    </p>

                    <div class="table-responsive mb-3">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>พัสดุ / เวชภัณฑ์</th>
                                    <th class="text-center" style="width: 130px;">คลังกลางมี</th>
                                    <th class="text-center" style="width: 140px;">จำนวนที่ขอเบิก</th>
                                    <th class="text-center" style="width: 60px;">ลบ</th>
                                </tr>
                            </thead>
                            <tbody id="cartItemsTableBody">
                                <!-- Populated dynamically by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div id="emptyCartNotice" class="text-center py-4 text-muted" style="display: none;">
                        <i class="fa-solid fa-cart-arrow-down fa-3x mb-2 text-secondary opacity-50"></i>
                        <p>ยังไม่มีรายการพัสดุในใบเบิก เลือก <strong>ขอเบิกคลังกลาง</strong> ที่แถวพัสดุที่ต้องการ</p>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">วัตถุประสงค์การเบิก / หมายเหตุ</label>
                        <textarea name="note" class="form-control rounded-3" rows="2" placeholder="เช่น ขอเบิกสำรองใช้ประจำสัปดาห์ หรือรองรับผู้ป่วยฉุกเฉิน"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ปิด</button>
                    <button type="submit" class="btn btn-success rounded-3 px-4 shadow-sm" id="btnSubmitRequisitionOrder" <?= !$req_enabled ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-paper-plane me-1"></i> ยืนยันส่งใบขอเบิกไปยังคลังกลาง
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="multiUseModal" tabindex="-1" aria-labelledby="useCartTitle">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header text-white unit-modal-head">
                <h2 id="useCartTitle" class="modal-title">ตะกร้าเบิกใช้ · <span id="count">0</span> รายการ</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body">
                <strong><?= h($current_unit['unit_name']) ?></strong>
                <p class="text-muted small">ตรวจสอบจำนวนก่อนยืนยัน ระบบจะตัดยอดจากคลังประจำหน่วยเมื่อยืนยันเท่านั้น</p>
                <div id="notice" role="status" hidden></div>
                <?php require __DIR__.'/usage_cart.php'; ?>
                <button type="button" class="btn btn-outline-secondary w-100 mt-2" data-bs-dismiss="modal">เลือกพัสดุเพิ่มเติม</button>
            </div>
        </div>
    </div>
</div>
<!-- Modal: QR Code ใบเบิกพัสดุ -->
<div class="modal fade" id="unitReqQrModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4 text-center">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 pt-0 pb-4">
                <div class="border p-4 rounded-4 bg-light d-inline-block w-100">
                    <h6 class="fw-bold mb-1 text-teal" style="color: var(--mhk-primary);">QR Code ใบขอเบิกพัสดุ</h6>
                    <small class="text-muted mb-3 d-block">แสดงรหัสให้เจ้าหน้าที่คลังกลางสแกนเพื่อตรวจจ่ายพัสดุ</small>
                    <div id="unitReqQrCanvas" class="qr-preview-box mb-3 mx-auto p-2 bg-white rounded-3 shadow-sm d-inline-block"></div>
                    <h4 class="fw-bold text-dark font-monospace" id="unitReqQrNo"></h4>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-center bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ขอยืมจากหน่วยอื่น -->
<div class="modal fade" id="borrowModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-handshake me-2"></i> ขอยืมพัสดุจากหน่วยงานอื่น</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="borrow_action.php">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(24)) ?>">
                <input type="hidden" name="action" value="request_borrow">
                <input type="hidden" name="material_id" id="borrow_material_id">
                <input type="hidden" name="current_unit_id" value="<?= $current_unit_id ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="text-muted small">ชื่อพัสดุที่ต้องการยืม</label>
                        <h5 class="fw-bold text-dark mb-1" id="borrow_material_name"></h5>
                        <div class="badge bg-light text-secondary border font-monospace" id="borrow_material_code"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">เลือกหน่วยงานที่ต้องการขอยืม <span class="text-danger">*</span></label>
                        <select name="lender_unit_id" class="form-select rounded-3" required>
                            <option value="">-- กรุณาเลือกหน่วยงาน --</option>
                            <?php foreach ($other_units as $ou): ?>
                                <option value="<?= $ou['unit_id'] ?>"><?= h($ou['unit_name']) ?> (<?= h($ou['unit_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">จำนวนที่ขอยืม <span class="text-danger">*</span></label>
                            <input type="number" name="quantity" class="form-control rounded-3" value="1" min="1" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">กำหนดส่งคืน</label>
                            <input type="date" name="due_date" class="form-control rounded-3" value="<?= date('Y-m-d', strtotime('+3 days')) ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">หมายเหตุ / ความจำเป็นเร่งด่วน</label>
                        <input type="text" name="note" class="form-control rounded-3" placeholder="เช่น สำรองสำหรับผู้ป่วยฉุกเฉิน">
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">ส่งคำขอยืม</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: ดูประวัติวันและเวลาการนำเข้า-จ่ายออกของห้องนี้ (Unit Material In-Out Movements) -->
<div class="modal fade" id="movementsModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-clock-rotate-left me-2 text-info"></i> ประวัติการรับ–จ่ายพัสดุ · <?= h($current_unit['unit_name']) ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Info Header Box -->
                <div class="p-3 bg-light rounded-4 border mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <span class="badge bg-secondary font-monospace fs-6" id="mov_mat_code"></span>
                            <h4 class="fw-bold text-dark mt-1 mb-1" id="mov_mat_name"></h4>
                            <span class="badge bg-info bg-opacity-10 text-info border" id="mov_mat_cat"></span>
                        </div>
                        <div class="text-end">
                            <span class="text-muted small d-block">ยอดคงเหลือในหน่วยงาน</span>
                            <h3 class="fw-bold text-teal mb-0" id="mov_current_stock" style="color: var(--mhk-primary);"></h3>
                        </div>
                    </div>
                </div>

                <!-- Movements Table -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mb-0" id="modalMovementsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 170px;">วัน-เวลา</th>
                                <th class="text-center" style="width: 130px;">ประเภท</th>
                                <th class="text-center" style="width: 120px;">จำนวน</th>
                                <th class="text-center" style="width: 130px;">คงเหลือในหน่วยงาน</th>
                                <th>อ้างอิง / เอกสาร</th>
                                <th>ผู้ทำรายการ / บันทึก (เช่น HN คนไข้)</th>
                            </tr>
                        </thead>
                        <tbody id="movementsTableBody">
                            <!-- Populated via AJAX -->
                        </tbody>
                    </table>
                </div>

                <div id="movementsLoading" class="text-center py-5">
                    <div class="spinner-border text-teal" style="color: var(--mhk-primary);" role="status"></div>
                    <p class="text-muted mt-2 mb-0">กำลังโหลดข้อมูลประวัติการเข้า-ออก...</p>
                </div>

                <div id="movementsEmpty" class="text-center py-5 d-none">
                    <i class="fa-solid fa-box-open fa-3x text-muted opacity-50 mb-2"></i>
                    <h6 class="fw-bold text-muted">ยังไม่มีประวัติการนำเข้าหรือเบิกใช้ของพัสดุนี้ในหน่วยงาน</h6>
                    <small class="text-muted">เมื่อมีการรับพัสดุเข้าหน่วยงานจากการขอเบิกคลัง หรือมีการเบิกใช้กับผู้ป่วย ระบบจะบันทึกวันและเวลาที่นี่โดยอัตโนมัติ</small>
                </div>
            </div>
            <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary rounded-3 px-4" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    // ==================== REQUISITION CART LOGIC ====================
    function stockText(value) {
        const text = document.createElement("span");
        text.textContent = value ?? "";
        return text.innerHTML;
    }
    let requisitionCart = {};

    function addToRequisitionCart(id, name, code, unit, centralStock) {
        if (!requisitionCart[id]) {
            requisitionCart[id] = { id, name, code, unit, centralStock, qty: 10 };
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                titleText: `เพิ่ม [${name}] ลงใบเบิกแล้ว`,
                showConfirmButton: false,
                timer: 1800
            });
        } else {
            requisitionCart[id].qty += 5;
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'info',
                titleText: `เพิ่มจำนวน [${name}] เป็น ${requisitionCart[id].qty} ${unit}`,
                showConfirmButton: false,
                timer: 1800
            });
        }
        updateCartUi();
    }

    function removeFromCart(id) {
        delete requisitionCart[id];
        updateCartUi();
        renderCartItems();
    }

    function updateCartUi() {
        const count = Object.keys(requisitionCart).length;
        document.getElementById('cartCountBadge').innerText = count;
        document.getElementById('floatingCartCount').innerText = count;

        const floatingBtn = document.getElementById('floatingCartBtn');
        if (count > 0) {
            floatingBtn.style.display = 'block';
        } else {
            floatingBtn.style.display = 'none';
        }

        const mobileBadge = document.getElementById('mobileBottomReqBadge');
        if (mobileBadge) {
            mobileBadge.innerText = count;
            if (count > 0) {
                mobileBadge.classList.remove('d-none');
            } else {
                mobileBadge.classList.add('d-none');
            }
        }
    }

    function renderCartItems() {
        const tbody = document.getElementById('cartItemsTableBody');
        const emptyNotice = document.getElementById('emptyCartNotice');
        const submitBtn = document.getElementById('btnSubmitRequisitionOrder');

        tbody.innerHTML = '';
        const keys = Object.keys(requisitionCart);

        if (keys.length === 0) {
            emptyNotice.style.display = 'block';
            submitBtn.disabled = true;
            return;
        }

        emptyNotice.style.display = 'none';
        submitBtn.disabled = false;

        keys.forEach(id => {
            const item = requisitionCart[id];
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <div class="fw-bold text-dark">${stockText(item.name)}</div>
                    <span class="badge bg-light text-secondary border font-monospace">${stockText(item.code)}</span>
                </td>
                <td class="text-center fw-bold text-success">${item.centralStock} ${stockText(item.unit)}</td>
                <td>
                    <div class="input-group input-group-sm">
                        <input type="number" aria-label="จำนวนที่ขอเบิก" name="items[${item.id}]" class="form-control text-center fw-bold fs-6" 
                               value="${item.qty}" min="1" onchange="requisitionCart[${item.id}].qty = parseInt(this.value) || 1" required>
                        <span class="input-group-text">${stockText(item.unit)}</span>
                    </div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger border-0" aria-label="ลบรายการ" onclick="removeFromCart(${item.id})">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);
        });
    }

    function openCartModal() {
        renderCartItems();
        new bootstrap.Modal(document.getElementById('requisitionCartModal')).show();
    }

    // Modal ขอยืม
    function openBorrowModal(id, name, code) {
        document.getElementById('borrow_material_id').value = id;
        document.getElementById('borrow_material_name').innerText = name;
        document.getElementById('borrow_material_code').innerText = code;
        new bootstrap.Modal(document.getElementById('borrowModal')).show();
    }

    // QR Code ใบเบิก
    function openReqQr(reqNo) {
        document.getElementById('unitReqQrNo').innerText = reqNo;
        const container = document.getElementById('unitReqQrCanvas');
        container.innerHTML = '';
        new QRCode(container, { text: reqNo, width: 180, height: 180, colorDark: "#0f766e", colorLight: "#ffffff" });
        new bootstrap.Modal(document.getElementById('unitReqQrModal')).show();
    }

    // Modal ประวัติการเข้า-ออกของห้องนี้
    function openMovementsModal(id, code, name, category, stock, unit) {
        document.getElementById('mov_mat_code').innerText = code;
        document.getElementById('mov_mat_name').innerText = name;
        document.getElementById('mov_mat_cat').innerText = category;
        document.getElementById('mov_current_stock').innerText = `${stock} ${unit}`;
        
        const tbody = document.getElementById('movementsTableBody');
        tbody.innerHTML = '';
        document.getElementById('movementsLoading').classList.remove('d-none');
        document.getElementById('movementsEmpty').classList.add('d-none');
        document.getElementById('modalMovementsTable').classList.remove('d-none');

        const modal = new bootstrap.Modal(document.getElementById('movementsModal'));
        modal.show();

        fetch(`<?= BASE_URL ?>/api_movements.php?material_id=${id}&unit_id=<?= $current_unit_id ?>`)
            .then(res => res.json())
            .then(data => {
                document.getElementById('movementsLoading').classList.add('d-none');
                if (!data.success || !data.movements || data.movements.length === 0) {
                    document.getElementById('movementsEmpty').classList.remove('d-none');
                    document.getElementById('modalMovementsTable').classList.add('d-none');
                    return;
                }

                const safeUnit = stockText(unit);
                data.movements.forEach(m => {
                    const tr = document.createElement('tr');
                    const isIn = m.movement_type === 'in';
                    const badgeType = isIn 
                        ? '<span class="badge bg-success bg-opacity-10 text-success border border-success"><i class="fa-solid fa-arrow-down-left me-1"></i> รับเข้า (+)</span>'
                        : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger"><i class="fa-solid fa-arrow-up-right me-1"></i> เบิกจ่ายออก (-)</span>';
                    const qtyText = isIn 
                        ? `<span class="fw-bold text-success">+${m.quantity} ${safeUnit}</span>`
                        : `<span class="fw-bold text-danger">-${m.quantity} ${safeUnit}</span>`;
                    const balText = m.balance_after !== null ? `${m.balance_after} ${safeUnit}` : '-';

                    tr.innerHTML = `
                        <td><small class="fw-semibold text-dark">${stockText(m.created_at)}</small></td>
                        <td class="text-center">${badgeType}</td>
                        <td class="text-center">${qtyText}</td>
                        <td class="text-center text-muted fw-semibold">${balText}</td>
                        <td><span class="badge bg-dark font-monospace">${stockText(m.reference_id || m.reference_type)}</span></td>
                        <td>
                            <div class="small text-dark">${stockText(m.description)}</div>
                            <small class="text-muted"><i class="fa-solid fa-user me-1"></i> ${stockText(m.performed_by)}</small>
                        </td>
                    `;
                    tbody.appendChild(tr);
                });
            })
            .catch(err => {
                document.getElementById('movementsLoading').classList.add('d-none');
                document.getElementById('movementsEmpty').classList.remove('d-none');
                document.getElementById('modalMovementsTable').classList.add('d-none');
            });
    }
</script>

<!-- Mobile Drawer Menu (Offcanvas) สำหรับโทรศัพท์ -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="unitMobileMenu" aria-labelledby="unitMobileMenuLabel">
    <div class="offcanvas-header bg-light border-bottom">
        <div class="d-flex align-items-center">
            <span class="rounded-circle p-2 me-2 d-inline-flex align-items-center justify-content-center text-white" style="background-color: var(--mhk-primary); width: 38px; height: 38px;">
                <i class="fa-solid fa-hospital-user"></i>
            </span>
            <div>
                <h6 class="offcanvas-title fw-bold mb-0 text-dark" id="unitMobileMenuLabel"><?= h($current_unit['unit_name']) ?></h6>
                <small class="text-muted"><i class="fa-solid fa-user me-1"></i><?= h(($_SESSION['full_name'] ?? '')) ?> (<?= h($_SESSION['role']) ?>)</small>
            </div>
        </div>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0">
        <div class="list-group list-group-flush">
            <a href="#materialsSection" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center" data-unit-link>
                <i class="fa-solid fa-boxes-stacked me-3 fa-lg" style="color: var(--mhk-primary); width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">ทะเบียนพัสดุคงคลัง</div>
                    <small class="text-muted">ดูรายการวัสดุและสต็อกคงเหลือในหน่วยงาน</small>
                </div>
            </a>
            <a href="<?= BASE_URL ?>/unit/scan.php<?= h($navUnitQuery) ?>" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center">
                <i class="fa-solid fa-qrcode me-3 text-warning fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">สแกนบาร์โค้ด / QR</div>
                    <small class="text-muted">ใช้กล้องมือถือสแกนคิวอาร์โค้ดพัสดุ</small>
                </div>
            </a>
            <a href="#requisitions_tab" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center" data-unit-link>
                <i class="fa-solid fa-file-invoice me-3 text-success fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">ใบขอเบิกคลังกลาง</div>
                    <small class="text-muted">ติดตามสถานะใบขอเบิกพัสดุ</small>
                </div>
            </a>
            <a href="#usages_tab" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center" data-unit-link>
                <i class="fa-solid fa-clipboard-check me-3 text-danger fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">ประวัติการเบิกใช้ในหน่วยงาน</div>
                    <small class="text-muted">บันทึกการนำวัสดุไปใช้งานของหน่วย</small>
                </div>
            </a>
            <a href="#borrow_tabs" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center" data-unit-link>
                <i class="fa-solid fa-handshake me-3 text-info fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">การยืม-คืนระหว่างหน่วย</div>
                    <small class="text-muted">ตรวจสอบสถานะการยืมพัสดุ</small>
                </div>
            </a>
            <a href="<?= BASE_URL ?>/report_pdf.php?type=unit&unit_id=<?= $current_unit_id ?>" target="_blank" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center">
                <i class="fa-solid fa-file-pdf me-3 text-danger fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-dark">พิมพ์รายงานพัสดุประจำหน่วย (PDF)</div>
                    <small class="text-muted">รายงานสรุปคลังวัสดุและยอดเบิกจ่าย</small>
                </div>
            </a>
            <?php if ($_SESSION['role'] === 'super_admin'): ?>
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center bg-light">
                    <i class="fa-solid fa-warehouse me-3 text-primary fa-lg" style="width: 24px;"></i>
                    <div>
                        <div class="fw-semibold text-primary">กลับคลังใหญ่ Super Admin</div>
                        <small class="text-muted">ไปที่แดชบอร์ดหลักของคลังกลาง</small>
                    </div>
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/logout.php" class="list-group-item list-group-item-action py-3 px-3 d-flex align-items-center text-danger">
                <i class="fa-solid fa-arrow-right-from-bracket me-3 text-danger fa-lg" style="width: 24px;"></i>
                <div>
                    <div class="fw-semibold text-danger">ออกจากระบบ</div>
                    <small class="text-muted">สิ้นสุดการทำงานและออกจากระบบ</small>
                </div>
            </a>
        </div>
    </div>
</div>

</body>
</html>
