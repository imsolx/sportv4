<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/tournament_fields.php';

requireRole(['OPERATION_ADMIN']);

$userId = (int) $_SESSION['user_id'];
$tournamentId = requestId($_GET['id'] ?? null);

$error = '';
$messages = [
    'created' => 'สร้างทัวร์นาเมนต์แล้ว เลือกกีฬาที่จะจัดแข่งขัน',
    'edited' => 'บันทึกข้อมูลทัวร์นาเมนต์แล้ว',
    'published' => 'เผยแพร่ทัวร์นาเมนต์แล้ว เปิดดูตารางจากลิงก์เว็บไซต์สาธารณะ',
    'sport' => 'เพิ่มกีฬาแล้ว มอบหมายผู้จัดการกีฬาที่ด้านล่าง',
    'manager' => 'มอบหมายผู้จัดการกีฬาแล้ว ให้ผู้จัดการกีฬาเข้าสู่ระบบเพื่อเตรียมตาราง',
    'removed' => 'ถอนผู้จัดการกีฬาแล้ว เลือกผู้รับผิดชอบคนใหม่ได้',
    'pr' => 'มอบหมายทีมประชาสัมพันธ์แล้ว',
];
$success = $messages[is_string($_GET['success'] ?? null) ? $_GET['success'] : ''] ?? '';

