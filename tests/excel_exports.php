<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/document_import.php';
require_once __DIR__.'/../includes/document_export.php';
function excelAssert($ok,$message) {
    if (!$ok) throw new RuntimeException($message);
}
$folder=__DIR__.'/../document/';
$path=tempnam(sys_get_temp_dir(),'qaexcel');
try {
    foreach (['network'=>'2 รพ.สต.จพง.2570.xlsx','plan3'=>'ฟอร์มแผนการจัดซื้อประจำปี.xlsx','plan6'=>'วัสดุการแพทย์ (คลังกลาง).xlsx'] as $kind=>$sample) {
        $year=$kind==='plan3'?2571:2570;
        $doc=$kind==='plan3'?null:docImport($folder.$sample,'xlsx',$year);
        $raw=docWorkbook($kind,$year,$doc['rows']??[],'รพ. ตัวอย่าง & ศูนย์',$doc);
        file_put_contents($path,$raw);
        $zip=new ZipArchive();
        excelAssert($zip->open($path)===true,'Invalid XLSX');
        $s=docSheet($zip,1,[]);
        $xml=$zip->getFromName('xl/worksheets/sheet1.xml');
        excelAssert(str_contains($xml,'paperSize="9"') && str_contains($zip->getFromName('xl/workbook.xml'),'_xlnm.Print_Area'),'print setup');
        excelAssert(str_contains($xml,'รพ. ตัวอย่าง &amp; ศูนย์') && !str_contains($xml,'โรงพยาบาลพังงา'),'hospital');
        if ($kind==='network') {
            $t=docSheet($zip,2,[]);
            $detail=$zip->getFromName('xl/worksheets/sheet2.xml');
            excelAssert(str_contains($xml,'A19:B19') && str_contains($detail,'A23:B23'),'network totals');
            excelAssert((float)$s[19]['C']===325000.0 && (float)$s[19]['D']===18000.8 && (float)$t[23]['AA']===27923.84,'network amounts');
            excelAssert($t[4]['Y']==='กันยายน 2570' && str_contains($detail,'SUM(P6:P22)') && str_contains($detail,'SUM(C21:Z21)'),'month and ranges');
        } elseif ($kind==='plan3') {
            excelAssert(str_contains($xml,'A27:J27') && isset($s[29]['A']) && str_contains($xml,'MAX(0,G26-H26)'),'blank plan');
        } else {
            excelAssert((float)$s[159]['L']===1200.0 && (float)$s[275]['N']===8186667.0 && (float)$s[275]['O']===2046666.75,'manual quantities and annual totals');
            excelAssert($s[234]['D']==='5000-' && $s[6]['D']==='ปี 2562' && !isset($s[120]['O']),'source exceptions');
            excelAssert(str_contains($xml,'A275:M275') && str_contains($xml,'SUM(R7:R274)'),'six year footer');
        }
        $zip->close();
        if ($doc) {
            $again=docImport($path,'xlsx',$year);
            excelAssert(count($again['rows'])===count($doc['rows']),'round trip count');
            foreach ($doc['rows'] as $i=>$row) foreach ($row as $j=>$value) {
                $actual=$again['rows'][$i][$j];
                excelAssert($value===$actual || (is_numeric($actual) && is_numeric($value) && abs($actual-$value)<0.00001),"round trip $kind [$i,$j]");
            }
        }
        echo "PASS $kind\n";
    }
} finally {unlink($path);}
