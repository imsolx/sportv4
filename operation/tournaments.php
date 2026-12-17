<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/tournament_fields.php';

requireRole(['OPERATION_ADMIN']);

$error = '';
$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postText('action');
    try {
        if ($action === 'restore') {
            $id = requestId($_POST['id'] ?? null);
            // กู้คืนรายการของเจ้าของเท่านั้น สถานะเผยแพร่และข้อมูลลูกใช้ค่าเดิม
            $restored = query($pdo, 'UPDATE tournaments SET deleted_at = NULL
                WHERE id = ? AND created_by = ? AND deleted_at IS NOT NULL', [$id, $userId]);
            if (!$restored->rowCount()) {
                stopRequest(404, 'ไม่พบทัวร์นาเมนต์ที่กู้คืนได้');
            }
            redirect('../select-tournament.php?success=restored');
        }
        if ($action !== 'create') {
            stopRequest(400, 'คำสั่งไม่ถูกต้อง');
        }

        [$name, $description, $startDate, $endDate] = tournamentFields();
        query($pdo, "INSERT INTO tournaments (name, description, start_date, end_date, status, created_by)
            VALUES (?, ?, ?, ?, 'DRAFT', ?)", [$name, $description, $startDate, $endDate, $userId]);
        redirect('../dashboard.php?tournament=' . $pdo->lastInsertId());
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = $action === 'restore' ? 'กู้คืนทัวร์นาเมนต์ไม่สำเร็จ' : 'สร้างทัวร์นาเมนต์ไม่สำเร็จ';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

pageHeader('สร้างทัวร์นาเมนต์', false, ['../select-tournament.php', 'กลับหน้าเลือกทัวร์นาเมนต์']);
alerts($error);
?>
<form method="post" class="panel panel-body form-grid max-w-3xl gap-4">
    <?php csrfField(); ?>
    <label>ชื่อทัวร์นาเมนต์
        <input class="form-field" name="name" maxlength="200" required value="<?= e(postText('name')) ?>">
    </label>
    <label>รายละเอียด
        <textarea class="form-field" name="description" rows="3"><?= e(postText('description')) ?></textarea>
    </label>
    <label class="sm:col-span-6">วันที่เริ่ม
        <input class="form-field" type="date" name="start_date" required value="<?= e(postText('start_date')) ?>">
    </label>
    <label class="sm:col-span-6">วันที่สิ้นสุด
        <input class="form-field" type="date" name="end_date" required value="<?= e(postText('end_date')) ?>">
    </label>
    <div><button class="button button-primary" name="action" value="create">สร้างทัวร์นาเมนต์</button></div>
</form>
<?php pageFooter(); ?>
