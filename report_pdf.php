<?php
/**
 * ออกเอกสารรายงานราชการด้วย mPDF
 * ระบบจัดการวัสดุ
 */
ini_set('display_errors', '0');
if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('PDF-PHP: รายงานต้องใช้ PHP 8.0 ขึ้นไป');
}
$pdfStage = 'CONFIG';
try {
require_once __DIR__ . '/config.php';

checkAuth();
$pdfStage = 'DATA';

$type   = $_GET['type'] ?? 'inventory'; // 'inventory', 'unit', 'borrows', 'requisition'
if ($type === 'borrows') {
    require_once __DIR__.'/includes/borrow_availability.php';
    if (!borrowAvailable($pdo)) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit(BORROW_UNAVAILABLE);
    }
}
$unit_id = isset($_GET['unit_id']) ? (int)$_GET['unit_id'] : (int)($_SESSION['unit_id'] ?? 1);
$req_id  = isset($_GET['req_id']) ? (int)$_GET['req_id'] : 0;

require_once __DIR__.'/includes/thai_pdf.php';
require_once __DIR__.'/includes/report_filter.php';
require_once __DIR__.'/includes/document_settings.php';
$doc=documentProfile($type);
$doc_number=h(($doc['prefix']!=='' ? $doc['prefix'].'/' : '').'....................');
$partial=false;

// วันที่ปัจจุบันภาษาไทย
$todayThai = thaiDate(date('Y-m-d H:i:s'), false);
$printTimeThai = thaiDate(date('Y-m-d H:i:s'), true);



$stylesheet = '
<style>
    body {
        font-family: hmsarabun;
        font-size: 16pt;
        color: #000000;
        line-height: 1.08;
    }
    .memo-header {
        text-align: center;
        font-weight: bold;
        font-size: 26pt;
        margin-bottom: 5px;
    }
    .memo-meta {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 5px;
        border-bottom: 1px solid #000;
        padding-bottom: 8px;
    }
    .memo-meta td {
        padding: 1px 0;
        vertical-align: top;
        font-size: 16pt;
    }
    .table-data {
        width: 100%;
        border-collapse: collapse;
        margin-top: 8px;
        margin-bottom: 6px;
    }
    .table-data th, .table-data td {
        border: 1px solid #333333;
        padding: 3px 4px;
        font-size: 14pt;
        line-height: 1.05;
    }
    .table-data th {
        background-color: #f2f2f2;
        font-weight: bold;
        text-align: center;
    }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .fw-bold { font-weight: bold; }
    .signature-container {
        width: 100%;
        margin-top: 12px;
        page-break-inside: avoid;
    }
    .signature-box {
        text-align: center;
        width: 48%;
        font-size: 15pt;
        line-height: 1.12;
    }
</style>
';

$html = '';

