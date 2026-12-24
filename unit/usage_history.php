<?php
require_once __DIR__.'/../config.php';
checkAuth();
require_once __DIR__.'/../includes/usage_service.php';
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/usage_history_data.php';
usageSchema($pdo);
$isAdmin=$_SESSION['role']==='super_admin' || warehouseManager();
try {
    $current_unit_id=$isAdmin && !isset($_GET['unit_id']) ? 0 : usageUnit($_SESSION,$_GET['unit_id']??null);
} catch(RuntimeException $e) { http_response_code(403); exit(h($e->getMessage())); }
$units=[];
if ($isAdmin) {
    foreach ($pdo->query('SELECT unit_id,unit_name,unit_code FROM units WHERE unit_id<>1 ORDER BY unit_name') as $u)
        $units[(int)$u['unit_id']]=$u;
    if ($current_unit_id && !isset($units[$current_unit_id])) {http_response_code(404);exit('ไม่พบหน่วยงาน');}
}
$unitName=$isAdmin?($units[$current_unit_id]['unit_name']??'ทุกหน่วยงาน'):$_SESSION['unit_name'];
extract(historyPage($pdo,$current_unit_id,$isAdmin,$_GET));
$base=$current_unit_id?['unit_id'=>$current_unit_id]:[];
$url=static fn($params)=>'?'.h(http_build_query(array_filter($params,static fn($v)=>$v!=='')));
$stockUrl=BASE_URL.'/admin/subunits_stock.php';
$tabs=['usage'=>'ประวัติเบิกใช้','receipts'=>'รับจากคลังกลาง','stock'=>'ยอดคงเหลือ'];
header('Cache-Control: private, no-store');
?>
<!doctype html>
<html lang="th"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ประวัติเบิกใช้ · <?= h($unitName) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="<?= BASE_URL ?>/assets/app.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/usage-history.css?v=1" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
</head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main class="history-shell">
<header class="history-title">
    <div><small><?= $isAdmin?'คลังกลาง / งานคลัง':'คลังพัสดุประจำหน่วย' ?></small>
    <h1><?= $isAdmin?'ประวัติเบิกใช้และจัดการหน่วยงาน':'ประวัติการเบิกใช้พัสดุ' ?></h1></div>
    <?php if ($isAdmin): ?><a class="btn btn-outline-success" href="<?= $stockUrl.$url($base) ?>">จัดการสต็อก<?= $current_unit_id?'หน่วยนี้':'ทุกหน่วย' ?></a><?php endif ?>
</header>
<div class="<?= $isAdmin?'history-layout':'' ?>">
<?php if ($isAdmin): ?>
<aside class="unit-list">
    <div class="unit-find"><label for="findUnit">เลือกหน่วยงาน (<?= count($units) ?>)</label>
    <input id="findUnit" type="search" placeholder="ชื่อหรือรหัสหน่วยงาน" class="form-control"></div>
    <nav aria-label="เลือกหน่วยงาน">
        <a href="<?= $url(['tab'=>$tab]) ?>" <?= !$current_unit_id?'aria-current="page"':'' ?>>ทุกหน่วยงาน</a>
        <?php foreach ($units as $id=>$u): ?>
        <a href="<?= $url(['unit_id'=>$id,'tab'=>$tab]) ?>" data-unit <?= $current_unit_id===$id?'aria-current="page"':'' ?>>
            <small><?= h($u['unit_code']) ?></small> <?= h($u['unit_name']) ?>
        </a>
        <?php endforeach ?>
    </nav><p hidden id="noUnit">ไม่พบหน่วยงาน</p>
