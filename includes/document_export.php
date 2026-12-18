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

require_once __DIR__.'/excel_layout.php';

function docWorkbook(string $kind,int $year,array $lines,string $hospital,?array $import=null,string $office=''): string {
    if (!in_array($kind,['network','plan3','plan6'],true)) throw new DomainException('ไม่พบแบบฟอร์ม');
    if (count($lines)>5000) throw new DomainException('รองรับไม่เกิน 5,000 รายการ');
    $path=tempnam(sys_get_temp_dir(),'hmd');
    $zip=new ZipArchive();
    try {
        if (!copy(__DIR__."/../assets/document_forms/$kind.xlsx",$path) || $zip->open($path)!==true)
            throw new RuntimeException('Template unavailable');
        $lines=docExcelRows($kind,$lines,$import);
        $workbook=new DOMDocument();
        $workbook->loadXML($zip->getFromName('xl/workbook.xml'),LIBXML_NONET);
        $names=$workbook->getElementsByTagName('definedNames')->item(0);
        foreach ($workbook->getElementsByTagName('sheet') as $index=>$sheet) {
            $headers=docExcelHeaders($kind,$index+1,$year,$hospital,$office,$import);
            $area=docExcelSheet($zip,$kind,$index+1,$lines,$headers,$import,!$lines);
            $name=$workbook->createElementNS($names->namespaceURI,'definedName');
            $name->setAttribute('name','_xlnm.Print_Area');
            $name->setAttribute('localSheetId',(string)$index);
            $name->textContent="'".$sheet->getAttribute('name')."'!".$area;
            $names->appendChild($name);
        }
        $zip->addFromString('xl/workbook.xml',$workbook->saveXML());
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
