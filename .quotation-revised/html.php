<?php
namespace Mpdf\Config { class ConfigVariables {function getDefaults(){return ['fontDir'=>[]];}} class FontVariables {function getDefaults(){return ['fontdata'=>[]];}} } namespace Mpdf\Output {class Destination {const FILE=1;}} namespace Mpdf {class HTMLParserMode{const HEADER_CSS=1;} class Mpdf {private $css=''; private $pages=['']; function __construct($a){} function SetTitle($a){} function SetAuthor($a){} function SetHTMLFooter($a){} function WriteHTML($h,$mode=null){if($mode===1)$this->css=$h;else $this->pages[count($this->pages)-1].=$h;} function AddPage(){$this->pages[]='';} function Output($f,$d){echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><style>@font-face{font-family:thsarabun;src:url("../assets/fonts/THSarabun.ttf")}@font-face{font-family:thsarabun;src:url("../assets/fonts/THSarabun%20Bold.ttf");font-weight:700} @page{size:A4;margin:0} *{box-sizing:border-box}body{margin:0} section.sheet{height:297mm;width:210mm;position:relative;padding:15mm 16mm 18mm;break-after:page} section.sheet:last-child{break-after:auto} .footer{position:absolute;bottom:8mm;left:16mm;right:16mm;font-size:12pt;color:#46635e;border-top:0.3mm solid #b8d0ca;padding-top:2mm} table{border-collapse:collapse} '.$this->css.' .grid td,.grid th{padding:1.15mm 2mm} .grid td{line-height:1.05} .grid tr{break-inside:avoid} .section{margin:3mm 0 2mm} li{margin-bottom:0.4mm} @media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}</style></head><body>';foreach($this->pages as $i=>$p){echo '<section class="sheet">'.$p.'<div class="footer">QT-2569-001 · โครงการระบบบริหารจัดการคลังวัสดุโรงพยาบาล <span style="float:right">หน้า '.($i+1).' / '.count($this->pages).'</span></div></section>';}echo '</body></html>';}}} namespace {
$cfg = (new \Mpdf\Config\ConfigVariables())->getDefaults();
$fc = (new \Mpdf\Config\FontVariables())->getDefaults();
$m = new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4','margin_left'=>16,'margin_right'=>16,'margin_top'=>17,'margin_bottom'=>17,'margin_footer'=>7,'tempDir'=>__DIR__.'/qt_cache','fontDir'=>array_merge($cfg['fontDir'],['C:/xampp/htdocs/hospital_materials/assets/fonts']),'fontdata'=>$fc['fontdata']+['thsarabun'=>['R'=>'THSarabun.ttf','B'=>'THSarabun Bold.ttf','I'=>'THSarabun Italic.ttf','BI'=>'THSarabun BoldItalic.ttf','useOTL'=>0xFF]],'default_font'=>'thsarabun','default_font_size'=>16]);
$m->SetTitle('ใบเสนอราคา QT-2569-001');
$m->SetAuthor('นายเมธา สวาทพงษ์');
$m->SetHTMLFooter('<div style="border-top:0.3mm solid #b8d0ca;color:#46635e;font-size:12pt;padding-top:2mm;">QT-2569-001 · โครงการระบบบริหารจัดการคลังวัสดุโรงพยาบาล <span style="float:right">หน้า {PAGENO} / {nbpg}</span></div>');
function h($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function tbl($headers,$rows,$widths,$numeric=[],$total=false){
 $s='<table class="grid" width="100%" cellspacing="0"><thead><tr>';
 foreach($headers as $i=>$v)$s.='<th width="'.$widths[$i].'%" '.(in_array($i,$numeric)?'class="num"':'').'>'.h($v).'</th>';
 $s.='</tr></thead><tbody>';
 foreach($rows as $j=>$r){$s.='<tr class="'.($total && $j===count($rows)-1?'total':($j%2?'alt':'')).'">';
 foreach($r as $i=>$v)$s.='<td '.(in_array($i,$numeric)?'class="num"':'').'>'.h($v).'</td>';
 $s.='</tr>';}return $s.'</tbody></table>';
}
function bullets($a){return '<ul><li>'.implode('</li><li>',array_map('h',$a)).'</li></ul>';}
function sec($n,$title,$en=''){return '<div class="section"><span class="secno">'.$n.'</span> '.h($title).($en?' <span class="en">'.h($en).'</span>':'').'</div>';}
function page($n,$title){return '<div class="pagehead"><span class="badge">QT-2569-001</span><div class="pagetitle">'.h($title).'</div></div>';}
$css='body{font-family:thsarabun;font-size:16pt;color:#173832;line-height:1.14} h1,h2,h3,p{margin:0} .eyebrow{font-size:13pt;letter-spacing:1px;color:#08796c;font-weight:bold} .title{font-size:37pt;font-weight:bold;color:#164c45;line-height:1.05} .subtitle{font-size:20pt;font-weight:bold;color:#164c45;line-height:1.12} .en{font-size:13pt;font-weight:normal;color:#e0f7f0} .meta{background:#f0f7f5;border-top:0.6mm solid #08796c;margin-top:4mm;padding:3mm 4mm} .meta td{padding:0.6mm 1mm;font-size:16pt} .lead{margin:3mm 0 4mm;color:#334e48} .section{background:#17675b;color:white;font-size:19pt;font-weight:bold;padding:1.5mm 3mm;margin:4mm 0 2.5mm} .secno{color:#c8f0df} .grid{border-collapse:collapse;table-layout:fixed;margin-bottom:2mm} .grid th{background:#dcece7;color:#154d43;font-weight:bold;text-align:left;border-bottom:0.5mm solid #5d9a8b;padding:1.4mm 2mm;vertical-align:middle;font-size:15pt} .grid td{border-bottom:0.25mm solid #d6e5e0;padding:1.2mm 2mm;vertical-align:middle;font-size:15pt;line-height:1.08} .alt{background:#f5faf8} .grid .total td{background:#e0f1e9;color:#10584b;font-weight:bold;border-top:0.5mm solid #6c9c90} .grid .num{text-align:right;white-space:nowrap} .amount{font-size:31pt;font-weight:bold;color:#14584d} .summary{background:#e6f3ec;border-left:1.2mm solid #08796c;padding:3mm 4mm;margin:3mm 0} .sub{font-weight:bold;color:#0a6c5e;font-size:17pt;margin:2mm 0 1mm} ul,ol{margin:1mm 0 2mm;padding-left:6mm} li{margin-bottom:0.6mm;line-height:1.12} .pagehead{border-bottom:0.8mm solid #17675b;padding-bottom:3mm;margin-bottom:4mm} .badge{font-size:13pt;color:#08796c;font-weight:bold} .pagetitle{font-size:27pt;font-weight:bold;color:#164c45} .note{font-size:14pt;color:#3e5c55;line-height:1.15} .compact td{font-size:15pt}';
$m->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
$p1='<div class="eyebrow">QUOTATION · QT-2569-001</div><div class="title">ใบเสนอราคา</div><div class="subtitle">โครงการจัดหาเครื่องคอมพิวเตอร์และระบบบริหารจัดการ<br>คลังวัสดุและเวชภัณฑ์โรงพยาบาล</div><div style="font-size:15pt;color:#53776f;">Hospital Materials Management System</div>
<div class="meta"><table width="100%"><tr><td width="55%"><b>ผู้เสนอราคา:</b> นายเมธา สวาทพงษ์</td><td><b>วันที่:</b> 17 ธันวาคม 2569</td></tr><tr><td colspan="2"><b>เรียน:</b> คลังกลางโรงพยาบาลจังหวัดพังงา</td></tr></table></div>
<p class="lead">ข้าพเจ้าขอเสนอราคาจัดหาเครื่องคอมพิวเตอร์พร้อมพัฒนาและติดตั้งระบบบริหารจัดการคลังวัสดุและเวชภัณฑ์โรงพยาบาล เพื่อเพิ่มประสิทธิภาพในการปฏิบัติงาน ลดขั้นตอนและความซ้ำซ้อนในการจัดการข้อมูล ตลอดจนสนับสนุนการจัดทำเอกสารและรายงานสำหรับการบริหารจัดการภายในโรงพยาบาล</p>';
$p1.=sec('1.','สรุปรายการเสนอราคา').tbl(['ลำดับ','รายการ','จำนวน','ราคาต่อหน่วย','จำนวนเงิน'],[
['1','เครื่องคอมพิวเตอร์ All-in-One HP OMNISTUDIO 24-CV0010D (Cotton White) รับประกัน 3 ปี','1 เครื่อง','23,990.00','23,990.00'],
['2','ค่าพัฒนาและติดตั้งระบบบริหารจัดการคลังวัสดุและเวชภัณฑ์โรงพยาบาล','1 ระบบ','6,500.00','6,500.00'],
['3','ค่าบริการดูแลและบำรุงรักษาระบบ ระยะเวลา 12 เดือน','1 ปี','1,500.00','1,500.00']], [9,48,12,15,16],[3,4]);
$p1.='<div class="summary"><table width="100%"><tr><td><b>รวมเป็นเงินทั้งสิ้น</b><br><span class="note">สามหมื่นหนึ่งพันเก้าร้อยเก้าสิบบาทถ้วน</span></td><td align="right"><span class="amount">31,990.00</span> บาท</td></tr></table></div>';
$p1.=sec('','ประมาณการค่าใช้จ่ายระยะเวลา 3 ปี').tbl(['รายการ','ปีที่ 1','ปีที่ 2','ปีที่ 3'],[['เครื่องคอมพิวเตอร์ All-in-One','23,990','–','–'],['ค่าพัฒนาและติดตั้งระบบ','6,500','–','–'],['ค่าบำรุงรักษาระบบ','1,500','2,000','2,000'],['รวมค่าใช้จ่ายต่อปี','31,990','2,000','2,000']],[55,15,15,15],[1,2,3],true);
$p1.='<p style="font-size:17pt;font-weight:bold;color:#14584d;margin:3mm 0;">รวมตลอด 3 ปี กรณีต่ออายุบริการครบทุกปี: 35,990 บาท</p><p class="note">ค่าพัฒนาระบบชำระครั้งเดียว ค่าบำรุงรักษาปีแรก 1,500 บาท และตั้งแต่ปีที่ 2 เป็นต้นไป 2,000 บาท/ปี เมื่อประสงค์ต่ออายุบริการ</p>';
$m->WriteHTML($p1);
$m->AddPage();
$hardware=[
['ยี่ห้อ / รุ่น / สี','HP OMNISTUDIO 24-CV0010D / Cotton White'],
['หน่วยประมวลผล (CPU)','AMD Ryzen 5 40'],
['ความเร็ว / หน่วยความจำแคช','2.8 GHz สูงสุด 4.3 GHz / 2 MB L2, 4 MB L3 Cache'],
['หน่วยประมวลผลกราฟิก','AMD Radeon 610M Graphics (Integrated)'],
['หน่วยความจำ (RAM)','16 GB LPDDR5X 5500 MHz (Onboard)'],
['หน่วยจัดเก็บข้อมูล','512 GB PCIe NVMe M.2 SSD'],
['ระบบปฏิบัติการ','Windows 11 Home'],
['โปรแกรมสำนักงาน','Microsoft Office Home 2024 + Microsoft 365 Basic'],
['หน้าจอ / ความละเอียด','23.8 นิ้ว / Full HD (1920 × 1080)'],
['ประเภทหน้าจอ','IPS, UWVA, Anti-glare, Low Blue Light, Flat Screen'],
['อัตรารีเฟรช / ความสว่าง / สี','100 Hz / 350 nits / 100% sRGB'],
['กล้อง / ไมโครโฟน','HP True Vision 1080p FHD IR Camera พร้อมระบบลดสัญญาณรบกวนและ Integrated Dual Array Digital Microphones'],
['ระบบเสียง / ลำโพง','High Definition (HD) Audio / 2 × 3 Watt Speakers'],
['LAN / Wireless / Bluetooth','10/100/1000 Mbps / Wi-Fi 6 (802.11ax) / Bluetooth 5.4'],
['USB Type-C','2 × USB Type-C 10 Gbps'],
['USB Type-A','1 × USB Type-A 10 Gbps, 2 × USB 2.0 Type-A'],
['ช่องเสียง / เครือข่าย','1 × Headphone/Microphone Combo / 1 × RJ-45'],
['แป้นพิมพ์และเมาส์','USB Keyboard / Mouse'],
['อะแดปเตอร์','90 Watt Smart AC Power Adapter'],
['ขนาด / น้ำหนัก','540.3 × 184.8 × 446.6 มม. / 4.98 กิโลกรัม'],
['การรับประกัน','3 ปี ตามเงื่อนไขผู้ผลิตหรือผู้จำหน่าย']];
$m->WriteHTML(page('2','2. รายละเอียดคุณลักษณะเครื่องคอมพิวเตอร์').'<p style="font-size:19pt;font-weight:bold;margin-bottom:3mm">ALL-IN-ONE HP OMNISTUDIO 24-CV0010D (COTTON WHITE)</p>'.tbl(['คุณลักษณะ','รายละเอียด'],$hardware,[35,65]).'<div class="summary"><b>จำนวน 1 เครื่อง</b><span style="float:right;font-size:20pt;font-weight:bold;color:#14584d;">23,990.00 บาท</span></div>');
$m->AddPage();
$f=[
['1','ระบบจัดการผู้ใช้งานและกำหนดสิทธิ์ Admin / User','400'],
['2','ระบบ Dashboard และสรุปข้อมูลภาพรวมคลังวัสดุ','400'],
['3','ระบบทะเบียนวัสดุ เวชภัณฑ์ หมวดหมู่ รูปภาพ และหน่วยนับ','500'],
['4','ระบบบริหารคลังกลางและควบคุมคลังประจำหน่วยงาน','600'],
['5','ระบบรับเข้า เบิกจ่าย ขอเบิก และอนุมัติรายการ','600'],
['6','ระบบยืม–คืนวัสดุระหว่างหน่วยงาน','400'],
['7','ระบบ QR Code และ Barcode สำหรับค้นหาและเบิกใช้วัสดุ','500'],
['8','ระบบตะกร้าเบิกใช้วัสดุ รองรับการเบิกหลายรายการ','300'],
['9','ระบบแจ้งเตือนวัสดุใกล้หมด หมดคลัง และวันหมดอายุ','300'],
['10','ระบบประวัติการรับ–จ่ายและตรวจสอบย้อนหลัง','400'],
['11','ระบบ Import / Export Excel พร้อมสูตรคำนวณ','600'],
['12','ระบบจัดทำเอกสารราชการและรายงาน PDF','700'],
['13','ระบบตั้งค่าข้อมูลโรงพยาบาลและรูปแบบเอกสาร','300'],
['14','ออกแบบ UX/UI และ Responsive Web Design','300'],
['15','ติดตั้งระบบและจัดเตรียมฐานข้อมูล','200'],
['','รวมค่าพัฒนาและติดตั้งระบบ','6,500']];
$m->WriteHTML(page('3','รายละเอียดการพัฒนาและติดตั้งระบบ').'<p class="lead">ระบบบริหารจัดการคลังวัสดุและเวชภัณฑ์โรงพยาบาลในรูปแบบ Web Application รองรับการใช้งานผ่านคอมพิวเตอร์ โทรศัพท์มือถือ และแท็บเล็ต</p>'.sec('3.','ขอบเขตฟังก์ชันการพัฒนา').tbl(['ลำดับ','รายละเอียดฟังก์ชัน','ราคา (บาท)'],$f,[10,72,18],[2],true));
$m->WriteHTML('<div class="summary"><b>ค่าพัฒนาและติดตั้งชำระเพียงครั้งเดียว</b><span style="float:right;font-size:20pt;font-weight:bold;">6,500.00 บาท</span></div>');
$m->AddPage();
$pdf=['ใบตรวจรับพัสดุ','ใบจ่ายวัสดุภายใน','ใบเบิกหรือใบส่งคืน แบบ พ. 3101','บัญชีคุมพัสดุ แบบ พ. 3102–7','รายงานสรุปยอดเคลื่อนไหววัสดุแยกตามแผนก','รายงานวัสดุมูลค่าสูง (High Cost)','รายงานมูลค่าคงคลังและระยะเวลาสำรองคลัง'];
$excel=['แบบฟอร์มแผนการจัดซื้อประจำปี','แผนการจัดซื้อและประวัติการใช้วัสดุย้อนหลัง 3 ปี','แผนวัสดุการแพทย์คลังกลางย้อนหลัง 6 ปี','รายงานการเบิกจ่ายวัสดุของโรงพยาบาลส่งเสริมสุขภาพตำบล (รพ.สต.)','รายงานงบประมาณและการเบิกจ่ายรายเดือน','ระบบคำนวณยอดรวมและงบประมาณรายไตรมาสอัตโนมัติ'];
$extra=['รองรับการนำเข้าและส่งออกเอกสารตามรูปแบบต้นฉบับ','ใช้ฟอนต์ TH SarabunPSK สำหรับเอกสาร','กำหนดชื่อโรงพยาบาลและส่วนราชการได้','กำหนดผู้รับหนังสือและผู้ลงนามได้','กรองข้อมูลตามช่วงเวลา ปีงบประมาณ หมวดวัสดุ และหน่วยงาน','รองรับการเปิดดูตัวอย่างก่อนพิมพ์','รองรับการจัดเก็บประวัติเอกสารและดาวน์โหลดต้นฉบับ'];
$maint=['ตรวจสอบและแก้ไขข้อผิดพลาดของระบบ (Bug Fix)','ตรวจสอบการทำงานและความถูกต้องของฐานข้อมูล','ปรับปรุงประสิทธิภาพการทำงานของระบบ','ปรับปรุงรูปแบบเอกสารและรายงานภายในขอบเขตเดิม','ให้คำปรึกษาและแนะนำการใช้งานแก่เจ้าหน้าที่','ให้คำแนะนำในการสำรองและกู้คืนข้อมูล','ปรับปรุงด้านความปลอดภัยภายในขอบเขตระบบเดิม','ให้ความช่วยเหลือเมื่อเกิดปัญหาจากการใช้งานระบบ'];
$m->WriteHTML(page('4','ระบบเอกสาร รายงาน และบริการดูแลระบบ').sec('4.','รายละเอียดเอกสารและรายงาน').'<table width="100%" style="border-collapse:collapse"><tr><td width="49%" style="vertical-align:top;padding-right:3mm"><div class="sub">4.1 เอกสาร PDF</div>'.bullets($pdf).'</td><td width="51%" style="vertical-align:top;padding-left:3mm;border-left:0.3mm solid #d6e5e0"><div class="sub">4.2 เอกสาร Excel</div>'.bullets($excel).'</td></tr></table><div class="sub">4.3 ความสามารถเพิ่มเติมด้านเอกสาร</div>'.bullets($extra).sec('5.','บริการดูแลและบำรุงรักษาระบบ').'<table width="100%"><tr><td width="50%" style="vertical-align:top;padding-right:3mm">'.bullets(array_slice($maint,0,4)).'</td><td width="50%" style="vertical-align:top;padding-left:3mm;border-left:0.3mm solid #d6e5e0">'.bullets(array_slice($maint,4)).'</td></tr></table>');
$m->AddPage();
$terms=['เครื่องคอมพิวเตอร์รับประกันระยะเวลา 3 ปี ตามเงื่อนไขของผู้ผลิตหรือผู้จำหน่าย','ค่าพัฒนาและติดตั้งระบบเป็นค่าใช้จ่ายเพียงครั้งเดียว','ค่าบำรุงรักษาระบบปีแรกครอบคลุมระยะเวลา 12 เดือน นับจากวันที่ส่งมอบระบบ','ตั้งแต่ปีที่ 2 เป็นต้นไป ค่าบำรุงรักษาระบบอยู่ที่ 2,000 บาทต่อปี','กรณีไม่ต่ออายุบริการบำรุงรักษา หน่วยงานยังสามารถใช้งานระบบเดิมที่ติดตั้งไว้ได้ แต่ไม่ครอบคลุมบริการดูแลและปรับปรุงหลังหมดระยะเวลาบริการ','การพัฒนาฟังก์ชันใหม่นอกเหนือจากขอบเขตที่กำหนด จะประเมินราคาเพิ่มเติมตามความเหมาะสม','ไม่รวมค่า Hosting ค่า Domain Name เครื่องแม่ข่ายเพิ่มเติม และอุปกรณ์นอกเหนือจากรายการที่ระบุ','ดำเนินการติดตั้ง ตั้งค่า และทดสอบระบบร่วมกับผู้ใช้งานก่อนส่งมอบ','ใบเสนอราคานี้มีผลเป็นระยะเวลา 30 วัน นับจากวันที่ออกใบเสนอราคา'];
$m->WriteHTML(page('5','อัตราค่าบริการและเงื่อนไขการส่งมอบ').sec('5.2','อัตราค่าบำรุงรักษารายปี').tbl(['ระยะเวลา','ค่าบริการ'],[['ปีที่ 1 (12 เดือนแรก)','1,500 บาท'],['ปีที่ 2','2,000 บาท/ปี'],['ปีที่ 3 เป็นต้นไป','2,000 บาท/ปี']],[70,30],[1]).'<p class="lead">ค่าบริการบำรุงรักษาปีแรกเป็นอัตราพิเศษสำหรับการติดตั้งระบบครั้งแรก เมื่อครบกำหนด 12 เดือน นับจากวันที่ส่งมอบระบบ หากหน่วยงานประสงค์ต่ออายุบริการ จะคิดค่าบริการในอัตรา 2,000 บาทต่อปี โดยไม่ต้องชำระค่าพัฒนาระบบใหม่</p>'.sec('6.','เงื่อนไขการให้บริการและการรับประกัน').'<ol><li>'.implode('</li><li>',array_map('h',$terms)).'</li></ol><div style="border-top:0.4mm solid #b8d0ca;margin-top:8mm;padding-top:6mm"><table width="100%"><tr><td align="center" width="50%"><b>ผู้เสนอราคา</b><br><br>ลงชื่อ ........................................................<br>(นายเมธา สวาทพงษ์)<br>วันที่ ........../........../..........</td><td align="center"><b>ผู้พิจารณาและอนุมัติ</b><br><br>ลงชื่อ ........................................................<br>(........................................................)<br>วันที่ ........../........../..........</td></tr></table></div>');
$m->Output(__DIR__.'/QT-2569-001_Revised.pdf',\Mpdf\Output\Destination::FILE);
}