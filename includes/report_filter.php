<?php
function filterReportRows(array $rows,string $type,bool &$partial,?string $customTitle=null): array {
    $key=match($type){'borrows'=>'borrow_id','valuation'=>'unit_id',default=>'material_id'};
    if(isset($_POST['ids'])){
        $ids=json_decode((string)$_POST['ids'],true);
        if(!is_array($ids)||!$ids) exit('กรุณาเลือกรายการ');
        $set=array_fill_keys(array_map('intval',$ids),true);
        $result=array_values(array_filter($rows,fn($r)=>isset($set[$r[$key]])));
        if(count($result)!==count($set)) exit('รายการเปลี่ยนแปลง กรุณาโหลดข้อมูลใหม่');
        $partial=count($result)<count($rows);
        return $result;
    }
    $title=$customTitle??['inventory'=>'ยอดคงคลังกลาง','unit'=>'พัสดุประจำหน่วย','valuation'=>'มูลค่าคงคลัง','borrows'=>'ประวัติการยืม–คืน'][$type];
    $stock=$key==='material_id';
    $states=['pending'=>'รออนุมัติ','approved'=>'รอคืน','returned'=>'คืนแล้ว','rejected'=>'ไม่อนุมัติ'];
    ?>
<!doctype html><html lang="th"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>เลือกข้อมูล · <?= h($title) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f2f7f6;color:#173d3d;font:16px/1.55 Tahoma,sans-serif}
main{max-width:920px;margin:0 auto;padding:16px}h1{margin:4px 0 18px;font-size:26px}
form{border:1px solid #d8e5e2;border-radius:17px;background:white;overflow:hidden}
header,footer,.row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 20px}
header{background:#f8fbfa}input,select,button{font:inherit;border:1px solid #cbdcd9;border-radius:9px;background:white;color:inherit;padding:9px;max-width:100%}
input[type=search],span{flex:1;min-width:155px}
input[type=checkbox]{accent-color:#007865;width:19px;height:19px}
.row{border-top:1px solid #e3ecea;cursor:pointer;padding-block:11px}
.row:hover{background:#f3faf8}.row[hidden]{display:none}small{display:block;color:#537271}
#list{max-height:48vh;overflow:auto}footer{border-top:1px solid #d8e5e2}output{margin-right:auto}
button{background:#006f60;color:white;padding:10px 24px;cursor:pointer}button:disabled{opacity:.45}
</style>
<link rel="stylesheet" href="assets/typography.css?v=1">
<link rel="stylesheet" href="assets/print-thai.css?v=2">
<main><small>รายงาน PDF / เลือกข้อมูลก่อนส่งออก</small><h1><?= h($title) ?></h1>
<form method="post" target="_blank" rel="noopener"><header><input type="search" placeholder="ค้นหารหัส ชื่อ หรือหน่วยงาน" aria-label="ค้นหา" id="search">
<?php if($stock): ?>
<select id="cat" aria-label="หมวดหมู่"><option value="">ทุกหมวดหมู่</option>
<?php foreach(array_unique(array_column($rows,'category')) as $c) if($c): ?><option><?= h($c) ?></option><?php endif ?></select>
<select id="status" aria-label="ยอดคงเหลือ"><option value="">ทุกระดับสต็อก</option><option value="positive">มีคงเหลือ</option><option value="low">ถึงหรือต่ำกว่าขั้นต่ำ</option><option value="empty">หมดสต็อก</option></select>
<?php elseif($type==='borrows'): ?>
<select id="status" aria-label="สถานะ"><option value="">ทุกสถานะ</option><?php foreach($states as $k=>$v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach ?></select>
<label>ยืมตั้งแต่ <input type="date" id="start"></label><label>ถึง <input type="date" id="end"></label>
<?php endif ?>
</header><label class="row"><input type="checkbox" id="toggle" checked> เลือกทั้งหมดที่แสดง</label>
<div id="list">
<?php foreach($rows as $r):
    $date=$state='';
    $name=$r['material_name']??$r['unit_name']??'';
    if($stock){
        $qty=(int)($r['unit_stock']??$r['central_stock']);
        $state=($qty>0?'positive':'empty').($qty<=(int)$r['min_stock']?' low':'');
        $meta=$r['material_code'].' · '.$r['category'];
        $detail=$qty.' '.$r['unit_unit'];
    } elseif($type==='borrows'){
        $date=substr($r['borrow_date'],0,10);
        $state=$r['status'];
        $meta='BR-'.$r['borrow_id'].' · '.$r['material_code'].' · '.$r['borrower_name'].' ยืมจาก '.$r['lender_name'];
        $detail=$date.' · '.$states[$state];
    } else {
        $meta=$r['unit_code']; $detail=number_format($r['current_inventory_value'],2).' บาท';
    } ?>
<label class="row" data-cat="<?= h($r['category']??'') ?>" data-state="<?= h($state) ?>" data-date="<?= h($date) ?>">
<input type="checkbox" checked value="<?= (int)$r[$key] ?>"><span><?= h($name) ?><small><?= h($meta) ?></small></span><?= h($detail) ?></label>
<?php endforeach ?></div>
<footer><output aria-live="polite"></output><input type="hidden" name="ids"><button>เปิด PDF ในแท็บใหม่</button></footer>
</form></main>
<script>
const form=document.querySelector('form'), rows=[...form.querySelectorAll('#list label')], toggle=document.querySelector('#toggle');
const value=id=>document.getElementById(id)?.value.trim()||'';
function refresh(){
 const ids=[];let visible=0;
 for(const row of rows){
  const {cat,state,date}=row.dataset;
  row.hidden=!row.textContent.toLowerCase().includes(value('search').toLowerCase()) ||
    !!(value('cat') && cat!==value('cat') || value('status') && !state.split(' ').includes(value('status')) ||
    value('start') && date<value('start') || value('end') && date>value('end'));
  if(row.hidden)continue;
  visible++;
  if(row.firstElementChild.checked) ids.push(Number(row.firstElementChild.value));
 }
 toggle.checked=visible>0 && visible===ids.length;
 toggle.indeterminate=ids.length>0 && ids.length<visible;
 form.querySelector('output').textContent=visible?'เลือก '+ids.length+' จาก '+visible+' รายการ':'ไม่พบรายการ';
 form.querySelector('button').disabled=!ids.length;
 form.elements.ids.value=JSON.stringify(ids);
}
form.addEventListener('input',e=>{
 if(e.target===toggle) for(const row of rows) if(!row.hidden) row.firstElementChild.checked=toggle.checked;
 refresh();
});
refresh();
</script></html>
<?php
    exit;
}
