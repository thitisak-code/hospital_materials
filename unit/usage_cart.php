<?php if (!isset($current_unit_id)) exit; ?>
<form id="confirmForm" method="post" class="mt-3">
<p class="text-muted" id="emptyCart">ยังไม่มีพัสดุในตะกร้า</p>
<table id="cartTable" hidden><thead><tr><th>พัสดุ / ล็อต / หมดอายุ</th><th>จำนวน</th><th>คงเหลือ</th><th></th></tr></thead><tbody id="cart"></tbody></table>

<label class="form-label mt-3" for="usedBy">ผู้เบิกใช้ / ผู้เบิกแทน</label><input id="usedBy" class="form-control mb-3" maxlength="150" value="<?= h($_SESSION['full_name']??'') ?>" required>
<details class="mb-3"><summary>คำกำกับและหมายเหตุ (ถ้ามี)</summary>
<label class="form-label mt-2" for="tags">คำกำกับรายการ</label><input id="tags" class="form-control mb-3" maxlength="255" placeholder="เช่น เวรเช้า, ห้องทำแผล">
<label class="form-label" for="purpose">วัตถุประสงค์ / หมายเหตุ</label><textarea id="purpose" class="form-control mb-3" maxlength="3000"></textarea>
</details>
<p class="small text-muted">ผู้บันทึก <?= h($_SESSION['full_name']??'') ?></p>
<button id="confirm" class="btn btn-success w-100" disabled>ยืนยันการเบิกใช้</button></form>

<script>window.scanConfig=<?= json_encode(['today'=>date('Y-m-d'),'unit'=>$current_unit_id,'csrf'=>formToken(),'user'=>(int)$_SESSION['user_id'],'scope'=>substr(hash('sha256',formToken()),0,16),'key'=>bin2hex(random_bytes(24))],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script defer src="<?= BASE_URL ?>/assets/scan-cart.js?v=3"></script>
