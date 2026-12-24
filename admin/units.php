<?php
/**
 * จัดการหน่วยงาน/แผนกในโรงพยาบาล (Units Management)
 * สำหรับ Super Admin โรงพยาบาลมหาสารคาม
 */
require_once __DIR__ . '/../config.php';
hubRequireManager();
require_once __DIR__.'/../includes/request_security.php';
$scope=hubScope();

if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        verifyFormToken();
        $action=$_POST['action']??'';
        $uid=(int)($_POST['unit_id']??0);
        $pdo->beginTransaction();
        if($action!=='add_unit'){
            if($uid<=1)throw new DomainException('กรุณาเลือกหน่วยงานย่อย');
            $owner=hubForUnit($pdo,$uid,true);
            if($scope && (int)$owner['warehouse_id']!==$scope)throw new DomainException('หน่วยงานอยู่นอกสังกัด');
        }
        if($action==='delete_unit'){
            foreach(['users','unit_stocks','requisitions','unit_usages','stock_movements'] as $table){
                if(hubQuery($pdo,"SELECT 1 FROM $table WHERE unit_id=? LIMIT 1",[$uid])->fetchColumn())throw new DomainException('หน่วยงานมีผู้ใช้ สต็อก หรือประวัติ จึงไม่สามารถลบได้');
            }
            hubQuery($pdo,'DELETE FROM units WHERE unit_id=?',[$uid]);
        }elseif(in_array($action,['add_unit','edit_unit'],true)){
            $fields=array_map(fn($k)=>trim($_POST[$k]??''),['unit_code','unit_name','phone','location']);
            $fields[0]=strtoupper($fields[0]);
            if(!$fields[0]||!$fields[1])throw new DomainException('กรุณาระบุรหัสและชื่อหน่วย');
            if($action==='add_unit'){
                $dest=$scope?:(int)($_POST['warehouse_id']??0);
                if(!hubLock($pdo,$dest)['active'])throw new DomainException('คลังปิดใช้งาน');
                hubQuery($pdo,'INSERT INTO units(unit_code,unit_name,phone,location) VALUES(?,?,?,?)',$fields);
                $uid=(int)$pdo->lastInsertId();
                hubQuery($pdo,'INSERT INTO hm_warehouse_units(unit_id,warehouse_id) VALUES(?,?)',[$uid,$dest]);
            }else hubQuery($pdo,'UPDATE units SET unit_code=?,unit_name=?,phone=?,location=? WHERE unit_id=?',[...$fields,$uid]);
        }else throw new DomainException('คำสั่งไม่ถูกต้อง');
        hubAudit($pdo,$action,"หน่วย #$uid");
        $pdo->commit();
        setFlash('success','บันทึกข้อมูลหน่วยงานแล้ว');
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        setFlash('danger',$e instanceof DomainException?$e->getMessage():'บันทึกไม่ได้ กรุณาตรวจสอบรหัสซ้ำหรือข้อมูลที่เกี่ยวข้อง');
    }
    header('Location: units.php',true,303);exit;
}
$choices=hubQuery($pdo,'SELECT warehouse_id,name FROM hm_warehouses WHERE active=1 AND (?=0 OR warehouse_id=?) ORDER BY name',[$scope,$scope])->fetchAll();
$units_stmt = $pdo->query("
    SELECT u.*,wh.name warehouse_name, 
           (SELECT COUNT(*) FROM users usr WHERE usr.unit_id = u.unit_id) AS user_count,
           (SELECT COUNT(*) FROM unit_stocks us WHERE us.unit_id = u.unit_id AND us.quantity > 0) AS active_stock_types
    FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id JOIN hm_warehouses wh ON wh.warehouse_id=COALESCE(a.warehouse_id,1)
    WHERE $scope=0 OR (u.unit_id>1 AND COALESCE(a.warehouse_id,1)=$scope)
    ORDER BY u.unit_id ASC
");
$units = $units_stmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการหน่วยงาน/แผนก | <?= hubScope()?'ผู้ดูแลคลัง':'Super Admin' ?> <?= h(getSetting('hospital_name','โรงพยาบาล')) ?></title>
    <!-- Fonts -->
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --mhk-primary: #00796b;
            --mhk-primary-dark: #004d40;
        }
        body {
            font-family: 'Sarabun', sans-serif;
            background-color: #f4f7f6;
        }
        h1, h2, h3, h4, h5, .nav-link, .btn {
            font-family: 'Prompt', sans-serif;
        }
        .content-card {
            background: #ffffff;
            border-radius: 16px;
            border: none;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.04);
        }

        /* Mobile Bottom Navigation Bar (สำหรับโทรศัพท์มือถือ Super Admin) */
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

        @media (max-width: 991px) {
            .mobile-bottom-nav {
                display: flex !important;
            }
            body {
                padding-bottom: 78px !important;
            }
        }
    </style>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/app.css?v=20261102">
