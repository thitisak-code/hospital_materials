<?php
// Shared by the scanner and the existing dashboard usage form.
function usageUnit(array $session, $requested = null): int {
    if (function_exists('warehouseManager') && warehouseManager()) $session['role']='super_admin';
    $id = ($session['role'] ?? '') === 'super_admin' ? (int)($requested ?? $session['unit_id'] ?? 0) : (int)($session['unit_id'] ?? 0);
    if ($id <= 1) throw new RuntimeException('กรุณาเลือกหน่วยงานที่ต้องการเบิกใช้');
    if (($session['role'] ?? '') !== 'super_admin' && $requested !== null && (int)$requested !== $id) throw new RuntimeException('ไม่มีสิทธิ์เข้าถึงหน่วยงานอื่น');
    if(function_exists('warehouseManager') && warehouseManager())requireLocalUnit($GLOBALS['pdo'],$id);
    return $id;
}
function usageSchema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS unit_usage_batches (batch_id INT AUTO_INCREMENT PRIMARY KEY, usage_no VARCHAR(50) NOT NULL UNIQUE, request_key VARCHAR(64) NOT NULL UNIQUE, unit_id INT NOT NULL, user_id INT NOT NULL, used_by VARCHAR(150) NOT NULL, tags VARCHAR(255) NOT NULL DEFAULT '', purpose TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $cols = $db->query('SHOW COLUMNS FROM unit_usages')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['batch_id'=>'INT NULL', 'returned_quantity'=>'INT NOT NULL DEFAULT 0', 'unit_label'=>'VARCHAR(50) NULL', 'expiry_date'=>'DATE NULL', 'material_label'=>'VARCHAR(255) NULL'] as $name=>$definition) {
        if (!in_array($name, $cols, true)) $db->exec("ALTER TABLE unit_usages ADD COLUMN `$name` $definition");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS unit_usage_events (event_id INT AUTO_INCREMENT PRIMARY KEY, usage_id INT NOT NULL, event_type VARCHAR(20) NOT NULL, quantity INT NOT NULL, reason VARCHAR(255) NOT NULL, user_id INT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (usage_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function usageMovement(PDO $db, array $m, int $unit, int $qty, int $balance, int $user, string $ref, string $type, string $description): void {
    $q=$db->prepare('INSERT INTO stock_movements (material_id,unit_id,movement_type,quantity,unit_price,total_price,balance_after,supplier,reference_type,reference_id,description,performed_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $q->execute([$m['material_id'],$unit,$type==='internal_usage'?'out':'in',$qty,$m['unit_price'],$qty*$m['unit_price'],$balance,$m['supplier'],$type,$ref,$description,$user]);
}
function createUsage(PDO $db, array $session, int $unit, array $items, string $usedBy, string $tags, string $purpose, string $key): string {
    usageUnit($session,$unit);
    $usedBy=trim($usedBy); $tags=trim($tags);
    if (!$items || count($items)>200 || $usedBy==='' || mb_strlen($usedBy)>150 || mb_strlen($tags)>255 || strlen($purpose)>10000 || !preg_match('/^[a-f0-9]{32,64}$/D',$key)) throw new RuntimeException('ข้อมูลใบเบิกไม่ครบถ้วนหรือยาวเกินกำหนด');
    foreach ($items as $id=>$qty) if (!ctype_digit((string)$id) || (int)$id<1 || filter_var($qty,FILTER_VALIDATE_INT)===false || (int)$qty<1 || (int)$qty>1000000) throw new RuntimeException('จำนวนต้องเป็นจำนวนเต็มมากกว่า 0');
    ksort($items,SORT_NUMERIC);
    $db->beginTransaction();
    try {
        // Serialize confirmation within a unit, including duplicate submissions.
        $q=$db->prepare('SELECT unit_id FROM units WHERE unit_id=? FOR UPDATE'); $q->execute([$unit]);
        if (!$q->fetchColumn()) throw new RuntimeException('ไม่พบหน่วยงาน');
        $q=$db->prepare('SELECT * FROM unit_usage_batches WHERE request_key=?'); $q->execute([$key]); $old=$q->fetch();
        if ($old) {
            if ((int)$old['unit_id']!==$unit || (int)$old['user_id']!==(int)$session['user_id']) throw new RuntimeException('รหัสคำขอไม่ถูกต้อง');
            $db->commit(); return $old['usage_no'];
        }
        $no='USE-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(8)));
        $q=$db->prepare('INSERT INTO unit_usage_batches (usage_no,request_key,unit_id,user_id,used_by,tags,purpose) VALUES (?,?,?,?,?,?,?)');
        $q->execute([$no,$key,$unit,$session['user_id'],$usedBy,$tags,$purpose]); $batch=(int)$db->lastInsertId();
        foreach ($items as $id=>$qty) {
            $qty=(int)$qty;
            $q=$db->prepare('SELECT m.*,s.quantity FROM materials m JOIN unit_stocks s ON s.material_id=m.material_id WHERE s.unit_id=? AND m.material_id=? FOR UPDATE'); $q->execute([$unit,$id]); $m=$q->fetch();
            if (!$m || (int)$m['quantity']<$qty) throw new RuntimeException('สต็อกไม่เพียงพอสำหรับรายการ '.($m['material_name']??$id));
            if (!empty($m['exp_date']) && $m['exp_date']!=='0000-00-00' && $m['exp_date']<date('Y-m-d')) throw new RuntimeException('วัสดุหมดอายุ: '.$m['material_name']);
            $q=$db->prepare('UPDATE unit_stocks SET quantity=quantity-? WHERE unit_id=? AND material_id=? AND quantity>=?'); $q->execute([$qty,$unit,$id,$qty]);
            if ($q->rowCount()!==1) throw new RuntimeException('สต็อกเปลี่ยนแปลง กรุณาตรวจใหม่');
            $q=$db->prepare('INSERT INTO unit_usages (unit_id,material_id,quantity,lot_no,used_by,patient_or_purpose,user_id,batch_id,unit_label,expiry_date,material_label) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$unit,$id,$qty,$m['lot_no'],$usedBy,$purpose,$session['user_id'],$batch,$m['unit_unit'],empty($m['exp_date'])||$m['exp_date']==='0000-00-00'?null:$m['exp_date'],$m['material_name']]);
            usageMovement($db,$m,$unit,$qty,(int)$m['quantity']-$qty,(int)$session['user_id'],$no,'internal_usage','เบิกใช้โดย '.$usedBy.' '.$purpose);
        }
        $db->commit(); return $no;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function reverseUsage(PDO $db, array $session, int $unit, int $id, int $qty, string $type, string $reason): void {
    usageUnit($session,$unit); $reason=trim($reason);
    if (!in_array($type,['return','cancel'],true) || $reason==='' || mb_strlen($reason)>255 || $qty<1) throw new RuntimeException('ระบุจำนวนและเหตุผลให้ถูกต้อง');
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT u.*,b.usage_no FROM unit_usages u LEFT JOIN unit_usage_batches b ON b.batch_id=u.batch_id WHERE u.usage_id=? AND u.unit_id=? FOR UPDATE'); $q->execute([$id,$unit]); $u=$q->fetch();
        if (!$u || $qty>(int)$u['quantity']-(int)$u['returned_quantity']) throw new RuntimeException('จำนวนคืนเกินยอดที่ยังไม่ได้คืน หรือไม่มีสิทธิ์');
        if ($type==='cancel' && $qty!==(int)$u['quantity']-(int)$u['returned_quantity']) throw new RuntimeException('ยกเลิกต้องคืนยอดที่เหลือทั้งหมด');
        $q=$db->prepare('SELECT * FROM materials WHERE material_id=? FOR UPDATE'); $q->execute([$u['material_id']]); $m=$q->fetch();
        if (!$m || (string)$u['lot_no']!==(string)$m['lot_no']) throw new RuntimeException('ล็อตปัจจุบันเปลี่ยนแล้ว กรุณาให้ผู้ดูแลตรวจล็อตก่อนคืนเข้าสต็อก');
        $q=$db->prepare('INSERT INTO unit_stocks (unit_id,material_id,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)'); $q->execute([$unit,$u['material_id'],$qty]);
        $q=$db->prepare('UPDATE unit_usages SET returned_quantity=returned_quantity+? WHERE usage_id=?'); $q->execute([$qty,$id]);
        $q=$db->prepare('INSERT INTO unit_usage_events (usage_id,event_type,quantity,reason,user_id) VALUES (?,?,?,?,?)'); $q->execute([$id,$type,$qty,$reason,$session['user_id']]);
        $q=$db->prepare('SELECT quantity FROM unit_stocks WHERE unit_id=? AND material_id=?'); $q->execute([$unit,$u['material_id']]);
        usageMovement($db,$m,$unit,$qty,(int)$q->fetchColumn(),(int)$session['user_id'],$u['usage_no']??('LEGACY-'.$id),'usage_'.$type,$reason);
        $db->commit();
    } catch(Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
}
