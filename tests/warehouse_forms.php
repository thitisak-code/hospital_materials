<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/warehouse_pdf.php';
function h($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function getSetting($key,$default=''){return ['hospital_name'=>'โรงพยาบาลตัวอย่าง (ข้อมูลจำลอง)','doc_office'=>'งานวัสดุการแพทย์'][$key]??$default;}
function checkForm($ok,$label){if(!$ok)throw new Exception($label);}
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE units(unit_id INTEGER,unit_code,unit_name);
INSERT INTO units VALUES(1,'CENTRAL','คลังกลาง'),(2,'D12','กลุ่มงานทันตกรรม');
CREATE TABLE materials(material_id INTEGER,material_code,material_name,category,unit_price,unit_unit);
INSERT INTO materials VALUES(1,'24-TEST-001','วัสดุเคลือบหลุมร่องฟัน','วัสดุทันตกรรม',797.15,'ชิ้น');
CREATE TABLE unit_stocks(unit_id INTEGER,material_id INTEGER,quantity);
INSERT INTO unit_stocks VALUES(1,1,6),(2,1,11);
CREATE TABLE stock_movements(movement_id INTEGER PRIMARY KEY,unit_id INTEGER,material_id INTEGER,movement_type,reference_type,reference_id,supplier,created_at,quantity,unit_price,total_price,balance_after);
INSERT INTO stock_movements VALUES
(1,1,1,'in','receive_purchase','IN-001','บริษัท ตัวอย่าง จำกัด','2026-10-03 08:00',20,797.15,15943,20),
(2,1,1,'out','requisition','REQ-001',NULL,'2026-10-04 09:00',14,797.15,11160.10,6),
(3,2,1,'in','requisition','REQ-001',NULL,'2026-10-04 09:00',14,797.15,11160.10,14),
(4,2,1,'out','internal_usage','US1',NULL,'2026-10-05 09:00',3,797.15,2391.45,11),
(5,2,1,'in','usage_return','US1',NULL,'2026-10-06 09:00',1,797.15,797.15,12),
(6,2,1,'out','internal_usage','US2',NULL,'2026-11-06 09:00',1,797.15,797.15,11)");
checkForm(whBaht(1116010)==='หนึ่งหมื่นหนึ่งพันหนึ่งร้อยหกสิบบาทสิบสตางค์','words');
foreach (WH_FORMS as $kind=>$title) {
    $o=whOptions(['kind'=>$kind,'from'=>'2026-10-01','end'=>'2026-10-31','material'=>1,'unit'=>$kind==='ledger'?1:0,
        'order'=>'ทดสอบ 01/2569','order_date'=>'2026-10-01','contract'=>'PO-TEST','contract_date'=>'2026-10-02',
        'delivery'=>'2026-10-03','inspection_date'=>'2026-10-03','bill'=>'TEST-001']);
    if(in_array($kind,['request','issue','inspection'])) {
        $choices=whChoices($db,$o);
        checkForm(count($choices)===1,'choices');
        $o['source']=$choices[0]['id'];
    }
    $data=whData($db,$o);
    if($kind==='reserve') {
        checkForm($data['rows'][1]['month']===159430 && $data['rows'][1]['balance']===956580 && !$data['warn'],'reserve');
    } elseif($kind==='ledger') {
        checkForm($data['opening']===0 && count($data['rows'])===2 && !$data['warn'],'ledger');
    } else {
        checkForm($data['sum']===($kind==='inspection'?1594300:1116010),'sum');
        if ($kind==='issue') checkForm($data['rows'][0]['remaining']===6,'remaining');
        if ($kind==='department') checkForm($data['times']===1,'times');
    }
    $pdf=whPdf($o,$data);
    checkForm(str_starts_with($pdf,'%PDF') && str_contains($pdf,'THSarabunPSK'),$kind);
    if(getenv('WH_TEST_DIR')) file_put_contents(getenv('WH_TEST_DIR')."/$kind.pdf",$pdf);
    echo "PASS $kind\n";
}
$db->exec("INSERT INTO stock_movements VALUES
 (7,1,1,'in','receive_purchase','IN-002','บริษัท ตัวอย่าง จำกัด','2026-11-01 10:00',4,100,400,10),
 (8,1,1,'out','requisition','REQ-002',NULL,'2026-11-02 10:00',8,100,800,2);
 UPDATE unit_stocks SET quantity=2 WHERE unit_id=1");
$o=whOptions(['kind'=>'ledger','from'=>'2026-11-01','end'=>'2026-11-30','unit'=>1,'material'=>1]);
$d=whData($db,$o);
checkForm($d['fifo'] && $d['opening']===6 && $d['rows'][1]['fifoAmount']===498290 && $d['rows'][1]['fifoBalance']===20000,'two cost layers');
$db->exec('UPDATE stock_movements SET unit_price=0 WHERE movement_id=1');
checkForm(!whData($db,$o)['fifo'],'no cost');
$db->exec('UPDATE stock_movements SET balance_after=7 WHERE movement_id=7');
checkForm(whData($db,$o)['warn'],'balance warning');
echo "PASS FIFO, incomplete costs and discrepancy\n";
$o=whOptions(['kind'=>'department','from'=>'2026-10-01','end'=>'2026-10-31']);
$data=whData($db,$o);
$data['rows']=array_fill(0,90,$data['rows'][0]);
$data['times']=90;$data['quantity']*=90;$data['sum']*=90;
$pdf=whPdf($o,$data);
checkForm(substr_count($pdf,'/Type /Page')>=3,'multipage');
if(getenv('WH_TEST_DIR')) file_put_contents(getenv('WH_TEST_DIR').'/pages.pdf',$pdf);
echo "PASS multipage\n";
require_once __DIR__.'/../includes/warehouse_preview.php';
foreach (WH_FORMS as $kind=>$title) {
    $preview=whPreview($kind);
    checkForm(str_starts_with($preview,'%PDF') && str_contains($preview,'THSarabunPSK'),'preview '.$kind);
    if ($kind==='department') checkForm(substr_count($preview,'/Type /Page')>=3,'attached High Cost');
}
$o['layout']='compact';
checkForm(str_starts_with(whPdf($o,$data),'%PDF'),'compact');
echo "PASS previews, attached High Cost and compact layout\n";
