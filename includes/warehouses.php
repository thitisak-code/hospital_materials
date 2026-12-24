<?php
function hubSession(PDO $db,array $account):void {
    unset($_SESSION['managed_hub']);
    $_SESSION['role']=$account['role'];
    if ($account['role']!=='super_admin') return;
    $access=hubQuery($db,'SELECT root.user_id AS owner,COALESCE(a.warehouse_id,1) AS hub
        FROM users u LEFT JOIN hm_root_account root ON root.user_id=u.user_id
        LEFT JOIN hm_warehouse_admin a ON a.user_id=u.user_id WHERE u.user_id=?',[$_SESSION['user_id']])->fetch();
    if (!$access) { http_response_code(403); exit; }
    if (!$access['owner']) {
        $_SESSION['role']='warehouse_admin';
        $_SESSION['managed_hub']=(int)$access['hub'];
        $_SESSION['unit_id']=null;
    }
}
function hubHome(): string {
    return BASE_URL.match($_SESSION['role']??''){
        'super_admin'=>'/admin/super.php',
        'warehouse_admin'=>'/admin/dashboard.php',
        default=>'/unit/dashboard.php'
    };
}
function warehouseManager():bool {
    return hubScope()>0;
}
function hubRequireManager():void {
    checkAuth();
    if (!in_array($_SESSION['role'],['super_admin','warehouse_admin'],true)) {http_response_code(403);exit('ไม่มีสิทธิ์ดูแลคลัง');}
}
function hubScope():int {
    return ($_SESSION['role']??'')==='warehouse_admin'?(int)$_SESSION['managed_hub']:0;
}
function hubCheckScope(int $id):void {
    if (hubScope() && $id!==hubScope()) {http_response_code(403);exit('ไม่มีสิทธิ์เข้าถึงคลังอื่น');}
}
function hubQuery(PDO $db,string $sql,array $args=[]): PDOStatement {
    $q=$db->prepare($sql);
    foreach($args as $i=>$value){
        $type=is_int($value)?PDO::PARAM_INT:($value===null?PDO::PARAM_NULL:PDO::PARAM_STR);
        $q->bindValue(is_int($i)?$i+1:$i,$value,$type);
    }
    $q->execute();
    return $q;
}
function hubAudit(PDO $db,string $action,string $detail): void {
    hubQuery($db,'INSERT INTO hm_admin_audit(actor,action_name,detail) VALUES(?,?,?)',
        [(int)$_SESSION['user_id'],$action,mb_substr($detail,0,500)]);
}
function hubForUnit(PDO $db,int $unit,bool $lock=false): array {
    $hub=hubQuery($db,'SELECT w.* FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id
        JOIN hm_warehouses w ON w.warehouse_id=COALESCE(a.warehouse_id,1) WHERE u.unit_id=?'.($lock?' FOR UPDATE':''),[$unit])->fetch();
    if (!$hub) throw new DomainException('ไม่พบคลังที่จ่ายให้หน่วยนี้');
    return $hub;
}
function hubLock(PDO $db,int $id): array {
    $hub=hubQuery($db,'SELECT * FROM hm_warehouses WHERE warehouse_id=? FOR UPDATE',[$id])->fetch();
    if (!$hub) throw new DomainException('ไม่พบคลัง');
    return $hub;
}
// Warehouse 1 retains the existing unit_stocks ledger. Other warehouses never use department IDs.
function hubMove(PDO $db,int $id,int $material,int $delta,string $ref,string $reason): void {
    if (!$db->inTransaction() || !$delta || abs($delta)>100000000) throw new DomainException('จำนวนไม่ถูกต้อง');
    $hub=hubLock($db,$id);
    if (!$hub['active']) throw new DomainException('คลังนี้ปิดใช้งาน');
    if($db->workspace && $db->workspace!==$id)throw new DomainException('ไม่สามารถเปลี่ยนคลังระหว่างทำรายการ');
    $p=$db->workspace?'':WarehouseDb::prefix($id);
    $price=hubQuery($db,"SELECT unit_price FROM {$p}materials WHERE material_id=?",[$material])->fetchColumn();
    if ($price===false) throw new DomainException('ไม่พบพัสดุ');
    $stockId=1;
    $table=$p.'unit_stocks';$key='unit_id';
    hubQuery($db,"INSERT INTO $table($key,material_id,quantity) VALUES(?,?,0) ON DUPLICATE KEY UPDATE quantity=quantity",[$stockId,$material]);
    $balance=(int)hubQuery($db,"SELECT quantity FROM $table WHERE $key=? AND material_id=? FOR UPDATE",[$stockId,$material])->fetchColumn()+$delta;
    if ($balance<0 || $balance>2147483647) throw new DomainException('ยอดคงเหลือไม่เพียงพอหรือเกินขีดจำกัด');
    hubQuery($db,"UPDATE $table SET quantity=? WHERE $key=? AND material_id=?",[$balance,$stockId,$material]);
    $actor=(int)$_SESSION['user_id'];
    hubQuery($db,"INSERT INTO {$p}hm_warehouse_log(warehouse_id,material_id,change_qty,balance,unit_price,reference_no,reason,actor)
        VALUES(?,?,?,?,?,?,?,?)",[$id,$material,$delta,$balance,$price,$ref,$reason,$actor]);
    if ($stockId===1) {
        hubQuery($db,"INSERT INTO {$p}stock_movements(material_id,unit_id,movement_type,quantity,balance_after,reference_type,reference_id,description,performed_by,unit_price,total_price)
            VALUES(?,1,?,?,?,?,?,?,?,?,?)",[$material,$delta>0?'in':'out',abs($delta),$balance,'warehouse_transfer',$ref,$reason,$actor,$price,abs($delta)*$price]);
    }
}
function hubManage(PDO $db,array $post): int {
    $id=(int)($post['hub']??0);
    $action=$post['action']??'';
    hubCheckScope($id);
    if(($_SESSION['role']??'')!=='super_admin' && (!hubScope() || !in_array($action,['receive','adjust'],true))) throw new DomainException('ไม่มีสิทธิ์จัดการคลัง');
    $p=$id>0?WarehouseDb::prefix($id):'';
    if($id>1 && hubQuery($db,'SELECT 1 FROM hm_warehouses WHERE warehouse_id=?',[$id])->fetchColumn())$db->initialize($id);
    if($action==='transfer' && ($to=(int)($post['to']??0))>1 && hubQuery($db,'SELECT 1 FROM hm_warehouses WHERE warehouse_id=?',[$to])->fetchColumn())$db->initialize($to);
    $db->beginTransaction();
    try {
        if ($action==='save') {
            $values=[];
            foreach (['code'=>50,'name'=>150,'location'=>150,'phone'=>50] as $key=>$limit) {
                $value=trim($post[$key]??'');
                if (mb_strlen($value)>$limit || ($value==='' && in_array($key,['code','name'],true))) throw new DomainException('ตรวจสอบรหัสและชื่อคลัง');
                $values[]=$value;
            }
            if ($id) {
                hubLock($db,$id);
                hubQuery($db,'UPDATE hm_warehouses SET code=?,name=?,location=?,phone=? WHERE warehouse_id=?',[...$values,$id]);
                if ($id===1) hubQuery($db,'UPDATE units SET unit_code=?,unit_name=?,location=?,phone=? WHERE unit_id=1',$values);
                $event='แก้ไขคลัง';
            } else {
                hubQuery($db,'INSERT INTO hm_warehouses(code,name,location,phone) VALUES(?,?,?,?)',$values);
                $id=(int)$db->lastInsertId();
                $event='เพิ่มคลัง';
            }
            $detail=$values[0].' · '.$values[1];
        } elseif ($action==='assign') {
            $unit=(int)($post['unit']??0);
            if ($unit<=1 || !hubQuery($db,'SELECT unit_id FROM units WHERE unit_id=? FOR UPDATE',[$unit])->fetchColumn()) throw new DomainException('เลือกหน่วยงาน');
            $origin=WarehouseDb::prefix((int)hubForUnit($db,$unit,true)['warehouse_id']);
            foreach(['unit_stocks','stock_movements','unit_usages','requisitions'] as $t)if(hubQuery($db,"SELECT 1 FROM $origin$t WHERE unit_id=? LIMIT 1",[$unit])->fetchColumn())throw new DomainException('ย้ายได้เฉพาะหน่วยที่ยังไม่มีสต็อกและประวัติ');
            if(hubQuery($db,"SELECT 1 FROM requisitions WHERE unit_id=? AND status='pending' LIMIT 1",[$unit])->fetchColumn())throw new DomainException('กรุณาจัดการใบขอเบิกค้างของหน่วยนี้ก่อนย้ายคลัง');
            if (!hubLock($db,$id)['active']) throw new DomainException('คลังปิดใช้งาน');
            hubQuery($db,'INSERT INTO hm_warehouse_units(unit_id,warehouse_id) VALUES(?,?) ON DUPLICATE KEY UPDATE warehouse_id=VALUES(warehouse_id)',[$unit,$id]);
            $event='เปลี่ยนคลังประจำหน่วย'; $detail="หน่วย #$unit";
        } elseif (in_array($action,['receive','transfer','adjust'],true)) {
            $mat=(int)($post['material']??0);
            $qty=filter_var($post['quantity']??null,FILTER_VALIDATE_INT);
            $reason=trim($post['reason']??'');
            if (!$qty || ($qty<0 && $action!=='adjust') || $reason==='' || mb_strlen($reason)>200) throw new DomainException('ตรวจสอบจำนวนและระบุเหตุผล');
            $ref='WH-'.bin2hex(random_bytes(8));
            if ($action==='transfer') {
                $to=(int)($post['to']??0);
                if (!$to || $to===$id) throw new DomainException('เลือกคลังปลายทางอื่น');
                hubLock($db,min($id,$to)); hubLock($db,max($id,$to));
                $dest=WarehouseDb::prefix($to);
                $other=hubQuery($db,"SELECT b.material_id FROM {$p}materials a JOIN {$dest}materials b ON b.material_code=a.material_code AND b.unit_unit=a.unit_unit WHERE a.material_id=?",[$mat])->fetchColumn();
                if(!$other)throw new DomainException('ปลายทางต้องมีรหัสพัสดุและหน่วยนับตรงกัน');
                hubMove($db,$id,$mat,-$qty,$ref,"โอนไป #$to · ".$reason);
                hubMove($db,$to,(int)$other,$qty,$ref,"รับจาก #$id · ".$reason);
                $event='โอนระหว่างคลัง';
            } else {
                hubMove($db,$id,$mat,$qty,$ref,$reason);
                $event=$action==='receive'?'รับเข้า':'ปรับยอด';
            }
            $detail="$ref · พัสดุ #$mat · $qty · $reason";
        } elseif (in_array($action,['disable','enable','delete'],true)) {
            if ($id<=1) throw new DomainException('ต้องคงคลังหลักไว้สำหรับข้อมูลเดิม');
            $detail=hubLock($db,$id)['name'];
            if ($action!=='enable') {
                if(hubQuery($db,'SELECT 1 FROM hm_warehouse_admin WHERE warehouse_id=? LIMIT 1',[$id])->fetchColumn())throw new DomainException('กรุณาย้ายผู้ดูแลออกจากคลังก่อน');
                if (hubQuery($db,'SELECT 1 FROM hm_warehouse_units WHERE warehouse_id=? LIMIT 1',[$id])->fetchColumn()
                    || hubQuery($db,"SELECT 1 FROM hm_request_source s JOIN requisitions r ON r.requisition_id=s.requisition_id WHERE s.warehouse_id=? AND r.status='pending' LIMIT 1",[$id])->fetchColumn()
                    || hubQuery($db,"SELECT 1 FROM {$p}unit_stocks WHERE quantity<>0 LIMIT 1")->fetchColumn())
                    throw new DomainException('กรุณาย้ายหน่วยงาน โอนยอดคงเหลือ และจัดการใบขอเบิกที่ค้างก่อน');
            }
            if ($action==='delete') {
                if($db->query("SELECT 1 FROM {$p}stock_movements LIMIT 1")->fetchColumn() || $db->query("SELECT 1 FROM {$p}requisitions LIMIT 1")->fetchColumn())throw new DomainException('คลังมีประวัติ กรุณาปิดใช้งานแทน');
                hubQuery($db,'DELETE FROM hm_warehouses WHERE warehouse_id=?',[$id]);
                $event='ลบคลัง';
            } else {
                hubQuery($db,'UPDATE hm_warehouses SET active=? WHERE warehouse_id=?',[(int)($action==='enable'),$id]);
                $event=$action==='enable'?'เปิดคลัง':'ปิดคลัง';
            }
        } else throw new DomainException('ไม่พบคำสั่ง');
        hubAudit($db,$event,"คลัง #$id · $detail");
        $db->commit();
        return $action==='delete'?1:$id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
