<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/matches.php';
require_once __DIR__ . '/../config/news.php';
requireRole(['PUBLIC_RELATIONS']);

$userId = (int) $_SESSION['user_id'];
$id = requestId($_GET['id'] ?? null);
$tournamentId = requestId($_GET['tournament'] ?? null);
$scope = ' JOIN tournament_staff st ON st.tournament_id = t.id AND st.user_id = ? AND t.deleted_at IS NULL';
$postSql = 'SELECT p.*, t.name AS tournament_name, t.status AS tournament_status
    FROM pr_posts p JOIN tournaments t ON t.id = p.tournament_id' . $scope . ' WHERE p.id = ?';

if (isset($_GET['id'])) {
    $post = query($pdo, $postSql, [$userId, $id])->fetch();
} else {
    $post = query($pdo, 'SELECT t.id AS tournament_id, t.name AS tournament_name, t.status AS tournament_status
        FROM tournaments t' . $scope . ' WHERE t.id = ?', [$userId, $tournamentId])->fetch();
}
if (!$post) {
    stopRequest(403, 'ไม่มีสิทธิ์จัดการข่าวในทัวร์นาเมนต์นี้');
}
$tournamentId = (int) $post['tournament_id'];
// ใช้เงื่อนไขเดียวกันกับตัวเลือกบนฟอร์มและตอนตรวจค่าที่ส่งมาบันทึก
$eligibleResult = MATCH_SELECT . ' WHERE t.id = ? AND ' . PUBLIC_SPORT . ' AND ' . APPROVED_RESULT;
$error = '';
$messages = ['draft' => 'บันทึกร่างแล้ว ตรวจเนื้อหาและเผยแพร่เมื่อพร้อม', 'published' => 'เผยแพร่ข่าวแล้ว'];
$success = $messages[is_string($_GET['success'] ?? null) ? $_GET['success'] : ''] ?? '';
$title = $post['title'] ?? '';
$content = $post['content'] ?? '';
$resultId = (int) ($post['result_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postText('action');
    $title = postText('title');
    $content = postText('content');
    $resultId = requestId($_POST['result_id'] ?? null);
    $newCover = null;

    try {
        if (!in_array($action, ['draft', 'publish'], true)) {
            throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }
        if ($title === '' || mb_strlen($title) > 255 || $content === '' || strlen($content) > 65535) {
            throw new RuntimeException('กรุณากรอกชื่อข่าวไม่เกิน 255 ตัวอักษรและเนื้อหาข่าวภายในขนาดที่กำหนด');
        }
        if (postText('result_id') !== '' && !$resultId) {
            throw new RuntimeException('กรุณาเลือกผลการแข่งขันที่ถูกต้อง');
        }

        $pdo->beginTransaction();
        query($pdo, 'SELECT id FROM tournaments WHERE id = ? FOR UPDATE', [$tournamentId]);
        $tournamentStatus = query($pdo, 'SELECT t.status FROM tournaments t' . $scope . ' WHERE t.id = ?',
            [$userId, $tournamentId])->fetchColumn();
        if (!$tournamentStatus) {
            throw new RuntimeException('ไม่มีสิทธิ์จัดการข่าวในทัวร์นาเมนต์นี้');
        }
        if ($id) {
            $post = query($pdo, $postSql . ' FOR UPDATE', [$userId, $id])->fetch();
            if (!$post) {
                throw new RuntimeException('ไม่พบข่าวที่แก้ไขได้');
            }
        }
        if ($action === 'publish' && $tournamentStatus === 'DRAFT') {
            throw new RuntimeException('บันทึกร่างได้ตอนนี้ และเผยแพร่ข่าวได้เมื่อผู้จัดการทัวร์นาเมนต์เผยแพร่ทัวร์นาเมนต์แล้ว');
        }
        if ($action === 'draft' && ($post['status'] ?? '') === 'PUBLISHED') {
            throw new RuntimeException('กรุณาใช้ปุ่มบันทึกข่าวที่เผยแพร่');
        }
        if ($resultId && !query($pdo, $eligibleResult . ' AND mr.id = ?', [$tournamentId, $resultId])->fetch()) {
            throw new RuntimeException('เลือกได้เฉพาะผลที่อนุมัติแล้วในทัวร์นาเมนต์นี้');
        }
        $file = $_FILES['cover'] ?? null;
        if ($file) {
            if (!is_int($file['error'] ?? null)) {
                throw new RuntimeException('กรุณาเลือกไฟล์ภาพหนึ่งไฟล์');
            }
            $newCover = saveCover($file);
        }

        $status = $action === 'publish' ? 'PUBLISHED' : 'DRAFT';
        $cover = $newCover ?? ($post['cover_image'] ?? null);
        if ($id) {
            query($pdo, "UPDATE pr_posts SET title = ?, content = ?, result_id = ?, cover_image = ?,
                published_at = IF(? = 'PUBLISHED', COALESCE(published_at, NOW()), NULL), status = ? WHERE id = ?",
                [$title, $content, $resultId ?: null, $cover, $status, $status, $id]);
        } else {
            query($pdo, "INSERT INTO pr_posts (tournament_id, result_id, title, content, cover_image, status, created_by, published_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, IF(? = 'PUBLISHED', NOW(), NULL))",
                [$tournamentId, $resultId ?: null, $title, $content, $cover, $status, $userId, $status]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
        redirect('edit.php?id=' . $id . '&success=' . ($action === 'publish' ? 'published' : 'draft'));
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newCover) {
            // เมื่อบันทึกข่าวล้มเหลว ลบเฉพาะภาพใหม่ที่อัปโหลดในคำขอนี้
            unlink(__DIR__ . '/../database/covers/' . $newCover);
        }
        if ($exception instanceof PDOException) {
            error_log($exception->getMessage());
            $error = 'บันทึกข่าวไม่สำเร็จ กรุณาลองอีกครั้ง';
        } else {
            $error = $exception->getMessage();
        }
    }
}

$results = query($pdo, $eligibleResult . ' ORDER BY mr.approved_at DESC, mr.id DESC', [$tournamentId])->fetchAll();
$published = ($post['status'] ?? '') === 'PUBLISHED';
pageHeader($id ? 'แก้ไขข่าวประชาสัมพันธ์' : 'สร้างข่าวประชาสัมพันธ์', tournamentId: $tournamentId);
?>
<p><a href="posts.php?tournament=<?= $tournamentId ?>">กลับรายการข่าว</a></p>
<p><?= e($post['tournament_name']) ?> · <strong><?= e($post['status'] ?? 'ข่าวใหม่') ?></strong></p>
<?php alerts($error, $success); ?>
<?php if ($published && $post['tournament_status'] !== 'DRAFT'): ?>
    <p><a class="button button-outline-primary" href="../news.php?id=<?= $id ?>">เปิดดูข่าวบนเว็บไซต์สาธารณะ</a></p>
<?php endif; ?>
<?php if ($post['tournament_status'] === 'DRAFT'): ?>
    <p class="notice notice-info">บันทึกร่างได้ทันที เผยแพร่ข่าวได้หลังจากผู้จัดการทัวร์นาเมนต์เผยแพร่ทัวร์นาเมนต์</p>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="panel panel-body grid gap-4">
    <?php csrfField(); ?>
    <label>ชื่อข่าว<input class="form-field" name="title" required maxlength="255" value="<?= e($title) ?>"></label>
    <label>เนื้อหาข่าว<textarea class="form-field" name="content" required rows="8"><?= e($content) ?></textarea></label>
    <label>ผลการแข่งขันประกอบข่าว
        <select class="form-field" name="result_id">
            <option value="">ข่าวทั่วไป</option>
            <?php foreach ($results as $result): ?>
                <option value="<?= (int) $result['result_id'] ?>" <?= (int) $result['result_id'] === $resultId ? 'selected' : '' ?>>
                    <?= e($result['sport_name'] . ' · ' . scoreLabel($result)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php if (!$results): ?><p class="text-slate-600 mb-0">ยังไม่มีผลที่อนุมัติ สามารถเขียนข่าวทั่วไปได้</p><?php endif; ?>
    <label>ภาพหน้าปก (JPG, PNG หรือ WebP ไม่เกิน 2 MB)
        <input class="form-field" type="file" name="cover" accept="image/jpeg,image/png,image/webp">
    </label>
    <?php if (!empty($post['cover_image'])): ?><p class="mb-0">มีภาพหน้าปกแล้ว เลือกไฟล์ใหม่เพื่อเปลี่ยนภาพ</p><?php endif; ?>
    <div class="flex flex-wrap gap-2">
        <?php if (!$published): ?><button class="button button-outline-primary" name="action" value="draft">บันทึกร่าง</button><?php endif; ?>
        <button class="button button-primary" name="action" value="publish" <?= $post['tournament_status'] === 'DRAFT' ? 'disabled' : '' ?>>
            <?= $published ? 'บันทึกข่าวที่เผยแพร่' : 'เผยแพร่ข่าว' ?>
        </button>
    </div>
</form>
<?php pageFooter(); ?>
