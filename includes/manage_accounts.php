<?php
function manageAccount(PDO $db,array $input):void {
    $action=$input['action']??'';
    $id=(int)($input['user_id']??0);
    $actor=(int)$_SESSION['user_id'];
    $db->beginTransaction();
    try {
        $admin=hubQuery($db,"SELECT root.slot,COALESCE(wa.warehouse_id,1) hub,u.role,COALESCE(s.active,1) AS active FROM users u LEFT JOIN hm_root_account root ON root.user_id=u.user_id LEFT JOIN hm_warehouse_admin wa ON wa.user_id=u.user_id LEFT JOIN hm_account_state s ON s.user_id=u.user_id WHERE u.user_id=? FOR UPDATE",[$actor])->fetch();
        if (!$admin || !$admin['active'] || $admin['role']!=='super_admin') throw new DomainException('ไม่มีสิทธิ์จัดการบัญชี');
        $scope=hubScope();
        if(($scope && (empty($_SESSION['visiting_hub']) ? ($admin['slot']!==null || (int)$admin['hub']!==$scope) : $admin['slot']===null)) || (!$scope && $admin['slot']===null)) throw new DomainException('สิทธิ์เปลี่ยนแปลง กรุณาเข้าสู่ระบบอีกครั้ง');
        if($scope){
            if($action!=='add_user'){
                $target=hubQuery($db,"SELECT unit_id FROM users WHERE user_id=? AND role='unit_admin' FOR UPDATE",[$id])->fetchColumn();
                if($target<=1 || (int)hubForUnit($db,(int)$target,true)['warehouse_id']!==$scope)throw new DomainException('บัญชีอยู่นอกสังกัด');
            }
            if(in_array($action,['add_user','edit_user'],true)){
                $dest=(int)($input['unit_id']??0);
                if(($input['role']??'')!=='unit_admin'||$dest<=1||(int)hubForUnit($db,$dest,true)['warehouse_id']!==$scope)throw new DomainException('เลือกหน่วยงานในคลังของคุณ');
            }
        }
        if ($action!=='add_user') {
            $old=hubQuery($db,'SELECT username FROM users WHERE user_id=? FOR UPDATE',[$id])->fetchColumn();
            if ($old===false) throw new DomainException('ไม่พบบัญชี');
            if ($id===$actor && ($action!=='edit_user'||($input['role']??'')!=='super_admin')) throw new DomainException('ไม่สามารถลบ ระงับ หรือลดสิทธิ์บัญชีตนเอง');
        }
        if ($action==='add_user'||$action==='edit_user') {
            $username=trim($input['username']??'');
            $name=trim($input['full_name']??'');
            $role=$input['role']??'';
            $unit=(int)($input['unit_id']??0);
            $pw=$input[$action==='add_user'?'password':'new_password']??'';
            if (!$username || !$name || mb_strlen($username)>100 || mb_strlen($name)>150 ||
                !in_array($role,['unit_admin','warehouse_admin','super_admin'],true)) throw new DomainException('กรุณาตรวจสอบชื่อและสิทธิ์ผู้ใช้');

            if($role!=='unit_admin')$unit=1;
            if($role==='warehouse_admin'){
                $hubId=(int)($input['warehouse_id']??0);
                if(!hubLock($db,$hubId)['active'])throw new DomainException('เลือกคลังที่เปิดใช้งาน');
            }
            if (($role==='unit_admin' && $unit<=1) || !hubQuery($db,'SELECT unit_id FROM units WHERE unit_id=?',[$unit])->fetchColumn())
                throw new DomainException('กรุณาเลือกหน่วยงานที่ถูกต้อง ผู้ดูแลหน่วยต้องสังกัดหน่วยงานย่อย');
            if (($action==='add_user'||$pw!=='') && (mb_strlen($pw)<8 || strlen($pw)>72)) throw new DomainException('รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษรและไม่เกิน 72 ไบต์');
            $args=[$username,$name,$role==='warehouse_admin'?'super_admin':$role,$unit];
            if ($action==='add_user') {
                hubQuery($db,'INSERT INTO users(username,full_name,role,unit_id,password) VALUES(?,?,?,?,?)',[...$args,password_hash($pw,PASSWORD_DEFAULT)]);
                $id=(int)$db->lastInsertId();
                $event='เพิ่มผู้ใช้';
            } else {
                if ($pw!=='') $args[]=password_hash($pw,PASSWORD_DEFAULT);
                hubQuery($db,'UPDATE users SET username=?,full_name=?,role=?,unit_id=?,remember_token=NULL'.($pw!==''?',password=?':'').' WHERE user_id=?',[...$args,$id]);
                $event=$pw!==''?'แก้ไขผู้ใช้และตั้งรหัสผ่าน':'แก้ไขผู้ใช้';
            }
            hubQuery($db,'DELETE FROM hm_warehouse_admin WHERE user_id=?',[$id]);
            if($role==='warehouse_admin')hubQuery($db,'INSERT INTO hm_warehouse_admin(user_id,warehouse_id) VALUES(?,?)',[$id,$hubId]);
            if($role==='super_admin'){
                $slots=$db->query('SELECT slot FROM hm_root_account FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
                if(!hubQuery($db,'SELECT slot FROM hm_root_account WHERE user_id=?',[$id])->fetchColumn()){
                    $slot=array_diff(range(1,127),$slots);
                    if(!$slot)throw new DomainException('จำนวนบัญชีผู้ดูแลเต็ม');
                    hubQuery($db,'INSERT INTO hm_root_account(slot,user_id) VALUES(?,?)',[reset($slot),$id]);
                }
            }else hubQuery($db,'DELETE FROM hm_root_account WHERE user_id=?',[$id]);
            $detail="$username · $role · ".($role==='warehouse_admin'?"คลัง #$hubId":"หน่วย #$unit");
        } elseif ($action==='delete_user') {
            foreach (['requisitions'=>'user_id','unit_usages'=>'user_id','stock_movements'=>'performed_by','hm_warehouse_log'=>'actor','hm_admin_audit'=>'actor'] as $table=>$field) {
                if (hubQuery($db,"SELECT 1 FROM $table WHERE $field=? LIMIT 1",[$id])->fetchColumn())
                    throw new DomainException('ผู้ใช้นี้มีประวัติ กรุณาระงับบัญชีแทนการลบ');
            }
            hubQuery($db,'DELETE FROM hm_root_account WHERE user_id=?',[$id]);
            hubQuery($db,'DELETE FROM users WHERE user_id=?',[$id]);
            $event='ลบผู้ใช้';$detail=$old;
        } elseif (in_array($action,['suspend','activate','revoke'],true)) {
            hubQuery($db,'UPDATE users SET remember_token=NULL WHERE user_id=?',[$id]);
            $event=['suspend'=>'ระงับบัญชี','activate'=>'เปิดบัญชี','revoke'=>'ออกจากระบบทุกอุปกรณ์'][$action];
            $detail=$old;
        } else throw new DomainException('คำสั่งไม่ถูกต้อง');
        if (!in_array($action,['add_user','delete_user'],true)) {
            $change=in_array($action,['activate','suspend'],true)?',active=VALUES(active)':'';
            hubQuery($db,'INSERT INTO hm_account_state(user_id,active,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE revision=revision+1'.$change,
                [$id,(int)($action!=='suspend')]);
            if ($id===$actor) $revision=hubQuery($db,'SELECT revision FROM hm_account_state WHERE user_id=?',[$id])->fetchColumn();
        }
        hubAudit($db,$event,"บัญชี #$id · $detail");
        $db->commit();
        if (isset($revision)) {
            session_regenerate_id(true);
            $_SESSION['revision']=(int)$revision;
        }
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
