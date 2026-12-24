<?php
require_once __DIR__.'/ui_icons.php';
$navPage=basename($_SERVER['SCRIPT_NAME']);
$navAdmin=$_SESSION['role']==='super_admin';
$navIsUnit=basename(dirname($_SERVER['SCRIPT_NAME']))==='unit'
    && !(($navAdmin || warehouseManager()) && ($navPage==='usage_history.php' || ($navPage==='scan.php' && empty($current_unit_id))));
$navUnitQuery=$navIsUnit && ($navAdmin || warehouseManager()) && !empty($current_unit_id) ? '?unit_id='.(int)$current_unit_id : '';
$navHome=BASE_URL.($navIsUnit?'/unit/dashboard.php'.$navUnitQuery:'/admin/dashboard.php');
$navHospital=getSetting('hospital_name','โรงพยาบาล');
$navLogo=getSetting('hospital_logo','assets/img/logo.svg') ?: 'assets/img/logo.svg';
$navLogo=preg_match('~^https?://~i',$navLogo)?$navLogo:BASE_URL.'/'.ltrim($navLogo,'/');
$navUser=$_SESSION['full_name']??'บัญชีผู้ใช้';
$navRole=$navIsUnit?'คลังประจำหน่วย':'คลังกลาง';
$navGroups=$navIsUnit?[
    'งานพัสดุ'=>[
        ['home',$navHome,'พัสดุประจำหน่วย'],
        ['qr',BASE_URL.'/unit/scan.php'.$navUnitQuery,'สแกนเบิกใช้'],
        ['file',BASE_URL.'/unit/requisitions.php'.$navUnitQuery,'ใบขอเบิกคลังกลาง'],
        ['time',BASE_URL.'/unit/usage_history.php'.$navUnitQuery,'ประวัติเบิกใช้และคืน'],
        ['transfer',$navHome.'#borrow_tabs','ยืม–คืนพัสดุ'],
    ],
    'รายงาน'=>[['pdf',BASE_URL.'/report_pdf.php?type=unit&unit_id='.(int)$current_unit_id,'พัสดุประจำหน่วย PDF']],
]:[
    'งานคลัง'=>[
        ['home',$navHome,'ภาพรวม'],
        ['box',$navHome.'#inventory','ทะเบียนพัสดุ'],
        ['transfer',BASE_URL.'/admin/stock_in_out.php','รับเข้า–จ่ายออก'],
        ['file',BASE_URL.'/admin/requisitions.php','ใบขอเบิกพัสดุ'],
        ['qr',BASE_URL.'/admin/scan_approve.php','สแกนอนุมัติใบเบิก'],
        ['hospital',BASE_URL.'/admin/subunits_stock.php','สต็อกคลังย่อย'],
        ['time',BASE_URL.'/unit/usage_history.php','ประวัติเบิกใช้แต่ละหน่วย'],
        ['refill',BASE_URL.'/admin/refill.php','เติมพัสดุ'],
    ],
    'รายงานและเอกสาร'=>[
        ['chart',BASE_URL.'/admin/reports.php','รายงานสถิติ'],
        ['folder',BASE_URL.'/admin/documents.php','นำเข้า / ส่งออกเอกสาร'],
        ['file',BASE_URL.'/admin/warehouse_forms.php','แบบรายงานคลังและใบพัสดุ'],
        ['pdf',BASE_URL.'/report_pdf.php?type=inventory','ยอดคลังกลาง PDF'],
        ['pdf',BASE_URL.'/report_pdf.php?type=borrows','การยืม–คืน PDF'],
    ],
    'จัดการระบบ'=>[
        ['box',BASE_URL.'/admin/warehouses.php','จัดการทุกคลัง'],
        ['users',BASE_URL.'/admin/users.php','ผู้ใช้งาน'],
        ['hospital',BASE_URL.'/admin/units.php','หน่วยงานและแผนก'],
        ['tags',BASE_URL.'/admin/categories.php','หมวดหมู่พัสดุ'],
        ['truck',BASE_URL.'/admin/suppliers.php','ผู้จัดหาและนำเข้า'],
        ['settings',BASE_URL.'/admin/settings.php','ตั้งค่าระบบ'],
        ['file',BASE_URL.'/admin/document_settings.php','ตั้งค่าเอกสาร'],
    ]
];
if ($navAdmin && !$navIsUnit) {
    $navRole='Super Admin';
    $navHome=BASE_URL.'/admin/super.php';
    $navGroups['งานคลัง'][0]=['box',BASE_URL.'/admin/dashboard.php','คลังกลาง'];
    $navGroups=['Super Admin'=>[
        ['home',$navHome,'ภาพรวมทุกคลัง'],
        ['box',BASE_URL.'/admin/warehouses.php','จัดการคลัง'],
        ['users',BASE_URL.'/admin/users.php','ผู้ใช้และสิทธิ์'],
    ]]+$navGroups;
    $navGroups['จัดการระบบ']=array_slice($navGroups['จัดการระบบ'],2);
}
if (warehouseManager() && !$navIsUnit) {
    $navGroups['จัดการระบบ']=array_slice($navGroups['จัดการระบบ'],1);
    $navRole=h(hubQuery($pdo,'SELECT name FROM hm_warehouses WHERE warehouse_id=?',[hubScope()])->fetchColumn());
    if(!empty($_SESSION['visiting_hub']))$navGroups=['Super Admin'=>[['home',BASE_URL.'/admin/super.php','กลับภาพรวมทุกคลัง']]]+$navGroups;
}
if($navAdmin && in_array($navPage,['super.php','warehouses.php','users.php','backup.php'],true)){
    $navGroups=['Super Admin'=>$navGroups['Super Admin']];
}
if(!$navIsUnit && ($navAdmin || warehouseManager())){
    $navGroups[$navAdmin?'Super Admin':'จัดการระบบ'][]=['transfer',BASE_URL.'/admin/backup.php','สำรองและกู้คืนข้อมูล'];
}
if(warehouseManager() && $navIsUnit)$navGroups['งานคลัง']=[['home',hubHome(),'กลับหน้าคลัง']];
if ($navAdmin && $navIsUnit) {
    $navGroups['คลังกลาง']=[
        ['home',BASE_URL.'/admin/super.php','กลับหน้า Super Admin'],
        ['home',BASE_URL.'/admin/dashboard.php','กลับหน้าคลังกลาง'],
        ['time',BASE_URL.'/unit/usage_history.php','จัดการทุกหน่วยงาน'],
    ];
}
?>
<header class="hm-top no-print">
    <button type="button" class="hm-menu" aria-controls="hmMenu" aria-label="เปิดหรือปิดเมนู" aria-expanded="false"><?= uiIcon('menu') ?></button>
    <a class="hm-hospital" href="<?= h($navHome) ?>"><img src="<?= h($navLogo) ?>" alt="" width="34" height="34"><span><?= h($navHospital) ?></span></a>
    <span class="hm-date"><?= uiIcon('calendar') ?> <?= h(thaiDate(date('Y-m-d'),false)) ?></span>
    <details class="hm-profile">
        <summary aria-label="เมนูบัญชีผู้ใช้"><b><?= h(mb_substr(trim($navUser),0,1)) ?></b><span><?= h($navUser) ?><small><?= $navRole ?></small></span></summary>
        <div><strong><?= h($navUser) ?></strong>
            <?php if ($navAdmin && $navIsUnit): ?><a href="<?= BASE_URL ?>/admin/dashboard.php"><?= uiIcon('home') ?> กลับหน้าคลังกลาง</a><?php endif ?>
            <a href="<?= BASE_URL ?>/logout.php"><?= uiIcon('exit') ?> ออกจากระบบ</a>
        </div>
    </details>
