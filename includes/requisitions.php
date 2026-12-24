<?php
if (!isset($central,$pdo)) { http_response_code(404); exit; }
require_once __DIR__.'/request_security.php';
header('Cache-Control: private, no-store');
$hubFilter=$central?(int)($_GET['hub']??0):0;
if($central && hubScope()){if($hubFilter)hubCheckScope($hubFilter);$hubFilter=hubScope();}
if (isset($_GET['pending_count'])) {
    $pending=hubQuery($pdo,"SELECT COUNT(*) FROM requisitions r LEFT JOIN hm_request_source s ON s.requisition_id=r.requisition_id WHERE r.status='pending'".
        ($central?($hubFilter?' AND COALESCE(s.warehouse_id,1)=?':''):' AND r.unit_id=?'),$central?($hubFilter?[$hubFilter]:[]):[$current_unit_id]);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['pending'=>(int)$pending->fetchColumn()]);
    exit;
}
$tabs=['pending'=>'รออนุมัติ','completed'=>'อนุมัติจ่ายแล้ว','rejected'=>'ไม่อนุมัติ'];
$tab=is_string($_GET['status']??null) && isset($tabs[$_GET['status']]) ? $_GET['status'] : 'pending';
$q=mb_substr(trim((string)($_GET['q']??'')),0,100);
$base=$central?[]:['unit_id'=>$current_unit_id];
$args=[];
$source=' FROM requisitions r JOIN units u ON u.unit_id=r.unit_id LEFT JOIN users usr ON usr.user_id=r.user_id
 LEFT JOIN hm_request_source src ON src.requisition_id=r.requisition_id
 JOIN hm_warehouses wh ON wh.warehouse_id=COALESCE(src.warehouse_id,1) WHERE 1=1';
