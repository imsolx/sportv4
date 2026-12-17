<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
requireRole(['SYSTEM_ADMIN']);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postText('action');

    try {
        if ($action === 'create') {
            $name = postText('name');
            $email = postText('email');
            $roleId = requestId($_POST['role_id'] ?? null);
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            if ($name === '' || mb_strlen($name) > 150 || strlen($email) > 191 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 ||
                strlen($password) > 72 || strpos($password, "\0") !== false) {
                throw new RuntimeException('กรุณากรอกชื่อและอีเมลให้ถูกต้อง และกำหนดรหัสผ่าน 8–72 ไบต์');
            }
            if (!query($pdo, 'SELECT id FROM roles WHERE id = ?', [$roleId])->fetchColumn()) {
                throw new RuntimeException('กรุณาเลือกบทบาท');
            }
            query($pdo, "INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)",
                [$roleId, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            redirect('users.php?success=created');
        }
        if ($action === 'status') {
            $id = requestId($_POST['id'] ?? null);
            $status = postText('status');
            if (!$id || $id === (int) $_SESSION['user_id'] || !in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
                throw new RuntimeException('กรุณาเลือกบัญชีอื่นและสถานะที่ถูกต้อง');
            }
            query($pdo, 'UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
            redirect('users.php?success=status');
        }
        throw new RuntimeException('คำสั่งไม่ถูกต้อง');
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = $exception->getCode() === '23000' ? 'อีเมลนี้มีบัญชีอยู่แล้ว' : 'บันทึกบัญชีไม่สำเร็จ';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$roles = query($pdo, 'SELECT id, role_name FROM roles ORDER BY id')->fetchAll();
$users = query($pdo, 'SELECT u.id, u.name, u.email, u.status, r.role_name
    FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id')->fetchAll();
$messages = ['created' => 'เพิ่มบัญชีแล้ว ผู้ใช้สามารถเข้าสู่หน้าหลักของบทบาทที่ได้รับ',
    'status' => 'บันทึกสถานะบัญชีแล้ว'];
pageHeader('จัดการบัญชีผู้ใช้');
alerts($error, $messages[(string) (is_string($_GET['success'] ?? null) ? $_GET['success'] : '')] ?? '');
?>
<section class="panel panel-body mb-4">
    <h2 class="section-title">เพิ่มบัญชี</h2>
    <form method="post" class="form-grid gap-4">
        <?php csrfField(); ?>
        <input type="hidden" name="action" value="create">
        <label class="md:col-span-6">ชื่อผู้ใช้<input class="form-field" name="name" maxlength="150" required></label>
        <label class="md:col-span-6">อีเมล<input class="form-field" type="email" name="email" maxlength="191" required></label>
        <label class="md:col-span-6">รหัสผ่าน<input class="form-field" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
        <label class="md:col-span-6">บทบาท
            <select class="form-field" name="role_id" required>
                <option value="">เลือกบทบาท</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= (int) $role['id'] ?>"><?= e($role['role_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div><button class="button button-primary">เพิ่มบัญชี</button></div>
    </form>
</section>
<div class="data-scroll">
    <table class="data-table bg-white align-middle">
        <thead><tr><th>ชื่อ</th><th>อีเมล</th><th>บทบาท</th><th>สถานะ</th><th>จัดการบัญชี</th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><?= e($user['name']) ?></td><td><?= e($user['email']) ?></td>
                <td><?= e($user['role_name']) ?></td><td><?= e($user['status']) ?></td>
                <td>
                    <?php if ((int) $user['id'] !== (int) $_SESSION['user_id']): ?>
                        <form method="post">
                            <?php csrfField(); ?>
                            <input type="hidden" name="action" value="status">
                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                            <input type="hidden" name="status" value="<?= $user['status'] === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE' ?>">
                            <button class="button button-outline button-sm"><?= $user['status'] === 'ACTIVE' ? 'ปิดบัญชี' : 'เปิดบัญชี' ?></button>
                        </form>
                    <?php else: ?>
                        บัญชีของคุณ
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php pageFooter(); ?>