</header>
<div class="hm-shade no-print" hidden></div>
<nav class="hm-rail no-print" id="hmMenu" aria-label="เมนูหลัก">
    <div class="hm-brand">
        <a href="<?= h($navHome) ?>"><b><?= uiIcon('box') ?></b><span>Hospital Materials<small><?= $navRole ?></small></span></a>
        <button type="button" aria-label="ปิดเมนู"><?= uiIcon('close') ?></button>
    </div>
    <div class="hm-links">
    <?php foreach ($navGroups as $navLabel=>$navLinks): ?>
        <div class="hm-section"><?= h($navLabel) ?></div>
        <?php foreach ($navLinks as [$icon,$navUrl,$navText]):
            $navActive=!str_contains($navUrl,'#') && basename(parse_url($navUrl,PHP_URL_PATH))===$navPage; ?>
            <a <?= str_contains($navUrl,'report_pdf.php')?'target="_blank" rel="noopener"':'' ?> href="<?= h($navUrl) ?>" <?= $navActive?'aria-current="page"':'' ?>><?= uiIcon($icon) ?><span><?= h($navText) ?></span></a>
        <?php endforeach ?>
    <?php endforeach ?>
    </div>
    <a class="hm-exit" href="<?= BASE_URL ?>/logout.php"><?= uiIcon('exit') ?> ออกจากระบบ</a>
    <button type="button" id="hmDevOpen" aria-haspopup="dialog" aria-controls="hmDev"><?= uiIcon('users') ?> Contact Dev</button>
