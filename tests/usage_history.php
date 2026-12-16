<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/usage_service.php';
require_once __DIR__.'/../includes/usage_history_data.php';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE units(unit_id INTEGER PRIMARY KEY,unit_name,unit_code);
CREATE TABLE users(user_id,full_name);
CREATE TABLE materials(material_id,material_name,material_code,barcode,unit_unit,min_stock,exp_date,lot_no);
CREATE TABLE unit_usages(usage_id INTEGER PRIMARY KEY,unit_id INTEGER,material_id,quantity INTEGER,returned_quantity INTEGER,batch_id,material_label,unit_label,used_at,used_by,lot_no,expiry_date,user_id,patient_or_purpose);
CREATE TABLE unit_usage_batches(batch_id,usage_no,tags);
CREATE TABLE unit_usage_events(event_id,usage_id INTEGER,event_type,quantity,user_id,reason,created_at);
CREATE TABLE unit_stocks(unit_id INTEGER,material_id,quantity);
CREATE TABLE stock_movements(movement_id,unit_id INTEGER,material_id,quantity,movement_type,reference_type,reference_id,created_at,performed_by);
INSERT INTO units VALUES (1,'คลังกลาง','CENTRAL'),(2,'ห้องฉุกเฉิน','ER'),(3,'หอผู้ป่วยใน','IPD');
INSERT INTO users VALUES(1,'เจ้าหน้าที่ทดสอบ');
INSERT INTO materials VALUES(1,'ผ้าก๊อซชนิดปราศจากเชื้อ 3 x 3 นิ้ว','MED-001','345','กล่อง',4,'2028-08-01','L01');
INSERT INTO unit_usage_batches VALUES (1,'USE-20261215-1234567890ABCDEF','เวรเช้า');
INSERT INTO unit_stocks VALUES(2,1,10),(3,1,5);
INSERT INTO stock_movements VALUES(1,2,1,25,'in','refill','IN-1','2026-12-14',1),(2,3,1,5,'in','usage_return','IN-2','2026-12-15',1);
INSERT INTO unit_usage_events VALUES(1,18,'cancel',3,1,'รายการซ้ำ','2026-12-15 18:00:00');");
$insert=$pdo->prepare("INSERT INTO unit_usages VALUES(?,?,1,3,?,1,NULL,NULL,?,'ผู้เบิกทดสอบ','L01','2028-08-01',1,'ทดสอบ')");
for($i=1;$i<=18;$i++) {
    $insert->execute([$i,$i%2+2,$i===18?3:($i===17?1:0),$i===18?'2026-12-15 16:00:00':'2026-12-14 12:15:00']);
}
function checkHistory($result,$message) {
    if (!$result) throw new Exception($message);
    echo "PASS $message\n";
}
$all=historyPage($pdo,0,true,[]);
checkHistory($all['total']===18 && count($all['rows'])===15 && isset($all['events'][18]),'all units, events, paging');
checkHistory(count(historyPage($pdo,0,true,['page'=>2])['rows'])===3,'page 2');
checkHistory(historyPage($pdo,2,false,[])['total']===9,'own unit');
checkHistory(historyPage($pdo,3,true,['q'=>'ER'])['total']===0,'unit scope with search');
checkHistory(historyPage($pdo,0,true,['from'=>'2026-12-15','to'=>'2026-12-15','status'=>'cancel'])['total']===1,'date, cancelled');
checkHistory(historyPage($pdo,3,false,['status'=>'partial'])['total']===1,'partial');
checkHistory(historyPage($pdo,0,true,['tab'=>'receipts'])['total']===1,'receipts exclude returns');
checkHistory(historyPage($pdo,2,true,['tab'=>'stock','q'=>'345'])['total']===1,'stock barcode');
try {usageUnit(['role'=>'unit_admin','unit_id'=>2],3);throw new Exception('scope');}
catch(RuntimeException $e){checkHistory(true,'cross-unit request refused');}