<script src="<?= BASE_URL ?>/assets/app.js?v=20261102" defer></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
</head>
<body>

<?php renderLoadingScreen(); ?>

<!-- Navbar -->
<?php require __DIR__ . '/../includes/navigation.php'; ?>

<!-- Mobile Bottom Navigation Bar (สำหรับโทรศัพท์มือถือ Super Admin) -->
<nav class="mobile-bottom-nav d-lg-none">
    <a href="dashboard.php" class="bottom-nav-item">
        <i class="fa-solid fa-warehouse"></i>
        <span>คลังกลาง</span>
    </a>
    <a href="requisitions.php" class="bottom-nav-item">
        <i class="fa-solid fa-file-invoice"></i>
        <span>ใบขอเบิก</span>
    </a>
    <a href="scan_approve.php" class="bottom-nav-scan-btn shadow" title="สแกน QR Code ตรวจรับ">
        <i class="fa-solid fa-qrcode"></i>
    </a>
    <a href="units.php" class="bottom-nav-item active">
        <i class="fa-solid fa-hospital-user"></i>
        <span>หน่วยงาน</span>
    </a>
    <a href="users.php" class="bottom-nav-item">
        <i class="fa-solid fa-users-gear"></i>
        <span>ผู้ใช้</span>
    </a>
</nav>

