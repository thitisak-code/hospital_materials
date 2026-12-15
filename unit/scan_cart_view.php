<?php
require_once __DIR__.'/../includes/request_security.php';
$flash=getFlash();
?>
<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>สแกนเบิกใช้ในหน่วย</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"><link href="<?= BASE_URL ?>/assets/app.css" rel="stylesheet">
<style>body{background:#f4f7f6}.scan-layout{display:grid;grid-template-columns:1fr 1.5fr;gap:24px}.panel{background:white;border-radius:16px;padding:24px}#reader{max-width:440px}input[type=number]{width:90px}@media(max-width:800px){.scan-layout{grid-template-columns:1fr}}</style></head><body>
<?php require __DIR__.'/../includes/navigation.php'; ?>
<main class="container py-4"><h1 class="h3">สแกนเบิกใช้ในหน่วย · <?= h($current_unit['unit_name']) ?></h1><p>สแกนต่อเนื่องเพื่อเพิ่มตะกร้า สแกนซ้ำเพิ่มจำนวน สต็อกจะตัดเมื่อยืนยันเท่านั้น</p>
<div id="notice" class="alert alert-info" role="status" aria-live="polite">พร้อมสแกน</div>
<div class="scan-layout"><section class="panel"><h2 class="h5">สแกน / กรอกรหัส</h2>
<form id="scanForm"><label for="code" class="form-label">บาร์โค้ด รหัสพัสดุ หรือ QR เดิม</label><div class="input-group"><input id="code" class="form-control" autocomplete="off" autofocus required><button class="btn btn-success">เพิ่ม</button></div></form>
<button id="camera" class="btn btn-outline-success mt-3" type="button">เปิดกล้อง</button><button id="stopCamera" class="btn btn-outline-secondary mt-3" type="button">ปิดกล้อง</button><div id="reader" class="mt-3"></div>
<p class="small text-muted mt-3">ยก QR ออกจากกล้องก่อนสแกนชิ้นเดิมอีกครั้ง เครื่องสแกน USB ใช้ปุ่ม Enter ได้</p>
<a href="dashboard.php?unit_id=<?= $current_unit_id ?>#requisitions_tab">ขอรับวัสดุจากคลังกลาง</a><hr><a href="usage_history.php?unit_id=<?= $current_unit_id ?>">ประวัติเบิกใช้ / คืน / ยกเลิก</a></section>
<section class="panel"><h2 class="h5">ตะกร้าเบิกใช้ <span id="count">0</span> รายการ</h2><div class="table-responsive"><table class="table"><thead><tr><th>วัสดุ / ล็อต / หมดอายุ</th><th>จำนวน</th><th>คงเหลือ</th><th></th></tr></thead><tbody id="cart"></tbody></table></div>
<form id="confirmForm"><label class="form-label" for="usedBy">ผู้ใช้จริง / ผู้เบิกใช้แทน</label><input id="usedBy" class="form-control mb-3" maxlength="150" value="<?= h($_SESSION['full_name']??'') ?>" required>
<label class="form-label" for="tags">แท็กจัดกลุ่ม (คั่นด้วยเครื่องหมายจุลภาค)</label><input id="tags" class="form-control mb-3" maxlength="255" placeholder="เช่น เวรเช้า, ห้องทำแผล">
<label class="form-label" for="purpose">วัตถุประสงค์ / หมายเหตุ</label><textarea id="purpose" class="form-control mb-3" maxlength="3000"></textarea>
<p class="small text-muted">ผู้บันทึก: <?= h($_SESSION['full_name']??'') ?></p><button id="confirm" class="btn btn-success w-100" disabled>ยืนยันเบิกใช้ทั้งตะกร้า</button></form></section></div></main>
<script>window.scanConfig=<?= json_encode(['unit'=>$current_unit_id,'csrf'=>formToken(),'key'=>bin2hex(random_bytes(24))],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script><script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script><script src="<?= BASE_URL ?>/assets/scan-cart.js"></script></body></html>
