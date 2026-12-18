<?php
const DOCUMENT_TYPES = [
    'inventory'=>'รายงานคงคลังกลาง', 'unit'=>'รายงานคงคลังหน่วยงาน',
    'borrows'=>'รายงานยืม–คืน', 'valuation'=>'รายงานมูลค่าคงคลัง',
    'requisition'=>'ใบขอเบิกพัสดุ', 'departments'=>'สรุปการจ่ายแยกหน่วยงาน',
    'details'=>'รายละเอียดการจ่ายวัสดุ', 'inspection'=>'ใบตรวจรับพัสดุ (ร่าง)',
];

function documentHospital(): string {
    return trim(getSetting('hospital_name', '')) ?: 'โรงพยาบาล';
}

function documentFields(): array {
    $fields = [
        'office'=>'ส่วนราชการที่ออกหนังสือ', 'phone'=>'เบอร์โทรศัพท์ / เบอร์ต่อ',
        'prefix'=>'รหัสหนังสือคลังกลาง', 'unit_prefix'=>'รหัสหนังสือหน่วยงาน',
        'signer_name'=>'ชื่อผู้ลงนามรับทราบ', 'signer'=>'ตำแหน่งผู้ลงนามรับทราบ', 'recipient'=>'เรียนถึง (ค่าเริ่มต้นของรายงานคลังกลาง)',
    ];
    foreach (DOCUMENT_TYPES as $key=>$label) $fields['to_'.$key]=$label;
    return $fields;
}

function documentValues(): array {
    $values=[];
    foreach (documentFields() as $key=>$label) $values[$key]=trim(getSetting('doc_'.$key,''));
    return $values;
}

function documentProfile(string $type, ?array $values=null): array {
    $v=$values ?? documentValues();
    $hospital=documentHospital();
    $office=$v['office'] ?: 'งานคลังพัสดุและเวชภัณฑ์';
    $director='ผู้อำนวยการ'.$hospital;
    $default=match ($type) {
        'inventory','borrows','valuation'=>$v['recipient'] ?: $director,
        'unit'=>'หัวหน้า'.$office.' '.$hospital,
        default=>'',
    };
    $recipient=$v['to_'.$type] ?? '';
    $prefix=$type==='unit' ? $v['unit_prefix'] : $v['prefix'];
    return [
        'hospital'=>$hospital, 'office'=>$office,
        'sender'=>$office.' '.$hospital.($v['phone']!==''?' โทร. '.$v['phone']:''),
        'recipient'=>$recipient!=='' ? $recipient : $default,
        'signer_name'=>$v['signer_name'] ?: '........................................',
        'signer'=>$v['signer'] ?: $director,
        'prefix'=>rtrim($prefix,' /'),
    ];
}
