<?php
// Coordinates in millimetres on A4. No scans, signatures or example transactions are embedded.
final class WarehousePaper {
    private \Mpdf\Mpdf $pdf;
    private array $doc;
    private array $first;
    private string $period;
    private string $kind;
    private int $page=0;
    private int $pages=0;

    public function __construct(private array $o,private array $data) {
        $this->kind=$o['kind'];
        $this->doc=documentProfile($this->kind);
        $this->first=$data['rows'][0]??[];
        $this->period='วันที่จาก  '.whDay($o['from']).'    ถึง    '.whDay($o['end']);
        $this->pdf=hospitalPdf($this->kind==='ledger'?'A4-L':'A4');
        $this->pdf->SetTitle(WH_FORMS[$this->kind]);
        $this->pdf->SetAutoPageBreak(false,0);
        if (!empty($o['preview'])) {
            $this->pdf->SetWatermarkText('ตัวอย่างข้อมูลจำลอง',0.12);
            $this->pdf->watermark_font='hmsarabun';
            $this->pdf->showWatermarkText=true;
        }
    }

    private function line($x,$y,$x2,$y2,$dash=false): void {
        if ($dash) $this->pdf->SetDash(1.1,0.7);
        $this->pdf->Line($x,$y,$x2,$y2);
        if ($dash) $this->pdf->SetDash();
    }
    private function box($x,$y,$w,$h): void { $this->pdf->Rect($x,$y,$w,$h); }
    private function text($x,$y,$w,$value,$size=14,$align='L',$bold=false,$height=6): void {
        $value=trim((string)$value);
        if ($value==='') return;
        $p=$this->pdf;
        $style=$bold?'B':'';
        $p->SetFont('hmsarabun',$style,$size);
        $width=$p->GetStringWidth($value);
        if ($width>$w-1.6) {
            $size=floor(10*$size*($w-1.6)/$width)/10;
            if ($size<8) throw new DomainException('ข้อความยาวเกินช่องในแบบพิมพ์ กรุณาย่อข้อความหรือเลือกแบบกระชับ • '.mb_substr($value,0,32));
            $p->SetFont('hmsarabun',$style,$size);
        }
        $p->SetXY($x+0.7,$y);
        $p->Cell($w-1.4,$height,$value,0,0,$align);
    }
    private function row($x,$y,$widths,$values,$align,$size,$height,$bold=false): void {
        foreach ($widths as $i=>$w) {
            $this->text($x,$y,$w,$values[$i]??'',$size,$align[$i]??'C',$bold,$height);
            $x+=$w;
        }
    }
    private function split(string $value,float $width,float $size): array {
        $this->pdf->SetFont('hmsarabun','',$size);
        $lines=[]; $line='';
        preg_match_all('/\X/u',$value,$letters);
        foreach ($letters[0] as $letter) {
            if ($this->pdf->GetStringWidth($line.$letter)>$width-2 && $line!=='') {
                $lines[]=$line;
                $line='';
            }
            $line.=$letter;
        }
        $lines[]=$line;
        return $lines;
    }
    private function field(string $key,string $default='..................................'): string {
        return $this->o[$key]?:$default;
    }
    private function pageLabel(): string {return "หน้า  $this->page / $this->pages";}
    private function shortDate(string $date): string {
        $d=whDate(substr($date,0,10));
        return $d->format('d/m/').substr((string)(543+(int)$d->format('Y')),-2);
    }
    private function sheet($rows,$capacity,$draw): void {
        $chunks=array_chunk($rows,$capacity)?:[[]];
        $this->pages=count($chunks);
        foreach ($chunks as $i=>$part) {
            $this->page=$i+1;
            $this->pdf->AddPage();
            $this->pdf->SetLineWidth(0.22);
            $draw($part,$this->page===$this->pages);
        }
    }
    public function render(): string {
        switch($this->kind) {
            case 'department': case 'cost': $this->movement();break;
            case 'ledger': $this->ledger();break;
            case 'reserve': $this->reserve();break;
            case 'inspection': $this->inspection();break;
            case 'issue': $this->issue();break;
            case 'request': $this->request();break;
        }
        if ($this->kind==='department' && isset($this->data['costReport'])) {
            $this->kind='cost';
            $this->data=$this->data['costReport'];
            $this->movement();
        }
        return $this->pdf->Output('','S');
    }
    private function movement(): void {
        $dept=$this->kind==='department';
        $o=$this->o; $d=$this->data;
        $rows=[];
        foreach ($d['rows'] as $r) {
            $parts=$this->split($r['name'],$dept?93:111,$dept?12:14);
            foreach ($parts as $i=>$part) $rows[]=$i?[$part]:($dept?
                [$part,number_format(count($r['docs'])),whNum($r['qty']),whAmt($r['amount'])]:
                [$part,whNum($r['qty']),whAmt($r['amount'])]);
        }
        $this->sheet($rows,$dept?43:31,function($part,$last)use($dept,$o,$d) {
            $x=$dept?10:16;
            $title=$dept?'สรุปยอดเคลื่อนไหวสินค้า   แยกตามแผนก   (ไม่แจกแจงสินค้า)':'สรุปยอดเคลื่อนไหวสินค้า เรียงตามมูลค่าจ่าย';
            $this->text($x,7,148,$this->doc['hospital'],13);
            $this->text(163,7,36,$this->pageLabel(),12,'R');
            $this->text($x,15,186,$title,18,'L',true);
            $this->text($x,23,123,$this->period,14);
            $this->text(140,23,59,$dept?'วันที่พิมพ์  '.$this->shortDate(date('Y-m-d')):'High Cost  รวมทุกใบจ่าย',13,'R');
            $this->text($x,30,185,'รหัสสินค้าจาก  '.$this->field('low','ทุกเลขที่').'    ถึง  '.$this->field('high','รหัสสุดท้าย').'     แผนก  '.($d['scope']?:'ทุกแผนก'),13);
            $this->text($x,37,185,'หมวดสินค้า  '.$this->field('category','ทุกหมวด').(!$dept && $o['limit']?'     สูงสุด '.$o['limit'].' อันดับ':''),13);
            $widths=$dept?[93,31,32,34]:[111,30,37];
            if ($dept) $this->line(10,45,200,45,true);
            $this->row($x,46,$widths,$dept?['แผนก / รายการ','จำนวนเบิก/ครั้ง','จำนวนรายการ','มูลค่า']:['รายการ','จำนวนรายการ','มูลค่า'],'CCCC',14,7,true);
            if ($dept) $this->line(10,54,200,54,true);
            $y=56; $h=$dept?4.75:6.6;
            foreach ($part as $r) {
                $this->row($x,$y,$widths,$r,'LRRR',$dept?12:14,$h);
                $y+=$h;
            }
            if (!$last) return;
            $this->line($x,$y+1,200-$x+10,$y+1,true);
            $this->row($x,$y+2,$widths,$dept?['รวมทั้งสิ้น',number_format($d['times']).' ครั้ง',whNum($d['quantity']),whAmt($d['sum'])]:
                ['รวมที่แสดง',whNum($d['quantity']),whAmt($d['sum'])],'LRRR',14,7,true);
            $this->line($x,$y+10,210-$x,$y+10,true);
            if ($dept) $this->text($x,$y+12,190,'หมายเหตุ   นับจำนวนครั้งตามเลขที่เอกสาร ประเภท วันที่รับ และหน่วยงาน เฉพาะการโอนพัสดุที่บันทึกแล้ว',12);
        });
    }

