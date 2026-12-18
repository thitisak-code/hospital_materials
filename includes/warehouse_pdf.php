<?php
require_once __DIR__.'/thai_pdf.php';
require_once __DIR__.'/document_settings.php';
require_once __DIR__.'/warehouse_data.php';

function whDay(string $date): string {
    if (!$date) return '........................';
    $d=whDate(substr($date,0,10));
    $months=['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    return $d->format('j').' '.$months[(int)$d->format('n')].' '.(543+(int)$d->format('Y'));
}
function whNum($qty): string { return $qty===null?'–':number_format($qty,3); }
function whAmt($satang): string { return number_format($satang/100,2); }
function whWords(int $n): string {
    if ($n>=1000000) return whWords(intdiv($n,1000000)).'ล้าน'.($n%1000000===1?'เอ็ด':whWords($n%1000000));
    $words=['','หนึ่ง','สอง','สาม','สี่','ห้า','หก','เจ็ด','แปด','เก้า'];
    $s='';
    for ($i=5;$i>=0;$i--) {
        $v=intdiv($n,10**$i)%10;
        if (!$v) continue;
        $s.=($i===1 && $v<=2?($v===2?'ยี่':''):($i===0 && $v===1 && $n>10?'เอ็ด':$words[$v])).['','สิบ','ร้อย','พัน','หมื่น','แสน'][$i];
    }
    return $s;
}
function whBaht(int $n): string {
    return (whWords(intdiv($n,100))?:'ศูนย์').'บาท'.($n%100?whWords($n%100).'สตางค์':'ถ้วน');
}
function whRow(array $cells,int $text=1,string $tag='td',array $widths=[]): string {
    $s='<tr>';
    foreach ($cells as $i=>$v) {
        $width=isset($widths[$i])?' width="'.$widths[$i].'%"':'';
        $align=$tag==='th'?'center':($i<$text?'left':'right');
        $s.="<{$tag}{$width} align=\"$align\">".h((string)$v)."</$tag>";
    }
    return $s.'</tr>';
}
function whTable(array $head,array $widths,array $rows, array $total=[],int $text=1,int $min=0): string {
    $s='<table class="grid"><thead>'.whRow($head,0,'th',$widths).'</thead><tbody>';
    foreach ($rows as $line) $s.=whRow($line,$text);
    for ($j=count($rows);$j<$min;$j++) $s.=whRow(array_fill(0,count($head),' '));
    if ($total) $s.=whRow($total,$text,'th');
    return $s.'</tbody></table>';
}
function whSummary(array $o,array $data): string {
    $kind=$o['kind']; $lines=[];
    if ($kind==='reserve') {
        $end=whDate($o['end']);
        $fy=(int)$end->format('Y')+543+($end->format('n')>=10);
        $s='<h2>ปีงบประมาณ '.$fy.'</h2><p align="center">เดือน '.explode(' ',whDay($o['end']),2)[1].'</p>';
        $tot=[0,0,0];
        $line=fn($name,$b,$m,$q)=>[$name,whAmt($b),whAmt($m),whAmt($q/3),$q>0?number_format($b*3/$q,2):'–'];
        foreach ($data['rows'] as $r) {
            $lines[]=$line($r['name'],$r['balance'],$r['month'],$r['quarter']);
            $tot[0]+=$r['balance'];
            if ($r['id']!==1 || $o['unit']) {
                $tot[1]+=$r['month'];$tot[2]+=$r['quarter'];
            }
        }
        return $s.whTable(['คลังต่าง ๆ','มูลค่าคงคลัง (บาท)','มูลค่าใช้/เดือน (บาท)','อัตราการใช้/เดือน (บาท)','ระยะสำรอง (เดือน)'],[30,18,17,19,16],$lines,$line('รวม',...$tot))
            .'<p align="center"><br>ลงชื่อ .............................................................<br>( '.h($o['signer']?:'...................................................').' )<br>ผู้รายงานข้อมูล</p>
            <p>หมายเหตุ  คงคลังสิ้นเดือนคิดตามราคาทะเบียนปัจจุบัน อัตราการใช้คือยอดจ่ายสุทธิเดือนที่เลือกและสองเดือนก่อนหน้าหารสาม ระยะสำรองคือมูลค่าคงคลังหารอัตราการใช้ เครื่องหมาย – หมายถึงไม่มีอัตราการใช้เป็นบวก<br>คลังกลางแสดงยอดโอนออก คลังย่อยแสดงยอดใช้ภายใน เมื่อเลือกทุกคลัง ยอดใช้รวมจะนับเฉพาะการใช้ในคลังย่อยเพื่อไม่ให้ซ้ำ</p>';
    }
    if ($kind==='ledger') {
        $m=$data['item']; $price=whMoney($m['unit_price']);
        $s='<p>'.h($m['unit_code'].' '.$m['unit_name'].' • '.$m['material_code'].' '.$m['material_name'].' • หน่วยนับ '.$m['unit_unit']).'</p>';
        $bal=$data['opening']; $stockValue=$data['openingValue']??$price*$bal;$in=$out=$received=$paid=0;
        $lines[]=['','ยอดยกมา','','','','','','','',whNum($bal),$bal?whAmt($stockValue/$bal):'–',whAmt($stockValue)];
        foreach ($data['rows'] as $r) {
            $plus=$r['movement_type']==='in'; $n=$r['quantity'];$value=$r['fifoAmount']??whMoney($r['total_price']); $stockValue=$r['fifoBalance']??$bal*$price;
            $bal=$r['balance'];
            if ($plus) {$in+=$n;$received+=$value;} else {$out+=$n;$paid+=$value;}
            $triple=[whNum($n),$n?whAmt($value/$n):'–',whAmt($value)];
            $empty=['','',''];
            $reference=match($r['reference_type']) {
                'receive_purchase'=>$r['supplier']?:'รับซื้อ','direct_issue'=>'จ่ายตรง','requisition'=>'ใบเบิก','refill'=>'เติมคลัง',
                'internal_usage'=>'ใช้ภายใน','usage_return'=>'คืนของ','usage_cancel'=>'ยกเลิก','disposal'=>'จำหน่าย',
                'borrow_in','borrow_out'=>'ยืม','return_in','return_out'=>'คืน','initial'=>'ยอดตั้งต้น','adjust'=>'ปรับยอด',
                default=>$r['reference_type']
            };
            $lines[]=[whDay($r['created_at']),$r['reference_id'],$reference,...($plus?$triple:$empty),...($plus?$empty:$triple),whNum($bal),$bal?whAmt($stockValue/$bal):'–',whAmt($stockValue)];
        }
        return $s.whTable(['วันที่','เลขที่ใบสำคัญ','อ้างอิง','จำนวนรับ','ราคาต่อหน่วย','มูลค่ารับ','จำนวนจ่าย','ราคาต่อหน่วย','มูลค่าจ่าย','คงเหลือ','ราคาเฉลี่ย','มูลค่าเหลือ'],
          [9,11,12,7,7,8,7,7,8,7,8,9],$lines,['รวม',count($lines)-1 .' รายการ','',whNum($in),'',whAmt($received),whNum($out),'',whAmt($paid),whNum($bal),'',whAmt($stockValue)],3)
          .'<p>'.($data['fifo']?'ต้นทุนเข้าก่อนออกก่อน (FIFO) จากประวัติรับเข้า ราคาจ่ายและราคาคงเหลือแสดงเป็นค่าเฉลี่ยต่อหน่วย':'ประวัติต้นทุนไม่ครบ รับจ่ายใช้ราคาที่บันทึก คงเหลือคิดตามราคาทะเบียนปัจจุบัน ไม่ใช่ FIFO').'</p><br>ลงชื่อ ........................................ ผู้ลงบัญชี &nbsp; &nbsp; ลงชื่อ ........................................ ผู้ตรวจสอบ';
    }
    if ($kind==='department') {
        foreach ($data['rows'] as $r) $lines[]=[$r['name'],number_format(count($r['docs'])),whNum($r['qty']),whAmt($r['amount'])];
        return whTable(['แผนก / รายการ','จำนวนเบิก (ครั้ง)','จำนวนที่จ่าย','มูลค่า (บาท)'],[47,16,17,20],$lines,['รวมทั้งสิ้น',number_format($data['times']),whNum($data['quantity']),whAmt($data['sum'])])
          .'<p>จำนวนครั้งนับตามประเภท เลขอ้างอิง หน่วยงาน และวันที่รับ ยอดรวมเป็นจำนวนตามหน่วยนับของแต่ละรายการ</p>';
    }
    foreach ($data['rows'] as $r) $lines[]=[$r['name'],$r['unit'],whNum($r['qty']),whAmt($r['amount'])];
    return whTable(['รหัส / รายการ','หน่วย','จำนวนรายการ','มูลค่า (บาท)'],[54,10,16,20],$lines,['รวมที่แสดง','',whNum($data['quantity']),whAmt($data['sum'])],2);
}

function whVoucher(array $o,array $data,array $doc): string {
    $k=$o['kind']; $first=$data['rows'][0];
    $date=whDay($o['date']?:$first['created_at']);
    $unit=h($first['unit_code'].' '.$first['unit_name']);
    $ref=h($first['reference_id']); $number=h($o['number']?:$first['reference_id']);
    $bill=h($o['bill']?:($k==='inspection'?$first['reference_id']:'........................'));
    $v=fn($key)=>h($o[$key]?:'........................................');
    $lines=[];$total=whAmt($data['sum']);$count=count($data['rows']);
    foreach ($data['rows'] as $i=>$r) {
        $name=$r['material_code'].'  '.$r['material_name'];
        $price=whAmt(whMoney($r['unit_price']));
        $base=[$i+1,$name,$r['unit_unit'],number_format($r['quantity']),$price,whAmt($r['amount'])];
        if ($k==='issue') $base[]=whNum($r['remaining']);
        if ($k==='request') $base=[$i+1,$r['material_code'],$r['material_name'],$r['unit_unit'],number_format($r['quantity']),'','',$price,whAmt($r['amount'])];
        $lines[]=$base;
    }
    if ($k==='inspection') {
        $supplier=h($first['supplier']?:'........................................');
        $prefix=$o['number']?'':h($doc['prefix']!==''?$doc['prefix'].'/':'');
        $to=h($o['recipient']?:($doc['recipient']?:'ผู้อำนวยการ'.$doc['hospital']));
        $s='<b>ส่วนราชการ</b> '.h($doc['sender']).'<br><b>ที่</b> '.$prefix.$number.' &nbsp; &nbsp; <b>วันที่</b> '.$date.'
        <br><b>เรื่อง</b> การตรวจรับ / ตรวจจ้าง<br><b>เรียน</b> '.$to.'
        <p>ตามคำสั่ง / บันทึกอนุมัติเลขที่ '.$v('order').' ลงวันที่ '.whDay($o['order_date']).' แต่งตั้งคณะกรรมการตรวจรับพัสดุ รายละเอียดดังนี้</p>';
        $s.=whTable(['ลำดับ','รายการ','หน่วยนับ','จำนวน','ราคาหน่วยละ','ราคารวม (บาท)'],[7,41,10,10,14,18],$lines,['','รวม '.$count.' รายการ','','','',$total],3,4);
        $s.='<b>2. เงื่อนไขสัญญา</b><br>ซื้อจาก '.$supplier.' ตามสัญญา / ใบสั่งซื้อเลขที่ '.$v('contract').' ลงวันที่ '.whDay($o['contract_date']).'
        <br><b>3. ผลการตรวจรับ</b><br>วันที่ส่งมอบ '.whDay($o['delivery']).' &nbsp; วันที่ตรวจรับ '.whDay($o['inspection_date']).'
        <br>เลขที่บิล '.$bill.' &nbsp; อ้างอิงรับเข้า '.$ref.'<br>ผลการตรวจรับ '.$v('result').'
        <br><b>4. มติคณะกรรมการ</b> '.$v('decision').'<br>มูลค่าตามรายการ '.$total.' บาท ('.whBaht($data['sum']).')<br>จึงเรียนมาเพื่อโปรดทราบ';
        $s.='<div style="page-break-inside:avoid"><table>';
        foreach (['chair'=>'ประธานกรรมการ','member1'=>'กรรมการ','member2'=>'กรรมการ'] as $key=>$label)
            $s.='<tr><td width="23%"></td><td align="center">ลงชื่อ ........................................................<br>( '.$v($key).' )</td><td width="32%">'.$label.'</td></tr>';
        return $s.'</table><div align="right">ทราบ &nbsp; ลงชื่อ ....................................................<br>( '.h($doc['signer_name']).' )<br>'.h($doc['signer']).'</div></div>';
    }
    if ($k==='issue') {
        $s='<b>หน่วยงานที่เบิก</b> '.$unit.' &nbsp; <b>ใบจ่ายเลขที่</b> '.$number.'<br><b>วันที่จ่าย</b> '.whDay($first['created_at']).' &nbsp; <b>ใบส่งของเลขที่</b> '.$bill.' &nbsp; อ้างอิง '.$ref;
        $s.=whTable(['ลำดับ','รายละเอียด','หน่วยนับ','จำนวนจ่าย','ราคา/หน่วย','รวมจ่าย','คงเหลือ'],[6,35,9,11,12,15,12],$lines,['','รวม '.$count.' รายการ','','','',$total,''],3,13);
        $s.='ยอดคงเหลือคลังกลางหลังจ่าย • เครื่องหมาย – หมายถึงระบุยอดจากประวัติไม่ได้';
        $labels=['ผู้เบิก','ผู้จ่าย','ผู้อนุมัติ','ผู้รับ'];
    } else {
        $mode=$o['mode']==='return'?'ส่งคืน':'เบิก';
        $s='<table class="grid"><tr><td>จาก <b>'.$unit.'</b></td><td>ประเภท <b>'.$mode.'</b></td><td>เลขที่ '.$number.'</td></tr>
        <tr><td>ถึง '.h($o['destination']?:$doc['office']).'</td><td>วันที่ต้องการ '.whDay($o['needed']).'</td><td>ทะเบียนเอกสาร '.$ref.'</td></tr>
        <tr><td>ประเภทพัสดุ / บัญชี '.h($o['purpose']?:implode(', ',array_unique(array_column($data['rows'],'category')))).'</td><td>ประเภทเงิน '.$v('fund').'</td><td>หมายเหตุ Bill No. '.$bill.'</td></tr></table>';
        $s.=whTable(['ลำดับ','หมายเลขพัสดุ','รายการ','หน่วย','จำนวน','จ่าย / รับคืน','ค้างจ่าย','ราคาหน่วยละ','ราคารวม'],[6,16,22,7,8,9,8,11,13],$lines,['','','รวมทั้งสิ้น','','','','','',$total],4,14);
        $s.='หลักฐานที่ใช้'.$mode.' ........................................ วันที่ '.$date.' • อ้างอิงจำนวนเต็มตามใบจ่ายเดิม';
        $labels=['ผู้มีอำนาจอนุมัติ','ผู้ตรวจสอบ','ผู้เบิก / ส่งคืน','ผู้จ่าย / รับคืน'];
    }
    $s.='<div style="page-break-inside:avoid"><table>';
    foreach (array_chunk($labels,2) as $pair) $s.='<tr><td width="50%"><br>ลงชื่อ ........................................ '.$pair[0].'</td><td><br>ลงชื่อ ........................................ '.$pair[1].'</td></tr>';
    return $s.'</table><br>ผู้บันทึก .................................................. วันที่ .......................................</div>';
}

function whPdf(array $o,array $data): string {
    if (($o['layout']??'original')==='original') {
        require_once __DIR__.'/warehouse_layout.php';
        return (new WarehousePaper($o,$data))->render();
    }
    $k=$o['kind']; $doc=documentProfile($k);
    $ledger=$k==='ledger';
    $pdf=hospitalPdf($ledger?'A4-L':'A4');
    $pdf->SetTitle(WH_FORMS[$k]);
    $pdf->SetHTMLFooter('<div style="font-family:hmsarabun;font-size:11pt;border-top:0.5pt solid #555">'.h($doc['hospital']).' • '.h(WH_FORMS[$k]).' &nbsp; | &nbsp; หน้า {PAGENO} / {nbpg} • พิมพ์วันที่ '.whDay(date('Y-m-d')).'</div>');
    $pdf->shrink_tables_to_fit=1;
    $html='<style>body,table,th,td,h1,h2{font-family:hmsarabun}body,table{font-size:'.($ledger?'12':'14').'pt;line-height:1.12}
    h1,h2{margin:0;text-align:center;font-size:19pt}h2{font-size:16pt}p{margin:5pt 0}table{width:100%;border-collapse:collapse;margin:5pt 0}
    td,th{padding:3pt}.grid td,.grid th{border:0.5pt solid #353535}.grid th{background:#f1f3f4;font-weight:bold}</style>
    <div align="center">'.h($doc['hospital']).'</div><h1>'.h(WH_FORMS[$k]).'</h1>';
    if (in_array($k,['inspection','issue','request'],true)) $html.=whVoucher($o,$data,$doc);
    else {
        $html.='<p align="center">'.whDay($o['from']).' ถึง '.whDay($o['end']).'</p>';
        if ($k!=='ledger') $html.='หมวด '.h($o['category']?:'ทั้งหมด').' &nbsp; รหัส '.h($o['low']?:'เริ่มต้น').' – '.h($o['high']?:'สุดท้าย');
        if ($k==='cost') $html.=' &nbsp; เรียงตามมูลค่าจ่ายรวมจากมากไปน้อย';
        if (!empty($data['scope'])) $html.='<br>หน่วยงาน '.h($data['scope']);
        if (!empty($data['warn'])) $html.='<p><b>โปรดตรวจสอบ ยอดย้อนหลังไม่ตรงกับประวัติการเคลื่อนไหว</b></p>';
        $html.=whSummary($o,$data);
    }
    $pdf->WriteHTML($html);
    return $pdf->Output('','S');
}
