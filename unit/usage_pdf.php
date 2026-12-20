<?php
ini_set('display_errors','0');
require_once __DIR__.'/../config.php';
checkAuth();
require_once __DIR__.'/../includes/usage_service.php';
require_once __DIR__.'/../includes/thai_pdf.php';
header('Cache-Control: private, no-store');
try {
    $unit=usageUnit($_SESSION,$_GET['unit_id']??null);
} catch (RuntimeException $e) {
    http_response_code(403);
    exit('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้');
}
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$stmt=$pdo->prepare("SELECT u.*, un.unit_name, b.usage_no, b.tags, usr.full_name,
    COALESCE(u.material_label,m.material_name) AS item_name,
    COALESCE(u.unit_label,m.unit_unit) AS item_unit
    FROM unit_usages a
    JOIN unit_usages u ON u.unit_id=a.unit_id AND
        (u.usage_id=a.usage_id OR (a.batch_id>0 AND u.batch_id=a.batch_id))
    JOIN units un ON un.unit_id=u.unit_id
    LEFT JOIN unit_usage_batches b ON b.batch_id=u.batch_id AND b.unit_id=u.unit_id
    LEFT JOIN materials m ON m.material_id=u.material_id
    LEFT JOIN users usr ON usr.user_id=u.user_id
    WHERE a.usage_id=? AND a.unit_id=? ORDER BY u.usage_id");
$stmt->execute([(int)$id,$unit]);
$lines=$stmt->fetchAll();
if (!$lines) { http_response_code(404); exit('ไม่พบใบเบิกใช้'); }
$first=$lines[0];
$ref=$first['usage_no']??'#'.$first['usage_id'];
$hospital=getSetting('hospital_name','โรงพยาบาล');
$printed=thaiDate(date('Y-m-d H:i:s'));
$wrap=static function($value,int $limit=32): string {
    $text=trim((string)$value);
    if ($text==='') return '–';
    // Give mPDF break points even inside long, unspaced catalogue codes.
    $text=preg_replace_callback('/\S{'.$limit.',}/u',static function($match) use ($limit) {
        preg_match_all('/\X/u',$match[0],$chars);
        return implode("\u{200B}",array_map('implode',array_chunk($chars[0],$limit)));
    },$text);
    return nl2br(h($text),false);
};
ob_start();
?>
<style>
body{font-family:hmsarabun;font-size:16pt;color:#111;line-height:1.18}
h1{text-align:center;font-size:23pt;margin:0 0 1mm}
.hospital{text-align:center;font-size:18pt;font-weight:bold;margin-bottom:4mm}
.meta{border-top:0.4mm solid #222;padding-top:2mm}
.usage-lines{width:100%;border-collapse:collapse;margin:4mm 0 0;font-size:15pt}
.usage-lines th,.usage-lines td{border:0.25mm solid #333;padding:1.3mm 1mm;text-align:center;vertical-align:middle}
.usage-lines th{font-weight:bold;background-color:#f1f1f1}
thead{display:table-header-group}
tr,.summary{page-break-inside:avoid}
.usage-lines td.item{text-align:left}
.lot{font-size:13pt;color:#333}
.usage-lines td.qty{text-align:right}
.summary{margin-top:3mm;font-size:14pt}
</style>
<h1>ใบเบิกใช้พัสดุภายในหน่วยงาน</h1>
<div class="hospital"><?= $wrap($hospital,26) ?></div>
<div class="meta"><b>เลขที่ใบเบิก</b> <?= h($ref) ?> &nbsp;&nbsp; <b>วันที่เบิก</b> <?= h(thaiDate($first['used_at'])) ?></div>
<div><b>หน่วยงาน</b> <?= $wrap($first['unit_name']) ?></div>
<div><b>ผู้เบิกใช้</b> <?= $wrap($first['used_by']) ?> &nbsp;&nbsp; <b>ผู้บันทึก</b> <?= $wrap($first['full_name']) ?></div>
<div><b>วัตถุประสงค์</b> <?= $wrap($first['patient_or_purpose']) ?></div>
<?php if (trim((string)$first['tags'])!==''): ?><div><b>คำกำกับ</b> <?= $wrap($first['tags']) ?></div><?php endif ?>
<table class="usage-lines"><thead><tr>
<th width="7%">ลำดับ</th><th width="42%">รายการพัสดุ</th><th width="12%">หน่วยนับ</th>
<th width="12%">เบิก</th><th width="15%">คืน / ยกเลิก</th><th width="12%">สุทธิ</th>
</tr></thead><tbody>
<?php foreach ($lines as $i=>$line): ?>
<tr><td><?= $i+1 ?></td><td class="item"><?= $wrap($line['item_name'],13) ?>
<?php if (trim((string)$line['lot_no'])!==''): ?><br><span class="lot">เลขที่ล็อต <?= $wrap($line['lot_no'],14) ?></span><?php endif ?></td>
<td><?= $wrap($line['item_unit'],4) ?></td>
<td class="qty"><?= (int)$line['quantity'] ?></td>
<td class="qty"><?= (int)$line['returned_quantity'] ?></td>
<td class="qty"><?= $line['quantity']-$line['returned_quantity'] ?></td></tr>
<?php endforeach ?>
<tr><td colspan="6" class="item"><b>รวมทั้งสิ้น <?= count($lines) ?> รายการ</b></td></tr>
</tbody></table>
<div class="summary">จำนวนสุทธิเป็นยอดเบิกหลังหักจำนวนที่คืนหรือยกเลิก ณ วันที่พิมพ์เอกสาร<br>
พิมพ์เมื่อ <?= h($printed) ?></div>
<?php
$html=ob_get_clean();
try {
    $pdf=hospitalPdf();
    $pdf->SetTitle('ใบเบิกใช้พัสดุภายในหน่วยงาน '.$ref);
    $pdf->SetHTMLFooter('<div style="border-top:0.2mm solid #555;font-size:13pt;text-align:right">เลขที่ใบเบิก '.h($ref).' &nbsp; · &nbsp; หน้า {PAGENO} จาก {nbpg}</div>');
    $pdf->WriteHTML($html);
    $bytes=$pdf->Output('', 'S');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="usage-'.(int)$first['usage_id'].'.pdf"');
    echo $bytes;
} catch (Throwable $error) {
    if (function_exists('error_log')) error_log('Usage PDF '.get_class($error).' '.basename($error->getFile()).':'.$error->getLine());
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!doctype html><html lang="th"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ใบเบิกใช้พัสดุ <?= h($ref) ?></title>
    <style>
    @font-face{font-family:hmsarabun;src:url("../assets/fonts/THSarabun.ttf")}
    @font-face{font-family:hmsarabun;font-weight:700;src:url("../assets/fonts/THSarabun Bold.ttf")}
    @page{size:A4 portrait;margin:15mm}
    body{margin:0;overflow-wrap:anywhere}
    table{table-layout:fixed}
    tr,.summary{break-inside:avoid}
    @media screen{
        body{background:#eff2f5}
        main{box-sizing:border-box;width:100%;max-width:210mm;margin:auto;padding:clamp(10px,5vw,15mm);background:white}
        button{display:block;margin:12px auto;padding:10px 18px;background:#10665e;color:white;border:none;border-radius:6px}
    }
    @media print{button{display:none}main{width:100%;padding:0}}
    </style></head><body>
    <button onclick="document.fonts.ready.then(()=>window.print())">พิมพ์ / บันทึกเป็น PDF</button>
    <main><?= $html ?></main></body></html>
    <?php
}