    private function reserve(): void {
        $o=$this->o;$d=$this->data;
        $end=whDate($o['end']);
        $fy=(int)$end->format('Y')+543+($end->format('n')>=10);
        $tot=[0,0,0]; $lines=[];
        $format=fn($name,$b,$m,$q)=>[$name,whAmt($b),whAmt($m),whAmt($q/3),$q>0?number_format(3*$b/$q,2):'–'];
        foreach ($d['rows'] as $r) {
            $lines[]=$format($r['name'],$r['balance'],$r['month'],$r['quarter']);
            $tot[0]+=$r['balance'];
            if ($r['id']!==1 || $o['unit']) {$tot[1]+=$r['month'];$tot[2]+=$r['quarter'];}
        }
        $this->sheet($lines,17,function($part,$last)use($fy,$o,$d,$tot,$format) {
            $this->text(14,8,143,$this->doc['hospital'],12);
            $this->text(158,8,38,$this->pageLabel(),12,'R');
            $this->text(14,16,182,'ปีงบประมาณ  '.$fy,18,'C',true);
            $this->text(14,25,182,WH_FORMS['reserve'],18,'C',true);
            $this->text(14,34,182,'เดือน  '.explode(' ',whDay($o['end']),2)[1],18,'C',true);
            if ($o['category']||$o['low']||$o['high']) $this->text(14,41,182,$this->field('category','ทุกหมวด').'    '.$o['low'].' – '.$o['high'],12,'C');
            $widths=[54,33,31,32,32];
            $this->line(14,48,196,48);
            $this->row(14,48,$widths,['คลังต่าง ๆ','มูลค่าคงคลัง','มูลค่าใช้/เดือน','อัตราการใช้/เดือน','ระยะเวลาสำรองคลัง'],'CCCCC',14,7,true);
            $this->row(14,54,$widths,['','(บาท)','(บาท)','(บาท)','(เดือน)'],'CCCCC',13,6);
            $this->line(14,61,196,61);
            $y=61;
            foreach ($part as $i=>$r) {
                if ($i%2) {$this->pdf->SetFillColor(242,243,246);$this->pdf->Rect(14,$y,182,7,'F');}
                $this->row(14,$y,$widths,$r,'LRRRR',14,7);
                $y+=7;
            }
            if (!$last) return;
            $this->line(14,$y,196,$y);
            $this->row(14,$y,$widths,$format('รวม',...$tot),'CRRRR',15,9,true);
            $this->line(14,$y+9,196,$y+9);
            $this->text(16,$y+28,178,'( '.$this->field('signer').' )',15,'C');
            $this->text(16,$y+35,178,'รายงานข้อมูล',14,'C');
            $notes=['หมายเหตุ','มูลค่าคงคลัง   คือ  จำนวนคงเหลือ ณ สิ้นเดือน คิดตามราคาทะเบียนปัจจุบัน',
                'มูลค่าใช้   คือ  ยอดจ่ายสุทธิในเดือนนั้น ยอดใช้รวมทุกคลังนับเฉพาะคลังย่อยเพื่อไม่ให้ซ้ำกับยอดโอน',
                'อัตราการใช้   คือ  ยอดใช้เดือนที่เลือกและสองเดือนก่อนหน้า รวมกันหารด้วย 3',
                'ระยะเวลาสำรองคลัง   คือ  มูลค่าคงคลังหารด้วยอัตราการใช้  (– หมายถึงไม่มีอัตราการใช้เป็นบวก)'];
            if ($d['warn']) $notes[]='โปรดตรวจสอบ ยอดคงเหลือย้อนหลังไม่ตรงกับประวัติการเคลื่อนไหว';
            foreach ($notes as $i=>$note) $this->text(14,$y+51+$i*6,182,$note,13,'L',$i===0);
        });
    }
    private function ledger(): void {
        $d=$this->data; $m=$d['item']; $price=whMoney($m['unit_price']);
        $bal=$d['opening']; $value=$d['openingValue']??$price*$bal;
        $in=$out=$received=$paid=0;
        $lines=[['','ยอดยกมา','','','','','','','',whNum($bal),$bal?whAmt($value/$bal):'–',whAmt($value)]];
        foreach ($d['rows'] as $r) {
            $plus=$r['movement_type']==='in'; $n=$r['quantity']; $amt=$r['fifoAmount']??whMoney($r['total_price']);
            $bal=$r['balance']; $value=$r['fifoBalance']??$price*$bal;
            if ($plus) {$in+=$n;$received+=$amt;} else {$out+=$n;$paid+=$amt;}
            $entry=[whNum($n),$n?whAmt($amt/$n):'–',whAmt($amt)];$none=['','',''];
            $ref=match($r['reference_type']) {
                'receive_purchase'=>$r['supplier']?:'รับซื้อ','requisition'=>'ใบเบิก','direct_issue'=>'จ่ายตรง',
                'refill'=>'เติมคลัง','internal_usage'=>'ใช้ภายใน','usage_return'=>'คืนของ','usage_cancel'=>'ยกเลิก',
                'initial'=>'ตั้งต้น','adjust'=>'ปรับยอด',default=>$r['reference_type']
            };
            $lines[]=[$this->shortDate($r['created_at']),$r['reference_id'],$ref,...($plus?$entry:$none),...($plus?$none:$entry),
                whNum($bal),$bal?whAmt($value/$bal):'–',whAmt($value)];
        }
        $total=['รวม',count($d['rows']).' รายการ','',whNum($in),'',whAmt($received),whNum($out),'',whAmt($paid),whNum($bal),'',whAmt($value)];
        $this->sheet($lines,19,function($part,$last)use($m,$d,$total) {
            $this->text(10,8,277,'บัญชีคุมพัสดุ  (วัสดุ)',18,'C',true);
            $this->text(199,6,88,'แบบ พ. 3102–7',13,'R');
            $this->text(199,12,88,$this->doc['hospital'],13,'R');
            $this->text(10,17,225,'รายงานสินค้าและวัสดุคุม    '.$this->period.'    คลัง  '.$m['unit_code'].' '.$m['unit_name'],14);
            $this->text(249,18,38,$this->pageLabel(),12,'R');
            $this->text(10,25,164,$m['material_code'].'    '.$m['material_name'],14,'L',true);
            $this->text(174,25,113,'คิดต้นทุนแบบ  '.($d['fifo']?'เข้าก่อนออกก่อน (FIFO)':'ราคาบันทึก / ราคาทะเบียน').'      ปริมาณนับเป็น  '.$m['unit_unit'],13,'R');
            $widths=[17,35,39,18,19,25,18,19,25,18,19,25];
            $this->line(10,34,287,34,true);
            $this->row(10,35,[91,62,62,62],['—— ใบสำคัญ ——','—— รายการรับ ——','—— รายการจ่าย ——','—— คงเหลือ ——'],'CCCC',14,6,true);
            $this->row(10,42,$widths,['วันที่','เลขที่เอกสาร','อ้างอิง','จำนวน','ราคา/หน่วย','มูลค่ารับ','จำนวน','ราคา/หน่วย','มูลค่าจ่าย','จำนวน','ราคา/หน่วย','มูลค่าคงเหลือ'],'CCCCCCCCCCCC',12,6);
            $this->line(10,49,287,49,true);
            $y=50;
            foreach ($part as $line) {
                $this->row(10,$y,$widths,$line,'LLLRRRRRRRRR',12,5.6);
                $y+=5.6;
            }
            if (!$last) return;
            $this->line(10,$y,287,$y,true);
            $this->row(10,$y,$widths,$total,'LLLRRRRRRRRR',13,8,true);
            $this->line(10,$y+8,287,$y+8,true);
            $this->text(10,$y+10,277,($d['warn']?'โปรดตรวจสอบยอดย้อนหลังไม่ตรงกับประวัติ  ':'').($d['fifo']?'ราคาจ่ายและราคาคงเหลือแสดงเป็นค่าเฉลี่ยต่อหน่วย':'ประวัติต้นทุนไม่ครบ มูลค่ารับจ่ายใช้ราคาบันทึก คงเหลือใช้ราคาทะเบียนปัจจุบัน ไม่ใช่ FIFO'),12);
            $this->text(15,$y+25,264,'(ลงชื่อ) ............................................................ ผู้ลงบัญชี                     (ลงชื่อ) ............................................................ ผู้ตรวจสอบ',14);
        });
    }

