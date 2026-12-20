<?php
// Unit users are always scoped by usageUnit. Only the central warehouse may omit unit_id.
function historyPage(PDO $db,int $unit,bool $admin,array $input,int $size=15): array {
    if (!$admin && $unit<=1) throw new RuntimeException('ไม่พบหน่วยงาน');
    $tab=in_array($input['tab']??'', ['stock','receipts'],true)?$input['tab']:'usage';
    $q=mb_substr(trim((string)($input['q']??'')),0,120);
    $status=$tab==='usage' && in_array($input['status']??'',['open','partial','closed','cancel'],true)?$input['status']:'';
    $date=static function($v) {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v) && date('Y-m-d',strtotime($v))===$v ? $v : '';
    };
    $from=$tab==='stock'?'':$date($input['from']??'');
    $to=$tab==='stock'?'':$date($input['to']??'');
    $where=['u.unit_id<>1'];
    $args=[];
    if ($unit) { $where[]='u.unit_id=?'; $args[]=$unit; }
    $fields=['m.material_name','m.material_code','m.barcode','un.unit_name','un.unit_code'];
    $select='u.*,un.unit_name,un.unit_code,m.material_code';
    $join=' JOIN units un ON un.unit_id=u.unit_id JOIN materials m ON m.material_id=u.material_id ';
    if ($tab==='usage') {
        $source='unit_usages u'.$join.' LEFT JOIN unit_usage_batches b ON b.batch_id=u.batch_id AND b.unit_id=u.unit_id LEFT JOIN users usr ON usr.user_id=u.user_id';
        $select.=',COALESCE(u.material_label,m.material_name) AS material_name,COALESCE(u.unit_label,m.unit_unit) AS unit_unit,b.usage_no,b.tags,usr.full_name AS recorder';
        array_push($fields,'u.material_label','b.usage_no','b.tags','u.used_by','u.lot_no','usr.full_name','u.used_at');
        $time='u.used_at';
        $sort='u.used_at DESC,u.usage_id DESC';
        if ($status) $where[]=match($status) {
            'open'=>'u.quantity>u.returned_quantity',
            'partial'=>'u.returned_quantity>0 AND u.quantity>u.returned_quantity',
            'cancel'=>"EXISTS (SELECT 1 FROM unit_usage_events e WHERE e.usage_id=u.usage_id AND e.event_type='cancel')",
            'closed'=>'u.quantity=u.returned_quantity'
        };
    } elseif ($tab==='receipts') {
        $source='stock_movements u'.$join.' LEFT JOIN users usr ON usr.user_id=u.performed_by';
        $select.=',m.material_name,m.unit_unit,usr.full_name AS recorder';
        $where[]="u.movement_type='in' AND u.reference_type IN ('requisition','refill','direct_issue')";
        array_push($fields,'u.reference_id','usr.full_name','u.created_at');
        $time='u.created_at';
        $sort='u.created_at DESC,u.movement_id DESC';
    } else {
        $source='unit_stocks u'.$join;
        $select.=',m.material_name,m.unit_unit,m.min_stock,m.lot_no,m.exp_date';
        $fields[]='m.lot_no';
        $sort='un.unit_name,m.material_name,u.unit_id,u.material_id';
    }
    if ($from) { $where[]="$time >= ?"; $args[]=$from.' 00:00:00'; }
    if ($to) { $where[]="$time < ?"; $args[]=date('Y-m-d',strtotime($to.' +1 day')); }
    if ($q!=='') {
        $where[]='('.implode(' LIKE ? OR ',$fields).' LIKE ?)';
        foreach ($fields as $_) $args[]='%'.$q.'%';
    }
    $sql=' FROM '.$source.' WHERE '.implode(' AND ',$where);
    $group="COALESCE(b.usage_no,CONCAT('#',u.usage_id))";
    $count=$tab==='usage'?"COUNT(DISTINCT $group)":'COUNT(*)';
    $stmt=$db->prepare("SELECT $count".$sql);
    $stmt->execute($args);
    $total=(int)$stmt->fetchColumn();
    $size=max(1,min(30,$size));
    $pages=max(1,(int)ceil($total/$size));
    $page=min($pages,max(1,(int)($input['page']??1)));
    $offset=($page-1)*$size;
    if ($tab==='usage') {
        // Page by document, keeping all matching lines together.
        $stmt=$db->prepare("SELECT $group AS doc_ref $sql GROUP BY $group ORDER BY MAX(u.used_at) DESC,MAX(u.usage_id) DESC LIMIT $size OFFSET $offset");
        $stmt->execute($args);
        $refs=$stmt->fetchAll(PDO::FETCH_COLUMN);
        $marks=implode(',',array_fill(0,count($refs),'?')) ?: 'NULL';
        $stmt=$db->prepare("SELECT $select, $group AS doc_ref $sql AND $group IN ($marks) ORDER BY FIELD($group,$marks),u.usage_id");
        $args=array_merge($args,$refs,$refs);
    } else {
        $stmt=$db->prepare("SELECT $select $sql ORDER BY $sort LIMIT $size OFFSET $offset");
    }
    $stmt->execute($args);
    $rows=$stmt->fetchAll();
    $events=[];
    if ($tab==='usage' && $rows) {
        $marks=implode(',',array_fill(0,count($rows),'?'));
        $stmt=$db->prepare("SELECT e.*,usr.full_name FROM unit_usage_events e LEFT JOIN users usr ON usr.user_id=e.user_id WHERE e.usage_id IN ($marks) ORDER BY e.event_id");
        $stmt->execute(array_column($rows,'usage_id'));
        foreach ($stmt as $e) $events[$e['usage_id']][]=$e;
    }
    $documents=$tab==='usage'?count($refs):count($rows);
    return compact('documents','tab','q','status','from','to','page','pages','offset','total','rows','events');
}
