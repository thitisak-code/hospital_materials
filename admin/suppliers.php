<?php
require_once __DIR__.'/../config.php';
checkAuth('super_admin');
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/supplier_service.php';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try { verifyFormToken(); setFlash('success',saveSupplier($pdo,(string)($_POST['action']??''),$_POST)); }
    catch(Throwable $e) { if($e instanceof PDOException){error_log($e->getMessage());setFlash('danger','บันทึกไม่สำเร็จ กรุณาตรวจข้อมูลซ้ำหรือลองใหม่');}else{setFlash('danger',$e->getMessage());} }
    header('Location: suppliers.php'); exit;
}
// ดึงรายการบริษัททั้งหมด พร้อมสถิติจำนวนพัสดุและประวัติรับ-จ่ายที่เกี่ยวข้อง
$suppliers_stmt = $pdo->query("
    SELECT s.*,
           (SELECT COUNT(*) FROM materials m WHERE m.supplier = s.supplier_name) AS material_count,
           (SELECT COUNT(*) FROM stock_movements sm WHERE sm.supplier = s.supplier_name) AS movement_count
    FROM suppliers s
    ORDER BY s.supplier_id ASC
");
$suppliers = $suppliers_stmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการบริษัทผู้จัดหา / นำเข้าวัสดุ | Super Admin โรงพยาบาลมหาสารคาม</title>
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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

        /* Mobile Bottom Navigation Bar */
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
    <a href="dashboard.php#requisitions_section" class="bottom-nav-item">
        <i class="fa-solid fa-file-invoice"></i>
        <span>ใบขอเบิก</span>
    </a>
    <a href="scan_approve.php" class="bottom-nav-scan-btn shadow" title="สแกน QR Code ตรวจรับ">
        <i class="fa-solid fa-qrcode"></i>
    </a>
    <a href="suppliers.php" class="bottom-nav-item active">
        <i class="fa-solid fa-truck-field"></i>
        <span>บริษัทคู่ค้า</span>
    </a>
    <a href="dashboard.php" class="bottom-nav-item">
        <i class="fa-solid fa-bars"></i>
        <span>เมนูหลัก</span>
    </a>
</nav>

<div class="container py-4" style="max-width: 1050px;">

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
            <h2 class="h3 fw-bold mb-1 text-dark">
                <i class="fa-solid fa-truck-field me-2 text-primary"></i> จัดการบริษัทผู้จัดหา / บริษัทนำเข้าวัสดุ
            </h2>
            <p class="text-muted small mb-0">บริษัทที่มีประวัติรับ–จ่ายจะเปลี่ยนชื่อหรือลบไม่ได้ แต่แก้ข้อมูลติดต่อได้ · กำหนดรายชื่อบริษัทคู่ค้า ผู้จัดจำหน่าย และผู้ผลิตเวชภัณฑ์สำหรับคลังพัสดุโรงพยาบาลมหาสารคาม</p>
        </div>
        <button class="btn btn-success rounded-3 shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
            <i class="fa-solid fa-plus-circle me-1"></i> เพิ่มบริษัทใหม่
        </button>
    </div>

    <div class="card content-card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;">ลำดับ</th>
                        <th>ชื่อบริษัท / ผู้จัดจำหน่าย</th>
                        <th>ผู้ติดต่อ / โทรศัพท์</th>
                        <th>ที่อยู่ / ที่ตั้งบริษัท</th>
                        <th class="text-center" style="width: 170px;">รายการที่ผูกอยู่</th>
                        <th class="text-center" style="width: 140px;">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($suppliers)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">ยังไม่มีข้อมูลบริษัทผู้จัดหาในระบบ</td>
                        </tr>
                    <?php else: ?>
                        <?php $i = 1; foreach ($suppliers as $sup): 
                            $mat_count = (int)$sup['material_count'];
                            $mov_count = (int)$sup['movement_count'];
                            $total_refs = $mat_count + $mov_count;
                        ?>
                            <tr>
                                <td class="text-muted font-monospace"><?= $i++ ?></td>
                                <td>
                                    <span class="fw-bold text-dark fs-6"><?= h($sup['supplier_name']) ?></span>
                                </td>
                                <td>
                                    <div><i class="fa-solid fa-user me-1 text-secondary small"></i> <?= h($sup['contact_person'] ?: '-') ?></div>
                                    <?php if (!empty($sup['phone'])): ?>
                                        <div class="small text-muted mt-1">
                                            <i class="fa-solid fa-phone me-1 text-success"></i> <?= h($sup['phone']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="text-muted small"><?= h($sup['address'] ?: '-') ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-column gap-1 align-items-center">
                                        <span class="badge bg-primary bg-opacity-10 text-primary border" title="จำนวนชนิดเวชภัณฑ์ที่กำหนดให้จัดซื้อจากบริษัทนี้">
                                            <i class="fa-solid fa-boxes-stacked me-1"></i> เวชภัณฑ์ <?= number_format($mat_count) ?> รายการ
                                        </span>
                                        <?php if ($mov_count > 0): ?>
                                            <span class="badge bg-success bg-opacity-10 text-success border" title="ประวัติการรับเข้า-จ่ายออกที่อ้างอิงบริษัทนี้">
                                                <i class="fa-solid fa-file-invoice me-1"></i> ประวัติรับ-จ่าย <?= number_format($mov_count) ?> ครั้ง
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-outline-primary" 
                                                onclick="openEditSupplier(<?= htmlspecialchars(json_encode($sup), ENT_QUOTES, 'UTF-8') ?>)"
                                                title="แก้ไขข้อมูลบริษัท">
                                            <i class="fa-solid fa-pen"></i> แก้ไข
                                        </button>
                                        <button class="btn btn-outline-danger" 
                                                onclick="confirmDeleteSupplier(<?= $sup['supplier_id'] ?>, '<?= addslashes(h($sup['supplier_name'])) ?>', <?= $total_refs ?>, <?= $mat_count ?>, <?= $mov_count ?>)"
                                                title="ลบบริษัท">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: เพิ่มบริษัทใหม่ -->
<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-plus me-2"></i> เพิ่มบริษัทผู้จัดหาใหม่</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
                <input type="hidden" name="action" value="add_supplier">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ชื่อบริษัท / ผู้จัดจำหน่าย <span class="text-danger">*</span></label>
                        <input type="text" name="supplier_name" maxlength="150" class="form-control rounded-3" placeholder="เช่น บริษัท สยามเมดิคอล ซัพพลาย จำกัด" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ผู้ติดต่อ / ฝ่ายบริการ</label>
                        <input type="text" name="contact_person" maxlength="150" class="form-control rounded-3" placeholder="เช่น คุณสมศักดิ์ (ฝ่ายขายโรงพยาบาล)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">เบอร์โทรศัพท์ติดต่อ</label>
                        <input type="text" name="phone" maxlength="50" class="form-control rounded-3" placeholder="เช่น 02-123-4567, 081-999-8888">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ที่อยู่ / ข้อมูลติดต่อเพิ่มเติม</label>
                        <textarea name="address" class="form-control rounded-3" rows="3" placeholder="เลขที่ ถนน แขวง/ตำบล เขต/อำเภอ จังหวัด รหัสไปรษณีย์"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-success rounded-3 px-4">บันทึกบริษัท</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: แก้ไขบริษัท -->
<div class="modal fade" id="editSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-pen me-2"></i> แก้ไขข้อมูลบริษัท</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
                <input type="hidden" name="action" value="edit_supplier">
                <input type="hidden" name="supplier_id" id="edit_sup_id">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ชื่อบริษัท / ผู้จัดจำหน่าย <span class="text-danger">*</span></label>
                        <input type="text" name="supplier_name" maxlength="150" id="edit_sup_name" class="form-control rounded-3" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ผู้ติดต่อ / ฝ่ายบริการ</label>
                        <input type="text" name="contact_person" maxlength="150" id="edit_sup_contact" class="form-control rounded-3">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">เบอร์โทรศัพท์ติดต่อ</label>
                        <input type="text" name="phone" maxlength="50" id="edit_sup_phone" class="form-control rounded-3">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">ที่อยู่ / ข้อมูลติดต่อเพิ่มเติม</label>
                        <textarea name="address" id="edit_sup_address" class="form-control rounded-3" rows="3"></textarea>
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
<form id="deleteSupForm" method="POST" action="" style="display: none;">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
    <input type="hidden" name="action" value="delete_supplier">
    <input type="hidden" name="supplier_id" id="delete_sup_id">
</form>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    function openEditSupplier(sup) {
        document.getElementById('edit_sup_id').value = sup.supplier_id;
        document.getElementById('edit_sup_name').value = sup.supplier_name;
        document.getElementById('edit_sup_contact').value = sup.contact_person || '';
        document.getElementById('edit_sup_phone').value = sup.phone || '';
        document.getElementById('edit_sup_address').value = sup.address || '';
        new bootstrap.Modal(document.getElementById('editSupplierModal')).show();
    }

    function confirmDeleteSupplier(id, name, totalRefs, matCount, movCount) {
        if (totalRefs > 0) {
            let reasons = [];
            if (matCount > 0) reasons.push(`รายการเวชภัณฑ์ ${matCount} รายการ`);
            if (movCount > 0) reasons.push(`ประวัติการรับเข้า-จ่ายออก ${movCount} รายการ`);
            let reasonStr = reasons.join(' และ ');

            Swal.fire({
                title: 'ไม่สามารถลบได้',
                text: `บริษัทนี้มี${reasonStr}อ้างอิงอยู่ เพื่อรักษาความถูกต้องของประวัติคลัง กรุณาเปลี่ยนบริษัทในรายการที่เกี่ยวข้องก่อน`,
                icon: 'warning',
                confirmButtonColor: '#00796b',
                confirmButtonText: 'รับทราบ'
            });
            return;
        }

        Swal.fire({
            title: 'ยืนยันการลบบริษัท?',
            text: `ต้องการลบบริษัท "${name}" ออกจากระบบหรือไม่?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ใช่, ต้องการลบ',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete_sup_id').value = id;
                document.getElementById('deleteSupForm').submit();
            }
        });
    }
</script>

</body>
</html>