// ตรวจสอบว่าทัวร์นาเมนต์เป็นของผู้ใช้
$stmt = $pdo->prepare("
    SELECT *
    FROM tournaments
    WHERE id = ?
    AND created_by = ?
    AND deleted_at IS NULL
    LIMIT 1
");

$stmt->execute([$tournamentId, $userId]);

$tournament = $stmt->fetch();

if (!$tournament) {
    http_response_code(404);
    exit('ไม่พบทัวร์นาเมนต์ หรือไม่มีสิทธิ์เข้าถึง');
}

// จัดการข้อมูล
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    try {
        $pdo->beginTransaction();
        // ใช้แถวทัวร์นาเมนต์เป็นจุดล็อกเดียวกับการจัดตาราง
        $current = query($pdo, 'SELECT status FROM tournaments WHERE id = ? AND created_by = ? AND deleted_at IS NULL FOR UPDATE',
            [$tournamentId, $userId])->fetchColumn();
        if (!$current) {
            throw new RuntimeException('ไม่มีสิทธิ์จัดการทัวร์นาเมนต์นี้');
        }

        // ซ่อนทัวร์นาเมนต์และเก็บข้อมูลที่เกี่ยวข้องไว้สำหรับกู้คืน
        if ($action === 'delete') {
            query($pdo, 'UPDATE tournaments SET deleted_at = NOW() WHERE id = ?', [$tournamentId]);
            $pdo->commit();
            redirect('../select-tournament.php?success=deleted');
        } elseif ($action === 'add_sport') {

            $sportId = requestId($_POST['sport_id'] ?? null);

            $stmt = $pdo->prepare("
                SELECT id
                FROM sports
                WHERE id = ?
                AND status = 'ACTIVE'
                LIMIT 1 FOR UPDATE
            ");

            $stmt->execute([$sportId]);

            if (!$stmt->fetch()) {
                throw new Exception('ไม่พบกีฬาที่เปิดใช้งาน');
            }

            $stmt = $pdo->prepare("
                INSERT INTO tournament_sports
                (tournament_id, sport_id, status)
                VALUES (?, ?, 'DRAFT')
            ");

            $stmt->execute([
                $tournamentId,
                $sportId
            ]);

            $next = 'sport#assignments';
        }

        // มอบหมายผู้จัดการกีฬา
        elseif (in_array($action, ['assign_manager', 'remove_manager'], true)) {

            $tournamentSportId = requestId($_POST['tournament_sport_id'] ?? null);

            $managerId = requestId($_POST['manager_id'] ?? null);

            // ตรวจสอบว่ากีฬาอยู่ในทัวร์นาเมนต์นี้
            $stmt = $pdo->prepare("
                SELECT id
                FROM tournament_sports
                WHERE id = ?
                AND tournament_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $tournamentSportId,
                $tournamentId
            ]);

            if (!$stmt->fetch()) {
                throw new Exception('ไม่พบกีฬาในทัวร์นาเมนต์นี้');
            }

            if ($action === 'remove_manager') {
                query($pdo, 'DELETE FROM sport_staff_assignments WHERE tournament_sport_id = ? AND user_id = ?',
                    [$tournamentSportId, $managerId]);
                $pdo->commit();
                redirect('manage.php?id=' . $tournamentId . '&success=removed#assignments');
            }

            // ตรวจสอบ Role ของผู้จัดการกีฬา
            $stmt = $pdo->prepare("
                SELECT u.id
                FROM users u
                INNER JOIN roles r
                    ON r.id = u.role_id
                WHERE u.id = ?
                AND u.status = 'ACTIVE'
                AND r.role_code = 'SPORT_MANAGER'
                LIMIT 1
            ");

            $stmt->execute([$managerId]);

            if (!$stmt->fetch()) {
                throw new Exception('บัญชีที่เลือกไม่ใช่ผู้จัดการกีฬา');
            }

            // เพิ่มเป็นทีมงานในทัวร์นาเมนต์
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO tournament_staff
                (tournament_id, user_id)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $tournamentId,
                $managerId
            ]);

            // มอบหมายกีฬาที่รับผิดชอบ
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO sport_staff_assignments
                (tournament_sport_id, user_id)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $tournamentSportId,
                $managerId
            ]);

            $next = 'manager#assignments';
        } elseif ($action === 'edit') {
            [$name, $description, $start, $end] = tournamentFields();
            // ป้องกันการเปลี่ยนช่วงทัวร์นาเมนต์จนแมตช์เดิมอยู่นอกกำหนด
            if (query($pdo, 'SELECT m.id FROM matches m
                JOIN competition_stages cs ON cs.id = m.stage_id
                JOIN tournament_sports ts ON ts.id = cs.tournament_sport_id
                WHERE ts.tournament_id = ? AND (m.match_date < ? OR m.match_date > ?) LIMIT 1',
                [$tournamentId, $start, $end])->fetchColumn()) {
                throw new RuntimeException('ช่วงวันที่ต้องครอบคลุมแมตช์ที่จัดไว้แล้ว');
            }
            query($pdo, 'UPDATE tournaments SET name = ?, description = ?, start_date = ?, end_date = ? WHERE id = ?',
                [$name, $description, $start, $end, $tournamentId]);
            $next = 'edited';
        } elseif ($action === 'publish') {
            if ($current !== 'DRAFT' || !query($pdo, "SELECT id FROM tournament_sports
                WHERE tournament_id = ? AND status IN ('OPEN', 'CLOSED') LIMIT 1", [$tournamentId])->fetchColumn()) {
                throw new RuntimeException('ต้องให้ผู้จัดการกีฬาเปิดตารางอย่างน้อยหนึ่งกีฬาก่อนเผยแพร่ทัวร์นาเมนต์');
            }
            query($pdo, "UPDATE tournaments SET status = 'ACTIVE' WHERE id = ?", [$tournamentId]);
            $next = 'published';
        } elseif ($action === 'assign_pr') {
            $prId = requestId($_POST['pr_id'] ?? null);
            if (!query($pdo, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = ? AND u.status = 'ACTIVE' AND r.role_code = 'PUBLIC_RELATIONS'", [$prId])->fetchColumn()) {
                throw new RuntimeException('กรุณาเลือกบัญชีประชาสัมพันธ์ที่เปิดใช้งาน');
            }
            query($pdo, 'INSERT INTO tournament_staff (tournament_id, user_id) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)', [$tournamentId, $prId]);
            $next = 'pr#pr';
        } else {

            throw new Exception('คำสั่งไม่ถูกต้อง');
        }
        $pdo->commit();
        redirect('manage.php?id=' . $tournamentId . '&success=' . $next);
    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            $error = 'ข้อมูลนี้มีอยู่ในทัวร์นาเมนต์แล้ว';
        } else {
            error_log($e->getMessage());
            $error = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
        }
    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}