if ($hubFilter) {
    $source.=' AND wh.warehouse_id=?';
    $args[]=$hubFilter;
    $base['hub']=$hubFilter;
}
$link=static fn($key,$n=1)=>'?'.h(http_build_query($base+['status'=>$key,'q'=>$q,'page'=>$n]));
if (!$central) {
    $source.=' AND r.unit_id=?';
    $args[]=$current_unit_id;
}
if ($q!=='') {
    $source.=' AND (r.requisition_no LIKE ? OR u.unit_name LIKE ? OR usr.full_name LIKE ? OR EXISTS
        (SELECT 1 FROM requisition_items x JOIN materials m ON m.material_id=x.material_id
         WHERE x.requisition_id=r.requisition_id AND (m.material_name LIKE ? OR m.material_code LIKE ?)))';
    $args=array_merge($args,array_fill(0,5,'%'.$q.'%'));
}
$stmt=$pdo->prepare('SELECT r.status,COUNT(*) AS n'.$source.' GROUP BY r.status');
$stmt->execute($args);
$counts=array_fill_keys(array_keys($tabs),0);
foreach ($stmt as $row) {
    $key=$row['status']==='approved'?'completed':$row['status'];
    if (isset($counts[$key])) $counts[$key]+=(int)$row['n'];
}
$pages=max(1,(int)ceil($counts[$tab]/12));
$page=min($pages,max(1,(int)($_GET['page']??1)));
$offset=12*($page-1);
$source.=$tab==='completed'?" AND r.status IN ('approved','completed')":' AND r.status=?';
if ($tab!=='completed') $args[]=$tab;
$sortDate=$tab==='pending'?'r.request_date':'COALESCE(r.approve_date,r.request_date)';
$stmt=$pdo->prepare('SELECT r.*,u.unit_name,usr.full_name,wh.name AS warehouse_name'.$source." ORDER BY $sortDate DESC, r.requisition_id DESC LIMIT 12 OFFSET $offset");
$stmt->execute($args);
$records=$stmt->fetchAll(PDO::FETCH_ASSOC);
$items=[];
if ($records) {
    $marks=implode(',',array_fill(0,count($records),'?'));
    $stmt=$pdo->prepare("SELECT ri.*,m.material_name,m.material_code,m.unit_unit,COALESCE(s.quantity,0) AS stock
        FROM requisition_items ri JOIN materials m ON m.material_id=ri.material_id
        LEFT JOIN unit_stocks s ON s.material_id=m.material_id AND s.unit_id=1
        LEFT JOIN hm_request_source src ON src.requisition_id=ri.requisition_id
        WHERE ri.requisition_id IN ($marks) ORDER BY ri.item_id");
    $stmt->execute(array_column($records,'requisition_id'));
    foreach ($stmt as $line) $items[$line['requisition_id']][]=$line;
}
$flash=getFlash();
$title=$central?'ใบขอเบิกจากหน่วยงาน':'ใบขอเบิกคลังกลาง';
$review=$central && $tab==='pending';
?>
<!doctype html><html lang="th"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $title ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="../assets/app.css">
<link rel="stylesheet" href="../assets/shell.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/requisitions.css?v=3">
</head><body>
<?php require __DIR__.'/navigation.php'; ?>
<main class="rq">
<header><h1><?= uiIcon('file') ?><?= $title ?></h1>
<a class="primary" href="<?= $central?'scan_approve.php':'dashboard.php?unit_id='.$current_unit_id.'#materialsSection' ?>"><?= uiIcon($central?'qr':'plus') ?><?= $central?'สแกนอนุมัติใบเบิก':'เลือกพัสดุเพื่อขอเบิก' ?></a></header>
<?php if ($flash): ?><p class="message" role="status"><?= h($flash['message']) ?></p><?php endif ?>
<nav aria-label="สถานะใบขอเบิก">
<?php foreach ($tabs as $key=>$label): ?>
<a class="state-<?= $key ?>" href="<?= $link($key) ?>" <?= $key===$tab?'aria-current="page"':'' ?>>
<span><?= uiIcon(['pending'=>'time','completed'=>'approved','rejected'=>'rejected'][$key]) ?><?= $label ?></span><b><?= $counts[$key] ?></b></a>
<?php endforeach ?>
</nav>
<form class="search" method="get">
<?php if ($hubFilter && !hubScope()): ?><a href="?status=<?= $tab ?>">ดูทุกคลัง</a><?php endif ?>
<?php foreach ($base+['status'=>$tab] as $name=>$value): ?><input type="hidden" name="<?= $name ?>" value="<?= h($value) ?>"><?php endforeach ?>
<input name="q" type="search" value="<?= h($q) ?>" aria-label="ค้นหาใบขอเบิก" placeholder="เลขที่ใบเบิก หน่วยงาน ผู้ขอ หรือพัสดุ">
<button><?= uiIcon('search') ?>ค้นหา</button>
<?php if ($q!==''): ?><a href="?<?= h(http_build_query($base+['status'=>$tab])) ?>">ล้าง</a><?php endif ?>
</form>
<?php if (!$records): ?><p class="message rq-empty"><?= uiIcon($q!==''?'search':'folder') ?>ไม่พบใบขอเบิกในสถานะนี้<?= $q!==''?' ที่ตรงกับคำค้น':'' ?></p><?php endif ?>
<?php foreach ($records as $r): $id=(int)$r['requisition_id']; $lines=$items[$id]??[]; ?>
<article>
<div class="row-head">
<div><strong><?= h($r['requisition_no']) ?></strong><small><?= $tab==='pending'||!$r['approve_date']?'ขอเบิก ':'ดำเนินการ ' ?><?= h(thaiDate($tab==='pending'?$r['request_date']:($r['approve_date'] ?: $r['request_date']))) ?></small></div>
<div><b><?= h($r['unit_name']) ?></b><small>คลังจ่าย <?= h($r['warehouse_name']) ?></small><small>ผู้ขอ <?= h($r['full_name']??'–') ?></small></div>
<div><?= count($lines) ?> รายการ<small><?= h($lines[0]['material_name']??'–') ?><?= count($lines)>1?' และอื่น ๆ':'' ?></small></div>
<div class="actions">
<button type="button" data-qr="<?= h($r['requisition_no']) ?>"><?= uiIcon('qr') ?>ดู QR</button>
<a href="../report_pdf.php?type=requisition&amp;req_id=<?= $id ?>" target="_blank" rel="noopener"><?= uiIcon('pdf') ?>PDF</a>
<button class="primary" aria-expanded="false" aria-controls="detail<?= $id ?>"><?= uiIcon($review?'file':'eye') ?><?= $review?'ตรวจจ่าย':'รายละเอียด' ?></button>
</div></div>
<?php if ($tab==='rejected'): ?><p class="reason">เหตุผลที่ไม่อนุมัติ <?= h($r['rejection_reason']?:'ไม่ได้ระบุ') ?></p><?php endif ?>
<section id="detail<?= $id ?>" hidden>
<p>หมายเหตุ <?= h($r['note']?:'–') ?> <?= $r['approve_date']?' · วันที่ขอเบิก '.h(thaiDate($r['request_date'])):'' ?></p>
<form method="post" action="../unit/borrow_action.php">
<?php if ($review): ?>
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<input type="hidden" name="requisition_id" value="<?= $id ?>">
<input type="hidden" name="redirect_to" value="admin/requisitions.php<?= $link($tab,$page) ?>">
<?php endif ?>
<?php foreach ($lines as $item): ?>
<div class="material"><div><?= h($item['material_name']) ?><small><?= h($item['material_code']) ?></small></div>
<span>ขอ <?= (int)$item['quantity_requested'] ?> <?= h($item['unit_unit']) ?></span>
<?php if ($review): ?>
<span>คงเหลือ <?= (int)$item['stock'] ?></span>
<label>จ่าย <input type="number" name="items[<?= (int)$item['item_id'] ?>]" min="0" max="<?= max(0,min((int)$item['stock'],(int)$item['quantity_requested'])) ?>" value="<?= (int)$item['quantity_requested'] ?>" required></label>
<?php elseif ($tab!=='pending'): ?><span>จ่าย <?= $tab==='rejected'?0:(int)$item['quantity_approved'] ?></span><?php endif ?>
</div>
<?php endforeach ?>
<?php if ($review): ?>
<div class="decision">
<button class="primary" name="action" value="approve_requisition" <?= !$lines?'disabled':'' ?>><?= uiIcon('approved') ?>ยืนยันอนุมัติจ่าย</button>
<input name="rejection_reason" placeholder="เหตุผลกรณีไม่อนุมัติ" aria-label="เหตุผลกรณีไม่อนุมัติ" maxlength="255">
<button class="deny" name="action" value="reject_requisition" formnovalidate><?= uiIcon('rejected') ?>ไม่อนุมัติ</button>
</div>
<?php endif ?>
</form></section></article>
<?php endforeach ?>
<footer><?php if ($page>1): ?><a href="<?= $link($tab,$page-1) ?>">ก่อนหน้า</a><?php endif ?>
หน้า <?= $page ?> จาก <?= $pages ?>
<?php if ($page<$pages): ?><a href="<?= $link($tab,$page+1) ?>">ถัดไป</a><?php endif ?></footer>
<dialog id="reqQr"><h2>QR ใบขอเบิก</h2><div id="qrImage"></div><p id="qrNumber"></p><form method="dialog"><button>ปิด</button></form></dialog>
</main>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
document.querySelectorAll('.rq button[aria-controls]').forEach(btn=>btn.onclick=()=>{
    const panel=document.getElementById(btn.getAttribute('aria-controls'));
    panel.hidden=!panel.hidden;
    btn.setAttribute('aria-expanded',String(!panel.hidden));
});
document.querySelectorAll('[data-qr]').forEach(btn=>btn.onclick=()=>{
    const box=document.getElementById('qrImage');
    box.replaceChildren();
    document.getElementById('qrNumber').textContent=btn.dataset.qr;
    document.getElementById('reqQr').showModal();
    if(window.QRCode) new QRCode(box,{text:btn.dataset.qr,width:200,height:200});
    else box.textContent='โหลด QR ไม่สำเร็จ กรุณาใช้เลขที่ใบเบิก';
});
document.querySelectorAll('.rq section form').forEach(form=>form.onsubmit=e=>{
    if (!e.submitter?.value) return false;
    if(e.submitter.value==='reject_requisition' && !form.rejection_reason.value.trim()){
        form.rejection_reason.focus(); alert('กรุณาระบุเหตุผลที่ไม่อนุมัติ'); return false;
    }
    return confirm(e.submitter.value==='reject_requisition'?'ยืนยันไม่อนุมัติใบนี้?':'ยืนยันจ่ายและตัดสต็อกคลังกลางตามจำนวนที่ระบุ?');
});
</script></body></html>
