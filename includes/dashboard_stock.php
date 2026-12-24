<?php
if(!isset($pdo,$hubId))exit;
[$table,$key,$join]=['unit_stocks','unit_id','LEFT JOIN'];
$materials=hubQuery($pdo,"SELECT m.*, COALESCE(s.quantity,0) AS central_stock, t.minimum AS warehouse_min
    FROM materials m $join $table s ON s.material_id=m.material_id AND s.$key=?
    LEFT JOIN hm_item_settings t ON t.material_id=m.material_id AND t.warehouse_id=?
    ORDER BY m.material_id DESC",[1,$hubId])->fetchAll();
$low=0;
foreach($materials as &$row){
    if($row['warehouse_min']!==null)$row['min_stock']=$row['warehouse_min'];
    if($row['central_stock']<=$row['min_stock'])$low++;
}
unset($row);
$stats=[
    'total_materials'=>count($materials),
    'low_stock_items'=>$low,
    'total_units'=>hubQuery($pdo,'SELECT COUNT(*) FROM units u LEFT JOIN hm_warehouse_units a ON a.unit_id=u.unit_id WHERE u.unit_id>1 AND COALESCE(a.warehouse_id,1)=?',[$hubId])->fetchColumn(),
    'pending_reqs'=>hubQuery($pdo,"SELECT COUNT(*) FROM requisitions r LEFT JOIN hm_request_source s ON s.requisition_id=r.requisition_id WHERE r.status='pending' AND COALESCE(s.warehouse_id,1)=?",[$hubId])->fetchColumn()
];
