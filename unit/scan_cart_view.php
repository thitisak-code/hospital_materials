<?php
if (!isset($current_unit_id,$current_unit)) {http_response_code(404);exit;}
require_once __DIR__.'/../includes/request_security.php';
?>
<!doctype html><html lang="th"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>สแกนเบิกใช้พัสดุ · <?= h($current_unit['unit_name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/app.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/usage-cart.css?v=1" rel="stylesheet">
<style>
.scan-layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:18px;align-items:start}
.scan-panel,#quantityDialog{background:white;border:1px solid #dce5eb;border-radius:14px;padding:clamp(15px,2vw,24px);min-width:0;color:#183348}
.scan-panel h2,#quantityDialog h2{font-size:1.15rem;font-weight:700}
.scan-panel{box-shadow:0 6px 22px #10394f0a}
#viewfinder{position:relative;overflow:hidden;background:radial-gradient(circle,#214858,#0b1f30);border-radius:18px;margin-top:14px;aspect-ratio:5/4;max-height:44svh;isolation:isolate}
#reader{width:100%;position:absolute!important;top:50%;transform:translateY(-50%)}
#reader video{display:block;width:100%;height:auto}
#viewfinder.live{aspect-ratio:var(--camera-ratio,4/3);max-height:52svh}
#cameraFeedback{font-size:.92rem;color:#086859;overflow-wrap:anywhere}
.aim{position:absolute;inset:15% 10%;pointer-events:none;border-radius:16px;box-shadow:0 0 0 80vmax #04162377;display:grid;place-items:center;color:white}
.aim:before{content:"";position:absolute;inset:0;border:4px solid #69ffda;border-radius:inherit}
.aim:before{mask:linear-gradient(black 0 0) center/100% 100%,linear-gradient(black 0 0) center/calc(100% - 60px) 100% no-repeat,linear-gradient(black 0 0) center/100% calc(100% - 60px) no-repeat;mask-composite:subtract,add}
.live .aim:after{content:"";width:90%;height:2px;background:#64ffdb;box-shadow:0 0 10px #3fffd1}
.live #cameraState{position:absolute;top:105%;font-size:.85rem;text-shadow:0 1px 3px black}
.scan-dock{display:none}
@media screen and (max-width:1259.98px){
html{--scan-clearance:calc(112px + env(safe-area-inset-bottom, 0px));scroll-padding-bottom:var(--scan-clearance)}
#scanMain{padding-bottom:var(--scan-clearance)!important}
.scan-dock{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;bottom:0;left:0;right:0;background:white;box-shadow:0 -4px 20px #123c501c;z-index:1040;padding:7px 0 calc(6px + env(safe-area-inset-bottom));border-radius:20px 20px 0 0}
.scan-dock>*{position:relative;display:grid;justify-items:center;align-content:center;gap:3px;background:none;border:0;color:#365567;text-decoration:none;font-size:.8rem;padding:0;min-height:50px}
.scan-dock svg{width:23px;height:23px}
#jumpScan{color:#086859;font-weight:700}
#jumpScan svg{margin-top:-23px;background:#08786b;color:white;border:4px solid white;border-radius:50%;width:54px;height:54px;padding:10px;box-shadow:0 4px 10px #08786b38}
#scanBadge{position:absolute;top:-4px;left:55%;color:white;background:#b62949;border-radius:12px;padding:0 6px;font-size:12px}
#scanBasket,#viewfinder{scroll-margin-top:90px}
}
.scan-panel .btn-success,#quantityDialog .btn-success{background:#10665e;border-color:#10665e}
#quantityDialog{width:min(410px,94vw);max-height:92dvh;overflow:auto;box-shadow:0 12px 48px #18334822}
#quantityDialog::backdrop{background:#0e273c88}
#quantityDialog h2{overflow-wrap:anywhere;margin:6px 0}
.scan-meta{font-size:.9rem;color:#52697b;overflow-wrap:anywhere}
.stepper{display:grid;grid-template-columns:52px 1fr 52px;gap:8px;margin:8px 0}
.stepper>*{height:52px;text-align:center;font-size:1.45rem;font-weight:600}
@media(max-width:900px){.scan-layout{grid-template-columns:1fr}}</style><link rel="stylesheet" href="<?= BASE_URL ?>/assets/shell.css?v=1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/surfaces.css?v=1">
<link rel="stylesheet" href="../assets/typography.css?v=1">
<link rel="stylesheet" href="../assets/print-thai.css?v=2">
</head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main id="scanMain" class="container py-4">
<h1 class="h4">สแกนเบิกใช้พัสดุ · <?= h($current_unit['unit_name']) ?></h1>
<p class="text-muted">สแกนรหัส ระบุจำนวน แล้วกดตกลง ระบบจะตัดสต็อกเมื่อยืนยันเบิกใช้ทั้งตะกร้าเท่านั้น</p>
<div id="notice" class="alert alert-info py-2" role="status" aria-live="polite">พร้อมสแกน</div>
<div class="scan-layout">
<section class="scan-panel">
<h2>สแกน QR หรือบาร์โค้ด</h2>
<div id="viewfinder"><div id="reader"></div><div class="aim"><span id="cameraState" role="status">กล้องปิดอยู่</span></div></div>
<div id="cameraFeedback" class="mt-2" role="status">ให้เห็น QR ครบทั้งสี่มุมและขอบสีขาว</div>
<div id="photoReader" style="position:fixed;left:-2000px;width:1024px;visibility:hidden" aria-hidden="true"></div>
<div class="d-flex gap-2 my-3">
<button id="camera" class="btn btn-success flex-grow-1" type="button">เปิดกล้องสแกน</button>
<button id="stopCamera" class="btn btn-outline-secondary" type="button" hidden>ปิดกล้อง</button>
<button id="choosePhoto" class="btn btn-outline-success flex-grow-1" type="button">อ่านจากรูป</button>
<input id="scanPhoto" type="file" accept="image/*" hidden>
</div>
<form id="scanForm"><label for="code" class="form-label">กรอกรหัสหรือใช้เครื่องสแกน</label>
<div class="input-group"><input id="code" class="form-control" autocomplete="off" required>
<button class="btn btn-outline-success">ค้นหา</button></div></form>
<p class="small text-muted mt-2">หากต้องการสแกนรหัสเดิมอีกครั้ง ให้นำรหัสออกจากกล้องก่อน</p>
<hr>
<a class="link-success" href="dashboard.php?unit_id=<?= $current_unit_id ?>#materialsSection">เลือกพัสดุจากทะเบียน</a><br>
<a class="link-success" href="usage_history.php?unit_id=<?= $current_unit_id ?>">ประวัติเบิกใช้ / คืน / ยกเลิก</a><br>
<a class="link-success" href="dashboard.php?unit_id=<?= $current_unit_id ?>#requisitions_tab">ขอเบิกพัสดุจากคลังกลาง</a>
</section>
<section class="scan-panel" id="scanBasket">
<h2>ตะกร้าเบิกใช้ <span id="count">0</span> รายการ</h2>
<?php require __DIR__.'/usage_cart.php'; ?></section></div></main>
<nav class="scan-dock" aria-label="เมนูเบิกใช้">
<a href="dashboard.php?unit_id=<?= $current_unit_id ?>#materialsSection"><?= uiIcon('box') ?>ทะเบียน</a>
<a href="#scanBasket"><?= uiIcon('refill') ?><span id="scanBadge" hidden></span>ตะกร้า</a>
<button type="button" id="jumpScan" aria-current="page"><?= uiIcon('qr') ?>สแกน</button>
<a href="dashboard.php?unit_id=<?= $current_unit_id ?>#requisitions_tab"><?= uiIcon('cart') ?>ใบขอเบิก</a>
<button type="button" id="scanMenu" aria-controls="hmMenu"><?= uiIcon('menu') ?>เมนู</button>
</nav>
<dialog id="quantityDialog" aria-labelledby="scanMaterial">
<form id="quantityForm">
<div class="scan-meta"><?= h($current_unit['unit_name']) ?></div>
<h2 id="scanMaterial"></h2>
<div class="scan-meta" id="scanLot"></div>
<p id="available" class="mt-2"></p>
<label for="amount" class="fw-semibold">จำนวนที่ต้องการเพิ่ม</label>
<div class="stepper">
<button class="btn btn-outline-secondary" id="minus" type="button" aria-label="ลดจำนวน">−</button>
<input class="form-control" type="number" inputmode="numeric" id="amount" min="1" step="1" required autofocus>
<button class="btn btn-outline-secondary" id="plus" type="button" aria-label="เพิ่มจำนวน">+</button>
</div>
<p id="afterAdd" role="status" class="small"></p>
<div class="d-flex gap-2">
<button id="discard" type="button" class="btn btn-outline-secondary">ยกเลิก</button>
<button id="accept" type="submit" class="btn btn-success flex-grow-1 py-2">ตกลง · เพิ่มลงตะกร้า</button>
</div>
</form></dialog>
<script defer src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
