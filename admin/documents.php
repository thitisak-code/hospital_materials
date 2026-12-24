<?php
require_once __DIR__.'/../config.php';
if (!warehouseManager()) checkAuth('super_admin');
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/document_import.php';
require_once __DIR__.'/../includes/document_store.php';
require_once __DIR__.'/../includes/document_export.php';
require_once __DIR__.'/../includes/document_pdf.php';
require_once __DIR__.'/../includes/document_settings.php';

function sendDocument(string $name,string $bytes,bool $pdf): never {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Type: '.($pdf?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
    $disposition=$pdf?'inline':'attachment';
    header("Content-Disposition: $disposition; filename*=UTF-8''".rawurlencode($name));
    echo $bytes;
    exit;
}

$year=(int)($_POST['year']??$_GET['year']??((int)date('Y')+543+(date('n')>=10)));
$id=(int)($_GET['id']??0);
$history=[];
$notice=$_SESSION['doc_notice']??null;
unset($_SESSION['doc_notice']);
try {
    if ($year<2500 || $year>2699) throw new DomainException('เลือกปีงบประมาณ พ.ศ. 2500–2699');
    if (isset($_GET['download'])) {
        $file=docFetch($pdo,(int)$_GET['download'],true);
        sendDocument($file['original_name'],$file['original'],$file['kind']==='pdf');
    }
    if (isset($_GET['export'])) {
        $kind=$_GET['export'];
        $hospital=documentHospital();
        $office=trim((string)($_GET['office']??''));
        if (mb_strlen($office)>120) throw new DomainException('ชื่อหน่วยงานต้องไม่เกิน 120 ตัวอักษร');
        if ($kind==='saved') {
            $saved=docFetch($pdo,$id);
            $year=(int)$saved['fiscal_year'];
            $doc=json_decode($saved['parsed'],true,512,JSON_THROW_ON_ERROR);
            $kind=$doc['kind'];
            if (!in_array($kind,['network','plan3','plan6'],true)) throw new DomainException('กรุณาเลือกไฟล์ Excel');
            // Earlier imports did not store formula overrides or the summary roster.
            if (!isset($doc['layout'])) {
                $path=tempnam(sys_get_temp_dir(),'xls');
                if (!$path) throw new RuntimeException('Cannot create workbook scratch file');
                try {
                    file_put_contents($path,docFetch($pdo,$id,true)['original']);
                    $doc=docImport($path,'xlsx',$year);
                } finally { unlink($path); }
            }
            sendDocument("$kind-$year-rebuilt.xlsx",docWorkbook($kind,$year,$doc['rows'],$hospital,$doc,$office),false);
        }
        if (in_array($kind,['departments','details','inspection'],true)) {
            $month=(int)($_GET['month']??0);
            $report=docReport($pdo,$kind,$year,trim($_GET['invoice']??''),$month);
            sendDocument("$kind-$year-$month.pdf",docPdf($report,$year,$hospital,$month,documentProfile($kind)['recipient']),true);
        }
        if (!in_array($kind,['plan3','plan6','network'],true)) throw new DomainException('ไม่พบแบบเอกสาร');
        $lines=isset($_GET['blank'])?[]:docLive($pdo,$kind,$year);
        sendDocument("$kind-$year.xlsx",docWorkbook($kind,$year,$lines,$hospital,null,$office),false);
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        try { verifyFormToken(); } catch (RuntimeException $e) { throw new DomainException($e->getMessage()); }
        if (isset($_POST['catalog'])) {
            $file=docFetch($pdo,(int)$_POST['catalog']);
            $id=$file['document_id'];
            $year=$file['fiscal_year'];
            $count=docCatalog($pdo,json_decode($file['parsed'],true,512,JSON_THROW_ON_ERROR));
            $_SESSION['doc_notice']="เพิ่มทะเบียนใหม่ $count รายการ ข้ามรายการที่ชื่อและหน่วยตรงกับทะเบียนเดิม";
        } else {
            $upload=$_FILES['file']??[];
            if (($upload['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']))
                throw new DomainException('อัปโหลดไม่สำเร็จ กรุณาตรวจขนาดไฟล์แล้วลองใหม่');
            $id=docSave($pdo,$upload['tmp_name'],$upload['name'],$year,(int)$_SESSION['user_id']);
            $_SESSION['doc_notice']='เปิดเอกสารในคลังแล้ว หากไฟล์ซ้ำในปีเดียวกัน ระบบจะใช้รายการเดิม';
        }
        header("Location: documents.php?year=$year&id=$id#view",true,303);
        exit;
    }
    if ($id) {
        $file=docFetch($pdo,$id);
        $year=(int)$file['fiscal_year'];
        $doc=json_decode($file['parsed'],true,512,JSON_THROW_ON_ERROR);
    }
    $q=$pdo->prepare('SELECT document_id,original_name,kind,row_count,created_at FROM material_documents WHERE fiscal_year=? ORDER BY document_id DESC');
    $q->execute([$year]);
    $history=$q->fetchAll();
} catch (DomainException $e) {
    $error=$e->getMessage();
} catch (Throwable $e) {
    error_log('Documents: '.$e->getMessage());
    $error='ดำเนินการไม่สำเร็จ กรุณาตรวจสิทธิ์ฐานข้อมูล ตาราง material_documents และพื้นที่ไฟล์ชั่วคราว';
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>นำเข้า / ส่งออกเอกสาร | Hospital Materials</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/app.css">
<style>
main{max-width:1250px;margin:auto;padding:24px 4%}
.panel{background:white;border:1px solid #dce5eb;border-radius:16px;padding:clamp(16px,3vw,26px);height:100%;min-width:0}
h1,h2{font-weight:700;color:#123e40}h1{font-size:1.55rem}h2{font-size:1.12rem}
.btn-success{background:#116961;border-color:#116961}
small,.hint{color:#536879;font-size:.88rem}
.gridbox{overflow:auto;max-height:62vh}
.gridbox th{position:sticky;top:0;background:#e5f3f1;z-index:1}
.gridbox td,.gridbox th{white-space:nowrap;text-align:right}
.gridbox :is(td,th):first-child{text-align:left;position:sticky;left:0;max-width:42vw;white-space:normal;overflow-wrap:anywhere}
.gridbox th:first-child{z-index:2}
.filename{overflow-wrap:anywhere;min-width:0}
</style>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
</head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
<h1 class="mb-0">นำเข้า / ส่งออกเอกสาร</h1>
<a class="btn btn-success" href="warehouse_forms.php">แบบรายงานคลังและใบพัสดุ 7 แบบ</a>
<form class="d-flex align-items-center gap-2"><label for="year">ปีงบประมาณ พ.ศ.</label>
<input class="form-control" style="width:105px" required type="number" min="2500" max="2699" id="year" name="year" value="<?= $year ?>">
<button class="btn btn-outline-success">แสดงปีนี้</button></form></div>
<?php if (isset($error)): ?><div role="alert" class="alert alert-danger"><?= h($error) ?></div>
<?php elseif ($notice): ?><div role="status" class="alert alert-success"><?= h($notice) ?></div><?php endif ?>
<div class="row g-3">
<div class="col-lg-5"><section class="panel">
<h2><i class="fa-solid fa-file-arrow-up me-2"></i>นำเข้าเอกสาร ปี <?= $year ?></h2>
<p class="hint">บันทึกแผนจัดซื้อ รายงาน รพ.สต. หรือเอกสารสแกน โดยไม่เปลี่ยนยอดสต็อก</p>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= formToken() ?>"><input type="hidden" name="year" value="<?= $year ?>">
<label for="file" class="mb-2">เลือกไฟล์ .xlsx หรือ .pdf ไม่เกิน 8 MB</label>
<input class="form-control mb-3" required type="file" name="file" id="file" accept=".xlsx,.pdf">
<button class="btn btn-success w-100">นำเข้าและดูรายละเอียด</button>
</form><p class="hint mt-3 mb-0">Excel ใช้หัวตารางเดิมและบันทึกผลสูตรก่อนอัปโหลด ส่วน PDF เก็บต้นฉบับโดยไม่อ่านข้อความจากภาพ</p>
</section></div>
<div class="col-lg-7"><section class="panel">
<h2><i class="fa-solid fa-file-arrow-down me-2"></i>ส่งออกจากระบบ ปี <?= $year ?></h2>
<form id="exportForm" target="_blank" rel="noopener"><input type="hidden" name="year" value="<?= $year ?>">
<select class="form-select my-3" name="export" aria-label="แบบเอกสาร" id="kind">
<?php foreach (DOC_TYPES as $k=>$label) if ($k!=='pdf'): ?><option value="<?= $k ?>">Excel · <?= h($label) ?></option><?php endif ?>
<option value="departments">PDF · สรุปการจ่ายแยกหน่วยงาน</option>
<option value="details">PDF · รายละเอียดการจ่ายคลังกลาง</option>
<option value="inspection">PDF · ใบตรวจรับพัสดุ (ร่าง)</option></select>
<label class="d-block mb-3" id="excelOffice">ชื่อหน่วยงานบนหัวแผนจัดซื้อ
<input type="text" class="form-control" name="office" maxlength="120" placeholder="เช่น งานวัสดุการแพทย์"></label>
<select id="month" name="month" class="form-select mb-3" aria-label="ช่วงเวลารายงาน PDF">
<option value="0">ทั้งปีงบประมาณ</option>
<?php foreach ([10,11,12,...range(1,9)] as $m): ?>
<option value="<?= $m ?>"><?= DOC_MONTHS[$m].' '.($year-($m>=10)) ?></option>
<?php endforeach ?>
</select>
<input id="invoice" name="invoice" class="form-control mb-3" aria-label="เลขที่เอกสารรับเข้า" placeholder="เลขที่เอกสารรับเข้า" maxlength="50">
<div class="d-flex gap-2 flex-wrap"><button class="btn btn-success">ส่งออกข้อมูลคลัง</button>
<button class="btn btn-outline-success" id="blank" name="blank" value="1">ดาวน์โหลดแบบเปล่า</button></div>
</form>
<p class="hint mt-3 mb-0" id="hint"></p>
</section></div></div>
<?php if (isset($doc)):
$network=$doc['kind']==='network'; ?>
<section class="panel my-3" id="view">
<div class="d-flex justify-content-between gap-3 align-items-center flex-wrap">
<div class="filename"><h2><?= h($file['original_name']) ?></h2>
<small><?= DOC_TYPES[$doc['kind']] ?> · ปี <?= $year ?></small></div>
<a class="btn btn-outline-success" target="_blank" rel="noopener" href="?download=<?= $id ?>">ดาวน์โหลดต้นฉบับ</a></div>
<?php foreach (array_slice($doc['warnings'],0,10) as $warning): ?><div class="alert alert-warning py-2 mt-2"><?= h($warning) ?></div><?php endforeach ?>
<?php if ($doc['rows']): ?>
<form class="border rounded-3 p-3 mt-3" method="get" target="_blank" rel="noopener">
<input type="hidden" name="id" value="<?= (int)$id ?>">
<input type="hidden" name="export" value="saved">
<div class="d-flex flex-wrap align-items-center gap-2">
<?php if (!$network): ?><input class="form-control" style="max-width:320px" name="office" maxlength="120" aria-label="ชื่อหน่วยงานบนหัวแผน" placeholder="ชื่อหน่วยงานบนหัวแผน (ถ้ามี)"><?php endif ?>
<button class="btn btn-success">ส่งออก Excel จากข้อมูลที่นำเข้า</button></div>
<div class="hint mt-2">ใช้ข้อมูลของไฟล์นี้และชื่อโรงพยาบาลจากการตั้งค่า คำนวณสูตรใหม่โดยคงตัวเลขที่กรอกเองไว้ ไม่มีผลต่อสต็อก</div>
</form>
<p class="mt-3"><strong><?= count($doc['rows']) ?> <?= $network?'หน่วยงาน':'รายการ' ?></strong>
· <?= $network?'จ่ายรวม':'มูลค่าแผน' ?> <?= number_format(array_sum(array_column($doc['rows'],$network?2:count($doc['headers'])-5)),2) ?> บาท</p>
<div class="gridbox"><table class="table table-bordered table-sm table-hover mb-0"><thead><tr>
<?php foreach ($doc['headers'] as $heading): ?><th><?= h($heading) ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($doc['rows'] as $line): ?><tr><?php foreach ($line as $v): ?><td><?= h(is_float($v)?number_format($v,2):($v??'—')) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$network): ?>
<form method="post" class="mt-3" onsubmit="return confirm('ยืนยันเพิ่มพัสดุใหม่พร้อมราคาในแผนและยอดเริ่มต้น 0 โดยข้ามชื่อและหน่วยที่มีอยู่แล้ว?')">
<input type="hidden" name="csrf" value="<?= formToken() ?>">
<button class="btn btn-outline-success" name="catalog" value="<?= $id ?>">เพิ่มรายการใหม่เข้าทะเบียนพัสดุ</button>
<div class="hint mt-2">เทียบชื่อและหน่วยนับ ใช้รหัส PLAN อัตโนมัติ ตั้งราคาตามแผน (ช่องว่างเป็น 0) และเริ่มสต็อกที่ 0</div>
</form><?php endif; endif ?>
</section><?php endif ?>
<section class="panel mt-3"><h2>เอกสารที่นำเข้า ปี <?= $year ?></h2>
<?php if (!$history): ?><p class="hint mb-0">ยังไม่มีเอกสารในปีนี้</p><?php endif ?>
<?php foreach ($history as $item): ?>
<div class="d-flex align-items-center justify-content-between border-top py-3 gap-2 flex-wrap">
<div class="filename"><a href="?id=<?= (int)$item['document_id'] ?>#view" class="link-success fw-semibold"><?= h($item['original_name']) ?></a><br>
<small><?= h($item['created_at']) ?> · <?= DOC_TYPES[$item['kind']] ?> <?= $item['row_count']?' · '.(int)$item['row_count'].' รายการ':'' ?></small></div>
<a class="btn btn-light btn-sm" target="_blank" rel="noopener" href="?download=<?= (int)$item['document_id'] ?>">ดาวน์โหลด</a></div>
<?php endforeach ?>
</section></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const kind=document.querySelector('#kind'), invoice=document.querySelector('#invoice');
function changeForm(){
 const k=kind.value;
 invoice.hidden=invoice.disabled=k!=='inspection';
 invoice.required=!invoice.disabled;
 const excel=['plan3','plan6','network'].includes(k);
 const office=document.getElementById('excelOffice');
 office.classList.toggle('d-none',!k.startsWith('plan'));
 office.classList.toggle('d-block',k.startsWith('plan'));
 office.querySelector('input').disabled=!k.startsWith('plan');
 document.querySelector('#blank').hidden=!excel;
 const month=document.querySelector('#month');
 month.hidden=month.disabled=excel;
 document.querySelector('#hint').textContent=k.startsWith('plan')?
 'ใช้ยอดจ่ายย้อนหลังและสต็อกคลังกลางปัจจุบันเป็นยอดยกมา กรอกประมาณการใช้ใน Excel เพื่อคำนวณยอดซื้อและแบ่ง 4 งวด':
 k==='inspection'?'ใช้เลขที่อ้างอิงการรับซื้อในคลังกลาง ตรวจสอบข้อมูลก่อนลงนาม':
 'รวมการเบิก จ่ายตรง และเติมพัสดุทุกหน่วยย่อย ตั้งแต่ตุลาคมถึงกันยายน'+(k==='network'?' แยกแล็บตามชื่อหมวด ส่วนที่เหลือจัดเป็นวัสดุการแพทย์ กรอกงบแผนในชีตแรก':'');
}
kind.addEventListener('change',changeForm);changeForm();
</script></body></html>
