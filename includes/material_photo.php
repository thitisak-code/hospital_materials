<?php
function preparePhoto(array $file): ?string {
    if (($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
    if ($file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size']>2097152)
        throw new DomainException('อัปโหลดรูปไม่สำเร็จ กรุณาใช้ไฟล์ไม่เกิน 2 MB');
    return encodeMaterialPhoto($file['tmp_name']);
}

function encodeMaterialPhoto(string $path): string {
    $info=@getimagesize($path);
    if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)
        || $info[0]*$info[1]>16000000 || max($info[0],$info[1])>8192)
        throw new DomainException('เลือกภาพ JPG, PNG หรือ WebP ไม่เกิน 16 ล้านพิกเซล');
    if (!function_exists('imagecreatefromstring')) throw new DomainException('ต้องเปิดส่วนเสริม GD เพื่อเพิ่มรูป');
    $src=@imagecreatefromstring(file_get_contents($path));
    if (!$src) throw new DomainException('เปิดรูปภาพไม่ได้ กรุณาเลือกไฟล์ใหม่');
    $scale=min(1,960/max($info[0],$info[1]));
    $w=max(1,(int)round($info[0]*$scale));
    $h=max(1,(int)round($info[1]*$scale));
    $dst=imagecreatetruecolor($w,$h);
    imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));
    imagecopyresampled($dst,$src,0,0,0,0,$w,$h,$info[0],$info[1]);
    ob_start();
    imagejpeg($dst,null,85);
    $bytes=ob_get_clean();
    if (!$bytes) throw new DomainException('แปลงรูปภาพไม่สำเร็จ');
    return $bytes;
}

function savePhoto(PDO $db,int $id,?string $bytes,bool $remove=false): void {
    if ($bytes!==null) {
        $db->prepare('INSERT INTO material_photos(material_id,photo) VALUES(?,?)
            ON DUPLICATE KEY UPDATE photo=VALUES(photo)')->execute([$id,$bytes]);
    } elseif ($remove) {
        $db->prepare('DELETE FROM material_photos WHERE material_id=?')->execute([$id]);
    }
}

function photoField(bool $edit): void { ?>
    <div class="col-12">
        <input type="hidden" name="csrf" value="<?= h(formToken()) ?>">
        <label class="form-label fw-semibold" for="<?= $edit?'edit':'add' ?>Photo">รูปพัสดุ <small class="text-muted">ไม่บังคับ · แสดงในระบบเท่านั้น</small></label>
        <div class="d-flex gap-3 align-items-center">
            <img hidden class="material-photo rounded border" alt="ตัวอย่างรูปพัสดุ" width="76" height="76" style="object-fit:contain">
            <div class="flex-grow-1" style="min-width:0">
                <input id="<?= $edit?'edit':'add' ?>Photo" class="form-control" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                <small class="text-muted">JPG, PNG หรือ WebP ไม่เกิน 2 MB</small>
                <?php if ($edit): ?><label hidden class="ms-2"><input type="checkbox" name="remove_photo" value="1"> ลบรูปเดิม</label><?php endif ?>
            </div>
        </div>
    </div>
<?php }

function photoThumb(array $item): void {
    if (empty($item['has_photo'])) return;
    $url=BASE_URL.'/material_photo.php?id='.(int)$item['material_id']; ?>
    <a class="material-photo float-start me-2" href="<?= h($url) ?>" target="_blank" rel="noopener">
        <img loading="lazy" class="rounded border bg-white" width="48" height="48" style="object-fit:contain" src="<?= h($url) ?>" alt="ดูรูป <?= h($item['material_name']) ?>">
    </a>
<?php }

function markMaterialPhotos(PDO $db,array &$materials): void {
    $photos=array_flip($db->query('SELECT material_id FROM material_photos')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($materials as $index=>$material) {
        $materials[$index]['has_photo']=isset($photos[$material['material_id']]);
    }
}
