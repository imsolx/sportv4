<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/matches.php';
requireRole(['SPORT_MANAGER']);

$id = requestId($_GET['id'] ?? null);
$userId = (int) $_SESSION['user_id'];
$sql = MATCH_SELECT . ' JOIN sport_staff_assignments assignment ON assignment.tournament_sport_id = ts.id
    WHERE m.id = ? AND assignment.user_id = ?';
$match = query($pdo, $sql, [$id, $userId])->fetch();
if (!$match) {
    stopRequest(403, 'ไม่มีสิทธิ์ตรวจผลของแมตช์นี้');
}

$error = '';
$messages = [
    'approved' => 'อนุมัติผลแล้ว ผลการแข่งขันแสดงบนเว็บไซต์สาธารณะทันที',
    'returned' => 'ส่งกลับฉบับร่างแล้ว เจ้าหน้าที่จะเห็นเหตุผลและส่งผลใหม่ได้',
];
$success = $messages[is_string($_GET['success'] ?? null) ? $_GET['success'] : ''] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postText('action');
    $feedback = postText('feedback');
    try {
        if (!in_array($action, ['approve', 'return'], true)) {
            throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }

        // ล็อกตามลำดับเดียวกับการมอบหมาย ก่อนอ่านสถานะผลรอบล่าสุด
        $pdo->beginTransaction();
        query($pdo, 'SELECT id FROM tournaments WHERE id = ? FOR UPDATE', [$match['tournament_id']]);
        query($pdo, 'SELECT id FROM matches WHERE id = ? FOR UPDATE', [$id]);
        $match = query($pdo, $sql, [$id, $userId])->fetch();
        if (!$match) {
            $pdo->rollBack();
            stopRequest(403, 'ไม่มีสิทธิ์ตรวจผลของแมตช์นี้');
        }
        if ($match['result_status'] !== 'PENDING' || $match['score_a'] === null ||
            (int) $match['submitted_by'] === $userId) {
            throw new RuntimeException('ตรวจสอบได้เฉพาะผลที่เจ้าหน้าที่ส่งมาและอยู่ระหว่างรอตรวจสอบ');
        }

        if ($action === 'return') {
            if ($feedback === '' || mb_strlen($feedback) > 2000) {
                throw new RuntimeException('กรุณาระบุเหตุผลไม่เกิน 2,000 ตัวอักษร');
            }
            // คืนฉบับร่างให้เจ้าหน้าที่แก้ไขและแสดงเหตุผลในหน้าบันทึกผล
            query($pdo, "UPDATE match_results SET status = 'DRAFT', review_feedback = ?,
                approved_by = NULL, approved_at = NULL WHERE id = ?", [$feedback, $match['result_id']]);
            $next = 'returned';
        } else {
            if ($match['tournament_status'] === 'DRAFT' || $match['sport_status'] === 'DRAFT') {
                throw new RuntimeException('กรุณาให้ผู้จัดการทัวร์นาเมนต์เผยแพร่ทัวร์นาเมนต์ก่อนอนุมัติผล');
            }
            query($pdo, "UPDATE match_results SET status = 'APPROVED', approved_by = ?, approved_at = NOW(),
                review_feedback = NULL WHERE id = ?", [$userId, $match['result_id']]);
            query($pdo, "UPDATE matches SET status = 'COMPLETED' WHERE id = ?", [$id]);
            $next = 'approved';
        }
        $pdo->commit();
        redirect('review.php?id=' . $id . '&success=' . $next);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($exception->getMessage());
        $error = 'บันทึกการตรวจสอบไม่สำเร็จ กรุณาลองอีกครั้ง';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
}

$canPublish = $match['tournament_status'] !== 'DRAFT' && $match['sport_status'] !== 'DRAFT';
pageHeader('ตรวจสอบผลการแข่งขัน', tournamentId: (int) $match['tournament_id']);
?>
<p><a href="manage.php?id=<?= (int) $match['tournament_sport_id'] ?>">กลับหน้าจัดการกีฬา</a></p>
<p><?= e($match['tournament_name']) ?> · <?= e($match['sport_name']) ?> · <?= e($match['stage_name']) ?></p>
<h2 class="section-title"><?= e(matchLabel($match)) ?></h2>
<p>สถานะผล <strong><?= e($match['result_status'] ?? 'ยังไม่บันทึก') ?></strong></p>
<?php alerts($error, $success); ?>
<?php if ($match['score_a'] !== null): ?><p class="text-lg font-semibold"><?= e(scoreLabel($match)) ?></p><?php endif; ?>
<?php if ($match['result_status'] === 'PENDING'): ?>
    <?php if (!$canPublish): ?>
        <p class="notice notice-warning">ให้ผู้จัดการทัวร์นาเมนต์เผยแพร่ทัวร์นาเมนต์ก่อน เพื่อให้ผลปรากฏบนเว็บไซต์ทันทีที่อนุมัติ</p>
    <?php endif; ?>
    <form method="post" class="mb-4">
        <?php csrfField(); ?>
        <button class="button button-success" name="action" value="approve" <?= $canPublish ? '' : 'disabled' ?>>อนุมัติผล</button>
    </form>
    <form method="post" class="panel panel-body">
        <?php csrfField(); ?>
        <label class="mb-3">เหตุผลที่ส่งกลับ<textarea class="form-field" name="feedback" maxlength="2000" rows="3" required><?= e(postText('feedback')) ?></textarea></label>
        <div><button class="button button-outline-danger" name="action" value="return">ส่งกลับแก้ไข</button></div>
    </form>
<?php elseif ($match['result_status'] === 'APPROVED' && $canPublish): ?>
    <a class="button button-outline-primary" href="../tournament.php?id=<?= (int) $match['tournament_id'] ?>#results">ดูผลที่เผยแพร่</a>
<?php elseif ($match['review_feedback']): ?>
    <p class="notice notice-warning">ส่งกลับแก้ไข <?= nl2br(e($match['review_feedback'])) ?></p>
<?php endif; ?>
<?php pageFooter(); ?>
