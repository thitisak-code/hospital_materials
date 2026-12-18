<?php
// Imported network rows have plan, total and percent before the 24 monthly values.
// Live rows have a quantity instead. The second element below always represents money.
function docExcelRows(string $kind,array $rows,?array $import): array {
    if ($kind!=='network') return $rows;
    $result=[];
    foreach ($rows as $row) {
        $result[]=[$row[0],$import!==null?$row[1]:null,...array_slice($row,$import!==null?4:2,24)];
    }
    return $result;
}

function docExcelHeaders(string $kind,int $sheet,int $year,string $hospital,string $office,?array $import): array {
    if ($kind==='network') {
        $label='โรงพยาบาลส่งเสริมสุขภาพระดับตำบลและเครือข่ายปีงบประมาณ '.$year;
        if ($sheet===1) return ['A2'=>$label,'A3'=>$hospital,'C5'=>"แผนการเบิก-จ่าย  เวชภัณฑ์ที่มิใช่ยา $year",
            'D5'=>"ผลการ-จ่ายเวชภัณฑ์ที่มิใช่ยาปี $year"];
        $head=['A3'=>$hospital.'   ปีงบประมาณ '.$year];
        $months=['ตุลาคม','พฤศจิกายน','ธันวาคม','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน'];
        foreach ($months as $i=>$month) $head[chr(67+$i*2).'4']=$month.' '.($year-($i<3?1:0));
        return $head;
    }
    $n=$kind==='plan3'?3:6;
    $head=['A2'=>'หน่วยงาน  '.($office?:($n===3?'......................................':'วัสดุการแพทย์')).'     '.$hospital,
        'A3'=>'ประจำปีงบประมาณ  '.$year,'D4'=>"อัตราการใช้ย้อนหลัง $n ปี"];
    for ($i=0;$i<$n;$i++) {
        // The six historical years in the reference are not consecutive.
        $head[chr(68+$i).'6']=$import['headers'][2+$i]??'ปี '.($year-$n+$i);
    }
    foreach ([68,70,72] as $base) $head[chr($base+$n).'6']='ปี '.$year.($base===72 && $n===3?' (บาท)':'');
    return $head;
}

function docPlanCells(array $row,int $i,int $n,array $fixed,bool $blank): array {
    $cells=[$blank?null:$i-6,...$row];
    $use=chr(68+$n); $stock=chr(69+$n); $qty=chr(70+$n); $price=chr(71+$n); $amount=chr(72+$n);
    $count=$fixed[$qty]??max(0,($cells[$n+3]??0)-($cells[$n+4]??0));
    $cost=$fixed[$amount]??$count*($cells[$n+6]??0);
    $cells[$n+5]=$fixed[$qty]??["MAX(0,$use$i-$stock$i)",$count];
    $cells[$n+7]=$fixed[$amount]??["SUM($qty$i*$price$i)",$cost];
    for ($j=8;$j<=11;$j++) {
        $col=chr(65+$n+$j);
        $cells[$n+$j]=array_key_exists($col,$fixed)?$fixed[$col]:["SUM($amount$i*25%)",$cost/4];
    }
    return $cells;
}

function docNetworkCells(array $row,int $i,int $sheet,bool $blank): array {
    $monthly=array_slice($row,2);
    $sum=array_sum($monthly);
    $values=[$blank?null:$i-5,$row[0]??null];
    if ($sheet===1) {
        $plan=$row[1]??null;
        return [...$values,$plan,["SUM('เบิกจ่าย สอ.(4ชุด)'!AA$i)",$sum],
            ["IFERROR(D$i*100/C$i,0)",$plan?$sum*100/$plan:0]];
    }
    $values=[...$values,...$monthly];
    $values[26]=["SUM(C$i:Z$i)",$sum];
    return $values;
}

function docExcelRow(DOMElement $model,int $number,array $values): DOMElement {
    $row=$model->cloneNode(true);
    $row->setAttribute('r',(string)$number);
    foreach ($row->getElementsByTagName('c') as $cell) {
        $col=rtrim($cell->getAttribute('r'),'0123456789');
        $cell->setAttribute('r',$col.$number);
        docCell($cell,$values[$col==='AA'?26:ord($col)-65]??null);
    }
    return $row;
}