    // Each continuation occupies a full printed row. Monetary columns occur only once.
    private function items(float $nameWidth,int $size): array {
        $result=[];
        foreach ($this->data['rows'] as $index=>$r) {
            $name=($this->kind==='request'?'':$r['material_code'].'  ').$r['material_name'];
            foreach ($this->split($name,$nameWidth,$size) as $i=>$line) {
                $result[]=['no'=>$i?'':$index+1,'code'=>$i?'':$r['material_code'],'name'=>$line,'unit'=>$i?'':$r['unit_unit'],
                    'qty'=>$i?'':number_format($r['quantity']),'price'=>$i?'':whAmt(whMoney($r['unit_price'])),
                    'amount'=>$i?'':whAmt($r['amount']),'remaining'=>$i?'':whNum($r['remaining']??null),'money'=>$i?0:$r['amount']];
            }
        }
        return $result;
    }
    private function verticals($x,$y,$widths,$height,$dash=false): void {
        $this->line($x,$y,$x,$y+$height,$dash);
        foreach ($widths as $w) {
            $x+=$w;
            $this->line($x,$y,$x,$y+$height,$dash);
        }
    }
    private function issue(): void {
        $this->sheet($this->items(82,13),21,function($part,$last) {
            $f=$this->first;
            $this->text(10,8,149,$this->doc['hospital'],15);
            $this->text(159,8,41,$this->pageLabel(),13,'R');
            $this->text(10,18,190,'ใบจ่ายวัสดุภายใน',21,'C',true);
            $this->text(92,27,108,implode(', ',array_unique(array_column($this->data['rows'],'category'))),14,'R');
            $this->text(10,35,109,'หน่วยงานที่เบิก  '.$f['unit_code'].'  '.$f['unit_name'],15);
            $this->text(119,35,81,'ใบจ่ายเลขที่   '.$this->field('number',$f['reference_id']),15);
            $this->text(10,43,109,'ใบส่งของเลขที่  '.$this->field('bill','........................').'   อ้างอิง  '.$f['reference_id'],14);
            $this->text(119,43,81,'วันที่เบิก     '.$this->shortDate($f['created_at']),14);
            $w=[11,82,15,18,21,25,18];
            foreach ([55,72,210,230,274] as $y) $this->line(10,$y,200,$y,true);
            $this->verticals(10,55,$w,155,true);
            $this->row(10,56,$w,['ลำ','รายละเอียด','','จำนวน','ราคา','','คง'],'CCCCCCC',14,7,true);
            $this->row(10,63,$w,['ดับ','','หน่วยนับ','จ่าย','/ หน่วย','รวมจ่าย','เหลือ'],'CCCCCCC',14,7,true);
            foreach ($part as $i=>$r) $this->row(10,74+$i*6.3,$w,[$r['no'],$r['name'],$r['unit'],$r['qty'],$r['price'],$r['amount'],$r['remaining']],'CLCRRRR',13,6);
            $this->verticals(10,210,[190],64,true);
            $this->text(20,214,94,$last?'รวมทั้งหมด    '.count($this->data['rows']).'   รายการ':'รวมหน้านี้',15,'L',true);
            $this->text(115,214,74,'รวมเป็นมูลค่า     '.whAmt($last?$this->data['sum']:array_sum(array_column($part,'money'))),15,'R',true);
            if ($last) {
                foreach (['ผู้เบิก','ผู้จ่าย','ผู้อนุมัติ','ผู้รับ'] as $i=>$label) {
                    $x=$i%2?111:15; $y=$i<2?234:254;
                    $this->text($x,$y,84,'ลงชื่อ .................................................. ('.$label.')',14);
                    $this->text($x+6,$y+7,70,'( .................................................... )',13);
                }
                $this->text(10,279,190,'ผู้บันทึก .............................................         วันที่ .............................................',14);
            }
            if (in_array('–',array_column($part,'remaining'),true)) $this->text(12,222,182,'–  ไม่พบยอดคงเหลือคลังกลางที่จับคู่ได้แน่ชัด',12);
        });
    }
    public static function centralRequest(array $req,array $items): string {
        $form=new self(['kind'=>'request','from'=>'','end'=>''],['rows'=>$items]);
        $issued=in_array($req['status'],['approved','completed'],true);
        $rejected=$req['status']==='rejected';
        $capacity=12;
        $w=[9,26,54,10,11,11,21,22,26];
        $blank=['cells'=>[],'paid'=>'','due'=>'','money'=>0];
        $rows=[]; $sum=0;
        foreach ($items as $index=>$item) {
            $qty=(int)$item['quantity_requested'];
            $paid=$issued?(int)$item['quantity_approved']:0;
            $price=whMoney($item['unit_price']);
            $amount=$price*($issued?$paid:($rejected?0:$qty));
            $sum+=$amount;
            $name=$item['material_name'];
            $unit=trim($item['unit_unit']);
            // Keep the package size intact, including its closing parenthesis.
            if (preg_match('/^(.+?)\s*(\([^()]+\))$/u',$unit,$pack)) {
                $form->pdf->SetFont('hmsarabun','',9);
                if ($form->pdf->GetStringWidth($pack[2])<=$w[4]-2 &&
                    $form->pdf->GetStringWidth(trim($pack[1]))<=$w[4]-2) {
                    $units=[trim($pack[1]),$pack[2]];
                } else {
                    $name.=' '.$pack[2];
                    $units=$form->split(trim($pack[1]),$w[4],12);
                }
            } else {
                $units=$form->split($unit,$w[4],12);
            }
            $names=$form->split($name,$w[2],12);
            $codes=$form->split($item['material_code'],$w[1],12);
            $lines=max(count($names),count($codes),count($units));
            $slots=(int)ceil($lines/2);
            $left=$capacity-count($rows)%$capacity;
            if ($slots>$left && $slots<=$capacity) {
                for ($k=0;$k<$left;$k++) $rows[]=$blank;
            }
            for ($j=0;$j<$lines;$j+=2) {
                $rows[]=['cells'=>[$j?'':$index+1,'','','','',
                    $j?'':$qty,'',$j?'':whAmt($price),$j?'':whAmt($amount)],
                    'text'=>[1=>array_slice($codes,$j,2),2=>array_slice($names,$j,2),4=>array_slice($units,$j,2)],
                    'paid'=>$j||!$issued?'':$paid,'due'=>$j||!$issued?'':max(0,$qty-$paid),'money'=>$j?0:$amount];
            }
        }
        $categories=implode(', ',array_unique(array_filter(array_column($items,'category'))));
        $notes=trim((string)$req['note']);
        $categoryLines=$form->split($categories,85,12);
        $noteLines=$form->split($notes,67,12);
        // Use both lines in each header before placing overflow in spare table rows.
        foreach (['ประเภทพัสดุ'=>$categoryLines,'หมายเหตุ'=>$noteLines] as $label=>$lines) {
            if (count($lines)<=2) continue;
            $extra=$form->split($label.' (ต่อ) '.implode('',array_slice($lines,2)),$w[2],12);
            foreach (array_chunk($extra,2) as $pair) $rows[]=$blank+['text'=>[2=>$pair]];
        }
        $form->pdf->SetTitle('แบบ พ.3101 '.$req['requisition_no']);
        $form->sheet($rows,$capacity,function($part,$last) use ($form,$req,$sum,$issued,$rejected,$categoryLines,$noteLines,$capacity,$w) {
            $p=$form;
            $ref=$req['requisition_no'];
            $p->text(33,8,144,'ใบเบิกหรือใบส่งคืน',22,'C',true,10);
            $p->text(157,12,43,'แบบ พ.3101',15,'R',true);
            $p->box(10,21,190,265);
            foreach ([30,46,61,79,96,224,238] as $y) $p->line(10,$y,200,$y);
            $p->line(99,21,99,79); $p->line(131,30,131,79);
            $p->line(99,38,131,38); $p->line(109,30,109,46);
            $p->text(12,22,85,"แผ่นที่   $p->page       ของจำนวน   $p->pages   แผ่น",14);
            $p->text(101,22,42,'เลขที่ใบเบิกหรือใบส่งคืน',13);
            $p->text(143,22,56,$ref,14,'R',true);
            $p->text(12,31,12,'จาก'); $p->text(14,37,82,$req['unit_name'],16,'C',true);
            $p->text(12,46,12,'ถึง'); $p->text(14,52,82,$req['destination']??'กองคลัง',16,'C',true);
            $p->text(99,31,10,'X',14,'C',true);
            $p->text(109,31,20,'จ่าย',13,'C'); $p->text(109,39,20,'ส่งคืน',13,'C');
            $p->text(100,47,28,'วันที่ต้องการ',13,'C');
            $p->text(131,31,67,'ทะเบียนเอกสาร',13);
            $p->text(131,47,67,'ประเภทเงิน',13);
            $p->text(12,62,85,'ประเภทพัสดุและ/หรือครุภัณฑ์ที่เกี่ยวข้อง',13);
            foreach (array_slice($categoryLines,0,2) as $i=>$line)
                $p->text(12,68+$i*5,85,$line,12,'L',false,5);
            $x=10+array_sum(array_slice($w,0,3));
            foreach (['ขั้นต้น','ทดแทน','ยืม'] as $i=>$label) {
                if ($i) $p->line($x,61,$x,79);
                $p->text($x,62,$w[3+$i],$label,11,'C');
                $x+=$w[3+$i];
            }
            $p->text(132,62,67,'หมายเหตุ  '.($issued?'อนุมัติจ่าย':($rejected?'ไม่อนุมัติ':'รออนุมัติ (ราคาประมาณการ)')),12);
            foreach (array_slice($noteLines,0,2) as $i=>$line)
                $p->text(132,68+$i*5,67,$line,12,'L',false,5);
            $p->verticals(10,79,$w,145);
            $p->row(10,79,$w,['ลำดับ','หมายเลขพัสดุ','รายการ','รหัส','หน่วยนับ','จำนวน','','ราคาหน่วยละ','ราคารวม'],'CCCCCCCCC',12,17,true);
            $p->line(131,96,152,79);
            $p->text(131,79,15,'จ่ายหรือ',10); $p->text(131,83,12,'รับคืน',10);
            $p->text(139,89,13,'ค้างจ่าย',10,'R');
            $height=(224-96)/$capacity;
            for ($i=0;$i<$capacity;$i++) {
                $y=96+$height*$i;
                if ($i+1<$capacity) $p->line(10,$y+$height,200,$y+$height);
                $p->line(131,$y+$height,152,$y);
                if (!isset($part[$i])) continue;
                $r=$part[$i];
                $p->row(10,$y,$w,$r['cells'],'CCLCCRRRR',12,$height);
                foreach ($r['text']??[] as $col=>$parts) {
                    if (!$parts) continue;
                    $x=10+array_sum(array_slice($w,0,$col));
                    $h=$height/count($parts);
                    foreach ($parts as $k=>$value) $p->text($x,$y+$k*$h,$w[$col],$value,12,$col===2?'L':'C',false,$h);
                }
                $p->text(131,$y,10,$r['paid'],10,'L',false,$height/2);
                $p->text(142,$y+$height/2,10,$r['due'],10,'R',false,$height/2);
            }
            $p->line(96,224,96,286); $p->line(174,224,174,238); $p->line(96,231,200,231);
            $p->text(11,224,84,'หลักฐานที่ใช้เบิก/ส่งคืน',13);
            $p->text(11,231,84,$ref.'   ลงวันที่ '.whDay($req['request_date']),12);
            $p->text(97,224,76,'รวมแผ่นนี้',13,'C');
            $p->text(174,224,26,whAmt(array_sum(array_column($part,'money'))),13,'R');
            $p->text(97,231,76,'รวมทั้งสิ้น',13,'C',true);
            if ($last) $p->text(174,231,26,whAmt($sum),13,'R',true);
            $p->text(11,238,84,'ให้บุคคลต่อไปนี้เป็นผู้รับพัสดุแทนได้',13);
            $p->text(11,256,84,'ผู้มีสิทธิ์เบิก/ส่งคืน ...................................................',13);
            $p->line(10,263,200,263);
            $p->text(11,263,84,'ได้รับของตามจำนวนและรายการที่จ่ายเรียบร้อยแล้ว',13);
            $p->text(11,279,84,'ผู้รับพัสดุ ................................................................',13);
            foreach (['ผู้ตรวจสอบ','ผู้อนุมัติจ่าย/รับคืน','ผู้จ่าย'] as $i=>$role)
                $p->text(98,239+8*$i,99,$role.'   ...........................................................',13);
            $p->line(153,263,153,286);
            $p->text(98,264,54,'รหัสจ่าย',13); $p->text(98,274,54,'รหัสส่งคืน',13);
            foreach (['ป. ประจำ','ช. ใช้การได้','ชม. ใช้การไม่ได้'] as $i=>$label)
                $p->text(154,264+7*$i,45,$label,13);
        });
        return $form->pdf->Output('','S');
    }

