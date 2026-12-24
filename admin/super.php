<?php
require_once __DIR__.'/../config.php';
checkAuth('super_admin');
$title='ภาพรวมทุกคลัง';
$rows=$pdo->query("SELECT w.*,
 (SELECT COUNT(*) FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id>1 AND COALESCE(a.warehouse_id,1)=w.warehouse_id) departments,
 (SELECT COUNT(*) FROM requisitions r LEFT JOIN hm_request_source s ON s.requisition_id=r.requisition_id WHERE r.status='pending' AND COALESCE(s.warehouse_id,1)=w.warehouse_id) pending
 FROM hm_warehouses w ORDER BY warehouse_id")->fetchAll();
warehouseCounters($pdo,$rows);
$admins=(int)$pdo->query("SELECT COUNT(*) FROM hm_root_account r LEFT JOIN hm_account_state a ON a.user_id=r.user_id WHERE COALESCE(a.active,1)=1")->fetchColumn();
require __DIR__.'/../includes/hub_header.php';
?>
<link rel="stylesheet" href="../assets/super.css">
<div class="overview">
<div><span>SUPER ADMIN</span><h2>ศูนย์จัดการคลัง</h2><p>จัดการคลัง หน่วยงาน และสิทธิ์ผู้ใช้ของโรงพยาบาล</p></div>
<div class="actions"><a href="backup.php"><?= uiIcon("transfer") ?> สำรองข้อมูล</a><a href="warehouses.php?new=1#edit"><?= uiIcon('plus') ?> เพิ่มคลัง</a><a href="users.php#new-super"><?= uiIcon('users') ?> เพิ่ม Super Admin</a></div>
</div>
<div class="summary-grid">
<?php foreach([['box','คลังที่เปิดใช้งาน',array_sum(array_column($rows,'active')),'warehouses.php'],['hospital','หน่วยงาน',array_sum(array_column($rows,'departments')),'units.php'],['file','ใบเบิกรออนุมัติ',array_sum(array_column($rows,'pending')),'warehouses.php'],['users','Super Admin ที่ใช้งาน',$admins,'users.php']] as [$icon,$label,$value,$link]): ?>
<a href="<?= $link ?>"><i><?= uiIcon($icon) ?></i><span><?= $label ?><b><?= number_format($value) ?></b></span></a>
<?php endforeach ?></div>
<div class="directory"><h2>คลังทั้งหมด (<?= count($rows) ?>)</h2><input type="search" placeholder="ค้นหาชื่อหรือรหัสคลัง" aria-label="ค้นหาคลัง" oninput="for(const card of document.querySelectorAll('.tiles section'))card.hidden=!card.textContent.toLowerCase().includes(this.value.trim().toLowerCase())"></div>
<div class="tiles">
<?php foreach($rows as $w): $id=(int)$w['warehouse_id']; ?>
<section><div class="directory"><small><?= h($w['code']) ?></small><span class="state <?= $w['active']?'':'closed' ?>"><?= $w['active']?'● เปิดใช้งาน':'ปิดใช้งาน' ?></span></div>
<h2><?= uiIcon('box') ?> <?= h($w['name']) ?></h2>
<p><?= h($w['location']?:'ยังไม่ระบุที่ตั้ง') ?></p>
<div class="numbers"><span>หน่วยงาน <b><?= $w['departments'] ?></b></span><span>ใบเบิกรออนุมัติ <b><?= $w['pending'] ?></b></span></div>
<div class="actions"><?php if($w['active']): ?><a class="btn btn-success" href="dashboard.php?hub=<?= $id ?>">เข้าคลัง →</a><?php endif ?>
<a href="warehouses.php?hub=<?= $id ?>"><?= uiIcon('settings') ?> จัดการคลัง</a></div></section>
<?php endforeach ?></div></main></body></html>