function docExcelSheet(ZipArchive $zip,string $kind,int $sheet,array $lines,array $headers,?array $import,bool $blank): string {
    $file="xl/worksheets/sheet$sheet.xml";
    $dom=new DOMDocument();
    $dom->loadXML($zip->getFromName($file),LIBXML_NONET);
    $data=$dom->getElementsByTagName('sheetData')->item(0);
    $network=$kind==='network';
    $summary=$network && $sheet===1;
    $start=$network?6:7;
    $n=$kind==='plan6'?6:3;
    $width=$network?($summary?5:27):12+$n;
    $lastCol=$width===27?'AA':chr(64+$width);
    $oldTotal=$network?($summary?19:23):($n===3?27:275);
    $models=[];
    foreach (iterator_to_array($data->getElementsByTagName('row')) as $row) {
        $number=(int)$row->getAttribute('r');
        if ($number>=$start) {
            $models[$number]=$data->removeChild($row);
            continue;
        }
        foreach ($row->getElementsByTagName('c') as $cell) {
            $ref=$cell->getAttribute('r');
            if (isset($headers[$ref])) docCell($cell,$headers[$ref]);
        }
    }
    if ($summary && isset($import['layout']['summaryCount'])) $lines=array_slice($lines,0,$import['layout']['summaryCount']);
    $count=$blank?($network?($summary?13:17):20):count($lines);
    if ($summary) $count=max($count,$import['layout']['summarySlots']??0);
    $last=$start+max(1,$count)-1;
    $total=$last+1;
    $totals=array_fill(0,$width,0);
    for ($i=$start;$i<=$last;$i++) {
        $index=$i-$start;
        $line=$lines[$index]??[];
        $spare=!$blank && !$line;
        $model=$i===$start?$start:($i===$last?$oldTotal-1:$start+2);
        if ($summary && !$spare) $model=$start;
        if ($total===$oldTotal) $model=$i;
        $values=$spare?[]:($network?docNetworkCells($line,$i,$sheet,$blank):
            docPlanCells($line,$i,$n,$import['layout']['fixed'][$index]??[],$blank));
        $row=docExcelRow($models[$model],$i,$values);
        $data->appendChild($row);
        foreach ($values as $j=>$value) {
            if ($j>=2) $totals[$j]+=is_array($value)?$value[1]:(float)$value;
        }
    }
    $footer=[$network?'รวมทั้งสิ้น':'รวมมูลค่าทั้งสิ้น'];
    for ($j=$network?2:7+$n;$j<$width;$j++) {
        $c=$j===26?'AA':chr(65+$j);
        $footer[$j]=["SUM($c$start:$c$last)",$totals[$j]];
    }
    if ($summary) $footer[4]=["IFERROR(D$total*100/C$total,0)",$totals[2]?$totals[3]*100/$totals[2]:0];
    $data->appendChild(docExcelRow($models[$oldTotal],$total,$footer));
    $end=$total;
    foreach ($models as $idx=>$model) {
        if ($idx<=$oldTotal) continue;
        $tail=[];
        if (!$network) $tail=[$idx===$oldTotal+1?'หมายเหตุ':'ช่องสีทึบหน่วยงาน ไม่ต้องกรอกข้อมูลเนื่องจากโปรแกรมจะคำนวณให้อัตโนมัติ'];
        $data->appendChild(docExcelRow($model,++$end,$tail));
    }
    foreach ($dom->getElementsByTagName('mergeCell') as $merge) {
        $merge->setAttribute('ref',preg_replace_callback('/[0-9]+/',fn($m)=>
            (int)$m[0]>=$oldTotal?(string)($m[0]+$total-$oldTotal):$m[0],$merge->getAttribute('ref')));
    }
    $dom->getElementsByTagName('dimension')->item(0)->setAttribute('ref',"A1:$lastCol$end");
    $zip->addFromString($file,$dom->saveXML());
    return '$A$1:$'.$lastCol.'$'.$end;
}