</aside>
<?php endif ?>
<section class="history-panel">
    <div class="scope"><h2><?= h($unitName) ?></h2>
    <?php if ($current_unit_id): ?>
        <div><a href="dashboard.php?unit_id=<?= $current_unit_id ?>">เปิดคลังประจำหน่วย</a>
        <a href="scan.php?unit_id=<?= $current_unit_id ?>">สแกนเบิกใช้</a>
        <a target="_blank" rel="noopener" href="<?= BASE_URL ?>/report_pdf.php?type=unit&amp;unit_id=<?= $current_unit_id ?>">รายงาน PDF</a></div>
    <?php endif ?></div>
    <nav class="history-tabs" aria-label="ประเภทข้อมูล">
    <?php foreach ($tabs as $key=>$label): ?>
        <a href="<?= $url($base+['tab'=>$key]) ?>" <?= $key===$tab?'aria-current="page"':'' ?>><?= $label ?></a>
    <?php endforeach ?>
    </nav>
    <form id="filters" method="get" class="<?= $from||$to||$status?'expanded':'' ?>">
        <?php foreach ($base+['tab'=>$tab] as $name=>$value): ?><input type="hidden" name="<?= $name ?>" value="<?= $value ?>"><?php endforeach ?>
        <label class="keyword">ค้นหา<input type="search" class="form-control" name="q" value="<?= h($q) ?>" maxlength="120" placeholder="<?= $tab==='stock'?'ชื่อ รหัสพัสดุ หรือล็อต':'เลขที่เอกสาร พัสดุ หรือชื่อเจ้าหน้าที่' ?>"></label>
        <?php if ($tab!=='stock'): ?><button id="moreFilters" type="button" aria-expanded="<?= $from||$to||$status?'true':'false' ?>">ตัวกรอง</button><?php endif ?>
        <?php if ($tab==='usage'): ?>
        <label>สถานะ<select name="status" class="form-select">
            <?php foreach ([''=>'ทุกสถานะ','open'=>'มียอดคืนได้','partial'=>'คืนบางส่วน','closed'=>'คืนครบ / ยกเลิก','cancel'=>'ยกเลิก'] as $k=>$s): ?>
                <option value="<?= $k ?>" <?= $status===$k?'selected':'' ?>><?= $s ?></option>
            <?php endforeach ?>
        </select></label>
        <?php endif ?>
        <?php if ($tab!=='stock'): ?>
        <label>ตั้งแต่วันที่<input type="date" class="form-control" name="from" value="<?= $from ?>"></label>
        <label>ถึงวันที่<input type="date" class="form-control" name="to" value="<?= $to ?>"></label>
        <?php endif ?>
        <a href="<?= $url($base+['tab'=>$tab]) ?>">ล้างตัวกรอง</a>
        <noscript><button>ค้นหา</button></noscript>
    </form>
    <div id="message" role="status"></div>
    <div id="results">
    <div class="history-scroll" tabindex="0" aria-label="ตาราง<?= $tabs[$tab] ?>">
    <table><thead><tr>
    <?php if ($tab!=='stock'): ?><th>วันเวลา / เลขที่</th><?php endif ?>
    <?php if ($isAdmin && !$current_unit_id): ?><th>หน่วยงาน</th><?php endif ?>
    <th>พัสดุ</th>
    <?php if ($tab==='usage'): ?><th>ผู้เบิกใช้</th><th class="num">เบิก</th><th class="num">คืน</th><th>สถานะ</th><th>จัดการ</th>
    <?php elseif ($tab==='stock'): ?><th>ล็อต / หมดอายุ</th><th class="num">ขั้นต่ำ</th><th class="num">คงเหลือ</th>
    <?php else: ?><th>ผู้บันทึก</th><th class="num">รับเข้า</th><?php endif ?>
    </tr></thead><tbody>
    <?php $previous=null; foreach ($rows as $r):
        $uid=(int)$r['unit_id'];
        if ($tab==='usage') {
            $id=(int)$r['usage_id'];
            $remaining=(int)$r['quantity']-(int)$r['returned_quantity'];
            $cancelled=in_array('cancel',array_column($events[$id]??[],'event_type'),true);
            $label=$cancelled?'ยกเลิก':(!$remaining?'คืนครบ':($r['returned_quantity']?'คืนบางส่วน':'เบิกใช้'));
            $ref=$r['usage_no']??'#'.$id;
        }
    ?>
    <?php if ($tab==='usage' && $previous!==$ref): $previous=$ref; ?>
    <tr style="background:#e2f4f0"><td colspan="<?= $isAdmin && !$current_unit_id?8:7 ?>" style="grid-column:1/-1">
        <div class="d-flex flex-wrap align-items-center gap-2">
        <strong><?= h($ref) ?></strong> <?= h($r['tags']??'') ?>
        <a class="btn btn-sm btn-success ms-auto" target="_blank" rel="noopener" href="usage_pdf.php?unit_id=<?= $uid ?>&amp;id=<?= $id ?>">PDF ทั้งใบ</a>
        </div>
    </td></tr>
    <?php endif ?>
    <tr>
        <?php if ($tab!=='stock'): ?><td class="reference"><?= h(thaiDate($r['used_at']??$r['created_at'])) ?><small><?= h($tab==='usage'?$ref:$r['reference_id']) ?></small></td><?php endif ?>
        <?php if ($isAdmin && !$current_unit_id): ?><td class="department"><a href="<?= $url(['unit_id'=>$uid,'tab'=>$tab]) ?>"><?= h($r['unit_name']) ?></a></td><?php endif ?>
        <td class="item"><strong><?= h($r['material_name']) ?></strong><small><?= h($r['material_code']) ?> · <?= h($r['unit_unit']) ?></small></td>
        <?php if ($tab==='usage'): ?>
        <td class="staff" data-label="ผู้เบิกใช้"><?= h($r['used_by']) ?></td><td class="num" data-label="เบิก"><?= number_format($r['quantity']) ?></td><td class="num" data-label="คืน"><?= number_format($r['returned_quantity']) ?></td>
        <td><span class="usage-state <?= $cancelled?'cancel':($remaining?'':'closed') ?>"><?= $label ?></span></td>
        <td><button type="button" class="row-action" data-detail="usage-<?= $id ?>"><?= $remaining?'จัดการ':'ดูข้อมูล' ?></button>
            <template id="usage-<?= $id ?>">
                <h3><?= h($r['material_name']) ?></h3>
                <p><?= h($r['unit_name']) ?> · <?= h($ref) ?><br><?= h(thaiDate($r['used_at'])) ?></p>
                <dl>
                    <dt>เบิก / คืนแล้ว</dt><dd><?= (int)$r['quantity'] ?> / <?= (int)$r['returned_quantity'] ?> <?= h($r['unit_unit']) ?></dd>
                    <dt>ล็อต / หมดอายุ</dt><dd><?= h($r['lot_no']?:'–') ?> / <?= h($r['expiry_date']?:'–') ?></dd>
                    <dt>ผู้เบิกใช้</dt><dd><?= h($r['used_by']) ?></dd>
                    <dt>ผู้บันทึก</dt><dd><?= h($r['recorder']?:'–') ?></dd>
                    <dt>คำกำกับ</dt><dd><?= h($r['tags']?:'–') ?></dd>
                    <dt>วัตถุประสงค์</dt><dd><?= h($r['patient_or_purpose']?:'–') ?></dd>
                </dl>
                <?php foreach ($events[$id]??[] as $event): ?>
                    <p class="event"><?= $event['event_type']==='cancel'?'ยกเลิก':'คืน' ?> <?= (int)$event['quantity'] ?> <?= h($r['unit_unit']) ?> · <?= h(thaiDate($event['created_at'])) ?><br><?= h($event['full_name']) ?> · <?= h($event['reason']) ?></p>
                <?php endforeach ?>
                <?php if ($remaining>0): ?>
                <form id="reverse">
                    <input type="hidden" name="usage_id" value="<?= $id ?>"><input type="hidden" name="unit_id" value="<?= $uid ?>">
                    <label>การดำเนินการ<select class="form-select" name="action"><option value="return">คืนพัสดุ</option><option value="cancel">ยกเลิกยอดที่เหลือทั้งหมด</option></select></label>
                    <label>จำนวนที่คืนได้ <?= $remaining ?> <?= h($r['unit_unit']) ?><input class="form-control" name="quantity" type="number" min="1" max="<?= $remaining ?>" value="<?= $remaining ?>" required></label>
                    <label>เหตุผล<input class="form-control" name="reason" maxlength="255" required></label>
                    <div role="alert" class="text-danger"></div>
                    <button type="submit" class="btn btn-success">คืนพัสดุเข้าคลังหน่วย</button>
                </form>
                <?php endif ?>
            </template>
        </td>
        <?php elseif ($tab==='stock'): ?>
        <td class="staff" data-label="ล็อต / หมดอายุ"><?= h($r['lot_no']?:'–') ?><small><?= h($r['exp_date']?:'–') ?></small></td>
        <td class="num" data-label="ขั้นต่ำ"><?= number_format($r['min_stock']) ?></td><td class="num" data-label="คงเหลือ"><?= number_format($r['quantity']) ?></td>
        <?php else: ?><td class="staff" data-label="ผู้บันทึก"><?= h($r['recorder']) ?></td><td class="num" data-label="รับเข้า"><?= number_format($r['quantity']) ?></td><?php endif ?>
    </tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php if (!$rows): ?><p class="no-data">ไม่พบรายการ<?= $q||$from||$to||$status?'ตามเงื่อนไขที่เลือก':'' ?></p><?php endif ?>
    <footer><span><?= $total?($offset+1).'–'.($offset+$documents).' จาก ':'' ?><?= number_format($total) ?> <?= $tab==='usage'?'ใบ':'รายการ' ?></span>
    <?php $params=$base+compact('q','status','from','to','tab'); ?>
    <div><?php if ($page>1): ?><a href="<?= $url($params+['page'=>$page-1]) ?>">ก่อนหน้า</a><?php endif ?>
    หน้า <?= $page ?> / <?= $pages ?>
    <?php if ($page<$pages): ?><a href="<?= $url($params+['page'=>$page+1]) ?>">ถัดไป</a><?php endif ?></div></footer>
    </div>
</section></div></main>
<dialog id="detail" aria-label="รายละเอียดการเบิกใช้" data-token="<?= h(formToken()) ?>">
    <button type="button" class="btn-close" aria-label="ปิด"></button><div id="detailBody"></div>
</dialog>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/usage-history.js?v=1"></script>
</body></html>