// -------------------------------------------------------------
// แบบที่ 1: รายงานคลังพัสดุและเวชภัณฑ์กลาง (Central Inventory)
// -------------------------------------------------------------
if ($type === 'inventory') {
    $materials = $pdo->query("
        SELECT m.*, COALESCE(us.quantity, 0) AS central_stock
        FROM materials m
        LEFT JOIN unit_stocks us ON m.material_id = us.material_id AND us.unit_id = 1
        ORDER BY m.material_id ASC
    ")->fetchAll();
    $materials = filterReportRows($materials, $type, $partial);

    $total_qty = 0;
    foreach ($materials as $m) $total_qty += (int)$m['central_stock'];


    $html = '
    <div class="memo-header">บันทึกข้อความ</div>
    <table class="memo-meta">
        <tr>
            <td colspan="2"><strong>ส่วนราชการ:</strong> ' . h($doc['sender']) . '</td></tr>
        <tr><td style="width:50%"><strong>ที่:</strong> ' . $doc_number . '</td><td><strong>วันที่:</strong> ' . $todayThai . '</td></tr>
        <tr><td colspan="2"><strong>เรื่อง:</strong> รายงานสรุปสถานะพัสดุและเวชภัณฑ์คงคลังกลาง</td>
        </tr>
        <tr>
            <td colspan="2"><strong>เรียน:</strong> ' . h($doc['recipient']) . '</td>
        </tr>
    </table>

    <p style="text-indent: 2.5cm; margin-bottom: 8px;">
        ด้วย ' . h($doc['office']) . ' ได้ดำเนินการตรวจนับยอดคงคลังวัสดุและเวชภัณฑ์กลาง ' . h($doc['hospital']) . ' ประจำงวด มีรายละเอียดพัสดุคงคลังดังตารางต่อไปนี้
    </p>

    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 7%;">ลำดับ</th>
                <th style="width: 13%;">รหัสพัสดุ</th>
                <th style="width: 36%;">รายการพัสดุ / เวชภัณฑ์</th>
                <th style="width: 18%;">หมวดหมู่</th>
                <th style="width: 12%;">หน่วยนับ</th>
                <th style="width: 14%;">ยอดคงคลัง</th>
            </tr>
        </thead>
        <tbody>';

    $i = 1;
    foreach ($materials as $item) {
        $stock = (int)$item['central_stock'];
        $min = (int)$item['min_stock'];
        $is_low = $stock <= $min ? ' style="color: #b91c1c; font-weight: bold;"' : '';

        $html .= '
            <tr>
                <td class="text-center">' . $i++ . '</td>
                <td class="text-center">' . h($item['material_code']) . '</td>
                <td>' . h($item['material_name']) . '</td>
                <td>' . h($item['category']) . '</td>
                <td class="text-center">' . h($item['unit_unit']) . '</td>
                <td class="text-right"' . $is_low . '>' . number_format($stock) . '</td>
            </tr>';
    }

    $html .= '
            <tr style="background-color: #f8f8f8; font-weight: bold;">
                <td colspan="5" class="text-center">รวมจำนวนพัสดุคงคลังทั้งสิ้น (' . count($materials) . ' รายการ)</td>
                <td class="text-right">' . number_format($total_qty) . '</td>
            </tr>
        </tbody>
    </table>

    <table class="signature-container">
        <tr>
            <td class="signature-box">
                ลงชื่อ..............................................................<br>
                ( ' . h($_SESSION['full_name']) . ' )<br>
                ตำแหน่ง เจ้าพนักงานพัสดุชำนาญงาน<br>
                วันที่ ' . $todayThai . '
            </td>
            <td class="signature-box">
                [ &nbsp; ] ทราบ / เห็นชอบ<br><br>
                ลงชื่อ..............................................................<br>
                ( ' . h($doc['signer_name']) . ' )<br>
                ' . h($doc['signer']) . '<br>
                วันที่ ......../......../..............
            </td>
        </tr>
    </table>';
}

// -------------------------------------------------------------
// แบบที่ 2: รายงานพัสดุประจำห้องหน่วยงาน (Unit Room Inventory)
// -------------------------------------------------------------
elseif ($type === 'unit') {
    $unit_stmt = $pdo->prepare("SELECT * FROM units WHERE unit_id = ?");
    $unit_stmt->execute([$unit_id]);
    $unit = $unit_stmt->fetch();

    $materials = $pdo->prepare("
        SELECT m.*, COALESCE(us.quantity, 0) AS unit_stock
        FROM materials m
        LEFT JOIN unit_stocks us ON m.material_id = us.material_id AND us.unit_id = ?
        ORDER BY m.material_id ASC
    ");
    $materials->execute([$unit_id]);
    $items = $materials->fetchAll();
    $items = filterReportRows($items, $type, $partial);

    $total_qty = 0;
    foreach ($items as $item) $total_qty += (int)$item['unit_stock'];


    $html = '
    <div class="memo-header">บันทึกข้อความ</div>
    <table class="memo-meta">
        <tr>
            <td colspan="2"><strong>ส่วนราชการ:</strong> ' . h($unit['unit_name']) . ' ' . h($doc['hospital']) . '</td></tr>
        <tr><td style="width:50%"><strong>ที่:</strong> ' . $doc_number . '</td><td><strong>วันที่:</strong> ' . $todayThai . '</td></tr>
        <tr><td colspan="2"><strong>เรื่อง:</strong> รายงานสรุปยอดพัสดุและเวชภัณฑ์ประจำห้องหน่วยงาน</td>
        </tr>
        <tr>
            <td colspan="2"><strong>เรียน:</strong> ' . h($doc['recipient']) . '</td>
        </tr>
    </table>

    <p style="text-indent: 2.5cm; margin-bottom: 8px;">
        หน่วยงาน <strong>' . h($unit['unit_name']) . ' (' . h($unit['unit_code']) . ')</strong> ได้จัดทำสรุปยอดการถือครองและคงคลังพัสดุ/เวชภัณฑ์ประจำห้องหน่วยงาน มีรายละเอียดดังนี้
    </p>

    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 7%;">ลำดับ</th>
                <th style="width: 16%;">รหัสพัสดุ</th>
                <th style="width: 37%;">ชื่อพัสดุ / เวชภัณฑ์</th>
                <th style="width: 14%;">เกณฑ์ขั้นต่ำ</th>
                <th style="width: 12%;">หน่วยนับ</th>
                <th style="width: 14%;">ยอดคงคลัง</th>
            </tr>
        </thead>
        <tbody>';

    $i = 1;
    foreach ($items as $item) {
        $qty = (int)$item['unit_stock'];
        $min = (int)$item['min_stock'];
        $is_low = $qty <= $min ? ' style="color: #dc2626; font-weight: bold;"' : '';

        $html .= '
            <tr>
                <td class="text-center">' . $i++ . '</td>
                <td class="text-center">' . h($item['material_code']) . '</td>
                <td>' . h($item['material_name']) . '</td>
                <td class="text-center">' . number_format($min) . '</td>
                <td class="text-center">' . h($item['unit_unit']) . '</td>
                <td class="text-right"' . $is_low . '>' . number_format($qty) . '</td>
            </tr>';
    }

    $html .= '
            <tr style="background-color: #f8f8f8; font-weight: bold;">
                <td colspan="5" class="text-center">รวมจำนวนพัสดุคงคลังในหน่วยงาน (' . count($items) . ' รายการ)</td>
                <td class="text-right">' . number_format($total_qty) . '</td>
            </tr>
        </tbody>
    </table>

    <table class="signature-container">
        <tr>
            <td class="signature-box">
                ลงชื่อ..............................................................<br>
                ( ' . h($_SESSION['full_name']) . ' )<br>
                ตำแหน่ง ผู้รับผิดชอบพัสดุประจำหน่วยงาน<br>
                วันที่ ' . $todayThai . '
            </td>
            <td class="signature-box">
                ลงชื่อ..............................................................<br>
                (.......................................................)<br>
                ตำแหน่ง หัวหน้ากลุ่มงาน/หัวหน้าหน่วยงาน<br>
                วันที่ ......../......../..............
            </td>
        </tr>
    </table>';
}

// -------------------------------------------------------------
// แบบที่ 3: ใบขอเบิกพัสดุหลายรายการ (Multi-item Requisition Slip)
// -------------------------------------------------------------
elseif ($type === 'requisition') {
    $req_stmt = $pdo->prepare("
        SELECT r.*, u.unit_name, u.unit_code, u.location, usr.full_name AS requester_name,
               u_app.full_name AS approver_name
        FROM requisitions r
        JOIN units u ON r.unit_id = u.unit_id
        JOIN users usr ON r.user_id = usr.user_id
        LEFT JOIN users u_app ON r.approved_by = u_app.user_id
        WHERE r.requisition_id = ?
    ");
    $req_stmt->execute([$req_id]);
    $req = $req_stmt->fetch();

    if (!$req) {
        die("ไม่พบข้อมูลใบขอเบิกพัสดุ");
    }

    $items_stmt = $pdo->prepare("
        SELECT ri.*, m.material_code, m.material_name, m.unit_unit, m.category
        FROM requisition_items ri
        JOIN materials m ON ri.material_id = m.material_id
        WHERE ri.requisition_id = ?
    ");
    $items_stmt->execute([$req_id]);
    $req_items = $items_stmt->fetchAll();

    $status_text = 'รออนุมัติ / ยังไม่จ่ายของ';
    if ($req['status'] === 'completed' || $req['status'] === 'approved') {
        $status_text = 'อนุมัติจ่ายและรับของเรียบร้อยแล้ว';
    } elseif ($req['status'] === 'rejected') {
        $status_text = 'ไม่อนุมัติคำขอ';
    }

    $html = '
    <table style="width: 100%; margin-bottom: 5px;">
        <tr>
            <td style="width: 75%; vertical-align: top;">
                <div style="font-size: 24pt; font-weight: bold; line-height: 1.1;">ใบขอเบิกพัสดุและเวชภัณฑ์</div>
                <div style="font-size: 17pt; font-weight: bold; color: #004d40;">' . h($doc['hospital']) . '</div>
                <div style="font-size: 14pt; color: #555;">เลขที่ใบเบิก: <strong>' . h($req['requisition_no']) . '</strong></div>
            </td>
            <td style="width: 25%; text-align: right; vertical-align: middle;">
                <barcode code="' . h($req['requisition_no']) . '" type="QR" class="barcode" size="1.2" error="M" disableborder="1" />
                <div style="font-size: 11pt; text-align: center; color: #666;">สแกนเพื่อจ่ายของ</div>
            </td>
        </tr>
    </table>

    <table class="memo-meta" style="margin-top: 5px;">
        ' . ($doc['recipient']!=='' ? '<tr><td colspan="2"><strong>เรียน:</strong> '.h($doc['recipient']).'</td></tr>' : '') . '
        <tr>
            <td style="width: 50%;"><strong>หน่วยงานที่ขอเบิก:</strong> ' . h($req['unit_name']) . ' (' . h($req['unit_code']) . ')</td>
            <td style="width: 50%;"><strong>วันที่ขอเบิก:</strong> ' . thaiDate($req['request_date'], true) . '</td>
        </tr>
        <tr>
            <td><strong>สถานที่รับส่ง:</strong> ' . h($req['location'] ?? 'คลังกลาง') . '</td>
            <td><strong>สถานะใบเบิก:</strong> ' . $status_text . '</td>
        </tr>
        <tr>
            <td colspan="2"><strong>หมายเหตุ / วัตถุประสงค์:</strong> ' . h($req['note'] ?? '-') . '</td>
        </tr>
    </table>

    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 7%;">ลำดับ</th>
                <th style="width: 18%;">รหัสพัสดุ</th>
                <th style="width: 39%;">รายการพัสดุ / เวชภัณฑ์</th>
                <th style="width: 15%;">จำนวนขอเบิก</th>
                <th style="width: 10%;">หน่วยนับ</th>
                <th style="width: 10%;">จำนวนจ่าย</th>
            </tr>
        </thead>
        <tbody>';

    $i = 1;
    $total_requested = 0;
    $total_approved = 0;

    foreach ($req_items as $item) {
        $total_requested += (int)$item['quantity_requested'];
        $total_approved  += (int)$item['quantity_approved'];

        $html .= '
            <tr>
                <td class="text-center">' . $i++ . '</td>
                <td class="text-center">' . h($item['material_code']) . '</td>
                <td>' . h($item['material_name']) . '</td>
                <td class="text-center fw-bold">' . number_format($item['quantity_requested']) . '</td>
                <td class="text-center">' . h($item['unit_unit']) . '</td>
                <td class="text-center fw-bold">' . ($item['quantity_approved'] > 0 ? number_format($item['quantity_approved']) : '-') . '</td>
            </tr>';
    }

    $html .= '
            <tr style="background-color: #f8f8f8; font-weight: bold;">
                <td colspan="3" class="text-center">รวมจำนวนพัสดุทั้งสิ้น (' . count($req_items) . ' รายการ)</td>
                <td class="text-center">' . number_format($total_requested) . '</td>
                <td></td>
                <td class="text-center">' . ($total_approved > 0 ? number_format($total_approved) : '-') . '</td>
            </tr>
        </tbody>
    </table>

    <table class="signature-container" style="margin-top: 8px;">
        <tr>
            <td class="signature-box" style="width: 25%; font-size: 13pt;">
                (๑) ผู้ขอเบิก<br><br>
                ลงชื่อ...........................................<br>
                ( ' . h($req['requester_name']) . ' )<br>
                วันที่ ......../......../..............
            </td>
            <td class="signature-box" style="width: 25%; font-size: 13pt;">
                (๒) หัวหน้าหน่วยงาน<br><br>
                ลงชื่อ...........................................<br>
                (...........................................)<br>
                วันที่ ......../......../..............
            </td>
            <td class="signature-box" style="width: 25%; font-size: 13pt;">
                (๓) เจ้าหน้าที่คลังผู้จ่ายของ<br><br>
                ลงชื่อ...........................................<br>
                ( ' . h($req['approver_name'] ?? 'เจ้าหน้าที่คลังกลาง') . ' )<br>
                วันที่ ......../......../..............
            </td>
            <td class="signature-box" style="width: 25%; font-size: 13pt;">
                (๔) ผู้รับพัสดุ<br><br>
                ลงชื่อ...........................................<br>
                (...........................................)<br>
                วันที่ ......../......../..............
            </td>
        </tr>
    </table>';
}

// -------------------------------------------------------------
// แบบที่ 4: รายงานการยืม-คืนพัสดุระหว่างหน่วยงาน (Borrows Log)
// -------------------------------------------------------------
elseif ($type === 'borrows') {
    $borrows = $pdo->query("
        SELECT b.*, 
               m.material_code, m.material_name, m.unit_unit,
               u_b.unit_name AS borrower_name,
               u_l.unit_name AS lender_name
        FROM item_borrows b
        JOIN materials m ON b.material_id = m.material_id
        JOIN units u_b ON b.borrower_unit_id = u_b.unit_id
        JOIN units u_l ON b.lender_unit_id = u_l.unit_id
        ORDER BY b.borrow_id DESC
    ")->fetchAll();
    $borrows = filterReportRows($borrows, $type, $partial);


    $html = '
    <div class="memo-header">บันทึกข้อความ</div>
    <table class="memo-meta">
        <tr>
            <td colspan="2"><strong>ส่วนราชการ:</strong> ' . h($doc['sender']) . '</td></tr>
        <tr><td style="width:50%"><strong>ที่:</strong> ' . $doc_number . '</td><td><strong>วันที่:</strong> ' . $todayThai . '</td></tr>
        <tr><td colspan="2"><strong>เรื่อง:</strong> รายงานสรุปประวัติการยืม-คืนพัสดุและเวชภัณฑ์ระหว่างหน่วยงาน</td>
        </tr>
        <tr>
            <td colspan="2"><strong>เรียน:</strong> ' . h($doc['recipient']) . '</td>
        </tr>
    </table>

    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 8%;">รหัสยืม</th>
                <th style="width: 14%;">วันที่ยืม</th>
                <th style="width: 18%;">หน่วยขอยืม</th>
                <th style="width: 18%;">หน่วยให้ยืม</th>
                <th style="width: 24%;">รายการพัสดุ</th>
                <th style="width: 8%;">จำนวน</th>
                <th style="width: 10%;">สถานะ</th>
            </tr>
        </thead>
        <tbody>';

    foreach ($borrows as $b) {
        $status_thai = $b['status'];
        if ($b['status'] === 'pending')   $status_thai = 'รออนุมัติ';
        elseif ($b['status'] === 'approved') $status_thai = 'อนุมัติแล้ว';
        elseif ($b['status'] === 'returned') $status_thai = 'คืนแล้ว';
        elseif ($b['status'] === 'rejected') $status_thai = 'ไม่อนุมัติ';

        $html .= '
            <tr>
                <td class="text-center">#BR-' . str_pad($b['borrow_id'], 4, '0', STR_PAD_LEFT) . '</td>
                <td class="text-center">' . thaiDate($b['borrow_date'], false) . '</td>
                <td>' . h($b['borrower_name']) . '</td>
                <td>' . h($b['lender_name']) . '</td>
                <td>' . h($b['material_name']) . '</td>
                <td class="text-center">' . number_format($b['quantity']) . ' ' . h($b['unit_unit']) . '</td>
                <td class="text-center">' . $status_thai . '</td>
            </tr>';
    }

    $html .= '
        </tbody>
    </table>

    <table class="signature-container">
        <tr>
            <td class="signature-box">
                ลงชื่อ..............................................................<br>
                ( ' . h($_SESSION['full_name']) . ' )<br>
                ตำแหน่ง เจ้าหน้าที่งานพัสดุและคลังกลาง<br>
                วันที่ ' . $todayThai . '
            </td>
            <td class="signature-box">
                [ &nbsp; ] ทราบ<br><br>
                ลงชื่อ..............................................................<br>
                ( ' . h($doc['signer_name']) . ' )<br>
                ' . h($doc['signer']) . '<br>
                วันที่ ......../......../..............
            </td>
        </tr>
    </table>';
}
elseif ($type === 'valuation') {
    $val_sql = "
        SELECT 
            u.unit_id, u.unit_code, u.unit_name,
            COALESCE(SUM(us.quantity * m.unit_price), 0) AS current_inventory_value,
            COALESCE(in_sum.total_in_val, 0) AS period_in_value,
            COALESCE(out_sum.total_out_val, 0) AS period_out_value
        FROM units u
        LEFT JOIN unit_stocks us ON u.unit_id = us.unit_id
        LEFT JOIN materials m ON us.material_id = m.material_id
        LEFT JOIN (
            SELECT unit_id, SUM(total_price) AS total_in_val
            FROM stock_movements
            WHERE movement_type = 'in'
            GROUP BY unit_id
        ) in_sum ON u.unit_id = in_sum.unit_id
        LEFT JOIN (
            SELECT unit_id, SUM(total_price) AS total_out_val
            FROM stock_movements
            WHERE movement_type = 'out'
            GROUP BY unit_id
        ) out_sum ON u.unit_id = out_sum.unit_id
        GROUP BY u.unit_id
        ORDER BY u.unit_id ASC
    ";
    $valuation_reports = $pdo->query($val_sql)->fetchAll();
    $valuation_reports = filterReportRows($valuation_reports, $type, $partial);

    $tot_inv = 0; $tot_in = 0; $tot_out = 0;
    foreach ($valuation_reports as $vr) {
        $tot_inv += (float)$vr['current_inventory_value'];
        $tot_in  += (float)$vr['period_in_value'];
        $tot_out += (float)$vr['period_out_value'];
    }

    $html = '
    <div class="memo-header">บันทึกข้อความ</div>
    <table class="memo-meta">
        <tr>
            <td style="width: 50%;"><strong>ส่วนราชการ:</strong> ' . h($doc['sender']) . '</td>
            <td style="width: 50%;"><strong>วันที่:</strong> ' . $todayThai . '</td>
        </tr>
        <tr>
            <td colspan="2"><strong>เรื่อง:</strong> รายงานสรุปมูลค่าคงคลัง มูลค่ารวมรับ และมูลค่ารวมจ่ายของหน่วยเบิกย่อยและคลังใหญ่</td>
        </tr>
        <tr>
            <td colspan="2"><strong>เรียน:</strong> ' . h($doc['recipient']) . '</td>
        </tr>
    </table>

    <p style="text-indent: 2.5cm; margin-bottom: 8px;">
        ' . h($doc['office']) . ' ขอรายงานสรุปมูลค่าคงคลังปัจจุบัน มูลค่ารวมรับ และมูลค่ารวมจ่ายของคลังใหญ่และหน่วยเบิกย่อยทุกแผนก เพื่อใช้ในการบริหารจัดการพัสดุและควบคุมงบประมาณทางการแพทย์ ดังรายการต่อไปนี้
    </p>

    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 12%;">รหัสหน่วย</th>
                <th>หน่วยงาน / แผนกคลัง</th>
                <th style="width: 20%; text-align: right;">มูลค่าคงคลัง (บาท)</th>
                <th style="width: 20%; text-align: right;">มูลค่ารวมรับ (บาท)</th>
                <th style="width: 20%; text-align: right;">มูลค่ารวมจ่าย (บาท)</th>
            </tr>
        </thead>
        <tbody>';

    foreach ($valuation_reports as $vr) {
        $html .= '
            <tr>
                <td class="text-center">' . h($vr['unit_code']) . '</td>
                <td>' . h($vr['unit_name']) . ($vr['unit_id'] == 1 ? ' <strong>(คลังใหญ่)</strong>' : '') . '</td>
                <td style="text-align: right;">' . number_format($vr['current_inventory_value'], 2) . '</td>
                <td style="text-align: right;">' . number_format($vr['period_in_value'], 2) . '</td>
                <td style="text-align: right;">' . number_format($vr['period_out_value'], 2) . '</td>
            </tr>';
    }

    $html .= '
            <tr style="background-color: #f2f2f2; font-weight: bold;">
                <td colspan="2" class="text-center">มูลค่ารวมทั้งสิ้นทั้งโรงพยาบาล</td>
                <td style="text-align: right;">' . number_format($tot_inv, 2) . '</td>
                <td style="text-align: right;">' . number_format($tot_in, 2) . '</td>
                <td style="text-align: right;">' . number_format($tot_out, 2) . '</td>
            </tr>
        </tbody>
    </table>

    <table class="signature-container">
        <tr>
            <td class="signature-box">
                ลงชื่อ..............................................................<br>
                ( ' . h($_SESSION['full_name']) . ' )<br>
                ตำแหน่ง เจ้าหน้าที่งานพัสดุและคลังกลาง<br>
                วันที่ ' . $todayThai . '
            </td>
            <td class="signature-box">
                [ &nbsp; ] ทราบ<br><br>
                ลงชื่อ..............................................................<br>
                ( ' . h($doc['signer_name']) . ' )<br>
                ' . h($doc['signer']) . '<br>
                วันที่ ......../......../..............
            </td>
        </tr>
    </table>';
}

if ($partial) {
    $html=str_replace('<table class="table-data">','<div style="font-size:13pt">เฉพาะรายการที่เลือก</div><table class="table-data">',$html);
}
$pdfStage = 'VENDOR';
require_once __DIR__.'/vendor/autoload.php';
if (!class_exists(\Mpdf\Mpdf::class)) {
    throw new RuntimeException('mPDF unavailable');
}
$pdfStage = 'EXT';
foreach (['mbstring','gd'] as $extension) {
    if (!extension_loaded($extension)) throw new RuntimeException($extension);
}
$pdfStage = 'FONT';
foreach (['THSarabun.ttf','THSarabun Bold.ttf','THSarabun Italic.ttf','THSarabun BoldItalic.ttf'] as $font) {
    if (!is_readable(__DIR__.'/assets/fonts/'.$font)) throw new RuntimeException($font);
}
$pdfStage = 'INIT';
foreach (['InlinePropertyConverter', 'BorderMerger'] as $cssName) {
    $cssClass = 'Mpdf\\Css\\'.$cssName;
    if (class_exists($cssClass)) continue;
    $cssFile = __DIR__.'/vendor/mpdf/mpdf/src/Css/'.$cssName.'.php';
    if (!is_file($cssFile) || (@include_once $cssFile) === false) {
        throw new RuntimeException('CSS-UNREADABLE '.$cssName.'.php');
    }
    if (!class_exists($cssClass, false)) {
        throw new RuntimeException('CSS-INVALID '.$cssName.'.php');
    }
}
$mpdf = hospitalPdf($type==='borrows'?'A4-L':'A4');
$pdfStage = 'RENDER';
$mpdf->SetFooter(str_replace('|','｜',$doc['hospital']).' – หน้า {PAGENO}/{nbpg} – พิมพ์เมื่อ: ' . $printTimeThai);
$fullHtml = $stylesheet . $html;
$mpdf->WriteHTML($fullHtml);

$filename = "hospital_report_" . $type . "_" . date('Ymd_His') . ".pdf";
$mpdf->Output($filename, \Mpdf\Output\Destination::INLINE);
exit;
} catch (Throwable $error) {
    if ($error instanceof PDOException) $pdfStage = 'DB';
    if (stripos($error->getMessage(), 'temporary files directory') !== false) $pdfStage = 'TEMP';
    $reason = '';
    if (preg_match('/^CSS-(UNREADABLE|INVALID) (InlinePropertyConverter|BorderMerger)\.php$/D', $error->getMessage())) {
        $reason = ' '.$error->getMessage();
    } elseif (preg_match('/undefined function ([a-zA-Z0-9_\\\\]+)\(/i', $error->getMessage(), $match)) {
        $reason = ' FUNCTION '.$match[1];
    } elseif (preg_match('/failed opening required|class .* not found/i', $error->getMessage())) {
        $reason = ' MISSING-FILE';
    }
    $diagnostic = 'PDF-'.$pdfStage.$reason.' '.get_class($error).' '.basename($error->getFile()).':'.$error->getLine();
    if (function_exists('error_log')) error_log($diagnostic.' code='.$error->getCode());
    if (headers_sent()) exit;
    if (in_array($pdfStage, ['INIT','TEMP','FONT','EXT','VENDOR','RENDER'], true) && !empty($html)) {
        http_response_code(200);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        $printNonce = base64_encode(random_bytes(18));
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; font-src 'self'; script-src 'nonce-$printNonce'; base-uri 'none'");
        ?>
        <!doctype html><html lang="th"><meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>รายงานพัสดุ <?= date('Y-m-d') ?></title>
        <?= $stylesheet ?>
        <style>
        @font-face{font-family:hmsarabun;src:url("assets/fonts/THSarabun.ttf")}
        @font-face{font-family:hmsarabun;font-weight:bold;src:url("assets/fonts/THSarabun Bold.ttf")}
        @page{size:A4 <?= $type==='borrows'?'landscape':'portrait' ?>;margin:15mm}
        body{margin:0;font-family:hmsarabun,Tahoma,sans-serif}
        .table-data{table-layout:fixed;overflow-wrap:anywhere}
        tr,.signature-box{break-inside:avoid}
        aside{display:none}
        @media screen{
          body{background:#edf4f3}
          aside{display:block;background:#14494a;color:white;padding:16px;text-align:center;font:16px/1.6 Tahoma,sans-serif}
          button{background:white;color:#14494a;border:0;padding:10px 18px;border-radius:8px;font:inherit;cursor:pointer}
          main{max-width:<?= $type==='borrows'?'267':'180' ?>mm;margin:16px auto;background:white;padding:15mm}
        }
        </style>
        <body><aside><button id="printReport" type="button">พิมพ์ / บันทึกเป็น PDF</button>
        <div>เซิร์ฟเวอร์สร้าง PDF ไม่สำเร็จ ให้เลือก “บันทึกเป็น PDF” ในหน้าต่างพิมพ์</div>
        <small><?= h(($_SESSION['role']??'')==='super_admin' ? $diagnostic : 'PDF-'.$pdfStage) ?></small></aside>
        <main><?= $html ?><footer><?= h($doc['hospital']) ?> · พิมพ์เมื่อ <?= h($printTimeThai) ?></footer></main>
        <script nonce="<?= $printNonce ?>">document.getElementById('printReport').onclick=async()=>{await document.fonts.ready;window.print()};</script>
        </body></html>
        <?php
        exit;
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    $tips = [
        'CONFIG'=>'ตรวจสอบไฟล์ตั้งค่าระบบ',
        'DATA'=>'ตรวจสอบไฟล์ใน includes และการอ่านข้อมูลรายงาน',
        'DB'=>'ตรวจสอบตารางและคอลัมน์ฐานข้อมูลบนโฮสต์',
        'VENDOR'=>'ตรวจสอบว่าอัปโหลด vendor และไลบรารี mPDF ครบ',
        'EXT'=>'เปิดส่วนขยาย PHP mbstring และ gd',
        'FONT'=>'ตรวจสอบไฟล์ THSarabun ทั้ง 4 แบบใน assets/fonts',
        'TEMP'=>'ตรวจสอบสิทธิ์เขียนโฟลเดอร์ชั่วคราวของ PHP',
        'INIT'=>'ตรวจสอบการเริ่มทำงานของ mPDF และสิทธิ์เขียนแคช',
        'RENDER'=>'ลองเลือกรายการน้อยลงและตรวจสอบบันทึกข้อผิดพลาดของ PHP',
    ];
    exit('PDF-'.$pdfStage.': '.$tips[$pdfStage]);
}
