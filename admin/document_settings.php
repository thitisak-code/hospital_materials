<?php
require_once __DIR__.'/../config.php';
if (!warehouseManager()) checkAuth('super_admin');
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/document_settings.php';

$values=documentValues();
$fields=documentFields();
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        verifyFormToken();
        foreach ($fields as $key=>$label) {
            if (!is_string($_POST[$key]??null)) throw new DomainException('ข้อมูลไม่ครบ กรุณาโหลดหน้าใหม่');
            $values[$key]=trim($_POST[$key]);
            if (mb_strlen($values[$key])>160 || preg_match('/[\x00-\x1F]/',$values[$key])) {
                throw new DomainException($label.' ต้องเป็นข้อความบรรทัดเดียว ไม่เกิน 160 ตัวอักษร');
            }
        }
        $pdo->beginTransaction();
        foreach ($values as $key=>$value) updateSetting($pdo,'doc_'.$key,$value);
        $pdo->commit();
        setFlash('success','บันทึกแล้ว เอกสารที่สร้างใหม่จะใช้ค่าล่าสุด');
        header('Location: document_settings.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error=$e instanceof PDOException ? 'บันทึกไม่สำเร็จ กรุณาลองอีกครั้ง' : $e->getMessage();
    }
}
$flash=getFlash();
$defaults=array_fill_keys(array_keys($fields),'');
$defaults['office']=$values['office'];
$defaults['recipient']=$values['recipient'];
$base=documentProfile('inventory',$defaults);
$hints=['office'=>'งานคลังพัสดุและเวชภัณฑ์','phone'=>'เว้นว่างเพื่อไม่แสดงเบอร์โทร',
    'prefix'=>'เช่น สธ 0123.45','unit_prefix'=>'เช่น สธ 0123.01',
    'signer_name'=>'เว้นว่างเพื่อเขียนชื่อภายหลัง','signer'=>$base['signer'],'recipient'=>$base['signer']];
?>
<!doctype html>
<html lang="th"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ตั้งค่าเอกสาร | <?= h(documentHospital()) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<?php foreach (['app','shell','surfaces','typography','print-thai'] as $sheet): ?>
<link rel="stylesheet" href="../assets/<?= $sheet ?>.css?v=3">
<?php endforeach ?>
<style>
main{max-width:1060px;margin:auto;padding:24px}
.doc-panel{background:white;border:1px solid #dae6eb;border-radius:16px;padding:clamp(16px,3vw,28px);margin-bottom:18px}
.doc-panel h2{font-size:1.2rem;color:#125d59}
.doc-panel label{display:block;margin-bottom:5px}
.doc-panel input::placeholder{color:#687b89}
</style></head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main>
<h1 class="h3">ตั้งค่าเอกสาร</h1>
<p>ใช้ชื่อ <strong><?= h(documentHospital()) ?></strong> จาก <a href="settings.php">ตั้งค่าระบบ</a> และฟอนต์ TH SarabunPSK</p>
<?php if ($error || $flash): ?><div role="alert" class="alert alert-<?= $error?'danger':'success' ?>"><?= h($error ?: $flash['message']) ?></div><?php endif ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
<section class="doc-panel">
<h2>ข้อมูลบันทึกข้อความ</h2>
<p class="text-muted">กรอกชื่อส่วนราชการโดยไม่ต้องใส่ชื่อโรงพยาบาล ระบบจะเติมให้เอง เว้นเลขลำดับหนังสือไว้ให้กรอกเมื่อลงทะเบียน</p>
<div class="row g-3">
<?php foreach ($hints as $key=>$hint): ?>
<div class="col-md-6"><label for="<?= $key ?>"><?= h($fields[$key]) ?></label>
<input class="form-control" id="<?= $key ?>" name="<?= $key ?>" maxlength="160" placeholder="<?= h($hint) ?>" value="<?= h($values[$key]) ?>"></div>
<?php endforeach ?>
</div></section>
<section class="doc-panel">
<h2>ผู้รับหนังสือแยกตามประเภท PDF</h2>
<p class="text-muted">ระบุชื่อหรือตำแหน่งและปลายทาง เช่น ผู้อำนวยการสำนักงานเขตสุขภาพที่ 7 โดยไม่ต้องพิมพ์คำว่า “เรียน” หากเว้นว่าง ระบบจะใช้ค่าที่แสดงจาง ๆ ในช่อง</p>
<div class="row g-3">
<?php foreach (DOCUMENT_TYPES as $type=>$label): $key='to_'.$type; ?>
<div class="col-md-6"><label for="<?= $key ?>"><?= h($label) ?></label>
<input class="form-control" id="<?= $key ?>" name="<?= $key ?>" maxlength="160" value="<?= h($values[$key]) ?>" placeholder="<?= h(documentProfile($type,$defaults)['recipient'] ?: 'ไม่แสดงบรรทัดเรียน') ?>"></div>
<?php endforeach ?>
</div></section>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
<a href="documents.php">นำเข้า / ส่งออกเอกสาร</a>
<button class="btn btn-success px-4" type="submit">บันทึกการตั้งค่าเอกสาร</button>
</div>
</form></main>
<script>
const field = id => document.getElementById(id);
field('recipient').oninput = function () {
    for (const id of ['to_inventory','to_borrows','to_valuation']) field(id).placeholder=this.value.trim() || this.placeholder;
};
field('office').oninput = function () {
    field('to_unit').placeholder='หัวหน้า'+(this.value.trim() || this.placeholder)+' '+<?= json_encode(documentHospital(),JSON_HEX_TAG) ?>;
};
</script></body></html>
