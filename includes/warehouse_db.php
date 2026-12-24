<?php
// One set of operational tables per warehouse. Authentication and the unit registry stay shared.
final class WarehouseDb extends PDO {
    // Keep the unreadable original intact. The verified recovery table is
    // authoritative when present, including for future warehouse schemas.
    private string $ledger='stock_movements';
    public function useRecoveredLedger():void {
        if(parent::query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='restored_movements_20261224'")->fetchColumn()){
            $this->ledger='restored_movements_20261224';
        }
    }
    public int $workspace=0;
    public bool $filterUnits=false;
    private const TABLES=['categories','suppliers','materials','material_photos','material_documents',
        'unit_stocks','stock_movements','refill_orders','system_settings','item_borrows',
        'unit_usages','unit_usage_batches','unit_usage_events','requisitions','requisition_items',
        'hm_request_source','hm_item_settings','hm_warehouse_log'];
    public static function prefix(int $id):string {
        if($id<1) throw new DomainException('ไม่พบคลัง');
        return $id===1?'':'wh'.$id.'_';
    }
    public function initialize(int $id):void {
        if($id<=1)return;
        $p=self::prefix($id);
        $ready="SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='{$p}ready'";
        if(parent::query($ready)->fetchColumn() && parent::query("SELECT 1 FROM {$p}ready WHERE id=2")->fetchColumn())return;
        $lock='warehouse_init_'.DB_NAME.'_'.$id;
        if(!parent::query("SELECT GET_LOCK(".$this->quote($lock).",10)")->fetchColumn())throw new RuntimeException('คลังอยู่ระหว่างตั้งค่า');
        try {
            if(parent::query($ready)->fetchColumn()){
                if(!parent::query("SELECT 1 FROM {$p}ready WHERE id=2")->fetchColumn())$this->archiveSeedItems($p);
                return;
            }
            foreach(self::TABLES as $table){
                if(in_array($table,['unit_usage_events','unit_usage_batches','item_borrows'],true) && !parent::query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='$table'")->fetchColumn())continue;
                $template=$table==='stock_movements'?$this->ledger:$table;
                parent::exec("CREATE TABLE IF NOT EXISTS $p$table LIKE $template");
            }
            foreach(['system_settings','categories','suppliers'] as $table)
                parent::exec("INSERT IGNORE INTO $p$table SELECT * FROM $table");
            // Retain only items with a real pre-migration balance.
            parent::exec("INSERT IGNORE INTO {$p}materials SELECT m.* FROM materials m JOIN hm_warehouse_stock s ON s.material_id=m.material_id WHERE s.warehouse_id=$id AND s.quantity<>0");
            parent::exec("INSERT IGNORE INTO {$p}unit_stocks(unit_id,material_id,quantity) SELECT 1,material_id,quantity FROM hm_warehouse_stock WHERE warehouse_id=$id AND quantity<>0");
            parent::exec("CREATE TABLE IF NOT EXISTS {$p}ready (id INT PRIMARY KEY)");
            parent::exec("INSERT INTO {$p}ready VALUES(2)");
        } finally { parent::query("SELECT RELEASE_LOCK(".$this->quote($lock).")"); }
    }
    private function archiveSeedItems(string $p):void {
        // Old warehouses were seeded via SELECT *. A manually added item always
        // has a unit_stocks row, even when its opening quantity is zero.
        $columns=parent::query("SHOW COLUMNS FROM {$p}materials")->fetchAll(PDO::FETCH_COLUMN);
        $conditions=[];
        foreach($columns as $col){
            if(!preg_match('/^[a-zA-Z0-9_]+$/D',$col))throw new RuntimeException('Unexpected material column');
            $conditions[]="BINARY local_item.$col <=> BINARY central.$col";
        }
        foreach(['unit_stocks','stock_movements','requisition_items','unit_usages','item_borrows','refill_orders','material_photos','hm_item_settings','hm_warehouse_log'] as $table){
            if($table==='item_borrows' && !parent::query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='{$p}item_borrows'")->fetchColumn())continue;
            $conditions[]="NOT EXISTS (SELECT 1 FROM $p$table r WHERE r.material_id=local_item.material_id)";
        }
        parent::exec("CREATE TABLE IF NOT EXISTS {$p}seed_archive LIKE {$p}materials");
        $this->beginTransaction();
        try{
            parent::exec("INSERT INTO {$p}seed_archive SELECT local_item.* FROM {$p}materials local_item JOIN materials central ON central.material_id=local_item.material_id WHERE ".implode(' AND ',$conditions)." FOR UPDATE");
            parent::exec("DELETE m FROM {$p}materials m JOIN {$p}seed_archive a ON a.material_id=m.material_id");
            parent::exec("INSERT INTO {$p}ready VALUES(2)");
            $this->commit();
        }catch(Throwable $e){
            if($this->inTransaction())$this->rollBack();
            throw $e;
        }
    }
    public function selectWarehouse(int $id,bool $filter=true):void {
        $this->initialize($id);
        $this->workspace=$id;
        $this->filterUnits=$filter;
    }
    private function scoped(string $sql):string {
        $id=$this->workspace;
        if($id<=1 && $this->ledger!=='stock_movements'){
            $sql=preg_replace('~\bstock_movements\b~i',$this->ledger,$sql);
        }
        if(!$id)return $sql;
        if($id>1){
            $p=self::prefix($id);
            $sql=preg_replace_callback('~\b(FROM|JOIN|UPDATE|INTO|TABLE(?: IF NOT EXISTS)?|REFERENCES|DESCRIBE)\s+([\x60]?)('.implode('|',self::TABLES).')\b~i',
                static fn($m)=>$m[1].' '.$m[2].$p.$m[3],$sql);
        }
        if($this->filterUnits){
            $source="(SELECT un.unit_id,un.unit_code,un.unit_name,un.phone,un.location,un.created_at FROM units un LEFT JOIN hm_warehouse_units map ON map.unit_id=un.unit_id WHERE un.unit_id>1 AND COALESCE(map.warehouse_id,1)=$id
                UNION ALL SELECT 1,code COLLATE utf8mb4_unicode_ci,name COLLATE utf8mb4_unicode_ci,phone COLLATE utf8mb4_unicode_ci,location COLLATE utf8mb4_unicode_ci,created_at FROM hm_warehouses WHERE warehouse_id=$id)";
            $sql=preg_replace_callback('~\b(FROM|JOIN)\s+units\b(\s+(?:u_from|u_to|u_l|u_b|un|u)\b)?~i',
                static fn($m)=>$m[1].' '.$source.($m[2]??' units'),$sql);
        }
        return $sql;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{return parent::prepare($this->scoped($query),$options);}
    public function exec(string $statement):int|false{return parent::exec($this->scoped($statement));}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        return parent::query($this->scoped($query),$fetchMode,...$args);
    }
}
function requireLocalUnit(PDO $db,int $unit):void {
    if($unit<=1 || !hubQuery($db,'SELECT 1 FROM units WHERE unit_id=?',[$unit])->fetchColumn()){
        http_response_code(403);exit('หน่วยงานอยู่นอกคลัง');
    }
}

function warehouseCounters(WarehouseDb $db,array &$rows):void {
    foreach($rows as &$row){
        $id=(int)$row['warehouse_id'];
        if($id===1)continue;
        $db->initialize($id);
        $prefix=WarehouseDb::prefix($id);
        $row['pending']=(int)$db->query("SELECT COUNT(*) FROM {$prefix}requisitions WHERE status='pending'")->fetchColumn();
    }
}