    private function request(): void {
        $this->sheet($this->items(48,12),18,function($part,$last) {
            $f=$this->first;$o=$this->o;
            $this->text(10,10,190,'ใบเบิกหรือใบส่งคืน',21,'C',true);
            $this->text(153,14,47,'แบบ พ. ๓๑๐๑',14,'R',true);
            $this->box(10,21,190,264);
            foreach ([29,45,61,79,96,240,247,254] as $y) $this->line(10,$y,200,$y);
            $this->line(99,21,99,79);
            $this->line(128,29,128,79);
            $this->line(99,37,128,37);
            $this->line(110,29,110,45);
            $this->text(12,22,85,"แผ่นที่    $this->page            ของจำนวน     $this->pages      แผ่น",14);
            $this->text(101,22,51,'เลขที่ใบเบิกหรือใบส่งคืน',13);
            $this->text(152,22,46,$this->field('number',$f['reference_id']),15,'R',true);
            $this->text(12,30,12,'จาก',14);
            $this->text(15,35,80,$f['unit_name'],18,'C',true);
            $this->text(12,46,12,'ถึง',14);
            $this->text(15,51,80,$this->field('destination',$this->doc['office']),18,'C',true);
            $this->text(110,30,18,'เบิก',14,'C');
            $this->text(110,38,18,'ส่งคืน',14,'C');
            $this->text(99,$o['mode']==='return'?38:30,11,'X',16,'C',true);
            $this->text(100,46,27,'วันที่ต้องการ',13,'C');
            $this->text(100,53,27,$o['needed']?$this->shortDate($o['needed']):'',13,'C');
            $this->text(130,29,68,'ทะเบียนเอกสาร',13);
            $this->text(130,36,68,$this->field('reference',$f['reference_id']),17,'C',true);
            $this->text(130,46,68,'ประเภทเงิน',13);
            $this->text(130,52,68,$o['fund'],14,'C');
            $this->text(12,62,85,'ประเภทพัสดุและ / หรือครุภัณฑ์ที่เกี่ยวข้อง',13);
            $this->text(12,69,85,$this->field('purpose',implode(', ',array_unique(array_column($this->data['rows'],'category')))),16,'C',true);
            foreach (['ขั้นต้น','ทดแทน','ยืม'] as $i=>$label) {
                $x=99+9.66*$i;
                if ($i) $this->line($x,61,$x,79);
                $this->text($x,62,9.66,$label,11,'C');
                if (($o['basis']??'')===$label) $this->text($x,70,9.66,'X',13,'C',true);
            }
            $this->text(130,62,68,'หมายเหตุ',13);
            $this->text(130,69,68,'Bill No. '.$this->field('bill','.........................'),16,'C',true);
            $w=[10,28,48,12,13,10,19,20,30];
            $this->verticals(10,79,$w,161);
            $this->row(10,80,$w,['ลำ','','','','หน่วย','จำ','','ราคา',''],'CCCCCCCCC',13,7,true);
            $this->row(10,84,$w,['','หมายเลขพัสดุ','รายการ','รหัส','','','','','ราคารวม'],'CCCCCCCCC',13,7,true);
            $this->row(10,89,$w,['ดับ','','','','นับ','นวน','','หน่วยละ',''],'CCCCCCCCC',13,6,true);
            $this->line(131,96,150,79);
            $this->text(131,79,15,'จ่ายหรือ',10,'L');
            $this->text(131,83,12,'รับคืน',10,'L');
            $this->text(137,89,13,'ค้างจ่าย',10,'R');
            for ($i=0;$i<18;$i++) {
                $y=96+8*$i;
                $this->line(10,$y+8,200,$y+8);
                $this->line(131,$y+8,150,$y);
                if (!isset($part[$i])) continue;
                $r=$part[$i];
                $this->row(10,$y,$w,[$r['no'],$r['code'],$r['name'],'',$r['unit'],$r['qty'],'',$r['price'],$r['amount']],'CCLCCRRRR',12,8);
            }
            $this->line(96,240,96,285);
            $this->line(170,240,170,254);
            $this->text(12,240,83,'หลักฐานที่ใช้เบิก / ส่งคืน',13);
            $this->text(12,247,83,'อ้างอิง '.$f['reference_id'].'   '.$this->shortDate($this->field('date',$f['created_at'])),13);
            $this->text(96,240,74,'รวมแผ่นนี้',13,'C');
            $this->text(170,240,30,whAmt(array_sum(array_column($part,'money'))),14,'R');
            $this->text(96,247,74,'รวมทั้งสิ้น',13,'C',true);
            if ($last) $this->text(170,247,30,whAmt($this->data['sum']),14,'R',true);
            $this->text(12,255,83,'ได้ตรวจสอบแล้วเห็นสมควรอนุมัติ',13);
            $this->text(12,277,83,'ผู้มีสิทธิอนุมัติเบิก / ส่งคืน',13);
            $this->line(96,270,200,270);
            $this->line(148,270,148,285);
            $this->text(98,255,99,'ผู้ตรวจสอบ',13);
            $this->text(98,270,50,'ผู้อนุมัติเบิก / รับคืน',13);
            $this->text(150,270,49,'ผู้จ่าย',13);
        });
    }

