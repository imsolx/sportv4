<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';

// ทีมงานประจำการแข่งขันเลือกทัวร์นาเมนต์ก่อนเปิดแดชบอร์ด
if (!empty($_SESSION['user_id'])) {
    requireLogin();
    redirect($_SESSION['role'] === 'SYSTEM_ADMIN' ? 'dashboard.php' : 'select-tournament.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $email = postText('email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    // ตรวจสอบบัญชีและ Role
    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.name,
            u.email,
            u.password_hash,
            r.role_code
        FROM users u
        INNER JOIN roles r ON u.role_id = r.id
        WHERE u.email = ?
          AND u.status = 'ACTIVE'
        LIMIT 1
    ");

    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {

        // เปลี่ยนรหัสเซสชันและสร้าง CSRF token ใหม่หลังเข้าสู่ระบบ
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role_code'];

        redirect($user['role_code'] === 'SYSTEM_ADMIN' ? 'dashboard.php' : 'select-tournament.php');
    } else {
        $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
    }
}

pageHeader('เข้าสู่ระบบทีมงาน', true);
?>
<div class="sign-in-panel panel panel-body">
    <?php alerts($error); ?>
    <form method="post" class="grid gap-4">
        <?php csrfField(); ?>
        <label for="login-email">อีเมล
            <input id="login-email" class="form-field" type="email" name="email" autocomplete="username" required>
        </label>
        <label for="login-password">รหัสผ่าน
            <input id="login-password" class="form-field" type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="button button-primary w-full" type="submit">เข้าสู่ระบบ</button>
    </form>
    <a class="mt-4 inline-block text-sm" href="index.php">ดูเว็บไซต์สาธารณะ</a>
</div>
<?php pageFooter(); ?>
