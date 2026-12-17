<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/matches.php';
requireRole(['MATCH_OFFICIAL']);

$id = requestId($_GET['id'] ?? null);
$userId = (int) $_SESSION['user_id'];
$matchSql = MATCH_SELECT . ' WHERE m.id = ? AND m.official_id = ?';
$match = query($pdo, $matchSql, [$id, $userId])->fetch();
if (!$match) {
    stopRequest(403, 'แมตช์นี้ยังไม่ได้มอบหมายให้บัญชีของคุณ');
}

$error = '';
$messages = [
    'draft' => 'บันทึกร่างแล้ว ตรวจคะแนนแล้วกดส่งผลตรวจสอบ',
    'submitted' => 'ส่งผลตรวจสอบแล้ว ผู้จัดการกีฬาจะตรวจคะแนน',
];
$success = $messages[is_string($_GET['success'] ?? null) ? $_GET['success'] : ''] ?? '';
$scoreA = $match['score_a'];
$scoreB = $match['score_b'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postText('action');
    $scoreA = postText('score_a');
    $scoreB = postText('score_b');

    try {
        if (!in_array($action, ['draft', 'submit'], true)) {
            throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }

        // ล็อกทัวร์นาเมนต์ก่อนแมตช์ตามลำดับเดียวกับหน้าจัดการและตรวจผล
        $pdo->beginTransaction();
        query($pdo, 'SELECT id FROM tournaments WHERE id = ? FOR UPDATE', [$match['tournament_id']]);
        if (!query($pdo, 'SELECT id FROM matches WHERE id = ? AND official_id = ? FOR UPDATE',
            [$id, $userId])->fetchColumn()) {
            $pdo->rollBack();
            stopRequest(403, 'แมตช์นี้ยังไม่ได้มอบหมายให้บัญชีของคุณ');
        }
        $match = query($pdo, $matchSql, [$id, $userId])->fetch();
        if (!$match) {
            $pdo->rollBack();
            stopRequest(403, 'ไม่พบแมตช์ที่เปิดให้บันทึกผล');
        }
        if ($match['sport_status'] !== 'OPEN' || $match['status'] === 'COMPLETED') {
            throw new RuntimeException('แมตช์นี้ปิดรับการบันทึกผลแล้ว');
        }
        if (!in_array($match['result_status'], [null, 'DRAFT'], true)) {
            throw new RuntimeException('แก้ไขได้เฉพาะผลฉบับร่าง');
        }

        $limit = $match['scoring_type'] === 'SET' ? (int) $match['max_sets'] : 4294967295;
        $options = ['options' => ['min_range' => 0, 'max_range' => $limit]];
        $a = filter_var($scoreA, FILTER_VALIDATE_INT, $options);
        $b = filter_var($scoreB, FILTER_VALIDATE_INT, $options);
        if ($a === false || $b === false) {
            throw new RuntimeException('กรอกคะแนนทั้งสองทีมเป็นจำนวนเต็มตั้งแต่ 0 ถึง ' . $limit);
        }
        if ($match['scoring_type'] === 'SET') {
            // ฉบับร่างเก็บคะแนนระหว่างทางได้ ผลที่ส่งต้องมีผู้ชนะตามจำนวนเซต
            $setsToWin = intdiv($limit, 2) + 1;
            if ($limit < 1 || max($a, $b) > $setsToWin || $a + $b > $limit ||
                ($action === 'submit' && (max($a, $b) !== $setsToWin || $a === $b))) {
                throw new RuntimeException('จำนวนเซตไม่ถูกต้อง ผลที่ส่งต้องมีผู้ชนะ ' . $setsToWin . ' เซต ภายใน ' . $limit . ' เซต');
            }
        }

        // บันทึกหัวผล คะแนน และสถานะแมตช์ในธุรกรรมเดียวกัน
        $resultId = $match['result_id'];
        if (!$resultId) {
            query($pdo, 'INSERT INTO match_results (match_id) VALUES (?)', [$id]);
            $resultId = (int) $pdo->lastInsertId();
        }
        query($pdo, 'INSERT INTO result_details (result_id, score_a, score_b) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE score_a = VALUES(score_a), score_b = VALUES(score_b)',
            [$resultId, $a, $b]);
        query($pdo, "UPDATE matches SET status = 'IN_PROGRESS' WHERE id = ?", [$id]);
        if ($action === 'submit') {
            query($pdo, "UPDATE match_results SET status = 'PENDING', submitted_by = ?, submitted_at = NOW(),
                review_feedback = NULL WHERE id = ?", [$userId, $resultId]);
        }
        $pdo->commit();
        redirect('result.php?id=' . $id . '&success=' . ($action === 'submit' ? 'submitted' : 'draft'));
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($exception->getMessage());
        $error = 'บันทึกผลไม่สำเร็จ กรุณาลองอีกครั้ง';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
}

$setScoring = $match['scoring_type'] === 'SET';
$editable = $match['sport_status'] === 'OPEN' && $match['status'] !== 'COMPLETED' &&
    in_array($match['result_status'], [null, 'DRAFT'], true);
pageHeader('บันทึกผลการแข่งขัน', tournamentId: (int) $match['tournament_id']);
?>
<p><a href="matches.php?tournament=<?= (int) $match['tournament_id'] ?>">กลับรายการแมตช์ที่ได้รับมอบหมาย</a></p>
<p><?= e($match['tournament_name']) ?> · <?= e($match['sport_name']) ?> · <?= e($match['stage_name']) ?></p>
<h2 class="section-title"><?= e(matchLabel($match)) ?></h2>
<p><?= e($match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?> · <?= e($match['venue']) ?></p>
<p>สถานะผล <strong><?= e($match['result_status'] ?? 'ยังไม่บันทึก') ?></strong></p>
<?php alerts($error, $success); ?>
<?php if ($match['review_feedback'] && $match['result_status'] === 'DRAFT'): ?>
    <div class="notice notice-warning">ส่งกลับแก้ไข <?= nl2br(e($match['review_feedback'])) ?></div>
<?php endif; ?>
<?php if ($editable): ?>
    <form method="post" class="panel panel-body">
        <?php csrfField(); ?>
        <p><?= $setScoring ? 'กรอกจำนวนเซตที่แต่ละทีมชนะ แข่งขันสูงสุด ' . (int) $match['max_sets'] . ' เซต' : 'กรอกคะแนนรวมของทั้งสองทีม' ?></p>
        <div class="form-grid gap-4 mb-3">
            <label class="sm:col-span-6"><?= e($match['team_a_name']) ?>
                <input class="form-field" name="score_a" type="number" min="0" step="1" required value="<?= e($scoreA) ?>">
            </label>
            <label class="sm:col-span-6"><?= e($match['team_b_name']) ?>
                <input class="form-field" name="score_b" type="number" min="0" step="1" required value="<?= e($scoreB) ?>">
            </label>
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="button button-outline-primary" name="action" value="draft">บันทึกร่าง</button>
            <button class="button button-primary" name="action" value="submit">ส่งผลตรวจสอบ</button>
        </div>
    </form>
<?php else: ?>
    <?php if ($match['score_a'] !== null): ?><p><strong><?= e(scoreLabel($match)) ?></strong></p><?php endif; ?>
    <p><?= $match['result_status'] === 'PENDING' ? 'รอผู้จัดการกีฬาตรวจสอบผล' : 'ปิดการบันทึกผลสำหรับแมตช์นี้' ?></p>
<?php endif; ?>
<?php pageFooter(); ?>