</nav>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/contact-dev.css?v=2">
<dialog id="hmDev" aria-labelledby="hmDevTitle" class="no-print">
    <div class="dev-head">
        <strong id="hmDevTitle">ติดต่อผู้พัฒนา</strong>
        <button type="button" aria-label="ปิด" autofocus><?= uiIcon('close') ?></button>
    </div>
    <?php foreach ([
        ['MT','Mak Thitisak','แม็ก ฐิติศักดิ์','thitisak.dev@gmail.com','0650574758','thitisak_mak'],
        ['TS','Tamayari Swatpong','เมธา สวาทพงษ์','tamayari@gmail.com','0910526937',null],
    ] as [$devInitials,$devName,$devThai,$devMail,$devPhone,$devLine]): ?>
    <div class="dev-person">
        <div class="dev-name"><b aria-hidden="true"><?= $devInitials ?></b><div><strong><?= h($devName) ?></strong><br><?= h($devThai) ?></div></div>
        <div class="dev-row"><span>อีเมล</span><a href="mailto:<?= h($devMail) ?>"><?= h($devMail) ?></a></div>
        <div class="dev-row"><span>โทร</span><a href="tel:<?= $devPhone ?>"><?= $devPhone ?></a></div>
        <?php if ($devLine): ?>
        <div class="dev-row"><span>LINE ID</span><span id="hmDevLine"><?= h($devLine) ?></span>
            <button type="button" id="hmCopyLine" aria-live="polite">คัดลอก</button>
        </div>
        <?php endif ?>
    </div>
    <?php endforeach ?>
</dialog>
<style>
.hm-links .hm-pending,.bottom-nav-item .hm-pending,.scan-dock .hm-pending,.list-group-item .hm-pending{
    display:inline-flex;align-items:center;justify-content:center;min-width:21px;height:21px;
    padding:0 6px;border-radius:20px;background:#d52946;color:white;font:700 12px/1 Arial,sans-serif;
    margin-left:auto;flex:none;box-shadow:0 0 0 1px #ffffff55
}
:is(.bottom-nav-item,.scan-dock a):has(.hm-pending){position:relative}
:is(.bottom-nav-item,.scan-dock a) .hm-pending{position:absolute;top:-4px;left:calc(50% + 5px);box-shadow:0 0 0 2px white}
</style>
<script src="<?= BASE_URL ?>/assets/navigation.js?v=4"></script>
