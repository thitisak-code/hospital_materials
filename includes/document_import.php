<?php
const DOC_TYPES = [
    'plan3'=>'แผนจัดซื้อ • ย้อนหลัง 3 ปี',
    'plan6'=>'แผนคลังกลาง • ย้อนหลัง 6 ปี',
    'network'=>'เบิกจ่าย รพ.สต. • รายเดือน',
    'pdf'=>'เอกสารสแกน PDF',
];

function docXml(ZipArchive $zip, string $file): SimpleXMLElement {
    $size = $zip->statName($file)['size'] ?? 0;
    if (!$size || $size > 6000000) throw new DomainException('โครงสร้าง Excel ไม่ครบหรือชีตมีขนาดใหญ่เกินไป');
    $xml = $zip->getFromName($file, $size);
    if (!$xml || str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false ||
        !($node = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT))) {
        throw new DomainException('อ่านโครงสร้าง Excel ไม่ได้');
    }
    return $node->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
}

function docText(SimpleXMLElement $node): string {
    $value = (string)$node->t;
    foreach ($node->r as $run) $value .= (string)$run->t;
    if (mb_strlen($value)>1500) throw new DomainException('ข้อความในเซลล์ยาวเกิน 1,500 ตัวอักษร');
    return trim($value);
}

function docSheet(ZipArchive $zip, int $number, array $strings, ?array &$formulas=null): array {
    $sheet = docXml($zip, "xl/worksheets/sheet$number.xml");
    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $i = (int)$row->attributes()->r;
        foreach ($row->c as $cell) {
            if (!preg_match('/^([A-Z]|AA)\d+$/D', (string)$cell->attributes()->r, $m)) continue;
            $col = $m[1];
            if ($formulas!==null && isset($cell->f)) $formulas[$i][$col]=true;
            $v = (string)$cell->v;
            if (isset($cell->f) && $v==='') {
                // Generated totals need no cached values. Never execute uploaded formulas.
                $rows[$i][$col] = null;
                continue;
            }
            $value = match ((string)$cell->attributes()->t) {
                's' => $strings[(int)$v] ?? throw new DomainException("อ่านค่า $col$i ไม่ได้"),
                'inlineStr' => docText($cell->is),
                'e' => throw new DomainException("พบข้อผิดพลาดใน Excel ที่ $col$i ($v)"),
                default => trim($v)
            };
            if ($value==='') continue;
            if ($i>5010) throw new DomainException('รองรับสูงสุด 5,000 รายการ');
            $rows[$i][$col]=$value;
        }
    }
    ksort($rows);
    return $rows;
}

function docNumber(array $row,string $col,int $i, bool $derived=false): ?float {
    if (!array_key_exists($col,$row) || ($derived && $row[$col]===null)) return null;
    $v=$row[$col];
    if (!is_numeric($v) || !is_finite((float)$v) || abs((float)$v)>1e14)
        throw new DomainException("ตรวจตัวเลขที่ $col$i หากเป็นสูตรให้คำนวณและบันทึกใน Excel ก่อน");
    return (float)$v;
}

