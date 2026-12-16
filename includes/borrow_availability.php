<?php
const BORROW_UNAVAILABLE = 'ระบบยืม–คืนหยุดชั่วคราว เพราะฐานข้อมูลอ่านตาราง item_borrows ไม่ได้ กรุณาแจ้งผู้ดูแลระบบ';

function borrowAvailable(PDO $db): bool {
    try {
        // Metadata alone can still list a table with an unreadable InnoDB tablespace.
        $db->query('SELECT borrow_id FROM item_borrows LIMIT 1')->closeCursor();
        return true;
    } catch (PDOException $e) {
        if (!in_array((int)($e->errorInfo[1] ?? 0), [1146, 1812, 1932], true)) {
            throw $e;
        }
        error_log('item_borrows unavailable: '.$e->getMessage());
        return false;
    }
}
