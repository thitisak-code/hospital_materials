<?php
const DOC_MONTHS=[1=>'มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];

function docReport(PDO $db,string $kind,int $year,string $invoice,int $month=0): array {
    [$from,$until]=docPeriod($year,$month);
    $data=[];
    if ($kind==='departments') {
        foreach (docLive($db,$kind,$year,$month) as $r) {
            if ($r[1]!==null) $data[]=[$r[0],$r[1],array_sum(array_slice($r,2))];
        }
        return ['สรุปการจ่ายวัสดุแยกตามหน่วยงาน',['หน่วยงาน','จำนวนรวม','มูลค่า (บาท)'],$data];
    }
    $inspection=$kind==='inspection';
    if ($inspection && $invoice==='') throw new DomainException('กรุณาระบุเลขที่เอกสารรับเข้า');
    $sql="SELECT s.reference_id,s.created_at,s.supplier,m.material_code,m.material_name,m.unit_unit,
        s.quantity,s.unit_price,s.total_price FROM stock_movements s JOIN materials m ON s.material_id=m.material_id
        WHERE s.unit_id=1 AND s.created_at>=? AND s.created_at<? AND ";
    $sql.=$inspection?"s.movement_type='in' AND s.reference_type='receive_purchase' AND s.reference_id=?":
        "s.movement_type='out' AND s.reference_type IN ('direct_issue','requisition','refill')";
    $q=$db->prepare($sql.' ORDER BY s.created_at,s.movement_id');
    $q->execute($inspection?[$from,$until,$invoice]:[$from,$until]);
    $sources=[];
    foreach ($q as $r) {
        $date=substr($r['created_at'],0,10);
        $sources[$date.' – '.$r['supplier']]=true;
        $row=[$r['material_code'].' / '.$r['material_name'],$r['unit_unit'],(int)$r['quantity'],(float)$r['unit_price'],(float)$r['total_price']];
        if (!$inspection) array_unshift($row,$date,$r['reference_id']);
        $data[]=$row;
    }
    $headers=['รหัส / รายการ','หน่วย','จำนวน','ราคาต่อหน่วย','รวม (บาท)'];
    if ($inspection) {
        if (count($sources)>1) throw new DomainException('เลขอ้างอิงนี้มีหลายวันหรือหลายผู้ขาย กรุณาตรวจรายการรับเข้าก่อน');
        return ['ใบตรวจรับพัสดุ (ร่าง)',$headers,$data,"อ้างอิง $invoice – ".array_key_first($sources)];
    }
    return ['รายละเอียดการจ่ายวัสดุคลังกลาง',['วันที่','อ้างอิง',...$headers],$data];
}

function docPdf(array $report,int $year,string $hospital,int $month=0,string $recipient=''): string {
    require_once __DIR__.'/../vendor/autoload.php';
    [$title,$headers,$rows]=$report;
    if (!$rows) throw new DomainException('ไม่พบรายการในช่วงปีหรือเลขอ้างอิงที่เลือก');
    require_once __DIR__.'/thai_pdf.php';
    $pdf=hospitalPdf(count($headers)>5?'A4-L':'A4');
    $pdf->SetFooter('หน้า {PAGENO} / {nbpg}');
    $period=$month?DOC_MONTHS[$month].' '.($year-($month>=10)):'ตุลาคม '.($year-1).' – กันยายน '.$year;
    $pdf->WriteHTML('<style>body,table{font-family:hmsarabun;font-size:15pt;line-height:1.1}th,td{border:1px solid #9cabb4;padding:5px}th{background:#edf4f4}table{border-collapse:collapse;width:100%}h2{text-align:center}</style>
        <h2>'.h($title).'</h2>'.h($hospital).' – ปีงบประมาณ '.$year.' ('.$period.')<br>'.h($report[3]??'')
        .($recipient!==''?'<p><strong>เรียน</strong> '.h($recipient).'</p>':''));
    $sum=0;
    foreach (array_chunk($rows,100) as $chunk) {
        $html='<table><thead><tr><th>ที่</th>';
        foreach ($headers as $header) $html.='<th>'.h($header).'</th>';
        $html.='</tr></thead><tbody>';
        foreach ($chunk as $line) {
            $index=($index??0)+1;
            $sum+=end($line);
            $html.="<tr><td>$index</td>";
            foreach ($line as $v) $html.=is_float($v)?'<td align="right">'.number_format($v,2).'</td>':'<td>'.h($v).'</td>';
            $html.='</tr>';
        }
        $pdf->WriteHTML($html.'</tbody></table>');
    }
    $pdf->WriteHTML('<p align="right">รวมทั้งสิ้น '.number_format($sum,2).' บาท</p>');
    if (isset($report[3])) $pdf->WriteHTML('<div style="page-break-inside:avoid"><p>ผลการตรวจรับ ............................................................................................................</p>
        <p>วันที่ตรวจรับ .............................................</p><br>ลงชื่อ .......................................... ประธานกรรมการ<br><br>
        ลงชื่อ .......................................... กรรมการ<br><br>ลงชื่อ .......................................... กรรมการ</div>');
    return $pdf->Output('','S');
}