// โหลดกีฬาที่เปิดใช้งานและยังไม่อยู่ในทัวร์นาเมนต์
$stmt = $pdo->prepare("
    SELECT s.id, s.name
    FROM sports s
    WHERE s.status = 'ACTIVE'
    AND NOT EXISTS (
        SELECT 1
        FROM tournament_sports ts
        WHERE ts.sport_id = s.id
        AND ts.tournament_id = ?
    )
    ORDER BY s.name
");

$stmt->execute([$tournamentId]);

$availableSports = $stmt->fetchAll();

// โหลดรายการกีฬาภายในทัวร์นาเมนต์
$stmt = $pdo->prepare("
    SELECT
        ts.id,
        ts.status,
        s.name AS sport_name,
        s.scoring_type,
        (SELECT COUNT(*) FROM matches m JOIN competition_stages cs ON cs.id = m.stage_id
            WHERE cs.tournament_sport_id = ts.id) AS match_count,
        (SELECT COUNT(*) FROM match_results mr JOIN matches m ON m.id = mr.match_id
            JOIN competition_stages cs ON cs.id = m.stage_id
            WHERE cs.tournament_sport_id = ts.id AND mr.status = 'APPROVED') AS approved_count
    FROM tournament_sports ts
    INNER JOIN sports s
        ON s.id = ts.sport_id
    WHERE ts.tournament_id = ?
    ORDER BY ts.id
");

$stmt->execute([$tournamentId]);

$tournamentSports = $stmt->fetchAll();

// โหลดผู้จัดการกีฬาที่เปิดใช้งาน
$stmt = $pdo->query("
    SELECT u.id, u.name
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    WHERE r.role_code = 'SPORT_MANAGER'
    AND u.status = 'ACTIVE'
    ORDER BY u.name
");

$managers = $stmt->fetchAll();

// โหลดรายชื่อการมอบหมาย
$stmt = $pdo->prepare("
    SELECT
        ssa.tournament_sport_id,
        u.id,
        u.name
    FROM sport_staff_assignments ssa
    INNER JOIN users u ON u.id = ssa.user_id
    INNER JOIN tournament_sports ts
        ON ts.id = ssa.tournament_sport_id
    WHERE ts.tournament_id = ?
");

$stmt->execute([$tournamentId]);

$assignments = [];

foreach ($stmt->fetchAll() as $row) {

    $assignments[$row['tournament_sport_id']][] =
        $row;
}

$prUsers = query($pdo, "SELECT u.id, u.name, st.id AS assigned FROM users u JOIN roles r ON r.id = u.role_id
    LEFT JOIN tournament_staff st ON st.user_id = u.id AND st.tournament_id = ?
    WHERE r.role_code = 'PUBLIC_RELATIONS' AND u.status = 'ACTIVE' ORDER BY u.name", [$tournamentId])->fetchAll();
$hasOpenSport = (bool) array_filter($tournamentSports, static function ($sport) {
    return in_array($sport['status'], ['OPEN', 'CLOSED'], true);
});

pageHeader($tournament['name'], tournamentId: $tournamentId);
?>

        <p class="text-slate-600">
            จัดการกีฬาและมอบหมายผู้รับผิดชอบ
        </p>

        <?php if ($error): ?>
            <div class="notice notice-danger">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="notice notice-success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <section class="panel panel-body mb-4">
            <h4 class="section-title">ข้อมูลและการเผยแพร่</h4>
            <p>สถานะทัวร์นาเมนต์ <strong><?= e($tournament['status']) ?></strong></p>
            <?php if ($tournament['status'] !== 'DRAFT'): ?>
                <p><a href="../tournament.php?id=<?= $tournamentId ?>">ดูทัวร์นาเมนต์บนเว็บไซต์สาธารณะ</a></p>
            <?php elseif ($hasOpenSport): ?>
                <form method="post" class="mb-3">
                    <?php csrfField(); ?>
                    <button class="button button-success" name="action" value="publish">เผยแพร่ทัวร์นาเมนต์</button>
                </form>
            <?php else: ?>
                <p>ให้ผู้จัดการกีฬาเปิดตารางอย่างน้อยหนึ่งกีฬา แล้วกลับมาที่นี่เพื่อเผยแพร่ทัวร์นาเมนต์</p>
            <?php endif; ?>
            <details <?= $error && postText('action') === 'edit' ? 'open' : '' ?>>
                <summary>แก้ไขข้อมูลทัวร์นาเมนต์</summary>
                <form method="post" class="form-grid gap-4 mt-1">
                    <?php csrfField(); ?>
                    <label class="col-span-12">ชื่อทัวร์นาเมนต์<input class="form-field" name="name" maxlength="200" required value="<?= e($tournament['name']) ?>"></label>
                    <label class="col-span-12">รายละเอียด<textarea class="form-field" name="description"><?= e($tournament['description']) ?></textarea></label>
                    <label class="sm:col-span-6">วันที่เริ่ม<input class="form-field" type="date" name="start_date" required value="<?= e($tournament['start_date']) ?>"></label>
                    <label class="sm:col-span-6">วันที่สิ้นสุด<input class="form-field" type="date" name="end_date" required value="<?= e($tournament['end_date']) ?>"></label>
                    <div><button class="button button-primary" name="action" value="edit">บันทึกข้อมูลทัวร์นาเมนต์</button></div>
                </form>
            </details>
        </section>

        <section class="panel" id="assignments">
            <header class="panel-heading flex items-center justify-between gap-3" id="sports">
                <h2 class="min-w-0">กีฬาในทัวร์นาเมนต์</h2>
                <?php if ($availableSports): ?>
                    <button type="button" class="button button-primary button-sm shrink-0 whitespace-nowrap"
                        data-open-dialog="add-sport" aria-haspopup="dialog" aria-controls="add-sport">+ เพิ่มกีฬา</button>
                <?php endif; ?>
            </header>
            <div class="panel-body">
                <?php if (!$managers): ?>
                    <p class="notice notice-warning">ยังไม่มีบัญชีผู้จัดการกีฬาที่เปิดใช้งาน กรุณาติดต่อผู้ดูแลระบบ</p>
                <?php endif; ?>

                <div class="data-scroll">
                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th scope="col">กีฬา</th>
                                <th scope="col" class="hidden w-28 sm:table-cell">คะแนน</th>
                                <th scope="col" class="w-18 sm:w-28">สถานะ</th>
                                <th scope="col" class="w-26 sm:w-48">ผู้รับผิดชอบ</th>
                                <th scope="col" class="w-13 text-center"><span class="sr-only">จัดการ</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tournamentSports as $sport): ?>
                                <?php
                                $names = $assignments[$sport['id']] ?? [];
                                $assignedName = $names[0]['name'] ?? 'ยังไม่มอบหมาย';
                                ?>
                                <tr>
                                    <td><span class="block truncate font-medium" title="<?= e($sport['sport_name']) ?>"><?= e($sport['sport_name']) ?></span></td>
                                    <td class="hidden sm:table-cell"><?= e($sport['scoring_type']) ?></td>
                                    <td><span class="status-tag status-neutral"><?= e($sport['status']) ?></span></td>
                                    <td>
                                        <div class="flex items-center gap-1.5">
                                            <span class="min-w-0 truncate" title="<?= e($assignedName) ?>"><?= e($assignedName) ?></span>
                                            <?php if (count($names) > 1): ?>
                                                <span class="status-tag status-neutral">+<?= count($names) - 1 ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-center"><?php dialogButton('sport-' . (int) $sport['id'], 'จัดการผู้รับผิดชอบ ' . $sport['sport_name']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$tournamentSports): ?>
                                <tr><td colspan="5" class="text-center">ยังไม่มีกีฬาในทัวร์นาเมนต์</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php foreach ($tournamentSports as $sport): ?>
            <?php $dialogId = 'sport-' . (int) $sport['id']; ?>
            <dialog id="<?= $dialogId ?>" class="table-dialog" aria-labelledby="<?= $dialogId ?>-title">
                <?php dialogHeading($dialogId, 'จัดการผู้รับผิดชอบ · ' . $sport['sport_name']); ?>
                <p class="text-sm text-slate-600 wrap-anywhere"><?= e($sport['scoring_type']) ?> · <?= (int) $sport['match_count'] ?> แมตช์ · อนุมัติ <?= (int) $sport['approved_count'] ?> ผล</p>
                <h3 class="mb-2 font-medium">ผู้รับผิดชอบปัจจุบัน</h3>
                <?php if (empty($assignments[$sport['id']])): ?>
                    <p class="text-sm text-slate-600">ยังไม่มอบหมาย</p>
                <?php else: ?>
                    <ul class="item-list mb-4">
                        <?php foreach ($assignments[$sport['id']] as $manager): ?>
                            <li class="item-row flex items-center justify-between gap-2">
                                <span class="min-w-0 wrap-anywhere"><?= e($manager['name']) ?></span>
                                <form method="post" class="shrink-0">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="tournament_sport_id" value="<?= (int) $sport['id'] ?>">
                                    <input type="hidden" name="manager_id" value="<?= (int) $manager['id'] ?>">
                                    <button class="button button-outline-danger button-sm" name="action" value="remove_manager"
                                        aria-label="ถอนมอบหมาย <?= e($manager['name']) ?>">ถอนมอบหมาย</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($managers): ?>
                    <form method="post" class="flex items-end gap-2">
                        <?php csrfField(); ?>
                        <input type="hidden" name="tournament_sport_id" value="<?= (int) $sport['id'] ?>">
                        <label class="min-w-0 flex-1">ผู้จัดการกีฬา
                            <select class="form-field" name="manager_id" required>
                                <option value="">เลือกผู้จัดการ</option>
                                <?php foreach ($managers as $manager): ?>
                                    <option value="<?= (int) $manager['id'] ?>"><?= e($manager['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="button button-primary shrink-0" name="action" value="assign_manager">มอบหมาย</button>
                    </form>
                <?php else: ?>
                    <p class="mb-0 text-sm text-slate-600">ยังไม่มีบัญชีผู้จัดการกีฬาที่เปิดใช้งาน</p>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>

        <?php if ($availableSports): ?>
            <dialog id="add-sport" class="table-dialog" aria-labelledby="add-sport-title">
                <?php dialogHeading('add-sport', 'เพิ่มกีฬา'); ?>
                <form method="post" class="flex items-end gap-2">
                    <?php csrfField(); ?>
                    <label class="min-w-0 flex-1">กีฬา
                        <select class="form-field" name="sport_id" required>
                            <option value="">เลือกกีฬา</option>
                            <?php foreach ($availableSports as $availableSport): ?>
                                <option value="<?= (int) $availableSport['id'] ?>"><?= e($availableSport['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="button button-primary shrink-0" name="action" value="add_sport">เพิ่มกีฬา</button>
                </form>
            </dialog>
        <?php endif; ?>

        <?php $prNames = array_column(array_filter($prUsers, static fn ($member) => $member['assigned']), 'name'); ?>
        <section class="panel mt-4" id="pr">
            <header class="panel-heading flex items-center justify-between gap-3">
                <h2 class="min-w-0">ประชาสัมพันธ์</h2>
                <?php if ($prUsers): ?>
                    <button type="button" class="button button-outline-primary button-sm shrink-0 whitespace-nowrap"
                        data-open-dialog="assign-pr" aria-haspopup="dialog" aria-controls="assign-pr">มอบหมาย</button>
                <?php endif; ?>
            </header>
            <p class="m-0 px-4 py-3 text-sm text-slate-600 wrap-anywhere sm:px-6">
                <?= $prNames ? e(implode(', ', $prNames)) : ($prUsers ? 'ยังไม่มอบหมาย' : 'ยังไม่มีบัญชีประชาสัมพันธ์ที่เปิดใช้งาน') ?>
            </p>
        </section>

        <?php if ($prUsers): ?>
            <dialog id="assign-pr" class="table-dialog" aria-labelledby="assign-pr-title">
                <?php dialogHeading('assign-pr', 'มอบหมายประชาสัมพันธ์'); ?>
                <form method="post" class="flex items-end gap-2">
                    <?php csrfField(); ?>
                    <label class="min-w-0 flex-1">บัญชีประชาสัมพันธ์
                        <select class="form-field" name="pr_id" required>
                            <option value="">เลือกประชาสัมพันธ์</option>
                            <?php foreach ($prUsers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>"><?= e($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="button button-primary shrink-0" name="action" value="assign_pr">มอบหมาย</button>
                </form>
            </dialog>
        <?php endif; ?>
<details class="panel panel-body mt-6">
    <summary>ลบทัวร์นาเมนต์</summary>
    <p class="mt-3">ทัวร์นาเมนต์ ตาราง ผล และข่าวจะถูกซ่อนจนกว่าจะกู้คืนจากหน้าเลือกทัวร์นาเมนต์</p>
    <form method="post">
        <?php csrfField(); ?>
        <button class="button button-outline-danger" name="action" value="delete">ยืนยันลบทัวร์นาเมนต์</button>
    </form>
</details>
<script src="/sport_v4/assets/js/dialogs.js" defer></script>
<?php pageFooter(); ?>
