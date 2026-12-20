<?php
/**
 * หน้าเข้าสู่ระบบ (Login)
 * ระบบจัดการวัสดุ โรงพยาบาลมหาสารคาม
 */
ini_set('display_errors', '0');
$loginStage = 'CONFIG';
try {
    require_once __DIR__ . '/config.php';
    $loginStage = 'SETTINGS';
    $loginHospital=getSetting('hospital_name','โรงพยาบาล');
    $loginLogo=getSetting('hospital_logo','assets/img/logo.svg') ?: 'assets/img/logo.svg';
    if (!preg_match('~^https?://~i',$loginLogo)) $loginLogo=BASE_URL.'/'.ltrim($loginLogo,'/');
} catch (Throwable $failure) {
    if (function_exists('error_log')) {
        error_log('LOGIN-'.$loginStage.' '.get_class($failure).' '.basename($failure->getFile()).':'.$failure->getLine());
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('ไม่สามารถเปิดหน้าเข้าสู่ระบบได้ กรุณาแจ้งผู้ดูแลระบบ (LOGIN-'.$loginStage.')');
}

// Decorative icons should not block access to the login form.
try {
    if (is_file(__DIR__.'/includes/ui_icons.php')) {
        require_once __DIR__.'/includes/ui_icons.php';
    }
} catch (Throwable $iconError) {
    if (function_exists('error_log')) error_log('LOGIN-ICONS: failed to load ui_icons.php');
}
if (!function_exists('uiIcon')) {
    function uiIcon(string $key): string {
        return $key === 'eye' ? 'ดู' : '';
    }
}

// Return only to the local material scanner, never to a supplied redirect URL.
$scanCode = is_string($_GET['scan_code'] ?? null) ? trim($_GET['scan_code']) : '';
$scanPath = $scanCode !== '' && mb_strlen($scanCode)<=100
    ? BASE_URL.'/unit/scan.php?code='.rawurlencode($scanCode) : null;

// หากเข้าสู่ระบบอยู่แล้ว ให้ Redirect ไปยังหน้า Dashboard ตามสิทธิ์
if (isset($_SESSION['user_id'])) {
    if ($scanPath) { header('Location: '.$scanPath); exit; }
    if ($_SESSION['role'] === 'super_admin') {
        header("Location: " . BASE_URL . "/admin/dashboard.php");
    } else {
        header("Location: " . BASE_URL . "/unit/dashboard.php");
    }
    exit;
}

$error_message = '';
$success_message = '';

if (isset($_GET['logged_out'])) {
    $success_message = 'ออกจากระบบเรียบร้อยแล้ว';
} elseif (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $error_message = 'กรุณาเข้าสู่ระบบก่อนเข้าใช้งาน';
}

// ตรวจสอบการส่งแบบฟอร์ม POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username    = trim($_POST['username'] ?? '');
    $password    = $_POST['password'] ?? '';
    $remember_me = isset($_POST['remember_me']);

    if (empty($username) || empty($password)) {
        $error_message = 'กรุณากรอกชื่อผู้ใช้งานและรหัสผ่านให้ครบถ้วน';
    } else {
        // ค้นหาผู้ใช้งานในฐานข้อมูล
        $stmt = $pdo->prepare("
            SELECT u.*, un.unit_name, un.unit_code 
            FROM users u 
            LEFT JOIN units un ON u.unit_id = un.unit_id 
            WHERE u.username = ? 
            LIMIT 1
        ");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // รหัสผ่านถูกต้อง บันทึกข้อมูลลงใน Session
            $_SESSION['user_id']   = (int)$user['user_id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['unit_id']   = $user['unit_id'] ? (int)$user['unit_id'] : null;
            $_SESSION['unit_name'] = $user['unit_name'] ?? 'ไม่มีสังกัด';
            $_SESSION['unit_code'] = $user['unit_code'] ?? '-';

            // ระบบจำการเข้าสู่ระบบ (Remember Me) ผ่าน Cookie 30 วัน
            if ($remember_me) {
                $token = bin2hex(random_bytes(32));
                // บันทึก Token ลงฐานข้อมูล
                $update_stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
                $update_stmt->execute([$token, $user['user_id']]);

                // ส่ง Cookie กลับไปยังเบราว์เซอร์
                setcookie(
                    'remember_token',
                    $token,
                    [
                        'expires'  => time() + (86400 * 30), // 30 วัน
                        'path'     => '/',
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]
                );
            } else {
                // หากไม่ได้เลือก Remember Me ให้ล้าง token เดิม (ถ้ามี)
                $update_stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE user_id = ?");
                $update_stmt->execute([$user['user_id']]);
                if (isset($_COOKIE['remember_token'])) {
                    setcookie('remember_token', '', time() - 3600, '/');
                }
            }

            // Redirect แยกสิทธิ์ทันที
            if ($scanPath) { header('Location: '.$scanPath); exit; }
            if ($user['role'] === 'super_admin') {
                header("Location: " . BASE_URL . "/admin/dashboard.php");
            } else {
                header("Location: " . BASE_URL . "/unit/dashboard.php");
            }
            exit;
        } else {
            $error_message = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ | <?= h($loginHospital) ?></title>
    <!-- Google Fonts: Sarabun & Prompt -->
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/login.css?v=1">
<link rel="stylesheet" href="assets/typography.css?v=1">
<link rel="stylesheet" href="assets/print-thai.css?v=2">
</head>
<body>
<?php renderLoadingScreen(); ?>
<main class="login-card">
    <section class="login-intro">
        <div class="login-brand"><img src="<?= h($loginLogo) ?>" width="52" height="52" alt=""><span><?= h($loginHospital) ?></span></div>
        <div class="login-copy">
            <div class="login-kicker">Hospital Materials</div>
            <h1>ระบบบริหารพัสดุ<br>และเวชภัณฑ์</h1>
            <p>สำหรับเจ้าหน้าที่คลังกลางและหน่วยงาน</p>
        </div>
        <div class="login-symbols" aria-hidden="true">
            <?= uiIcon('box') ?><span></span><?= uiIcon('qr') ?><span></span><?= uiIcon('hospital') ?>
        </div>
    </section>
    <section class="login-body">
        <h2>เข้าสู่ระบบ</h2>
        <p class="login-help"><?= $scanPath?'เข้าสู่ระบบเพื่อเบิกพัสดุจากรหัสที่สแกน':'ใช้บัญชีเจ้าหน้าที่ของโรงพยาบาล' ?></p>
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger d-flex align-items-center py-2 px-3 mb-3 border-0 rounded-3 shadow-sm" role="alert">
                <i class="fa-solid fa-circle-exclamation me-2 fa-lg text-danger"></i>
                <div class="small fw-semibold"><?= h($error_message) ?></div>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success d-flex align-items-center py-2 px-3 mb-3 border-0 rounded-3 shadow-sm" role="alert">
                <i class="fa-solid fa-circle-check me-2 fa-lg text-success"></i>
                <div class="small fw-semibold"><?= h($success_message) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <label for="username">ชื่อผู้ใช้งาน</label>
            <input name="username" id="username" class="form-control" autocomplete="username"
                required autofocus value="<?= h($_POST['username']??'') ?>" placeholder="ระบุชื่อผู้ใช้งาน">
            <label for="password">รหัสผ่าน</label>
            <div class="login-password">
                <input type="password" name="password" id="password" class="form-control" autocomplete="current-password" placeholder="ระบุรหัสผ่าน" required>
                <button type="button" id="togglePassword" aria-label="แสดงรหัสผ่าน" aria-pressed="false" title="แสดงรหัสผ่าน"><?= uiIcon('eye') ?></button>
            </div>
            <label class="remember"><input class="form-check-input" type="checkbox" name="remember_me" id="remember_me" checked> จดจำการเข้าสู่ระบบ 30 วัน</label>
            <button type="submit" class="login-submit">เข้าสู่ระบบ <span aria-hidden="true">→</span></button>
        </form>
        <?php if (in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)): ?>
        <details class="local-logins"><summary>บัญชีทดสอบสำหรับเครื่องนี้</summary>
        <!-- Quick Fill Helper for Testing -->
        <div class="test-accounts-box mt-3 text-secondary">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <strong class="text-dark small"><i class="fa-solid fa-key text-warning me-1"></i> บัญชีทดสอบระบบ:</strong>
                <span class="badge bg-light text-muted border">รหัสผ่าน: 123456</span>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-sm btn-outline-primary quick-fill-btn" onclick="fillLogin('admin', '123456')">
                    <i class="fa-solid fa-crown me-1 text-warning"></i> Super Admin (คลังกลาง)
                </button>
                <button type="button" class="btn btn-sm btn-outline-success quick-fill-btn" onclick="fillLogin('er_user', '123456')">
                    <i class="fa-solid fa-kit-medical me-1 text-danger"></i> ER (ฉุกเฉิน)
                </button>
                <button type="button" class="btn btn-sm btn-outline-info quick-fill-btn" onclick="fillLogin('or_user', '123456')">
                    <i class="fa-solid fa-scissors me-1 text-info"></i> OR (ห้องผ่าตัด)
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary quick-fill-btn" onclick="fillLogin('ward4_user', '123456')">
                    <i class="fa-solid fa-bed me-1 text-secondary"></i> Ward 4 (ผู้ป่วยใน)
                </button>
            </div>
        </div>

        </details>
        <?php endif ?>
    </section>
</main>
<script>
    const visibilityButton = document.getElementById('togglePassword');
    visibilityButton.onclick = () => {
        const field = document.getElementById('password');
        const show = field.type === 'password';
        field.type = show?'text':'password';
        visibilityButton.setAttribute('aria-pressed',String(show));
        visibilityButton.title = show?'ซ่อนรหัสผ่าน':'แสดงรหัสผ่าน';
        visibilityButton.setAttribute('aria-label',visibilityButton.title);
    };
    function fillLogin(user, pass) {
        document.getElementById('username').value = user;
        document.getElementById('password').value = pass;
    }
</script>

</body>
</html>
