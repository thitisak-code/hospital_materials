<?php
// CLI only. Copy layout from the three reviewed project samples, never from user uploads.
// Retain clean package relationships, print titles and workbook settings in the export shells.
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--build') exit;
require_once __DIR__.'/../includes/document_import.php';
require_once __DIR__.'/../includes/document_export.php';
const XLS_NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
foreach (['network'=>'2 รพ.สต.จพง.2570.xlsx','plan3'=>'ฟอร์มแผนการจัดซื้อประจำปี.xlsx','plan6'=>'วัสดุการแพทย์ (คลังกลาง).xlsx'] as $kind=>$filename) {
    $src=new ZipArchive(); $out=new ZipArchive();
    if ($src->open(__DIR__.'/../document/'.$filename)!==true ||
        $out->open(__DIR__."/../assets/document_forms/$kind.xlsx")!==true) throw new Exception($kind);
    $strings=[];
    foreach (docXml($src,'xl/sharedStrings.xml')->si as $si) $strings[]=docText($si);
    foreach (['xl/styles.xml','xl/theme/theme1.xml'] as $name) $out->addFromString($name,$src->getFromName($name));
    $network=$kind==='network';
    for ($i=1;$i<=($network?2:1);$i++) {
        $name="xl/worksheets/sheet$i.xml";
        $xml=new DOMDocument();
        $xml->loadXML($src->getFromName($name),LIBXML_NONET);
        $root=$xml->documentElement;
        $tag=fn($name)=>$xml->getElementsByTagName($name)->item(0);
        $start=$network?6:7;
        $total=$network?($i===1?19:23):($kind==='plan3'?27:275);
        $end=$total+($network?($i===1?3:0):2);
        $width=$network?($i===1?5:27):($kind==='plan3'?15:18);
        $cols=[...range('A','Z'),'AA'];
        $tag('dimension')->setAttribute('ref','A1:'.$cols[$width-1].$end);
        $prop=$xml->createElementNS(XLS_NS,'sheetPr');
        $setup=$prop->appendChild($xml->createElementNS(XLS_NS,'pageSetUpPr'));
        $setup->setAttribute('fitToPage','1');
        $root->insertBefore($prop,$root->firstChild);
        $tag('pageSetup')->removeAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
        $tag('pageSetup')->setAttribute('fitToWidth','1');
        $tag('pageSetup')->setAttribute('fitToHeight','0');
        $tag('sheetView')->setAttribute('tabSelected',$i===1?'1':'0');
        foreach ($xml->getElementsByTagName('selection') as $sel) {
            $focus=match($sel->getAttribute('pane')){'bottomRight'=>'C4','bottomLeft'=>'A4','topRight'=>'C1',default=>'A1'};
            foreach (['activeCell','sqref'] as $attr) $sel->setAttribute($attr,$focus);
        }
        foreach (iterator_to_array($xml->getElementsByTagName('col')) as $col) {
            if ((int)$col->getAttribute('min')>$width) $col->remove();
            elseif ((int)$col->getAttribute('max')>$width) $col->setAttribute('max',$width);
        }
        foreach (iterator_to_array($tag('sheetData')->getElementsByTagName('row')) as $row) {
            $r=(int)$row->getAttribute('r');
            if ($r>$end) { $row->remove(); continue; }
            $row->removeAttribute('spans');
            foreach (iterator_to_array($row->getElementsByTagName('c')) as $cell) {
                $ref=$cell->getAttribute('r');
                if (!in_array(rtrim($ref,'0123456789'),array_slice($cols,0,$width),true)) {$cell->remove();continue;}
                $value=null;
                if ($r<$start && $cell->getAttribute('t')==='s' && !in_array($ref,['A2','A3'],true))
                    $value=$strings[(int)$cell->textContent];
                docCell($cell,$value);
            }
        }
        $out->addFromString($name,$xml->saveXML());
    }
    if (!$out->close()) throw new Exception('write failed');
    $src->close();
}
