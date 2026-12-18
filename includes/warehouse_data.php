<?php
const WH_FORMS=[
    'department'=>'สรุปยอดเคลื่อนไหวสินค้าแยกตามแผนก',
    'cost'=>'รายการจ่ายมูลค่าสูง (High Cost)',
    'ledger'=>'บัญชีคุมพัสดุ (วัสดุ)',
    'reserve'=>'รายงานเวชภัณฑ์ที่มิใช่ยา / วัสดุการแพทย์คงคลัง',
    'inspection'=>'ใบตรวจรับพัสดุ',
    'issue'=>'ใบจ่ายวัสดุภายใน',
    'request'=>'ใบเบิกหรือใบส่งคืน',
];
const WH_TRANSFERS="('direct_issue','requisition','refill')";
function whQuery(PDO $db,string $sql,array $args=[]): array {
    $q=$db->prepare($sql);
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function whDate(string $value): DateTimeImmutable {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if (!$date || $date->format('Y-m-d')!==$value) throw new DomainException('วันที่ไม่ถูกต้อง');
    return $date;
}
function whMoney($amount): int { return (int)round((float)$amount*100); }
function whOptions(array $p): array {
    $kind=$p['kind']??'department';
    if (!isset(WH_FORMS[$kind])) throw new DomainException('ไม่พบแบบรายงาน');
    $from=whDate($p['from']??date('Y-m-01'));
    $end=whDate($p['end']??date('Y-m-d'));
    if ($kind==='reserve') {
        $from=$end->modify('first day of this month');
        $end=$end->modify('last day of this month');
        if ($end->format('Y-m-d')>date('Y-m-d')) throw new DomainException('กรุณาเลือกเดือนที่สิ้นสุดแล้วเพื่อคำนวณยอดสิ้นเดือน');
    }
    if ($from>$end) throw new DomainException('วันเริ่มต้นต้องไม่เกินวันสิ้นสุด');
    $o=['kind'=>$kind,'from'=>$from->format('Y-m-d'),'end'=>$end->format('Y-m-d'),
        'until'=>$end->modify('+1 day')->format('Y-m-d'),'unit'=>(int)($p['unit']??0),
        'material'=>(int)($p['material']??0),'limit'=>max(0,(int)($p['limit']??25))];
    foreach (['low','high','category','reference','bill','number','contract','contract_date','order','order_date','chair','member1','member2','result','decision','fund','purpose','needed','recipient','date','delivery','inspection_date','mode','signer','destination','source'] as $key) {
        $v=trim($p[$key]??'');
        if (mb_strlen($v)>200) throw new DomainException('ข้อมูลแต่ละช่องต้องไม่เกิน 200 ตัวอักษร');
        $o[$key]=$v;
    }
    $o['layout']=($p['layout']??'')==='compact'?'compact':'original';
    $o['basis']=in_array($p['basis']??'',['ขั้นต้น','ทดแทน','ยืม'],true)?$p['basis']:'';
    return $o;
}
function whFilter(array $o,array &$args): string {
    $sql='';
    foreach (['low'=>'m.material_code>=?','high'=>'m.material_code<=?','category'=>'m.category=?'] as $key=>$where) {
        if ($o[$key]!=='') { $sql.=" AND $where"; $args[]=$o[$key]; }
    }
    return $sql;
}
// One side of each transfer. Recipient entries carry the destination unit.
function whSource(array $o,array &$args): string {
    $args=[$o['from'],$o['until']];
    $where="s.created_at>=? AND s.created_at<? AND s.movement_type='in'";
    if ($o['kind']==='inspection') return $where." AND s.unit_id=1 AND s.reference_type='receive_purchase'";
    $where.=" AND s.unit_id<>1 AND s.reference_type IN ".WH_TRANSFERS;
    if ($o['unit']) { $where.=' AND s.unit_id=?'; $args[]=$o['unit']; }
    return $where;
}
function whChoices(PDO $db,array $o): array {
    $args=[];
    $where=whSource($o,$args);
    $supplier=$o['kind']==='inspection'?',s.supplier':'';
    return whQuery($db,"SELECT MIN(s.movement_id) AS id,s.reference_id,u.unit_name,DATE(s.created_at) AS day,
        COUNT(*) AS lines $supplier FROM stock_movements s JOIN units u ON u.unit_id=s.unit_id
        WHERE $where AND s.reference_id IS NOT NULL AND s.reference_id<>''
        GROUP BY s.unit_id,u.unit_name,DATE(s.created_at),s.reference_type,s.reference_id $supplier
        ORDER BY day DESC,id DESC",$args);
}
function whTransfers(PDO $db,array $o): array {
    $args=[];
    $where=whSource($o,$args);
    $kind=$o['kind'];
    $single=in_array($kind,['issue','request','inspection'],true);
    if ($single) {
        $selected=whQuery($db,"SELECT s.* FROM stock_movements s WHERE $where AND s.movement_id=?",[...$args,(int)$o['source']])[0]??null;
        if (!$selected || trim((string)$selected['reference_id'])==='') throw new DomainException('เลือกเลขเอกสารต้นทางในช่วงวันที่นี้ก่อน');
        $where.=' AND s.unit_id=? AND s.reference_type=? AND s.reference_id=? AND DATE(s.created_at)=?';
        array_push($args,$selected['unit_id'],$selected['reference_type'],$selected['reference_id'],substr($selected['created_at'],0,10));
        if ($kind==='inspection') {
            $where.=" AND COALESCE(s.supplier,'')=?";
            $args[]=$selected['supplier']??'';
        }
    } else $where.=whFilter($o,$args);
    $rows=whQuery($db,"SELECT s.*,m.material_code,m.material_name,m.unit_unit,m.category,u.unit_code,u.unit_name
        FROM stock_movements s JOIN materials m ON m.material_id=s.material_id JOIN units u ON u.unit_id=s.unit_id
        WHERE $where ORDER BY u.unit_code,s.created_at,s.movement_id",$args);
    if (!$rows) throw new DomainException('ไม่พบรายการตามเงื่อนไขที่เลือก');
    $scope=$o['unit']?$rows[0]['unit_code'].' / '.$rows[0]['unit_name']:'';
    $groups=[]; $sum=0; $count=0; $refs=[];
    foreach ($rows as &$r) {
        $r['amount']=whMoney($r['total_price']);
        $sum+=$r['amount']; $count+=(int)$r['quantity'];
        if ($single) continue;
        $dept=$kind==='department';
        $id=$r[$dept?'unit_id':'material_id'];
        $groups[$id]??=['name'=>$dept?$r['unit_code'].' / '.$r['unit_name']:$r['material_code'].'  '.$r['material_name'],
            'unit'=>$r['unit_unit'],'qty'=>0,'amount'=>0,'docs'=>[]];
        $groups[$id]['qty']+=$r['quantity'];
        $groups[$id]['amount']+=$r['amount'];
        $ref=implode('|',[$r['reference_type'],$r['unit_id'],substr($r['created_at'],0,10),$r['reference_id']?:$r['movement_id']]);
        $groups[$id]['docs'][$ref]=true;
        $refs[$ref]=true;
    }
    unset($r);
    if ($kind==='cost') {
        usort($groups,fn($a,$b)=>($b['amount']<=>$a['amount']) ?: strcmp($a['name'],$b['name']));
        if ($o['limit']) $groups=array_slice($groups,0,$o['limit']);
        $sum=array_sum(array_column($groups,'amount'));
        $count=array_sum(array_column($groups,'qty'));
    }
    if ($kind==='issue') {
        $out=whQuery($db,"SELECT material_id,quantity,balance_after FROM stock_movements WHERE unit_id=1
            AND movement_type='out' AND reference_type=? AND reference_id=? AND DATE(created_at)=? ORDER BY movement_id",
            [$selected['reference_type'],$selected['reference_id'],substr($selected['created_at'],0,10)]);
        foreach ($rows as &$r) {
            $match=array_filter($out,fn($a)=>$a['material_id']==$r['material_id'] && $a['quantity']==$r['quantity']);
            $r['remaining']=count($match)===1?reset($match)['balance_after']:null;
        }
        unset($r);
    }
    return ['scope'=>$scope,'rows'=>$single?$rows:array_values($groups),'sum'=>$sum,'quantity'=>$count,'times'=>count($refs)];
}


// Reconstruct historical counts from current stock and later movements.
// Ledger costs can be replayed only for complete, priced histories.
function whStock(PDO $db,array $o): array {
    $ledger=$o['kind']==='ledger';
    $start=$ledger?'1000-01-01':whDate($o['from'])->modify('-2 months')->format('Y-m-d');
    $filter=''; $args=[];
    if ($o['unit']) { $filter.=' AND u.unit_id=?';$args[]=$o['unit']; }
    if ($ledger) {
        if (!$o['unit'] || !$o['material']) throw new DomainException('เลือกคลังและพัสดุสำหรับบัญชีคุม');
        $filter.=' AND m.material_id=?'; $args[]=$o['material'];
    } else $filter.=whFilter($o,$args);
    $stocks=whQuery($db,"SELECT u.unit_id,u.unit_code,u.unit_name,m.material_id,m.material_code,m.material_name,m.unit_unit,
        m.unit_price,us.quantity FROM unit_stocks us JOIN units u ON us.unit_id=u.unit_id JOIN materials m ON us.material_id=m.material_id
        WHERE 1=1 $filter ORDER BY u.unit_code,m.material_code",$args);
    if (!$stocks) throw new DomainException('ไม่พบยอดคลังตามเงื่อนไขที่เลือก');
    $moves=whQuery($db,"SELECT s.* FROM stock_movements s JOIN units u ON s.unit_id=u.unit_id JOIN materials m ON s.material_id=m.material_id
        WHERE s.created_at>=? $filter ORDER BY s.created_at,s.movement_id",[$start,...$args]);
    $byItem=[];
    foreach ($moves as $r) $byItem[$r['unit_id']][$r['material_id']][]=$r;
    $groups=[]; $warn=false;
    foreach ($stocks as $s) {
        $uid=$s['unit_id'];$mid=$s['material_id'];
        $groups[$uid]??=['id'=>(int)$uid,'name'=>$s['unit_code'].' / '.$s['unit_name'],'balance'=>0,'month'=>0,'quarter'=>0];
        $balance=(int)$s['quantity']; $history=[]; $closing=null;
        foreach (array_reverse($byItem[$uid][$mid]??[]) as $r) {
            $in=$r['movement_type']==='in';
            $day=substr($r['created_at'],0,10);
            if ($r['balance_after']!==null && (int)$r['balance_after']!==$balance) $warn=true;
            if ($day>=$o['until']) {
                $balance+=$in?-$r['quantity']:$r['quantity'];
                continue;
            }
            $closing??=$balance;
            if ($ledger) {
                $r['balance']=$balance;
                $history[]=$r;
            } elseif ((!$in && in_array($r['reference_type'],['requisition','refill','direct_issue','patient_dispense','internal_usage'],true))
                || ($in && in_array($r['reference_type'],['usage_cancel','usage_return'],true))) {
                $net=($in?-1:1)*whMoney($r['total_price']);
                $groups[$uid]['quarter']+=$net;
                if ($day>=$o['from']) $groups[$uid]['month']+=$net;
            }
            $balance+=$in?-$r['quantity']:$r['quantity'];
            if ($balance<0) $warn=true;
        }
        if ($ledger) {
            $history=array_reverse($history);
            $fifo=$warn?null:whFifo($history,$balance,$o['from']);
            if ($fifo!==null) return ['item'=>$s,'fifo'=>true,'warn'=>false]+$fifo;
            $period=[];
            foreach ($history as $r) {
                if (substr($r['created_at'],0,10)<$o['from']) $balance=$r['balance'];
                else $period[]=$r;
            }
            return ['item'=>$s,'fifo'=>false,'opening'=>$balance,'rows'=>$period,'warn'=>$warn];
        }
        $groups[$uid]['balance']+=($closing??$balance)*whMoney($s['unit_price']);
    }
    return ['rows'=>array_values($groups),'warn'=>$warn];
}
function whData(PDO $db,array $o): array {
    return in_array($o['kind'],['ledger','reserve'],true)?whStock($db,$o):whTransfers($db,$o);
}


// Rebuild cost layers only when the transaction history starts with zero stock.
// Returns without a matching original cost layer use the recorded incoming cost.
function whFifo(array $moves,int $opening,string $from): ?array {
    if ($opening!==0) return null;
    $layers=[]; $head=0; $value=0; $units=0; $rows=[];$carry=0;$carryValue=0;
    foreach ($moves as $r) {
        $qty=(int)$r['quantity'];
        if ($qty<=0) return null;
        if ($r['movement_type']==='in') {
            $price=whMoney($r['unit_price']);
            if ($price<=0 || $price*$qty!==whMoney($r['total_price'])) return null;
            $layers[]=[$qty,$price]; $units+=$qty; $value+=$price*$qty;
            $r['fifoAmount']=$price*$qty;
        } else {
            if ($qty>$units) return null;
            $units-=$qty; $cost=0;
            while ($qty>0) {
                $take=min($qty,$layers[$head][0]);
                $cost+=$take*$layers[$head][1]; $qty-=$take;
                $layers[$head][0]-=$take;
                if (!$layers[$head][0]) $head++;
            }
            $r['fifoAmount']=$cost; $value-=$cost;
        }
        if ($units!==$r['balance']) return null;
        if (substr($r['created_at'],0,10)<$from) {
            $carry=$units; $carryValue=$value;
        } else {
            $r['fifoBalance']=$value;
            $rows[]=$r;
        }
    }
    return ['rows'=>$rows,'opening'=>$carry,'openingValue'=>$carryValue];
}