<div class="container-fluid px-lg-4 py-4" style="max-width: 1100px;">

    <!-- Flash Message -->
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show border-0 rounded-4 shadow-sm mb-4" role="alert">
            <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> me-2"></i>
            <?= h($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-3">
        <div>
            <h2 class="h3 fw-bold mb-1 text-dark">หน่วยงานและแผนก<?= $scope?' · '.h($choices[0]['name']):'' ?></h2>
            <p class="text-muted small mb-0">ดูแลข้อมูลหน่วยงานและเปิดคลังพัสดุประจำหน่วย</p>
        </div>
        <button class="btn btn-success rounded-3 shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#addUnitModal">
            <i class="fa-solid fa-plus-circle me-1"></i> เพิ่มหน่วยงานใหม่
        </button>
    </div>

    <div class="card content-card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 120px;">รหัสหน่วย</th>
                        <th>ชื่อหน่วยงาน / แผนก</th>
                        <th>สถานที่ตั้ง / อาคาร</th>
                        <th>เบอร์โทรศัพท์ติดต่อ</th>
                        <th class="text-center">ผู้ใช้งาน</th>
                        <th class="text-center">รายการพัสดุในห้อง</th>
                        <th class="text-center" style="width: 200px;">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($units as $u): ?>
                        <tr>
                            <td>
                                <span class="badge bg-dark font-monospace fs-6"><?= h($u['unit_code']) ?></span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark fs-6"><?= h($u['unit_name']) ?></div><small><?= h($u['warehouse_name']) ?></small>
                                <?php if ($u['unit_id'] === 1): ?>
                                    <span class="badge bg-warning text-dark"><i class="fa-solid fa-crown me-1"></i> คลังกลางหลัก</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="text-muted small"><i class="fa-solid fa-location-dot me-1 text-danger"></i> <?= h($u['location'] ?? '-') ?></span></td>
                            <td><span class="text-muted small"><i class="fa-solid fa-phone me-1 text-primary"></i> <?= h($u['phone'] ?? '-') ?></span></td>
                            <td class="text-center">
                                <span class="badge bg-info bg-opacity-10 text-dark border">
                                    <?= number_format($u['user_count']) ?> คน
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-success bg-opacity-10 text-success border">
                                    <?= number_format($u['active_stock_types']) ?> รายการ
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?php if ((int)$u['unit_id']===1): ?>
                                    <a href="warehouses.php?hub=1" class="btn btn-outline-success">จัดการคลังหลัก</a>
                                    <?php else: ?>
                                    <a href="<?= BASE_URL ?>/unit/dashboard.php?unit_id=<?= $u['unit_id'] ?>" class="btn btn-outline-secondary" title="ดูห้องพัสดุนี้">
                                        <i class="fa-solid fa-door-open"></i> ดูห้อง
                                    </a>
                                    <button class="btn btn-outline-primary" 
                                            onclick="openEditUnit(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>)"
                                            title="แก้ไขหน่วยงาน">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                        <button class="btn btn-outline-danger" 
                                                onclick="confirmDeleteUnit(<?= $u['unit_id'] ?>, '<?= addslashes(h($u['unit_name'])) ?>', <?= $u['user_count'] ?>)"
                                                title="ลบหน่วยงาน">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: เพิ่มหน่วยงานใหม่ -->
<div class="modal fade" id="addUnitModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-plus me-2"></i> เพิ่มหน่วยงาน/แผนกใหม่</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action=""><input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
                <input type="hidden" name="action" value="add_unit">
                <div class="modal-body p-4">
                    <label class="w-100 mb-3">คลังต้นสังกัด<select name="warehouse_id" class="form-select" required <?= $scope?'disabled':'' ?>>
                    <?php if(!$scope): ?><option value="">เลือกคลังต้นสังกัด</option><?php endif ?>
                    <?php foreach($choices as $choice): ?><option value="<?= (int)$choice['warehouse_id'] ?>"><?= h($choice['name']) ?></option><?php endforeach ?>
                    </select></label>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">รหัสย่อหน่วยงาน <span class="text-danger">*</span></label>
                            <input type="text" name="unit_code" class="form-control rounded-3 font-monospace text-uppercase" placeholder="เช่น ICU02" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold">เบอร์โทรศัพท์ติดต่อ</label>
                            <input type="text" name="phone" class="form-control rounded-3" placeholder="เช่น 043-711750 ต่อ 302">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">ชื่อหน่วยงาน / แผนก <span class="text-danger">*</span></label>
                            <input type="text" name="unit_name" class="form-control rounded-3" placeholder="เช่น แผนกผู้ป่วยวิกฤตหัวใจและหลอดเลือด (CCU)" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">สถานที่ตั้ง / อาคาร / ชั้น</label>
                            <input type="text" name="location" class="form-control rounded-3" placeholder="เช่น อาคารเฉลิมพระเกียรติ ชั้น 4">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-success rounded-3 px-4">บันทึกหน่วยงาน</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: แก้ไขหน่วยงาน -->
<div class="modal fade" id="editUnitModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-pen me-2"></i> แก้ไขข้อมูลหน่วยงาน</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action=""><input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
                <input type="hidden" name="action" value="edit_unit">
                <input type="hidden" name="unit_id" id="edit_unit_id">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">รหัสย่อหน่วยงาน <span class="text-danger">*</span></label>
                            <input type="text" name="unit_code" id="edit_unit_code" class="form-control rounded-3 font-monospace text-uppercase" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold">เบอร์โทรศัพท์ติดต่อ</label>
                            <input type="text" name="phone" id="edit_phone" class="form-control rounded-3">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">ชื่อหน่วยงาน / แผนก <span class="text-danger">*</span></label>
                            <input type="text" name="unit_name" id="edit_unit_name" class="form-control rounded-3" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">สถานที่ตั้ง / อาคาร / ชั้น</label>
                            <input type="text" name="location" id="edit_location" class="form-control rounded-3">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">บันทึกการแก้ไข</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Hidden Delete Form -->
<form id="deleteUnitForm" method="POST" action="" style="display: none;"><input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
    <input type="hidden" name="action" value="delete_unit">
    <input type="hidden" name="unit_id" id="delete_unit_id">
</form>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    function openEditUnit(u) {
        document.getElementById('edit_unit_id').value = u.unit_id;
        document.getElementById('edit_unit_code').value = u.unit_code;
        document.getElementById('edit_unit_name').value = u.unit_name;
        document.getElementById('edit_phone').value = u.phone || '';
        document.getElementById('edit_location').value = u.location || '';
        new bootstrap.Modal(document.getElementById('editUnitModal')).show();
    }

    function confirmDeleteUnit(id, name, userCount) {
        if (userCount > 0) {
            Swal.fire('ไม่สามารถลบได้', `หน่วยงานนี้มีผู้ใช้สังกัดอยู่ ${userCount} คน`, 'warning');
            return;
        }

        Swal.fire({
            title: 'ยืนยันการลบหน่วยงาน?',
            text: `ต้องการลบหน่วยงาน "${name}" หรือไม่? ข้อมูลสต็อกในห้องจะถูกลบไปด้วย`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ใช่, ต้องการลบ',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete_unit_id').value = id;
                document.getElementById('deleteUnitForm').submit();
            }
        });
    }
</script>

</body>
</html>
