<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';

// เฉพาะ System Admin
requireRole(['SYSTEM_ADMIN']);

$error = '';
$success = is_string($_GET['success'] ?? null) ? $_GET['success'] : '';

// รับข้อมูลจากฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');
    $id = requestId($_POST['id'] ?? null);

    try {

        // เพิ่มหรือแก้ไขกีฬา
        if ($action === 'save') {

            $name = postText('name');
            $scoringType = postText('scoring_type');
            $maxSets = null;

            if ($name === '') {
                throw new Exception('กรุณากรอกชื่อกีฬา');
            }

            if (mb_strlen($name) > 150) {
                throw new Exception('ชื่อกีฬายาวเกินไป');
            }

            if (!in_array($scoringType, ['SCORE', 'SET'], true)) {
                throw new Exception('รูปแบบคะแนนไม่ถูกต้อง');
            }

            if ($scoringType === 'SET') {

                $maxSets = filter_var(
                    $_POST['max_sets'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    $maxSets === false ||
                    $maxSets < 1 ||
                    $maxSets > 99
                ) {
                    throw new Exception('จำนวนเซตต้องอยู่ระหว่าง 1–99');
                }
            }

            if ($id > 0) {
                $pdo->beginTransaction();
                // เมื่อมีแมตช์แล้ว ให้คงกติกาคะแนนเดิมไว้เพื่อให้ผลย้อนหลังยังอ่านได้ถูกต้อง
                $current = query($pdo, 'SELECT scoring_type, max_sets FROM sports WHERE id = ? FOR UPDATE', [$id])->fetch();
                if (!$current) {
                    throw new Exception('ไม่พบกีฬาที่ต้องการแก้ไข');
                }
                if (($current['scoring_type'] !== $scoringType || (int) $current['max_sets'] !== (int) $maxSets)
                    && query($pdo, 'SELECT m.id FROM matches m JOIN competition_stages cs ON cs.id = m.stage_id
                        JOIN tournament_sports ts ON ts.id = cs.tournament_sport_id WHERE ts.sport_id = ? LIMIT 1',
                        [$id])->fetchColumn()) {
                    throw new Exception('เปลี่ยนรูปแบบคะแนนไม่ได้เนื่องจากกีฬานี้มีแมตช์แล้ว');
                }

                // แก้ไขกีฬา
                $stmt = $pdo->prepare("
                    UPDATE sports
                    SET name = ?,
                        scoring_type = ?,
                        max_sets = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $name,
                    $scoringType,
                    $maxSets,
                    $id
                ]);
                $pdo->commit();
            } else {

                // เพิ่มกีฬา
                $stmt = $pdo->prepare("
                    INSERT INTO sports
                    (name, scoring_type, max_sets, status)
                    VALUES (?, ?, ?, 'ACTIVE')
                ");

                $stmt->execute([
                    $name,
                    $scoringType,
                    $maxSets
                ]);
            }

            header('Location: sports.php?success=saved');
            exit;
        }

        // เปิดหรือปิดการใช้งาน
        if ($action === 'toggle' && $id > 0) {

            $stmt = $pdo->prepare("
                UPDATE sports
                SET status = CASE
                    WHEN status = 'ACTIVE' THEN 'INACTIVE'
                    ELSE 'ACTIVE'
                END
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            header('Location: sports.php?success=updated');
            exit;
        }

        throw new Exception('คำสั่งไม่ถูกต้อง');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            $error = 'ชื่อกีฬานี้มีอยู่แล้ว';
        } else {
            error_log($e->getMessage());
            $error = 'ไม่สามารถบันทึกข้อมูลได้';
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

// โหลดข้อมูลสำหรับแก้ไข
$editSport = null;

if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    $stmt = $pdo->prepare("
        SELECT *
        FROM sports
        WHERE id = ?
    ");

    $stmt->execute([$editId]);

    $editSport = $stmt->fetch();
}

// ดึงรายการกีฬาทั้งหมด
$stmt = $pdo->query("
    SELECT *
    FROM sports
    ORDER BY id DESC
");

$sports = $stmt->fetchAll();

pageHeader('จัดการกีฬา');
?>

        <p class="text-slate-600">
            เพิ่มกีฬาและกำหนดรูปแบบการบันทึกคะแนน
        </p>

        <?php if ($success): ?>

            <div class="notice notice-success">
                บันทึกข้อมูลสำเร็จ
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="notice notice-danger">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <!-- ฟอร์มเพิ่มและแก้ไขกีฬา -->

        <div class="panel mb-4">

            <div class="panel-heading">

                <?= $editSport ? 'แก้ไขกีฬา' : 'เพิ่มกีฬา' ?>

            </div>

            <div class="panel-body">

                <form method="POST">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e(csrfToken()) ?>">

                    <input type="hidden"
                        name="action"
                        value="save">

                    <input type="hidden"
                        name="id"
                        value="<?= (int)($editSport['id'] ?? 0) ?>">

                    <div class="mb-3">

                        <label class="form-label">
                            ชื่อกีฬา
                        </label>

                        <input
                            type="text"
                            name="name"
                            class="form-field"
                            maxlength="150"
                            value="<?= e($editSport['name'] ?? '') ?>"
                            required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            รูปแบบการบันทึกคะแนน
                        </label>

                        <select
                            name="scoring_type"
                            id="scoringType"
                            class="form-field"
                            required>

                            <option value="SCORE"
                                <?= ($editSport['scoring_type'] ?? '') === 'SCORE'
                                    ? 'selected' : '' ?>>
                                SCORE - คะแนนรวม
                            </option>

                            <option value="SET"
                                <?= ($editSport['scoring_type'] ?? '') === 'SET'
                                    ? 'selected' : '' ?>>
                                SET - จำนวนเซต
                            </option>

                        </select>

                    </div>

                    <div class="mb-3" id="maxSetsGroup">

                        <label class="form-label">
                            จำนวนเซตสูงสุด
                        </label>

                        <input
                            type="number"
                            name="max_sets"
                            class="form-field"
                            min="1"
                            max="99"
                            value="<?= e($editSport['max_sets'] ?? '3') ?>">

                    </div>

                    <button
                        type="submit"
                        class="button button-primary">

                        บันทึกกีฬา

                    </button>

                    <?php if ($editSport): ?>

                        <a href="sports.php"
                            class="button button-secondary">
                            ยกเลิกการแก้ไข
                        </a>

                    <?php endif; ?>

                </form>

            </div>

        </div>

        <!-- ตารางรายการกีฬา -->

        <div class="panel">

            <div class="panel-heading">
                รายการกีฬาทั้งหมด
            </div>

            <div class="panel-body">

                <div class="data-scroll">

                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th scope="col" class="hidden w-14 sm:table-cell">ID</th>
                                <th scope="col">ชื่อกีฬา</th>
                                <th scope="col" class="w-18 sm:w-30">คะแนน</th>
                                <th scope="col" class="w-22 sm:w-32">สถานะ</th>
                                <th scope="col" class="w-13 text-center"><span class="sr-only">จัดการ</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sports as $sport): ?>
                                <tr>
                                    <td class="hidden sm:table-cell"><?= (int) $sport['id'] ?></td>
                                    <td><span class="block truncate font-medium" title="<?= e($sport['name']) ?>"><?= e($sport['name']) ?></span></td>
                                    <td><?= e($sport['scoring_type']) ?></td>
                                    <td><span class="status-tag status-neutral"><?= $sport['status'] === 'ACTIVE' ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></span></td>
                                    <td class="text-center"><?php dialogButton('catalog-sport-' . (int) $sport['id'], 'จัดการกีฬา ' . $sport['name']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$sports): ?>
                                <tr><td colspan="5" class="text-center">ยังไม่มีข้อมูลกีฬา</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                </div>

            </div>

        </div>

<script>
        const scoringType = document.getElementById('scoringType');
        const maxSetsGroup = document.getElementById('maxSetsGroup');

        function updateScoringFields() {
            maxSetsGroup.style.display =
                scoringType.value === 'SET' ? 'block' : 'none';
        }

        scoringType.addEventListener('change', updateScoringFields);
        updateScoringFields();
    </script>
<?php foreach ($sports as $sport): ?>
    <?php $dialogId = 'catalog-sport-' . (int) $sport['id']; ?>
    <dialog id="<?= $dialogId ?>" class="table-dialog" aria-labelledby="<?= $dialogId ?>-title">
        <?php dialogHeading($dialogId, 'จัดการกีฬา · ' . $sport['name']); ?>
        <div class="flex flex-wrap items-center gap-2">
            <a href="?edit=<?= (int) $sport['id'] ?>" class="button button-primary">แก้ไขกีฬา</a>
            <form method="post">
                <?php csrfField(); ?>
                <input type="hidden" name="id" value="<?= (int) $sport['id'] ?>">
                <button class="button button-outline" name="action" value="toggle">
                    <?= $sport['status'] === 'ACTIVE' ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?>
                </button>
            </form>
        </div>
    </dialog>
<?php endforeach; ?>
<script src="/sport_v4/assets/js/dialogs.js" defer></script>
<?php pageFooter(); ?>