    private function inspection(): void {
        $this->sheet($this->items(84,14),8,function($part,$last) {
            $o=$this->o;$f=$this->first;$doc=$this->doc;
            $supplier=$f['supplier']?:'..................................................';
            $number=$this->field('number',($doc['prefix']!==''?$doc['prefix'].'/':'').$f['reference_id']);
            $this->text(10,8,190,'ใบตรวจรับพัสดุ',21,'C',true);
            if ($this->pages>1) $this->text(160,8,40,$this->pageLabel(),12,'R');
            $this->text(10,16,190,'ส่วนราชการ    '.$doc['sender'],15);
            $this->text(10,23,120,'ที่    '.$number,15);
            $this->text(131,23,69,'วันที่   '.whDay($this->field('date',$f['created_at'])),15);
            $this->text(10,30,190,'เรื่อง    การตรวจรับ / ตรวจจ้าง',15);
            $this->text(10,37,190,'เรียน    '.$this->field('recipient',$doc['recipient']?:'ผู้อำนวยการ'.$doc['hospital']),15);
            $this->text(31,44,169,'ตามที่ '.$doc['hospital'].' ได้แต่งตั้งข้าพเจ้าและผู้มีนามข้างท้ายเป็นกรรมการตรวจรับพัสดุ / ตรวจการจ้าง',14);
            $this->text(10,51,190,'ตามบันทึกอนุมัติเลขที่  '.$this->field('order').'      ลงวันที่  '.whDay($o['order_date']),14);
            $this->text(31,58,167,'คณะกรรมการได้ดำเนินการตรวจรับแล้ว ปรากฏรายละเอียด ดังนี้',14);
            $w=[12,84,19,16,28,31];
            $this->box(10,66,190,74);
            $this->verticals(10,66,$w,74);
            $this->line(10,77,200,77);
            $this->row(10,66,$w,['ลำดับ','รายการ','หน่วยนับ','จำนวน','ราคาหน่วยละ','ราคารวมภาษี'],'CCCCCC',14,11,true);
            foreach ($part as $i=>$r) $this->row(10,78+$i*7.5,$w,[$r['no'],$r['name'],$r['unit'],$r['qty'],$r['price'],$r['amount']],'CLCRRR',14,7);
            if (!$last) {
                $this->text(10,143,190,'รวมหน้านี้ '.whAmt(array_sum(array_column($part,'money'))).' บาท     มีรายการต่อหน้าถัดไป',14,'R');
                return;
            }
            $rows=[
                '2.  เงื่อนไขสัญญา',
                '2.1  ซื้อจาก  '.$supplier,
                'ตามใบสั่งซื้อ / สัญญา เลขที่  '.$this->field('contract').'     ลงวันที่  '.whDay($o['contract_date']),
                '3.  ผลการตรวจรับ',
                '3.1  วันที่ส่งมอบ  '.whDay($o['delivery']).'   ณ  '.$doc['hospital'],
                '3.2  วันที่ตรวจรับ  '.whDay($o['inspection_date']).'    ผลการตรวจรับ  '.$this->field('result'),
                '3.3  จำนวนรายการตามเอกสารรับเข้า   '.count($this->data['rows']).'   รายการ',
                '3.4  เลขที่บิล  '.$this->field('bill',$f['reference_id']).'     อ้างอิง  '.$f['reference_id'],
                '4.  มติคณะกรรมการ',
                '4.1  มติ  '.$this->field('decision').'     ผู้ขาย  '.$supplier,
                'เป็นจำนวนเงิน  '.whAmt($this->data['sum']).'  บาท    ('.whBaht($this->data['sum']).')',
                'จึงเรียนมาเพื่อโปรดทราบ'
            ];
            foreach ($rows as $i=>$value) {
                $head=in_array($i,[0,3,8],true);
                $x=$head?10:($i===2?25:16);
                $this->text($x,141+$i*5.6,200-$x,$value,14,'L',$head,5.6);
            }
            foreach (['chair','member1','member2'] as $i=>$key) {
                $y=213+$i*16;
                $this->text(41,$y,85,'ลงชื่อ .....................................................................',14,'C');
                $this->text(126,$y,68,$i?'กรรมการ':'ประธานกรรมการ',14);
                $this->text(41,$y+6,85,'( '.$this->field($key,'.........................................................').' )',14,'C');
            }
            $this->text(121,258,77,'ทราบ',14,'C');
            $this->text(121,270,77,'.............................................................',14,'C');
            $this->text(121,276,77,'( '.$doc['signer_name'].' )',14,'C');
            $this->text(121,282,77,$doc['signer'],14,'C');
        });
    }
}
