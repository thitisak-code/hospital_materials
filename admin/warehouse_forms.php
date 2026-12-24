<?php
require_once __DIR__.'/../config.php';
if (!warehouseManager()) checkAuth('super_admin');
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/warehouse_pdf.php';
$isPost=$_SERVER['REQUEST_METHOD']==='POST';
$preview=!$isPost && isset($_GET['preview']);
$p=$isPost?$_POST:$_GET;
$k=$p['kind']??'department';
if (!isset(WH_FORMS[$k])) $k='department';
$single=in_array($k,['inspection','issue','request'],true);
if ($k==='reserve') $p['end']??=date('Y-m-d',strtotime('last day of previous month'));
$error='';$choices=[];
try {
    $o=whOptions($p);
    if ($isPost || $preview) {
        if ($preview) {
            require_once __DIR__.'/../includes/warehouse_preview.php';
            $pdf=whPreview($k);
        } else {
            verifyFormToken();
            $pdo->beginTransaction();
            $data=whData($pdo,$o);
            if ($k==='department' && $o['layout']==='original' && isset($p['with_cost'])) {
                $data['costReport']=whData($pdo,array_replace($o,['kind'=>'cost']));
            }
            $pdo->commit();
            $pdf=whPdf($o,$data);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.($preview?'preview-'.$k:$k.'-'.$o['end']).'.pdf"');
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }
    if ($single) $choices=whChoices($pdo,$o);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof DomainException || get_class($e)===RuntimeException::class) $error=$e->getMessage();
    else {error_log($e->getMessage());$error='สร้างเอกสารไม่ได้ กรุณาตรวจสอบข้อมูลและการตั้งค่า PDF';}
    if ($isPost || $preview) {
        http_response_code(422);
        echo '<!doctype html><html lang="th"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ตรวจสอบข้อมูล</title><link rel="stylesheet" href="../assets/typography.css"><main style="margin:10vh auto;max-width:560px;padding:24px"><h2>'.h($error).'</h2>กลับไปแก้ไขข้อมูลในแท็บเดิมแล้วส่งออกอีกครั้ง</main></html>';
        exit;
    }
}
$units=whQuery($pdo,'SELECT unit_id,unit_code,unit_name FROM units ORDER BY unit_code');
$doc=documentProfile($k);
function whInput($name,$label,$type='text',$value='',$placeholder='') {
    echo '<label>'.h($label).'<input class="form-control" name="'.$name.'" type="'.$type.'" maxlength="200" value="'.h($value).'" placeholder="'.h($placeholder).'"></label>';
}
?>
<!doctype html><html lang="th"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>แบบรายงานคลัง | <?= h(documentHospital()) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<?php foreach (['app','shell','surfaces','typography','print-thai'] as $sheet): ?>
<link rel="stylesheet" href="../assets/<?= $sheet ?>.css?v=3">
<?php endforeach ?>
<style>
main{max-width:1100px;margin:auto;padding:24px}
.wh-box{padding:clamp(15px,3vw,25px);background:white;border:1px solid #dae5e8;border-radius:16px;margin:16px 0}
.wh-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(245px,100%),1fr));gap:14px}
.wh-box label{display:block;min-width:0;color:#274848}.wh-box input,.wh-box select{margin-top:5px}
.wh-box h2{font-size:1.16rem;color:#09665e;margin-bottom:16px}
.wh-box small{display:block;margin-top:10px;color:#516578}.wh-box .span-all{grid-column:1/-1}
</style></head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
<h1 class="h3 mb-0">แบบรายงานคลังและใบพัสดุ</h1><a href="document_settings.php">ตั้งค่าเอกสาร</a></div>
<p class="text-muted mt-2"><?= h(documentHospital()) ?> · PDF ขนาด A4 · เปิดในแท็บใหม่</p>
<?php if ($error): ?><div class="alert alert-warning"><?= h($error) ?></div><?php endif ?>
<form method="post" target="_blank" rel="noopener" id="exportForm">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<section class="wh-box">
<h2>1. เลือกแบบและช่วงข้อมูล</h2>
<div class="wh-grid">
<label class="span-all">แบบเอกสาร<select class="form-select" name="kind" id="kind" onchange="location.href='?kind='+this.value">
<?php foreach (WH_FORMS as $id=>$title): ?><option value="<?= $id ?>" <?= $k===$id?'selected':'' ?>><?= h($title) ?></option><?php endforeach ?>
</select></label>
<div class="span-all"><a class="btn btn-outline-success" target="_blank" rel="noopener" href="?kind=<?= $k ?>&amp;preview=1">ดูตัวอย่างแบบพิมพ์ด้วยข้อมูลจำลอง</a></div>
<label class="span-all">รูปแบบกระดาษ<select class="form-select" name="layout" id="layout">
<option value="original" <?= ($p['layout']??'')!=='compact'?'selected':'' ?>>ตามเอกสารตัวอย่าง · <?= h(['ledger'=>'แบบ พ. 3102–7 แนวนอน','request'=>'แบบ พ. ๓๑๐๑','issue'=>'ใบจ่ายเส้นประ','inspection'=>'แบบลงนามคณะกรรมการ','department'=>'รายงานแยกตามแผนก','cost'=>'รายงาน High Cost','reserve'=>'รายงานคงคลังรายเดือน'][$k]) ?></option>
<option value="compact" <?= ($p['layout']??'')==='compact'?'selected':'' ?>>แบบกระชับ</option>
</select></label>
<?php
if ($k!=='reserve') whInput('from','ตั้งแต่วันที่','date',$p['from']??date('Y-m-01'));
whInput('end',$k==='reserve'?'เลือกวันใดก็ได้ในเดือนที่ปิดแล้ว':'ถึงวันที่','date',$p['end']??date('Y-m-d'));
if ($k!=='inspection'): ?>
<label>หน่วยงาน / คลัง<select class="form-select" name="unit" required>
<?php if ($k!=='ledger'): ?><option value="0">ทุกหน่วยงาน</option><?php endif ?>
<?php foreach ($units as $u): if ($u['unit_id']==1 && !in_array($k,['ledger','reserve'],true)) continue; ?>
<option value="<?= (int)$u['unit_id'] ?>" <?= ($p['unit']??0)==$u['unit_id']?'selected':'' ?>><?= h($u['unit_code'].' · '.$u['unit_name']) ?></option>
<?php endforeach ?></select></label>
<?php endif ?>
<?php if ($k==='ledger'): ?>
<label class="span-all">พัสดุ<select class="form-select" name="material" required><option value="">เลือกรหัสและชื่อพัสดุ</option>
<?php foreach (whQuery($pdo,'SELECT material_id,material_code,material_name FROM materials ORDER BY material_code') as $m): ?>
<option value="<?= (int)$m['material_id'] ?>"><?= h($m['material_code'].' · '.$m['material_name']) ?></option>
<?php endforeach ?></select></label>
<?php elseif (!$single): ?>
<label>หมวดพัสดุ<select class="form-select" name="category"><option value="">ทุกหมวด</option>
<?php foreach (whQuery($pdo,"SELECT DISTINCT category FROM materials WHERE category<>'' ORDER BY category") as $m): ?><option><?= h($m['category']) ?></option><?php endforeach ?>
</select></label>
<?php whInput('low','ตั้งแต่รหัสพัสดุ','text','','ไม่จำกัด');whInput('high','ถึงรหัสพัสดุ','text','','ไม่จำกัด');
if ($k==='cost') whInput('limit','จำนวนอันดับ (0 แสดงทั้งหมด)','number','25');
if ($k==='department'): ?>
<div id="costOptions" class="span-all">
<label class="mb-2"><input type="checkbox" name="with_cost" checked> แนบรายงาน High Cost ในไฟล์เดียวกัน</label>
<?php whInput('limit','จำนวนอันดับ High Cost (0 แสดงทั้งหมด)','number','25'); ?>
</div>
<script>
const layoutSelect=document.getElementById('layout');
function showCost(){document.getElementById('costOptions').hidden=layoutSelect.value!=='original';}
layoutSelect.addEventListener('change',showCost);showCost();
</script>
<?php endif;
if ($k==='reserve') whInput('signer','ชื่อผู้รายงาน','text',$_SESSION['full_name']??'');
endif ?>
</div>
<?php if ($single): ?>
<button type="button" id="refresh" class="btn btn-outline-success mt-3">ค้นหาเอกสารตามช่วงวันที่</button>
<?php elseif ($k==='ledger' || $k==='reserve'): ?>
<small>คำนวณจำนวนย้อนหลังจากยอดปัจจุบันและประวัติรับจ่าย บัญชีคุมใช้ FIFO เมื่อประวัติและราคาครบ กรณีอื่นใช้ราคาทะเบียนปัจจุบันตีมูลค่าคงเหลือ โปรดตรวจสอบความครบถ้วนของประวัติก่อนลงนาม</small>
<?php else: ?><small>รวมรายการรับจากคลังกลางตามใบเบิก จ่ายตรง และเติมสต็อก เฉพาะที่มีประวัติโอนเข้าหน่วยงานแล้ว</small><?php endif ?>
</section>
<?php if ($single): ?>
<section class="wh-box">
<h2>2. เลือก<?= $k==='inspection'?'รายการรับซื้อ':'รายการจ่าย' ?>และกรอกข้อมูลประกอบ</h2>
<div class="wh-grid">
<label class="span-all">เอกสารต้นทาง<select name="source" id="source" class="form-select" required>
<option value=""><?= $choices?'เลือกเลขอ้างอิง':'ไม่พบรายการ ลองเปลี่ยนช่วงวันที่แล้วค้นหาอีกครั้ง' ?></option>
<?php foreach ($choices as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= h(whDay($c['day']).' · '.$c['reference_id'].' · '.($c['supplier']??$c['unit_name']).' · '.$c['lines'].' รายการ') ?></option>
<?php endforeach ?></select></label>
<?php
whInput('number','เลขที่เอกสาร','text','','ใช้เลขอ้างอิงต้นทาง');
whInput('bill','เลขที่บิล / ใบส่งของ','text','',$k==='inspection'?'ใช้เลขรับเข้า':'');
if ($k!=='issue') whInput('date','วันที่เอกสาร','date');
if ($k==='inspection') {
    whInput('recipient','เรียน','text',$doc['recipient']?:'ผู้อำนวยการ'.$doc['hospital']);
    whInput('order','เลขคำสั่ง / บันทึกอนุมัติ'); whInput('order_date','วันที่อนุมัติ','date');
    whInput('contract','เลขสัญญา / ใบสั่งซื้อ'); whInput('contract_date','วันที่ทำสัญญา','date');
    whInput('delivery','วันที่ส่งมอบ','date'); whInput('inspection_date','วันที่ตรวจรับ','date');
    whInput('result','ผลการตรวจรับ');whInput('decision','มติคณะกรรมการ');
    foreach (['chair'=>'ประธานกรรมการ','member1'=>'กรรมการคนที่ 1','member2'=>'กรรมการคนที่ 2'] as $key=>$label) whInput($key,$label);
} elseif ($k==='request') { ?>
<label>ประเภท<select class="form-select" name="mode"><option value="request">เบิก</option><option value="return">ส่งคืนเต็มจำนวนตามใบจ่าย</option></select></label>
<label>ลักษณะการเบิก<select name="basis" class="form-select"><option value="">เว้นว่าง</option><option>ขั้นต้น</option><option>ทดแทน</option><option>ยืม</option></select></label>
<?php whInput('reference','ทะเบียนเอกสาร','text','','ใช้เลขอ้างอิงต้นทาง'); ?>
<?php whInput('destination','ถึง','text',$doc['office']);whInput('needed','วันที่ต้องการ','date');whInput('fund','ประเภทเงิน');whInput('purpose','ประเภทพัสดุ / บัญชี'); }
?>
</div>
<small>รวมรายการเลขอ้างอิงเดียวกันในวันเดียวกันและ<?= $k==='inspection'?'ผู้ขายเดียวกัน':'หน่วยงานเดียวกัน' ?> กรุณาตรวจสอบก่อนลงนาม การพิมพ์ไม่เปลี่ยนยอดคลังหรือบันทึกการอนุมัติ</small>
</section>
<?php endif ?>
<div class="d-flex flex-wrap justify-content-between gap-3 align-items-center">
<a href="documents.php">นำเข้า / ส่งออกเอกสาร</a><button id="export" class="btn btn-success px-4" <?= $single && !$choices?'disabled':'' ?>>เปิด PDF ในแท็บใหม่</button></div>
</form></main>
<?php if ($single): ?>
<script>
const fields=document.getElementById('exportForm').elements;
const filterKeys=['kind','from','end','unit'].filter(k=>fields[k]);
const refresh=document.getElementById('refresh');
for(const key of filterKeys) fields[key].addEventListener('change',()=>{
    document.getElementById('source').disabled=true;
    document.getElementById('export').disabled=true;
    refresh.className='btn btn-success mt-3';
});
refresh.onclick=()=>{location.search=new URLSearchParams([...filterKeys,'layout'].map(k=>[k,fields[k].value])).toString()};
</script>
<?php endif ?>
</body></html>
