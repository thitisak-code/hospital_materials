<?php
// Print previews use only fictional records, independent of hospital movements.
function whPreview(string $kind): string {
    $o=whOptions(['kind'=>$kind,'from'=>'2026-10-01','end'=>'2026-10-31','bill'=>'DEMO-01',
        'basis'=>'ขั้นต้น','reference'=>'DEMO-001','contract'=>'PO-DEMO','order'=>'DEMO-02','number'=>'DEMO-003']);
    $o['preview']=true;
    $item=['material_code'=>'24-TEST-001','material_name'=>'วัสดุเคลือบหลุมร่องฟัน','category'=>'วัสดุทันตกรรม',
        'unit_code'=>'D01','unit_name'=>'กลุ่มงานทันตกรรม','unit_unit'=>'ชิ้น','unit_price'=>100,'quantity'=>14,
        'amount'=>140000,'remaining'=>6,'supplier'=>'บริษัท ตัวอย่าง จำกัด','reference_id'=>'DEMO-001','created_at'=>'2026-10-04'];
    $cost=['rows'=>[['name'=>$item['material_code'].'  '.$item['material_name'],'qty'=>14,'amount'=>140000]],'sum'=>140000,'quantity'=>14,'scope'=>''];
    $data=match($kind) {
        'department'=>['rows'=>[['name'=>'D01 / กลุ่มงานทันตกรรม','docs'=>[1],'qty'=>14,'amount'=>140000]],
            'times'=>1,'sum'=>140000,'quantity'=>14,'scope'=>'','costReport'=>$cost],
        'cost'=>$cost,
        'reserve'=>['rows'=>[['id'=>2,'name'=>'คลังทันตกรรม','balance'=>140000,'month'=>50000,'quarter'=>150000]],'warn'=>false],
        'ledger'=>['item'=>$item,'opening'=>0,'fifo'=>true,'warn'=>false,'rows'=>[
            array_replace($item,['quantity'=>20,'reference_type'=>'receive_purchase','movement_type'=>'in','balance'=>20,'fifoAmount'=>200000,'fifoBalance'=>200000]),
            array_replace($item,['created_at'=>'2026-10-05','reference_id'=>'DEMO-002','reference_type'=>'requisition','movement_type'=>'out','balance'=>6,'fifoAmount'=>140000,'fifoBalance'=>60000])]],
        default=>['rows'=>[$item],'sum'=>140000]
    };
    return whPdf($o,$data);
}
