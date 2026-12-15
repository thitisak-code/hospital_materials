<?php
function saveSupplier(PDO $db, string $action, array $data): string {
    $id=(int)($data['supplier_id']??0);
    $name=trim((string)($data['supplier_name']??''));
    $contact=trim((string)($data['contact_person']??''));$phone=trim((string)($data['phone']??''));$address=trim((string)($data['address']??''));
    if(!in_array($action,['add_supplier','edit_supplier','delete_supplier'],true))throw new RuntimeException('คำสั่งไม่ถูกต้อง');
    if($action!=='delete_supplier' && ($name==='' || mb_strlen($name)>150 || mb_strlen($contact)>150 || mb_strlen($phone)>50 || strlen($address)>10000))throw new RuntimeException('กรุณาระบุชื่อบริษัทไม่เกิน 150 ตัวอักษร และตรวจความยาวข้อมูลติดต่อ');
    $db->beginTransaction();
    try{
        // Existing schema references suppliers by name, not ID. Keep historical names immutable.
        $q=$db->query('SELECT supplier_id,supplier_name FROM suppliers ORDER BY supplier_id FOR UPDATE'); $q->fetchAll();
        $old=null;
        if($action!=='add_supplier'){
            $q=$db->prepare('SELECT * FROM suppliers WHERE supplier_id=?');$q->execute([$id]);$old=$q->fetch();
            if(!$old)throw new RuntimeException('ไม่พบบริษัท');
        }
        if($action!=='delete_supplier'){
            $q=$db->prepare('SELECT supplier_id FROM suppliers WHERE supplier_name=? AND supplier_id<>?');$q->execute([$name,$id]);
            if($q->fetchColumn())throw new RuntimeException('ชื่อบริษัทนี้มีอยู่ในระบบแล้ว');
        }
        if($action==='add_supplier'){
            $q=$db->prepare('INSERT INTO suppliers (supplier_name,contact_person,phone,address) VALUES (?,?,?,?)');$q->execute([$name,$contact,$phone,$address]);
        }else{
            $q=$db->prepare('SELECT COUNT(*) FROM stock_movements WHERE supplier=?');$q->execute([$old['supplier_name']]);$history=(int)$q->fetchColumn();
            if($action==='delete_supplier'){
                $q=$db->prepare('SELECT COUNT(*) FROM materials WHERE supplier=?');$q->execute([$old['supplier_name']]);
                if($history || $q->fetchColumn())throw new RuntimeException('ลบไม่ได้ บริษัทนี้ถูกอ้างอิงในวัสดุหรือประวัติรับ–จ่าย');
                $q=$db->prepare('DELETE FROM suppliers WHERE supplier_id=?');$q->execute([$id]);
            }else{
                if($history && $name!==$old['supplier_name'])throw new RuntimeException('บริษัทมีประวัติรับ–จ่ายแล้ว จึงเปลี่ยนชื่อไม่ได้ แต่แก้ข้อมูลติดต่อได้');
                $q=$db->prepare('UPDATE suppliers SET supplier_name=?,contact_person=?,phone=?,address=? WHERE supplier_id=?');$q->execute([$name,$contact,$phone,$address,$id]);
                if($name!==$old['supplier_name']){$q=$db->prepare('UPDATE materials SET supplier=? WHERE supplier=?');$q->execute([$name,$old['supplier_name']]);}
            }
        }
        $db->commit();return $action==='delete_supplier'?'ลบบริษัทเรียบร้อยแล้ว':'บันทึกบริษัทเรียบร้อยแล้ว';
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
