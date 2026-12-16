<?php
function docSave(PDO $db,string $path,string $name,int $year,int $user): int {
    if (!filesize($path) || filesize($path)>8*1024*1024) throw new DomainException('ไฟล์ว่างหรือใหญ่กว่า 8 MB');
    $hash=hash_file('sha256',$path);
    $find=$db->prepare('SELECT document_id FROM material_documents WHERE fiscal_year=? AND digest=?');
    $find->execute([$year,$hash]);
    if ($id=$find->fetchColumn()) return (int)$id;
    $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    $doc=docImport($path,$ext,$year);
    $q=$db->prepare('INSERT INTO material_documents
        (fiscal_year,kind,original_name,digest,row_count,parsed,original,created_by) VALUES (?,?,?,?,?,?,?,?)');
    $q->execute([$year,$doc['kind'],mb_substr(pathinfo(basename($name),PATHINFO_FILENAME),0,240).'.'.$ext,
        $hash,count($doc['rows']),json_encode($doc,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),file_get_contents($path),$user]);
    return (int)$db->lastInsertId();
}

function docFetch(PDO $db,int $id,bool $download=false): array {
    $q=$db->prepare('SELECT document_id,original_name,kind,fiscal_year,'.($download?'original':'parsed').' FROM material_documents WHERE document_id=?');
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('ไม่พบเอกสาร');
}

// Add missing catalogue entries only. A plan never counts as a stock movement.
function docCatalog(PDO $db,array $doc): int {
    if (!in_array($doc['kind'],['plan3','plan6'],true)) throw new DomainException('ใช้ได้กับแผนจัดซื้อเท่านั้น');
    $db->beginTransaction();
    try {
        $exists=$db->prepare('SELECT material_id FROM materials WHERE material_name=? AND unit_unit=?');
        $insert=$db->prepare('INSERT INTO materials (material_code,barcode,material_name,unit_unit,unit_price,supplier) VALUES (?,?,?,?,?,NULL)');
        $stock=$db->prepare('INSERT INTO unit_stocks (unit_id,material_id,quantity) VALUES (1,?,0)');
        $count=0;
        foreach ($doc['rows'] as $line) {
            [$name,$unit]=$line;
            $price=$line[count($line)-6]??0;
            if (!$unit || mb_strlen($unit)>50 || mb_strlen($name)>200 || $price<0 || $price>99999999.99)
                throw new DomainException("ตรวจชื่อ หน่วยนับ และราคาของ $name ก่อนเพิ่มทะเบียน ระบบยังไม่ได้เพิ่มรายการใด");
            $exists->execute([$name,$unit]);
            if ($exists->fetchColumn()) continue;
            $code='PLAN-'.strtoupper(substr(hash('sha256',$name."\0".$unit),0,16));
            $insert->execute([$code,$code,$name,$unit,$price]);
            $stock->execute([$db->lastInsertId()]);
            $count++;
        }
        $db->commit();
        return $count;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