function docImport(string $path, string $ext, int $year): array {
    if ($ext==='pdf' && file_get_contents($path,false,null,0,5)==='%PDF-' &&
        str_contains(file_get_contents($path,false,null,-min(2048,filesize($path))), '%%EOF')) {
        return ['kind'=>'pdf','rows'=>[],'warnings'=>[]];
    }
    if ($ext!=='xlsx') throw new DomainException('รองรับ Excel .xlsx และ PDF ที่สมบูรณ์เท่านั้น');
    $zip=new ZipArchive();
    if ($zip->open($path)!==true) throw new DomainException('เปิด Excel ไม่ได้ กรุณาตรวจไฟล์และรหัสผ่าน');
    $strings=[];
    if ($zip->locateName('xl/sharedStrings.xml')!==false) {
        foreach (docXml($zip,'xl/sharedStrings.xml')->si as $s) $strings[]=docText($s);
    }
    $formulas=$layout=[];
    $sheet=docSheet($zip,1,$strings,$formulas);
    $rows=$warnings=$years=[];
    $title=$sheet[1]['A']??'';
    if (str_contains($title,'แผนปฏิบัติการจัดซื้อ') && str_contains($sheet[4]['B']??'','รายการ')) {
        $n=isset($sheet[4]['R']) ? 6 : 3;
        $kind="plan$n";
        $base=chr(68+$n);
        if (!isset($sheet[4][chr(76+$n)])) throw new DomainException('หัวตารางแผนจัดซื้อไม่ครบ');
        foreach (range('D',chr(67+$n)) as $col) $years[]=$sheet[6][$col]??$col;
        $yearText=$sheet[6][$base]??'';
        foreach ($sheet as $i=>$r) {
            if ($i<7 || str_starts_with($r['A']??'','รวม')) continue;
            if (empty($r['B'])) {
                if (isset($r['C']) || isset($r[$base]) || isset($r[chr(71+$n)]))
                    throw new DomainException("กรุณาใส่ชื่อพัสดุที่ B$i");
                continue;
            }
            $line=[$r['B'],$r['C']??''];
            foreach (range('D',chr(67+$n)) as $c) {
                if (isset($r[$c]) && !is_numeric($r[$c])) {
                    $warnings[]="เก็บข้อความเดิมที่ $c$i แทนตัวเลข";
                    $line[]=$r[$c];
                } else $line[]=docNumber($r,$c,$i);
            }
            $use=docNumber($r,$base,$i);
            $stock=docNumber($r,chr(69+$n),$i);
            $qty=docNumber($r,chr(70+$n),$i,true)??max(0,$use-$stock);
            $price=docNumber($r,chr(71+$n),$i);
            $amount=docNumber($r,chr(72+$n),$i,true)??($qty*$price);
            foreach (range(chr(70+$n),chr(76+$n)) as $c) {
                if (isset($r[$c]) && !isset($formulas[$i][$c]) && $c!==chr(71+$n))
                    $layout['fixed'][count($rows)][$c]=docNumber($r,$c,$i);
            }
            // A manually specified zero amount may intentionally leave all instalments blank.
            if (($layout['fixed'][count($rows)][chr(72+$n)]??null)===0.0) {
                foreach (range(chr(73+$n),chr(76+$n)) as $c)
                    if (!array_key_exists($c,$r)) $layout['fixed'][count($rows)][$c]=null;
            }
            array_push($line,$use,$stock,$qty,$price,$amount);
            foreach (range(chr(73+$n),chr(76+$n)) as $c) $line[]=docNumber($r,$c,$i,true)??($amount/4);
            $rows[]=$line;
        }
        $headers=['รายการ','หน่วย',...$years,'ประมาณใช้','ยกมา','จัดซื้อ','ราคา','มูลค่า','งวด 1','งวด 2','งวด 3','งวด 4'];
    } elseif (str_contains($title,'รายงานการเบิกจ่าย') && isset($sheet[5]['C'])) {
        $kind='network';
        $yearText=$sheet[2]['A']??'';
        $monthly=docSheet($zip,2,$strings);
        if (!isset($monthly[5]['Z']) || !str_contains($monthly[4]['C']??'','ตุลาคม'))
            throw new DomainException('ต้องมีชีตเบิกจ่ายตุลาคมถึงกันยายนเป็นชีตที่สอง');
        $key=fn($name)=>preg_replace('/\s+/u','',$name);
        $units=[];
        foreach ($sheet as $i=>$r) {
            if ($i<6) continue;
            if (str_starts_with($r['A']??'','รวม')) {
                $layout['summarySlots']??=min(5000,$i-6);
                continue;
            }
            if (empty($r['B'])) {
                if (isset($r['C'])) throw new DomainException("กรุณาใส่ชื่อหน่วยงานที่ B$i");
                continue;
            }
            $id=$key($r['B']);
            if (isset($units[$id])) throw new DomainException("ชื่อหน่วยซ้ำที่ B$i");
            $units[$id]=[$r['B'],docNumber($r,'C',$i)];
        }
        $layout['summaryCount']=count($units);
        $headers=['หน่วยงาน','แผน (บาท)','จ่ายรวม','ร้อยละ'];
        foreach (range('C','Z',2) as $c) {
            $month=$monthly[4][$c]??'';
            if (!str_contains($month,(string)($year-($c<'I'?1:0)))) $warnings[]="ตรวจปีในหัวตาราง $c"."4 ($month)";
            array_push($headers,"$month แพทย์","$month แล็บ");
        }
        foreach ($monthly as $i=>$r) {
            if ($i<6 || str_starts_with($r['A']??'','รวม')) continue;
            if (empty($r['B'])) {
                if (array_intersect_key($r,array_flip(range('C','Z'))))
                    throw new DomainException("กรุณาใส่ชื่อหน่วยงานชีต 2 ที่ B$i");
                continue;
            }
            $id=$key($r['B']);
            if (isset($units[$id][2])) throw new DomainException("ชื่อหน่วยซ้ำชีต 2 ที่ B$i");
            $units[$id]??=[$r['B'],null];
            $units[$id][2]=array_map(fn($c)=>docNumber($r,$c,$i),range('C','Z'));
        }
        foreach ($units as $unit) {
            $values=$unit[2]??array_fill(0,24,null);
            $sum=array_sum($values);
            $rows[]=[$unit[0],$unit[1],$sum,$unit[1] ? $sum*100/$unit[1] : null,...$values];
        }
    } else throw new DomainException('ไม่ตรงกับแบบแผนจัดซื้อหรือรายงาน รพ.สต. กรุณาตรวจหัวตาราง');
    if (preg_match('/25\d{2}/u',$yearText,$match) && (int)$match[0]!==$year)
        throw new DomainException("ปีในเอกสารคือ {$match[0]} กรุณาเลือกปีให้ตรง");
    if (!$rows) throw new DomainException('แบบฟอร์มยังไม่มีรายการ กรุณากรอกข้อมูลก่อนนำเข้า');
    if (count($rows)>5000) throw new DomainException('รองรับสูงสุด 5,000 รายการ');
    return compact('kind','headers','rows','warnings','title','layout');
}

