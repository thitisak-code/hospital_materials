<?php
// Logical table names are defined here, never supplied by uploaded SQL.
final class SiteBackup {
    private const GLOBAL_TABLES=['hm_warehouses','units','users','hm_root_account','hm_warehouse_admin','hm_account_state','hm_warehouse_units','hm_warehouse_stock','hm_admin_audit'];
    private const LOCAL_TABLES=['categories','suppliers','materials','material_photos','material_documents','unit_stocks','stock_movements','refill_orders','system_settings','item_borrows','unit_usages','unit_usage_batches','unit_usage_events','requisitions','requisition_items','hm_request_source','hm_item_settings','hm_warehouse_log'];
    private array $physical=[];
    public function __construct(private PDO $db,private int $scope){
        $this->physical=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    private function name(string $logical):string{
        return $logical==='stock_movements' && isset($this->physical['restored_movements_20261224'])?'restored_movements_20261224':$logical;
    }
    private function tables(array $ids):array{
        $list=$this->scope?['units','hm_warehouse_units']:self::GLOBAL_TABLES;
        foreach($ids as $id){
            if(!is_int($id)||$id<1)throw new DomainException('รหัสคลังไม่ถูกต้อง');
            $prefix=WarehouseDb::prefix($id);
            foreach(self::LOCAL_TABLES as $table){
                if(isset($this->physical[$prefix.$table]) || !in_array($table,['unit_usage_batches','unit_usage_events','item_borrows'],true))$list[]=$prefix.$table;
            }
            if($prefix && !$this->scope){
                $list[]=$prefix.'ready';
                if(isset($this->physical[$prefix.'seed_archive']))$list[]=$prefix.'seed_archive';
            }
        }
        return $list;
    }
    private function key(string $pass,string $salt):string{
        if(mb_strlen($pass)<10)throw new DomainException('รหัสไฟล์ต้องมีอย่างน้อย 10 ตัวอักษร');
        if($this->scope){
            $this->db->exec('CREATE TABLE IF NOT EXISTS hm_backup_keys (warehouse_id INT PRIMARY KEY, secret BINARY(32) NOT NULL) ENGINE=InnoDB');
            hubQuery($this->db,'INSERT IGNORE INTO hm_backup_keys VALUES(?,?)',[$this->scope,random_bytes(32)]);
            $pass=hash_hmac('sha256',$pass,hubQuery($this->db,'SELECT secret FROM hm_backup_keys WHERE warehouse_id=?',[$this->scope])->fetchColumn());
        }
        return hash_pbkdf2('sha256',$pass,$salt,600000,32,true);
    }
    private function columns(string $name):array{
        if(($this->physical[$name]??'')!=='InnoDB')throw new DomainException('ตารางไม่พร้อมใช้งาน '.$name);
        return $this->db->query("SHOW COLUMNS FROM `$name`")->fetchAll(PDO::FETCH_COLUMN);
    }
    private function ids():array{
        return $this->scope?[$this->scope]:array_map('intval',$this->db->query('SELECT warehouse_id FROM hm_warehouses ORDER BY warehouse_id')->fetchAll(PDO::FETCH_COLUMN));
    }
    public function export(string $pass):string{
        $salt=random_bytes(16);$iv=random_bytes(12);
        $key=$this->key($pass,$salt);
        $db=$this->db;
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        try{
            $ids=$this->ids();
            $data=['scope'=>$this->scope,'ids'=>$ids,'date'=>date('Y-m-d H:i:s'),'tables'=>[],'logos'=>[]];
            foreach($this->tables($ids) as $table){
                $name=$this->name($table);$cols=$this->columns($name);
                $where='';
                if($this->scope && in_array($table,['units','hm_warehouse_units'],true))
                    $where=" WHERE unit_id IN (SELECT u.unit_id FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id>1 AND COALESCE(a.warehouse_id,1)=$this->scope)";
                $rows=[];
                foreach($db->query("SELECT * FROM `$name`".$where) as $row){
                    if($table==='users')$row['remember_token']=null;
                    if(str_ends_with($table,'system_settings') && $row['setting_key']==='hospital_logo'){
                        $path=$row['setting_value'];
                        if(preg_match('~^assets/img/logo_[a-zA-Z0-9]+\.(png|jpe?g|webp|svg)$~D',$path)){
                            $bytes=file_get_contents(dirname(__DIR__).'/'.$path);
                            if($bytes===false)throw new DomainException('อ่านโลโก้ไม่ได้');
                            $data['logos'][$path]=base64_encode($bytes);
                        }
                    }
                    $rows[]=array_map(static fn($v)=>$v===null?null:base64_encode((string)$v),array_values($row));
                }
                $data['tables'][$table]=[$cols,$rows];
            }
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $json=json_encode($data,JSON_THROW_ON_ERROR);
        unset($data);
        if(strlen($json)>134217728)throw new DomainException('ข้อมูลเกินขนาดที่ระบบกู้คืนได้ โปรดสำรองผ่านฐานข้อมูล');
        $raw=gzencode($json,6);
        unset($json);
        $body=openssl_encrypt($raw,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'HM1:'.$this->scope);
        if($body===false)throw new RuntimeException('Encryption failed');
        foreach(['post_max_size','upload_max_filesize'] as $setting){
            $limit=trim(ini_get($setting));
            $max=(int)$limit * (['K'=>1024,'M'=>1048576,'G'=>1073741824][strtoupper(substr($limit,-1))]??1);
            if($max && strlen($body)+8192>$max)throw new DomainException('ขนาดเกินที่เว็บรับกลับได้ กรุณาเพิ่มค่า '.$setting);
        }
        return 'HM1'.$salt.$iv.$tag.$body;
    }
    public function read(string $bytes,string $pass):array{
        if(strlen($bytes)<48 || substr($bytes,0,3)!=='HM1')throw new DomainException('รูปแบบไฟล์ไม่ถูกต้อง');
        $key=$this->key($pass,substr($bytes,3,16));
        $raw=openssl_decrypt(substr($bytes,47),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($bytes,19,12),substr($bytes,31,16),'HM1:'.$this->scope);
        if($raw===false)throw new DomainException('รหัสไฟล์ผิด ไฟล์เสีย หรือไฟล์ไม่ได้มาจากคลังนี้');
        $data=json_decode(gzdecode($raw,134217728),true,32,JSON_THROW_ON_ERROR);
        if($data['scope']!==$this->scope || $data['ids']!==$this->ids() || array_keys($data['tables'])!==$this->tables($data['ids']))throw new DomainException('คลังหรือโครงสร้างข้อมูลไม่ตรงกับระบบนี้');
        foreach($data['tables'] as $table=>[$cols,$rows]){
            if($cols!==$this->columns($this->name($table)))throw new DomainException('โครงสร้างไม่ตรงกันที่ '.$table);
            foreach($rows as $row)if(count($row)!==count($cols))throw new DomainException('ข้อมูลไม่ครบ');
        }
        return $data;
    }
    private function decode(array $row):array{
        return array_map(static function($v){
            if($v===null)return null;
            $s=base64_decode($v,true);
            if($s===false)throw new DomainException('ข้อมูลไม่ถูกต้อง');
            return $s;
        },$row);
    }
    public function restore(array $data,bool $dry=false):void{
        $db=$this->db;$created=[];
        $db->beginTransaction();
        try{
            foreach($data['logos'] as $path=>$content){
                if(!preg_match('~^assets/img/logo_[a-zA-Z0-9]+\.(png|jpe?g|webp|svg)$~D',$path,$match))throw new DomainException('ชื่อไฟล์โลโก้ไม่ถูกต้อง');
                $file=dirname(__DIR__).'/'.$path;$bytes=base64_decode($content,true);
                if(is_file($file)){
                    if(file_get_contents($file)!==$bytes)throw new DomainException('โลโก้ชื่อซ้ำ');
                }else{
                    if(!in_array((getimagesizefromstring($bytes)['mime']??''),['image/png','image/jpeg','image/webp'],true))throw new DomainException('กรุณานำโลโก้ SVG เดิมกลับมาก่อนกู้คืน');
                    if(!$dry){
                        $out=fopen($file,'xb');if(!$out)throw new RuntimeException('logo');
                        $created[]=$file;$len=fwrite($out,$bytes);fclose($out);
                        if($len!==strlen($bytes))throw new RuntimeException('logo');
                    }
                }
            }
            $db->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach($data['tables'] as $table=>[$cols,$rows]){
                $name=$this->name($table);
                $merge=$this->scope && in_array($table,['units','hm_warehouse_units'],true);
                if(!$merge)$db->exec("DELETE FROM `$name`");
                $insert=$db->prepare("INSERT INTO `$name` (`".implode('`,`',$cols)."`) VALUES(".implode(',',array_fill(0,count($cols),'?')).")");
                foreach($rows as $raw){
                    $row=$this->decode($raw);
                    $values=array_combine($cols,$row);
                    if($merge){
                        $uid=(int)$values['unit_id'];
                        if($uid<=1)throw new DomainException('รหัสหน่วยไม่ถูกต้อง');
                        $current=hubQuery($db,'SELECT COALESCE(a.warehouse_id,1) FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id=? FOR UPDATE',[$uid])->fetchColumn();
                        if($table==='units' && $current!==false){
                            if((int)$current!==$this->scope)throw new DomainException('หน่วยถูกย้ายคลังแล้ว');
                            hubQuery($db,'UPDATE units SET unit_code=?,unit_name=?,phone=?,location=? WHERE unit_id=?',[$values['unit_code'],$values['unit_name'],$values['phone'],$values['location'],$uid]);
                            continue;
                        }
                        if($table==='hm_warehouse_units'){
                            if((int)$values['warehouse_id']!==$this->scope)throw new DomainException('หน่วยต่างคลัง');
                            if(hubQuery($db,'SELECT 1 FROM hm_warehouse_units WHERE unit_id=?',[$uid])->fetchColumn())continue;
                        }
                    }
                    $insert->execute($row);
                }
            }
            if(!$this->scope){
                if(!$db->query("SELECT 1 FROM hm_root_account r JOIN users u ON u.user_id=r.user_id LEFT JOIN hm_account_state s ON s.user_id=u.user_id WHERE u.role='super_admin' AND COALESCE(s.active,1)=1 LIMIT 1")->fetchColumn())throw new DomainException('ต้องมี Super Admin ที่ใช้งานได้');
                $db->exec('UPDATE users SET remember_token=NULL');
                hubQuery($db,'INSERT INTO hm_account_state(user_id,revision) SELECT user_id,? FROM users ON DUPLICATE KEY UPDATE revision=VALUES(revision)',[random_int(1000000,2000000000)]);
            }
            $db->exec('SET FOREIGN_KEY_CHECKS=1');
            hubAudit($db,'นำเข้าข้อมูล','คลัง #'.$this->scope.' · '.$data['date']);
            if($dry)$db->rollBack();else $db->commit();
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            foreach($created as $file)unlink($file);
            throw $e;
        }finally{$db->exec('SET FOREIGN_KEY_CHECKS=1');}
    }
}
