<?php
// October starts the Thai fiscal year. Count only the recipient side of transfers.
function docPeriod(int $year,int $month=0): array {
    if ($month<0 || $month>12) throw new DomainException('กรุณาเลือกเดือนที่ถูกต้อง');
    if (!$month) return [($year-544).'-10-01',($year-543).'-10-01'];
    $date=new DateTimeImmutable(sprintf('%04d-%02d-01',$year-543-($month>=10),$month));
    return [$date->format('Y-m-d'),$date->modify('+1 month')->format('Y-m-d')];
}

function docLive(PDO $db,string $kind,int $year,int $periodMonth=0): array {
    [$from,$end]=docPeriod($year,$periodMonth);
    $types="('direct_issue','requisition','refill')";
    if ($kind==='network' || $kind==='departments') {
        $sql="SELECT u.unit_id,u.unit_name,s.created_at,s.quantity,s.total_price,m.category
            FROM units u LEFT JOIN stock_movements s ON u.unit_id=s.unit_id
            AND s.movement_type='in' AND s.reference_type IN $types AND s.created_at>=? AND s.created_at<?
            LEFT JOIN materials m ON m.material_id=s.material_id WHERE u.unit_id<>1 ORDER BY u.unit_name,u.unit_id";
        $q=$db->prepare($sql);
        $q->execute([$from,$end]);
        $lines=[];
        foreach ($q as $r) {
            $id=$r['unit_id'];
            $lines[$id]??=[$r['unit_name'],null,...array_fill(0,24,null)];
            if (!$r['created_at']) continue;
            $month=((int)substr($r['created_at'],5,2)+2)%12;
            $lab=preg_match('/แล็[บป]|แล[บป]|ห้องปฏิบัติการ|lab/i',$r['category']??'');
            $index=2+$month*2+$lab;
            $lines[$id][$index]+=(float)$r['total_price'];
            $lines[$id][1]+=(int)$r['quantity'];
        }
        return array_values($lines);
    }
    $n=$kind==='plan6'?6:3;
    $lines=[];
    foreach ($db->query("SELECT m.material_id,m.material_name,m.unit_unit,m.unit_price,s.quantity FROM materials m
        LEFT JOIN unit_stocks s ON m.material_id=s.material_id AND s.unit_id=1 ORDER BY m.material_name,m.material_id") as $r) {
        $lines[$r['material_id']]=[$r['material_name'],$r['unit_unit'],...array_fill(0,$n,0),null,(int)$r['quantity'],null,(float)$r['unit_price']];
    }
    $q=$db->prepare("SELECT material_id,created_at,quantity FROM stock_movements WHERE unit_id=1
        AND movement_type='out' AND reference_type IN $types AND created_at>=? AND created_at<?");
    $q->execute([($year-544-$n).'-10-01',($year-544).'-10-01']);
    foreach ($q as $r) {
        $fy=(int)substr($r['created_at'],0,4)+543+((int)substr($r['created_at'],5,2)>=10);
        if (isset($lines[$r['material_id']])) $lines[$r['material_id']][2+$fy-$year+$n]+=(int)$r['quantity'];
    }
    return array_values($lines);
}

function docCell(DOMElement $cell,$value): void {
    $doc=$cell->ownerDocument;
    $cell->textContent='';
    $cell->removeAttribute('t');
    if ($value===null) return;
    if (is_string($value)) {
        $cell->setAttribute('t','inlineStr');
        $parent=$cell->appendChild($doc->createElementNS($cell->namespaceURI,'is'));
        $tag='t';
    } else {
        $parent=$cell;
        $tag='v';
        if (is_array($value)) {
            [$formula,$value]=$value;
            $cell->appendChild($doc->createElementNS($cell->namespaceURI,'f'))->appendChild($doc->createTextNode($formula));
        }
    }
    $parent->appendChild($doc->createElementNS($cell->namespaceURI,$tag))->appendChild($doc->createTextNode((string)$value));
}

function docWorkbook(string $kind,int $year,array $lines,string $hospital): string {
    if (!in_array($kind,['network','plan3','plan6'],true)) throw new DomainException('ไม่พบแบบฟอร์ม');
    if (count($lines)>5000) throw new DomainException('รองรับไม่เกิน 5,000 รายการ');
    $path=tempnam(sys_get_temp_dir(),'hmd');
    $zip=new ZipArchive();
    try {
        if (!copy(__DIR__."/../assets/document_forms/$kind.xlsx",$path) || $zip->open($path)!==true)
            throw new RuntimeException('Template unavailable');
        $network=$kind==='network';
        $n=$kind==='plan6'?6:3;
        $start=$network?6:7;
        $cols=[...range('A','Z'),'AA'];
        $months=['ตุลาคม','พฤศจิกายน','ธันวาคม','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน'];
        if (!$lines) $lines=array_fill(0,20,[]);
        $last=$start+count($lines)-1;
        for ($sheet=1;$sheet<=($network?2:1);$sheet++) {
            $file="xl/worksheets/sheet$sheet.xml";
            $dom=new DOMDocument();
            $dom->loadXML($zip->getFromName($file));
            $data=$dom->getElementsByTagName('sheetData')->item(0);
            $model=$data->lastChild;
            $data->removeChild($model);
            $width=$network?($sheet===1?5:27):12+$n;
            $dom->getElementsByTagName('dimension')->item(0)->setAttribute('ref','A1:'.$cols[$width-1].($last+1));
            $headers=['A2'=>$hospital.' • ปีงบประมาณ '.$year];
            if (!$network) {
                $headers['A3']="ประจำปีงบประมาณ $year";
                $headers['D4']="อัตราการใช้ย้อนหลัง $n ปี";
                for ($j=0;$j<$n;$j++) $headers[$cols[3+$j].'6']='ปี '.($year-$n+$j);
                foreach ([3,5,7] as $j) $headers[$cols[$n+$j].'6']="ปี $year".($j===7?' (บาท)':'');
            } elseif ($sheet===1) {
                $headers['C5']="แผนการเบิกจ่าย $year";
                $headers['D5']="ผลการจ่าย $year";
            } else {
                foreach ($months as $j=>$month) $headers[$cols[2+2*$j].'4']=$month.' '.($year-($j<3?1:0));
            }
            foreach ($data->getElementsByTagName('c') as $cell) {
                $ref=$cell->getAttribute('r');
                if (isset($headers[$ref])) docCell($cell,$headers[$ref]);
            }
            $totals=array_fill(0,$width,0);
            for ($i=$start;$i<=$last+1;$i++) {
                $line=$lines[$i-$start]??[];
                $values=[$i-$start+1,...$line];
                if ($i>$last) {
                    $values=['รวมทั้งสิ้น',null];
                    for ($j=$network?2:7+$n;$j<$width;$j++) {
                        $c=$cols[$j];
                        $values[$j]=["SUM($c$start:$c$last)",$totals[$j]];
                    }
                    if ($network && $sheet===1) $values[4]=["IFERROR(D$i*100/C$i,0)",0];
                } elseif ($network) {
                    $sum=array_sum(array_slice($line,2));
                    if ($sheet===1) {
                        $values=[$values[0],$line[0]??null,null,["'เบิกจ่าย สอ.(4ชุด)'!AA$i",$sum],["IFERROR(D$i*100/C$i,0)",0]];
                    } else {
                        $values=[$values[0],$line[0]??null,...array_slice($line,2)];
                        $values[26]=["SUM(C$i:Z$i)",$sum];
                    }
                } else {
                    $use=$cols[$n+3]; $stock=$cols[$n+4]; $qty=$cols[$n+5]; $price=$cols[$n+6]; $amount=$cols[$n+7];
                    $values[$n+5]=["MAX(0,$use$i-$stock$i)",0];
                    $values[$n+7]=["$qty$i*$price$i",0];
                    for ($j=8;$j<=11;$j++) $values[$n+$j]=["$amount$i/4",0];
                }
                $row=$model->cloneNode(true);
                $data->appendChild($row);
                $row->setAttribute('r',(string)$i);
                foreach ($row->getElementsByTagName('c') as $cell) {
                    $c=rtrim($cell->getAttribute('r'),'0123456789');
                    $cell->setAttribute('r',$c.$i);
                    $j=array_search($c,$cols,true);
                    if ($j===false || $j>=$width) continue;
                    $v=$values[$j]??null;
                    docCell($cell,$v);
                    if ($i<=$last && $j>=2) $totals[$j]+=is_array($v)?$v[1]:(float)$v;
                }
            }
            $zip->addFromString($file,$dom->saveXML());
        }
        $styles=new DOMDocument();
        $styles->loadXML($zip->getFromName('xl/styles.xml'),LIBXML_NONET);
        foreach ($styles->getElementsByTagName('font') as $font) {
            $font->getElementsByTagName('name')->item(0)?->setAttribute('val','TH SarabunPSK');
            $font->getElementsByTagName('scheme')->item(0)?->remove();
        }
        $zip->addFromString('xl/styles.xml',$styles->saveXML());
        if (!$zip->close()) throw new RuntimeException('Excel write failed');
        return file_get_contents($path);
    } finally {
        unset($zip);
        if ($path && is_file($path)) unlink($path);
    }
}
