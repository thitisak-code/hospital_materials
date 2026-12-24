<?php
require_once __DIR__.'/../config.php';
hubRequireManager();
require_once __DIR__.'/../includes/request_security.php';
require_once __DIR__.'/../includes/site_backup.php';
header('Cache-Control: private, no-store');
$scope=hubScope();
$hub=$scope?hubQuery($pdo,'SELECT code,name FROM hm_warehouses WHERE warehouse_id=?',[$scope])->fetch():null;
$label=$scope?'คลัง '.$hub['name']:'ทุกคลังและบัญชีทั้งระบบ';
$title='สำรองและกู้คืนข้อมูล';
function backupReply(array $reply,int $status=200):never{
    http_response_code($status);header('Content-Type: application/json;charset=utf-8');
    echo json_encode($reply,JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        ini_set('display_errors','0');
        if(!$_POST)throw new DomainException('ไฟล์เกินขนาดที่เซิร์ฟเวอร์รับได้');
        verifyFormToken();
        if((int)($_POST['scope']??-1)!==$scope)throw new DomainException('เปลี่ยนคลังแล้ว กรุณาเปิดหน้าใหม่');
        $action=$_POST['action']??'';
        $pass=$_POST['pass']??'';
        // Use explicit physical table names only, never the current warehouse SQL rewriter.
        $db=new PDO($dsn,DB_USER,DB_PASS,$options);
        $backup=new SiteBackup($db,$scope);
        if($action==='export'){
            $bytes=$backup->export($pass);
            hubAudit($db,'สำรองข้อมูล','คลัง #'.$scope);
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="hospital-'.($scope?'store-'.$scope:'all').'-'.date('Ymd-His').'.hmb"');
            echo $bytes;exit;
        }
        if(($_FILES['file']['error']??1)!==UPLOAD_ERR_OK)throw new DomainException('อัปโหลดไฟล์ไม่ได้ กรุณาตรวจขนาดไฟล์');
        $bytes=file_get_contents($_FILES['file']['tmp_name']);
        $data=$backup->read($bytes,$pass);
        $hash=hash('sha256',$bytes);
        if($action==='preview'){
            $_SESSION['restore_check']=[$scope,$hash,time()];
            $counts=[];
            foreach(['materials','stock_movements','requisitions','material_documents','units'] as $key){
                $counts[$key]=0;
                foreach($data['tables'] as $name=>$table)if(preg_replace('/^wh[0-9]+_/','',$name)===$key)$counts[$key]+=count($table[1]);
            }
            backupReply(['summary'=>$label.' · '.$data['date'].' · '.count($data['ids']).' คลัง · '.$counts['materials'].' พัสดุ · '.$counts['stock_movements'].' รายการรับจ่าย · '.$counts['requisitions'].' ใบเบิก · '.$counts['material_documents'].' เอกสาร']);
        }
        [$checked,$digest,$at]=$_SESSION['restore_check']??[-1,'',0];
        unset($_SESSION['restore_check']);
        if($action!=='restore'||$checked!==$scope||$digest!==$hash||$at<time()-600||empty($_POST['confirm']))throw new DomainException('กรุณาตรวจไฟล์อีกครั้งก่อนยืนยัน');
        $pw=hubQuery($db,'SELECT password FROM users WHERE user_id=?',[$_SESSION['user_id']])->fetchColumn();
        if(!$pw||!password_verify($_POST['current']??'',$pw))throw new DomainException('รหัสผ่านบัญชีไม่ถูกต้อง กรุณาตรวจไฟล์ใหม่');
        $backup->restore($data);
        if(!$scope){$_SESSION=[];session_regenerate_id(true);}
        backupReply(['done'=>true,'url'=>$scope?'dashboard.php':'../login.php']);
    }catch(Throwable $e){
        error_log('backup failed: '.get_class($e).' '.$e->getCode().' line '.$e->getLine());
        backupReply(['error'=>$e instanceof DomainException?$e->getMessage():'ดำเนินการไม่ได้ กรุณาตรวจไฟล์และโครงสร้างฐานข้อมูล'],400);
    }
}
require __DIR__.'/../includes/hub_header.php';
?>
<style>
.backup-banner{background:linear-gradient(110deg,#113248,#087267);border-radius:18px;padding:24px;color:white;margin:18px 0}
.backup-banner b{font-size:24px}.backup-banner p{margin:6px 0 0}
.portal .backup-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(355px,100%),1fr));gap:18px}
.portal .backup-grid section{margin:0}.portal .backup-grid form{display:flex;align-items:stretch;flex-direction:column}
.backup-grid label{font-weight:600}.backup-grid input{margin-top:5px;font-weight:400}
.portal .backup-grid input[type=checkbox]{width:auto}.backup-grid button{min-height:45px}
.backup-grid output{display:block;margin-top:12px;white-space:pre-line}
.backup-grid h2{display:flex;gap:10px;align-items:center}.backup-grid [hidden]{display:none!important}
</style>
<div class="backup-banner"><b><?= h($label) ?></b>
<p><?= $scope?'รวมทะเบียนพัสดุ สต็อก ประวัติ ใบเบิก หน่วยงาน เอกสาร รูปภาพ และการตั้งค่าเฉพาะคลังนี้ ไม่รวมบัญชีและสิทธิ์':'รวมข้อมูลทุกคลัง หน่วยงาน บัญชี สิทธิ์ ประวัติ เอกสาร รูปภาพ และการตั้งค่า' ?></p></div>
<div class="backup-grid">
<section><h2><?= uiIcon('box') ?> สำรองข้อมูล</h2>
<p>เก็บไฟล์ .hmb และรหัสเปิดไฟล์แยกกัน หากลืมรหัสจะเปิดไฟล์ไม่ได้</p>
<form id="export" method="post"><label>ตั้งรหัสไฟล์อย่างน้อย 10 ตัวอักษร<input name="pass" type="password" minlength="10" autocomplete="new-password" required></label>
<label>ยืนยันรหัสไฟล์<input name="repeat" type="password" required autocomplete="new-password"></label>
<button class="btn btn-success">ดาวน์โหลดข้อมูลสำรอง</button></form><output aria-live="polite"></output></section>
<section><h2><?= uiIcon('transfer') ?> นำข้อมูลกลับเข้า</h2>
<p><?= $scope?'ใช้ไฟล์จากคลังนี้บนระบบเดิมเท่านั้น หน่วยที่เพิ่มภายหลังจะยังอยู่':'ใช้ไฟล์ทั้งระบบที่มีชุดรหัสคลังและโครงสร้างตารางตรงกัน หลังคืนค่าต้องเข้าสู่ระบบใหม่' ?> · ขนาดอัปโหลด <?= h(ini_get('upload_max_filesize')) ?></p>
<form id="import" method="post" enctype="multipart/form-data"><label>ไฟล์สำรอง<input type="file" accept=".hmb" name="file" required></label>
<label>รหัสเปิดไฟล์<input name="pass" type="password" required autocomplete="off"></label>
<button class="btn btn-outline-success">ตรวจสอบไฟล์</button>
<div hidden id="review"><p class="alert alert-info" id="summary"></p>
<label>รหัสผ่านบัญชีที่กำลังใช้งาน<input name="current" type="password" autocomplete="current-password"></label>
<label class="my-3"><input type="checkbox" name="confirm"> ยืนยันแทนที่ข้อมูลในขอบเขตนี้ รวมถึงรายการที่เพิ่มหลังวันสำรอง</label>
<button class="btn btn-danger w-100" type="button" id="restore">ยืนยันกู้คืนข้อมูล</button></div>
</form><output aria-live="polite"></output></section></div>
<p class="mt-3">ควรดาวน์โหลดสำเนาปัจจุบันก่อนกู้คืน ไฟล์นี้ใช้กับเว็บที่ติดตั้งแล้ว ไม่รวมโค้ด PHP หรือการตั้งค่าเซิร์ฟเวอร์</p>
</main>
<script>
const review=document.querySelector('#review'),imp=document.querySelector('#import');
for(const el of [imp.elements.file,imp.elements.pass])el.oninput=()=>{review.hidden=true;imp.elements.confirm.checked=false};
async function submitBackup(form,action){
 const out=form.nextElementSibling,fd=new FormData(form);
 if(action==='export'&&fd.get('pass')!==fd.get('repeat')){out.textContent='รหัสไฟล์ไม่ตรงกัน';return}
 if(action==='restore'&&(!fd.get('confirm')||!fd.get('current'))){out.textContent='กรุณากรอกรหัสบัญชีและยืนยันการแทนที่';return}
 fd.delete('repeat');fd.set('csrf',<?= json_encode(formToken()) ?>);fd.set('scope','<?= $scope ?>');fd.set('action',action);
 if(action!=='restore')fd.delete('current');
 if(action==='preview'){review.hidden=true;imp.elements.current.value=''}
 form.querySelectorAll('button').forEach(b=>b.disabled=true);out.textContent='กำลังดำเนินการ…';
 try{
 const r=await fetch('backup.php',{method:'POST',body:fd});
 if(r.ok&&action==='export'&&r.headers.get('content-disposition')){
 const a=document.createElement('a');a.href=URL.createObjectURL(await r.blob());a.download=r.headers.get('content-disposition').split('"')[1];a.click();setTimeout(()=>URL.revokeObjectURL(a.href),60000);
 out.textContent='ส่งไฟล์ให้เบราว์เซอร์แล้ว กรุณาตรวจรายการดาวน์โหลด';form.reset();return}
 const data=await r.json();if(data.error)throw new Error(data.error);
 if(data.done){alert('กู้คืนข้อมูลแล้ว');location.href=data.url;return}
 document.querySelector('#summary').textContent=data.summary;review.hidden=false;imp.elements.confirm.checked=false;out.textContent='ตรวจสอบแล้ว ยังไม่ได้เปลี่ยนข้อมูล';
 }catch(e){review.hidden=true;out.textContent=e instanceof SyntaxError?'ไม่สามารถอ่านผลได้ โปรดตรวจขนาดไฟล์และสถานะเข้าสู่ระบบ':e.message}
 finally{form.querySelectorAll('button').forEach(b=>b.disabled=false)}
}
document.querySelector('#export').onsubmit=e=>{e.preventDefault();submitBackup(e.target,'export')};
imp.onsubmit=e=>{e.preventDefault();submitBackup(imp,'preview')};
document.querySelector('#restore').onclick=()=>submitBackup(imp,'restore');
</script></body></html>
