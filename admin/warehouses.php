<?php
require_once __DIR__.'/../config.php';
checkAuth('super_admin');
require_once __DIR__.'/../includes/request_security.php';
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $id=max(1,(int)($_POST['hub']??1));
    try {
        verifyFormToken();
        if (!hash_equals($_SESSION['wh_nonce']??'-',$_POST['nonce']??'')) throw new DomainException('รายการถูกส่งแล้ว กรุณาตรวจประวัติ');
        unset($_SESSION['wh_nonce']);
        $id=hubManage($pdo,$_POST);
        setFlash('success','บันทึกข้อมูลเรียบร้อยแล้ว');
    } catch (Throwable $e) {
        setFlash('danger',$e instanceof DomainException?$e->getMessage():
            (($e->errorInfo[1]??0)===1451?'คลังนี้มีประวัติ กรุณาปิดใช้งานแทนการลบ':'บันทึกไม่ได้ กรุณาตรวจรหัสซ้ำหรือโหลดหน้าใหม่'));
    }
    header('Location: warehouses.php?hub='.$id, true,303);exit;
}
$_SESSION['wh_nonce']??=bin2hex(random_bytes(24));
function warehouseFields(int $id,string $action=''):void {
    echo '<input type="hidden" name="csrf" value="'.h(formToken()).'"><input type="hidden" name="nonce" value="'.h($_SESSION['wh_nonce']).'"><input type="hidden" name="hub" value="'.$id.'">';
    if ($action) echo '<input type="hidden" name="action" value="'.$action.'">';
}
$hubs=$pdo->query("SELECT w.*,
    (SELECT COUNT(*) FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id<>1 AND COALESCE(a.warehouse_id,1)=w.warehouse_id) AS departments,
    (SELECT COUNT(*) FROM requisitions r LEFT JOIN hm_request_source s ON s.requisition_id=r.requisition_id WHERE r.status='pending' AND COALESCE(s.warehouse_id,1)=w.warehouse_id) AS pending
    FROM hm_warehouses w ORDER BY warehouse_id")->fetchAll();
warehouseCounters($pdo,$hubs);
$byId=array_column($hubs,null,'warehouse_id');
$id=(int)($_GET['hub']??1);
if (!isset($byId[$id])) $id=1;
$selected=$byId[$id];
$departments=$pdo->query('SELECT u.unit_id,u.unit_name,COALESCE(a.warehouse_id,1) AS hub FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id<>1 ORDER BY unit_name')->fetchAll();
$p=WarehouseDb::prefix($id);
$stock=$pdo->query("SELECT m.material_id,m.material_code,m.material_name,m.unit_unit,COALESCE(c.quantity,0) AS qty
 FROM {$p}materials m LEFT JOIN {$p}unit_stocks c ON c.material_id=m.material_id AND c.unit_id=1 ORDER BY m.material_name")->fetchAll();
$flash=getFlash();
?>
<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>จัดการทุกคลัง</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="../assets/shell.css"><link rel="stylesheet" href="../assets/typography.css">
<style>
.wh{max-width:1480px;margin:auto;padding:24px;color:#173748}
.wh :is(header,.tools){display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}
.wh h1{font-size:30px;font-weight:700}.wh h2,.wh summary{font-size:21px;font-weight:700}
.wh :is(section,details,nav a){background:white;border:1px solid #dae6eb;border-radius:14px;padding:18px;margin:14px 0;overflow-wrap:anywhere}
.wh :is(nav,.fields){display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,225px),1fr));gap:12px;align-items:end}
.wh nav{align-items:stretch;margin-top:18px}.wh nav a{margin:0;color:#164357}.wh nav a[aria-current]{background:#075e56;color:white}
.wh a{text-decoration:none;color:#09675f;font-weight:700}.wh nav b{display:block;font-size:21px}.wh nav span{font-size:16px}
.wh :is(input,select,button,.cta){border:1px solid #c7d7de;padding:8px 12px;border-radius:9px;min-height:42px}
.wh :is(input,select){width:100%;background:white;min-width:0}.wh button,.wh .cta{background:#07695f;color:white;border-color:transparent;font-weight:bold}
.wh .danger{background:#fff3f3;color:#ac303a}.wh .fields,.wh .tools{margin-top:14px}
.wh .line{display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;border-top:1px solid #e6eef0;padding:10px 0}
.wh .list{max-height:380px;overflow:auto;margin-top:14px}.wh small{color:#51687b}
@media(max-width:700px){.wh{padding:14px}.wh nav{grid-template-columns:1fr 1fr}.wh nav a{padding:12px}.wh nav b{font-size:18px}}
</style></head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main class="wh"><header><h1><?= uiIcon('box') ?> จัดการทุกคลัง</h1>
<div class="tools"><a href="dashboard.php?hub=<?= $id ?>">เข้าหน้าคลัง</a><a href="users.php"><?= uiIcon('users') ?> จัดการผู้ใช้</a><a href="units.php">หน่วยงาน</a>
<a class="cta" href="?new=1#edit">+ เพิ่มคลัง</a></div></header>
<?php if ($flash): ?><p role="status" class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></p><?php endif ?>
<nav aria-label="เลือกคลัง">
<?php foreach ($hubs as $w): ?>
<a href="?hub=<?= (int)$w['warehouse_id'] ?>" <?= $id===(int)$w['warehouse_id']?'aria-current="page"':'' ?>>
<?= h($w['code']) ?> <?= $w['active']?'':'· ปิดใช้งาน' ?><b><?= h($w['name']) ?></b>
<span><?= $w['departments'] ?> หน่วยงาน · รออนุมัติ <?= $w['pending'] ?> ใบ</span></a>
<?php endforeach ?></nav>
<?php $new=isset($_GET['new']);$edit=$new?[]:$selected; ?>
<details id="edit" <?= $new?'open':'' ?>><summary><?= $new?'เพิ่มคลังใหม่':'แก้ไขข้อมูลและสถานะคลัง' ?></summary>
<form method="post" class="fields"><?php warehouseFields($new?0:$id,'save'); ?>
<?php foreach (['code'=>'รหัสคลัง','name'=>'ชื่อคลัง','location'=>'ที่ตั้ง','phone'=>'โทรศัพท์'] as $key=>$label): ?>
<label><?= $label ?><input name="<?= $key ?>" value="<?= h($edit[$key]??'') ?>" maxlength="<?= in_array($key,['code','phone'])?50:150 ?>" <?= in_array($key,['code','name'])?'required':'' ?>></label>
<?php endforeach ?><button>บันทึกคลัง</button></form>
<?php if (!$new && $id!==1): ?><form class="tools" method="post" onsubmit="return confirm('ยืนยันเปลี่ยนสถานะหรือลบคลังที่เลือก?')"><?php warehouseFields($id); ?>
<button name="action" value="<?= $selected['active']?'disable':'enable' ?>"><?= $selected['active']?'ปิดใช้งาน':'เปิดใช้งาน' ?></button>
<small>ลบได้เฉพาะคลังที่ไม่มีประวัติและไม่มีหน่วยงานสังกัด</small><button class="danger" name="action" value="delete">ลบคลัง</button></form><?php endif ?>
</details>
<?php if (!$new): ?>
<section><header><h2><?= h($selected['name']) ?></h2><a href="../report_pdf.php?type=inventory&amp;hub=<?= $id ?>" target="_blank" rel="noopener"><?= uiIcon('pdf') ?> ยอดคงเหลือ PDF</a><a class="cta" href="requisitions.php?hub=<?= $id ?>">ใบขอเบิก · รออนุมัติ <?= $selected['pending'] ?></a></header>
<p><?= h($selected['location']?:'ไม่ระบุที่ตั้ง') ?> · โทร <?= h($selected['phone']?:'–') ?></p>
<?php if ($selected['active']): ?>
<form method="post" class="fields" onsubmit="return confirm('ตรวจสอบจำนวนและคลังแล้ว ยืนยันบันทึกสต็อก?')"><?php warehouseFields($id); ?>
<label>รายการพัสดุ<select name="material" required><option value="">เลือกพัสดุ</option>
<?php foreach ($stock as $m): ?><option value="<?= (int)$m['material_id'] ?>"><?= h($m['material_code'].' · '.$m['material_name'].' ('.$m['qty'].')') ?></option><?php endforeach ?></select></label>
<label>ทำรายการ<select name="action" id="operation"><option value="receive">รับเข้า</option><option value="transfer">โอนไปคลังอื่น</option><option value="adjust">ปรับเพิ่ม (+) / ลด (-)</option></select></label>
<label hidden id="targetHub">คลังปลายทาง<select name="to"><option value="">เลือกปลายทาง</option><?php foreach ($hubs as $w): if (!$w['active']||(int)$w['warehouse_id']===$id) continue; ?><option value="<?= $w['warehouse_id'] ?>"><?= h($w['name']) ?></option><?php endforeach ?></select></label>
<label>จำนวนที่เปลี่ยน<input type="number" name="quantity" min="1" required></label>
<label>เหตุผล / เอกสารอ้างอิง<input name="reason" maxlength="200" required></label><button>บันทึกรายการ</button></form>
<?php endif ?>
<div class="tools"><b>ยอดคงเหลือรายพัสดุ</b><input style="max-width:330px" id="findStock" type="search" placeholder="ค้นหารหัสหรือชื่อพัสดุ"></div>
<div class="list" id="hubStock"><?php foreach ($stock as $m): ?><div class="line"><span><?= h($m['material_code'].' · '.$m['material_name']) ?></span><b><?= number_format($m['qty']) ?> <?= h($m['unit_unit']) ?></b></div><?php endforeach ?></div></section>
<section><h2>หน่วยงานที่เบิกจากคลังนี้</h2>
<?php if (!$selected['departments']): ?><p>ยังไม่มีหน่วยงานสังกัดคลังนี้</p><?php endif ?>
<?php foreach ($departments as $u): if ((int)$u['hub']!==$id) continue; ?>
<div class="line"><?= h($u['unit_name']) ?><a href="../unit/dashboard.php?unit_id=<?= $u['unit_id'] ?>">เปิดคลังประจำหน่วย</a></div>
<?php endforeach ?>
<?php if ($selected['active']): ?><form method="post" class="fields"><?php warehouseFields($id,'assign'); ?>
<label>ย้ายหน่วยงานมาสังกัดคลังนี้<select name="unit" required><option value="">เลือกหน่วยงาน</option>
<?php foreach ($departments as $u): if ((int)$u['hub']===$id) continue; ?><option value="<?= $u['unit_id'] ?>"><?= h($u['unit_name'].' · เดิม '.$byId[$u['hub']]['name']) ?></option><?php endforeach ?></select></label><button>กำหนดคลังสำหรับใบใหม่</button></form><?php endif ?></section>
<details><summary>ความเคลื่อนไหวล่าสุดของคลัง</summary>
<?php if ($id===1): ?><a href="stock_in_out.php">เปิดทะเบียนรับเข้า–จ่ายออกคลังหลัก</a><?php endif ?>
<?php foreach (hubQuery($pdo,"SELECT l.*,m.material_name FROM {$p}hm_warehouse_log l JOIN {$p}materials m ON m.material_id=l.material_id WHERE l.warehouse_id=? ORDER BY l.id DESC LIMIT 100",[$id]) as $l): ?>
<div class="line"><span><?= h(thaiDate($l['created_at']).' · '.$l['material_name'].' · '.$l['reason']) ?><small> <?= h($l['reference_no']) ?></small></span><b><?= sprintf('%+d',$l['change_qty']) ?> · คงเหลือ <?= $l['balance'] ?></b></div>
<?php endforeach ?></details>
<details><summary>ประวัติการจัดการคลังและผู้ใช้ล่าสุด</summary>
<?php foreach ($pdo->query('SELECT a.*,u.username FROM hm_admin_audit a LEFT JOIN users u ON u.user_id=a.actor ORDER BY a.id DESC LIMIT 100') as $a): ?>
<div class="line"><?= h(thaiDate($a['created_at']).' · '.($a['username']??'#'.$a['actor']).' · '.$a['action_name'].' · '.$a['detail']) ?></div>
<?php endforeach ?></details>
<?php endif ?></main>
<script>
const operation=document.getElementById('operation');
if(operation) {
    const update=()=>{
        const transfer=operation.value==='transfer';
        document.getElementById('targetHub').hidden=!transfer;
        operation.form.elements.to.required=transfer;
        operation.form.elements.quantity.min=operation.value==='adjust'?-100000000:1;
    };
    operation.onchange=update;update();
}
document.getElementById('findStock')?.addEventListener('input',function(){
    for(const row of document.querySelectorAll('#hubStock .line')) row.hidden=!row.textContent.toLowerCase().includes(this.value.trim().toLowerCase());
});
</script></body></html>
