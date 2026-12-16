<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/document_import.php';
require __DIR__.'/../includes/document_export.php';
require __DIR__.'/../includes/document_store.php';
require __DIR__.'/../includes/document_pdf.php';
function h($s){return htmlspecialchars($s??'',ENT_QUOTES,'UTF-8');}
function verifyDoc($ok,$name) {
    if (!$ok) throw new RuntimeException($name);
    echo "OK $name\n";
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE material_documents(document_id INTEGER PRIMARY KEY, fiscal_year,kind,original_name,digest,row_count,parsed,original,created_by,UNIQUE(fiscal_year,digest));
    CREATE TABLE materials(material_id INTEGER PRIMARY KEY,material_code UNIQUE,barcode,material_name,unit_unit,unit_price,supplier,category);
    CREATE TABLE units(unit_id,unit_name);
    CREATE TABLE unit_stocks(unit_id,material_id,quantity);
    CREATE TABLE stock_movements(movement_id INTEGER PRIMARY KEY,material_id,unit_id,created_at,movement_type,reference_type,reference_id,quantity,total_price,unit_price,supplier);
    INSERT INTO units VALUES(1,'กลาง'),(2,'รพ.สต. ทดสอบ');
    INSERT INTO materials VALUES(1,'A','A','=ชื่อ & ทดสอบ','กล่อง',20,NULL,'แล็บ');
    INSERT INTO unit_stocks VALUES(1,1,42);
    INSERT INTO stock_movements VALUES
    (1,1,1,'2026-09-30','out','refill','r1',3,60,20,NULL),
    (2,1,1,'2026-10-01','out','refill','r2',2,40,20,NULL),
    (3,1,2,'2026-10-01','in','refill','r2',2,40,20,NULL),
    (4,1,1,'2026-10-01','in','receive_purchase','INV',4,80,20,'ผู้ขาย'),
    (5,1,2,'2027-10-01','in','requisition','r3',5,100,20,NULL)");
$path=tempnam(sys_get_temp_dir(),'sample');
try {
    foreach (['network','plan3','plan6'] as $kind) {
        $lines=docLive($db,$kind,2570);
        $xlsx=docWorkbook($kind,2570,$lines,'โรงพยาบาลทดสอบ');
        file_put_contents($path,$xlsx);
        $d=docImport($path,'xlsx',2570);
        $r=$d['rows'][0];
        verifyDoc($d['kind']===$kind && count($d['rows'])===1 && !$d['warnings'] &&
            ($kind==='network'?($r[2]==40 && $r[5]==40):($r[0]==='=ชื่อ & ทดสอบ' && $r[count($r)-10]==3 && $r[count($r)-8]==42 && $r[count($r)-6]==20)),"$kind round trip and fiscal boundary");
        try {
            docImport($path,'xlsx',2571);
            throw new RuntimeException('Accepted wrong year');
        } catch (DomainException $e) {verifyDoc(str_contains($e->getMessage(),'2570'),'year validation');}
    }
    verifyDoc(docPeriod(2570,12)===['2026-12-01','2027-01-01'] &&
        count(docReport($db,'departments',2570,'',10)[2])===1 &&
        count(docReport($db,'details',2570,'',11)[2])===0,'monthly report range');
    foreach (['departments','details','inspection'] as $kind) {
        $report=docReport($db,$kind,2570,'INV');
        $pdf=docPdf($report,2570,'โรงพยาบาลทดสอบ');
        verifyDoc(count($report[2])===1 && str_starts_with($pdf,'%PDF-'),"$kind PDF");
        if (getenv('DOC_TEST_PDF')) file_put_contents(getenv('DOC_TEST_PDF'),$pdf);
    }
    foreach (glob(__DIR__.'/../document/*') as $f) {
        $ext=pathinfo($f,PATHINFO_EXTENSION);
        if (!in_array(basename($f),['2 รพ.สต.จพง.2570.xlsx','วัสดุการแพทย์ (คลังกลาง).xlsx','ฟอร์มแผนการจัดซื้อประจำปี.xlsx',
            'IMG_0001-7.pdf','IMG_0002-3.pdf','IMG_0002.pdf','Scan_20261126.pdf'],true)) continue;
        if (str_starts_with(basename($f),'ฟอร์ม')) {
            try {docImport($f,'xlsx',2571);throw new RuntimeException('empty form');}
            catch (DomainException $e) {verifyDoc(str_contains($e->getMessage(),'ไม่มีรายการ'),'empty form');}
            continue;
        }
        $id=docSave($db,$f,basename($f),2570,1);
        verifyDoc($id===docSave($db,$f,basename($f),2570,1) && docFetch($db,$id,true)['original']===file_get_contents($f),'original and duplicate '.$id);
        $doc=json_decode(docFetch($db,$id)['parsed'],true);
        if ($doc['kind']==='plan6') {
            verifyDoc(count($doc['rows'])===268 && $doc['rows'][0][11]==18 && count($doc['warnings'])===1,'central plan');
            $count=docCatalog($db,$doc);
            verifyDoc($count>0 && docCatalog($db,$doc)===0 && $db->query('SELECT SUM(quantity) FROM unit_stocks')->fetchColumn()==42,"catalog $count and unchanged stock");
            $doc['rows'][0][0]='rollback';
            $doc['rows'][1][1]='';
            try {docCatalog($db,$doc);throw new RuntimeException('missing unit');}
            catch (DomainException $e) {verifyDoc(!$db->query("SELECT COUNT(*) FROM materials WHERE material_name='rollback'")->fetchColumn(),'rollback');}
        }
        if ($doc['kind']==='network') verifyDoc(count($doc['rows'])===17 && abs($doc['rows'][0][2]-7067.64)<0.001 && count($doc['warnings'])===1,'network totals');
    }
} finally {unlink($path);}
