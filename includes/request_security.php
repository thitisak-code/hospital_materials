<?php
function formToken(): string {
    if (empty($_SESSION['form_token'])) $_SESSION['form_token']=bin2hex(random_bytes(32));
    return $_SESSION['form_token'];
}
function verifyFormToken(): void {
    if (!is_string($_POST['csrf']??null) || !hash_equals(formToken(),$_POST['csrf'])) throw new RuntimeException('คำขอหมดอายุ กรุณาโหลดหน้าใหม่');
}
