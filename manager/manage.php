<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';

requireRole(['SPORT_MANAGER']);

$userId = (int) $_SESSION['user_id'];
$tournamentSportId = requestId($_GET['id'] ?? null);

$error = '';
$success = is_string($_GET['success'] ?? null) ? $_GET['success'] : '';

// =====================================================
// ตรวจสอบสิทธิ์ในกีฬาที่ได้รับมอบหมาย
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        ts.id,
        ts.status,
        ts.tournament_id,
        t.name AS tournament_name,
        t.start_date,
        t.end_date,
        s.id AS sport_id,
        s.name AS sport_name,
        s.scoring_type

    FROM sport_staff_assignments ssa

    INNER JOIN tournament_sports ts
        ON ts.id = ssa.tournament_sport_id

    INNER JOIN tournaments t
        ON t.id = ts.tournament_id

    INNER JOIN sports s
        ON s.id = ts.sport_id

    WHERE ssa.user_id = ?
      AND ts.id = ?
      AND t.deleted_at IS NULL

    LIMIT 1
");

$stmt->execute([
    $userId,
    $tournamentSportId
]);

$sport = $stmt->fetch();

if (!$sport) {
    http_response_code(403);
    exit('ไม่มีสิทธิ์จัดการกีฬานี้');
}

// =====================================================
// รับข้อมูลจากฟอร์ม
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    try {
        $pdo->beginTransaction();
        query($pdo, 'SELECT id FROM tournaments WHERE id = ? FOR UPDATE', [$sport['tournament_id']]);
        $stmt->execute([$userId, $tournamentSportId]);
        $sport = $stmt->fetch();
        if (!$sport) {
            $pdo->rollBack();
            stopRequest(403, 'ไม่มีสิทธิ์จัดการกีฬานี้');
        }

        // ---------------------------------------------
        // เพิ่มทีมและนำเข้าร่วมกีฬา
        // ---------------------------------------------

        if ($action === 'add_team') {

            $teamName = postText('team_name');

            if ($teamName === '' || mb_strlen($teamName) > 150) {
                throw new Exception('กรุณากรอกชื่อทีมไม่เกิน 150 ตัวอักษร');
            }

            if ($sport['status'] !== 'DRAFT') {
                throw new Exception('ไม่สามารถเพิ่มทีมหลังเปิดการแข่งขันแล้ว');
            }

            // ค้นหาทีมที่มีชื่ออยู่แล้ว
            $stmt = $pdo->prepare("
                SELECT id
                FROM teams
                WHERE name = ?
                ORDER BY id
                LIMIT 1
            ");

            $stmt->execute([$teamName]);

            $team = $stmt->fetch();

            if ($team) {

                $teamId = (int)$team['id'];
            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO teams (name)
                    VALUES (?)
                ");

                $stmt->execute([$teamName]);

                $teamId = (int)$pdo->lastInsertId();
            }

            // นำทีมเข้าร่วมกีฬา
            $stmt = $pdo->prepare("
                INSERT INTO team_sport_entries
                    (tournament_sport_id, team_id)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $tournamentSportId,
                $teamId
            ]);

            $pdo->commit();

            header(
                'Location: manage.php?id=' .
                    $tournamentSportId .
                    '&success=team'
            );
            exit;
        }

        // ---------------------------------------------
        // สร้างรอบการแข่งขัน
        // ---------------------------------------------

        elseif ($action === 'add_stage') {

            if ($sport['status'] !== 'DRAFT') {
                throw new Exception('ไม่สามารถเพิ่มรอบหลังเปิดการแข่งขันแล้ว');
            }

            $stageName = postText('stage_name');

            if ($stageName === '' || mb_strlen($stageName) > 150) {
                throw new Exception('กรุณากรอกชื่อรอบการแข่งขัน');
            }

            $stmt = $pdo->prepare("
                SELECT COALESCE(MAX(stage_order), 0) + 1
                FROM competition_stages
                WHERE tournament_sport_id = ?
            ");

            $stmt->execute([$tournamentSportId]);

            $nextOrder = (int)$stmt->fetchColumn();

            $stmt = $pdo->prepare("
                INSERT INTO competition_stages
                    (tournament_sport_id, stage_name, stage_order)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $tournamentSportId,
                $stageName,
                $nextOrder
            ]);

            $pdo->commit();
            header(
                'Location: manage.php?id=' .
                    $tournamentSportId .
                    '&success=stage'
            );
            exit;
        }

        // ---------------------------------------------
        // สร้างคู่แข่งขัน
        // ---------------------------------------------

        elseif ($action === 'add_match') {

            if ($sport['status'] !== 'DRAFT') {
                throw new Exception('ไม่สามารถเพิ่มแมตช์หลังเปิดการแข่งขันแล้ว');
            }

            $stageId = requestId($_POST['stage_id'] ?? null);
            $teamA = requestId($_POST['team_a'] ?? null);
            $teamB = requestId($_POST['team_b'] ?? null);

            $matchDate = postText('match_date');
            $matchTime = postText('match_time');
            $venue = postText('venue');

            if ($teamA <= 0 || $teamB <= 0 || $teamA === $teamB) {
                throw new Exception('กรุณาเลือกทีมแข่งขันสองทีมที่แตกต่างกัน');
            }

            if (!validDate($matchDate)) {
                throw new Exception('วันที่แข่งขันไม่ถูกต้อง');
            }

            if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $matchTime)) {
                throw new Exception('เวลาแข่งขันไม่ถูกต้อง');
            }

            if ($venue === '' || mb_strlen($venue) > 150) {
                throw new Exception('กรุณากรอกชื่อสนามไม่เกิน 150 ตัวอักษร');
            }

            if (
                ($sport['start_date'] && $matchDate < $sport['start_date']) ||
                ($sport['end_date'] && $matchDate > $sport['end_date'])
            ) {
                throw new Exception('วันที่แข่งขันต้องอยู่ในช่วงทัวร์นาเมนต์');
            }

            // ตรวจสอบรอบและทีมให้อยู่ในกีฬานี้
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM competition_stages
                WHERE id = ?
                  AND tournament_sport_id = ?
            ");

            $stmt->execute([$stageId, $tournamentSportId]);

            if (!(int)$stmt->fetchColumn()) {
                throw new Exception('รอบการแข่งขันไม่ถูกต้อง');
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM team_sport_entries
                WHERE tournament_sport_id = ?
                  AND id IN (?, ?)
            ");

            $stmt->execute([
                $tournamentSportId,
                $teamA,
                $teamB
            ]);

            if ((int)$stmt->fetchColumn() !== 2) {
                throw new Exception('ทีมที่เลือกไม่ได้อยู่ในกีฬานี้');
            }

            // สร้างการแข่งขัน
            query($pdo, 'SELECT id FROM sports WHERE id = ? FOR UPDATE', [$sport['sport_id']]);
            $stmt = $pdo->prepare("
                INSERT INTO matches
                (
                    stage_id,
                    team_a_id,
                    team_b_id,
                    match_date,
                    match_time,
                    venue,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, 'SCHEDULED')
            ");

            $stmt->execute([
                $stageId,
                $teamA,
                $teamB,
                $matchDate,
                $matchTime,
                $venue
            ]);

            $pdo->commit();
            header(
                'Location: manage.php?id=' .
                    $tournamentSportId .
                    '&success=match'
            );
            exit;
        }

        // ---------------------------------------------
        // เปิดตารางการแข่งขัน
        // ---------------------------------------------

        elseif ($action === 'open_sport') {

            if ($sport['status'] !== 'DRAFT') {
                throw new Exception('กีฬานี้ไม่ได้อยู่ในสถานะร่าง');
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM matches m
                INNER JOIN competition_stages cs
                    ON cs.id = m.stage_id
                WHERE cs.tournament_sport_id = ?
            ");

            $stmt->execute([$tournamentSportId]);

            $matchCount = (int)$stmt->fetchColumn();

            if ($matchCount < 1) {
                throw new Exception('กรุณาสร้างการแข่งขันอย่างน้อย 1 แมตช์');
            }

            $stmt = $pdo->prepare("
                UPDATE tournament_sports
                SET status = 'OPEN'
                WHERE id = ?
                  AND status = 'DRAFT'
            ");

            $stmt->execute([$tournamentSportId]);

            $pdo->commit();
            header(
                'Location: manage.php?id=' .
                    $tournamentSportId .
                    '&success=open'
            );
            exit;
        }

        // ---------------------------------------------
        // มอบหมายเจ้าหน้าที่บันทึกผล
        // ---------------------------------------------

        elseif ($action === 'assign_official') {

            if ($sport['status'] !== 'OPEN') {
                throw new Exception('กรุณาเปิดตารางการแข่งขันก่อนมอบหมายเจ้าหน้าที่');
            }

            $matchId = requestId($_POST['match_id'] ?? null);
            $officialId = requestId($_POST['official_id'] ?? null);

            // ตรวจสอบแมตช์ให้อยู่ในกีฬาที่รับผิดชอบ
            $stmt = $pdo->prepare("
                SELECT m.id
                FROM matches m
                INNER JOIN competition_stages cs
                    ON cs.id = m.stage_id
                WHERE m.id = ?
                  AND cs.tournament_sport_id = ?
                  AND m.status = 'SCHEDULED'
                LIMIT 1 FOR UPDATE
            ");

            $stmt->execute([
                $matchId,
                $tournamentSportId
            ]);

            if (!$stmt->fetch()) {
                throw new Exception('ไม่พบแมตช์ที่สามารถมอบหมายได้');
            }

            // ตรวจสอบ Role เจ้าหน้าที่
            $stmt = $pdo->prepare("
                SELECT u.id
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                WHERE u.id = ?
                  AND u.status = 'ACTIVE'
                  AND r.role_code = 'MATCH_OFFICIAL'
                LIMIT 1
            ");

            $stmt->execute([$officialId]);

            if (!$stmt->fetch()) {
                throw new Exception('บัญชีที่เลือกไม่ใช่เจ้าหน้าที่บันทึกผล');
            }

            // เพิ่มเจ้าหน้าที่เป็นทีมงานทัวร์นาเมนต์
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO tournament_staff
                    (tournament_id, user_id)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $sport['tournament_id'],
                $officialId
            ]);

            // มอบหมายเจ้าหน้าที่ให้แมตช์
            $stmt = $pdo->prepare("
                UPDATE matches
                SET official_id = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $officialId,
                $matchId
            ]);

            $pdo->commit();

            header(
                'Location: manage.php?id=' .
                    $tournamentSportId .
                    '&success=official'
            );
            exit;
        } else {
            throw new Exception('คำสั่งไม่ถูกต้อง');
        }
    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            $error = 'ข้อมูลนี้มีอยู่แล้ว หรือข้อมูลสัมพันธ์ไม่ถูกต้อง';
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

// =====================================================
// โหลดทีมที่เข้าร่วม
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        e.id AS entry_id,
        t.name
    FROM team_sport_entries e
    INNER JOIN teams t ON t.id = e.team_id
    WHERE e.tournament_sport_id = ?
    ORDER BY t.name
");

$stmt->execute([$tournamentSportId]);

$teams = $stmt->fetchAll();

// =====================================================
// โหลดรอบการแข่งขัน
// =====================================================

$stmt = $pdo->prepare("
    SELECT *
    FROM competition_stages
    WHERE tournament_sport_id = ?
    ORDER BY stage_order, id
");

$stmt->execute([$tournamentSportId]);

$stages = $stmt->fetchAll();

// =====================================================
// โหลดตารางแข่งขัน
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        m.*,
        cs.stage_name,
        ta.name AS team_a_name,
        tb.name AS team_b_name,
        u.name AS official_name,
        mr.status AS result_status

    FROM matches m

    INNER JOIN competition_stages cs
        ON cs.id = m.stage_id

    INNER JOIN team_sport_entries ea
        ON ea.id = m.team_a_id

    INNER JOIN teams ta
        ON ta.id = ea.team_id

    INNER JOIN team_sport_entries eb
        ON eb.id = m.team_b_id

    INNER JOIN teams tb
        ON tb.id = eb.team_id

    LEFT JOIN users u
        ON u.id = m.official_id
    LEFT JOIN match_results mr ON mr.match_id = m.id

    WHERE cs.tournament_sport_id = ?

    ORDER BY m.match_date, m.match_time, m.id
");

$stmt->execute([$tournamentSportId]);

$matches = $stmt->fetchAll();

// =====================================================
// โหลดเจ้าหน้าที่บันทึกผล
// =====================================================

$stmt = $pdo->query("
    SELECT u.id, u.name
    FROM users u
    INNER JOIN roles r
        ON r.id = u.role_id
    WHERE r.role_code = 'MATCH_OFFICIAL'
      AND u.status = 'ACTIVE'
    ORDER BY u.name
");

$officials = $stmt->fetchAll();

$successMessages = [
    'team' => 'เพิ่มทีมเข้าร่วมกีฬานี้แล้ว',
    'stage' => 'สร้างรอบการแข่งขันแล้ว',
    'match' => 'บันทึกคู่แข่งขัน พร้อมวัน เวลา และสนามแล้ว',
    'open' => 'เปิดตารางการแข่งขันแล้ว สามารถมอบหมายเจ้าหน้าที่บันทึกผลได้',
    'official' => 'บันทึกการมอบหมายเจ้าหน้าที่แล้ว เจ้าหน้าที่สามารถเปิดแมตช์นี้จากบัญชีของตนเองได้',
];
$successMessage = $successMessages[$success] ?? '';
$nextStep = null;
if ($successMessage !== '') {
    if ($sport['status'] === 'DRAFT') {
        if (count($teams) < 2) {
            $nextStep = ['#teams', 'เพิ่มทีมให้ครบอย่างน้อย 2 ทีม', 'เตรียมทีมให้ครบก่อนสร้างคู่แข่งขัน'];
        } elseif (!$stages) {
            $nextStep = ['#stages', 'สร้างรอบการแข่งขัน', 'ทีมพร้อมแล้ว เพิ่มรอบเพื่อจัดคู่แข่งขัน'];
        } elseif (!$matches || $success !== 'match') {
            $nextStep = ['#create-match', 'สร้างคู่แข่งขัน', 'เลือกทีมและรอบ แล้วกำหนดวัน เวลา และสนาม'];
        } else {
            $nextStep = ['#open-schedule', 'ตรวจความพร้อมและเปิดตาราง', 'ตรวจคู่แข่งขันให้ครบก่อนเปิดตาราง เมื่อเปิดแล้วจะเพิ่มทีม รอบ และคู่แข่งขันไม่ได้'];
        }
    } else {
        $pendingMatch = null;
        $unassignedMatch = false;
        foreach ($matches as $item) {
            if ($item['result_status'] === 'PENDING' && $pendingMatch === null) {
                $pendingMatch = $item['id'];
            }
            if ($item['status'] === 'SCHEDULED' && !$item['official_id']) {
                $unassignedMatch = true;
            }
        }
        if ($sport['status'] === 'OPEN' && $unassignedMatch && $officials) {
            $nextStep = ['#assignments', 'มอบหมายเจ้าหน้าที่ให้แมตช์ที่เหลือ', 'เลือกเจ้าหน้าที่สำหรับแต่ละแมตช์ เพื่อให้เจ้าหน้าที่เข้าบันทึกผลได้'];
        } elseif ($sport['status'] === 'OPEN' && $unassignedMatch) {
            $nextStep = ['../dashboard.php', 'กลับหน้าหลักทีมงาน', 'ยังไม่มีบัญชีเจ้าหน้าที่ที่เปิดใช้งาน กรุณาติดต่อผู้ดูแลระบบให้เพิ่มหรือเปิดบัญชีก่อนมอบหมาย'];
        } elseif ($pendingMatch !== null) {
            $nextStep = ['review.php?id=' . (int) $pendingMatch, 'ตรวจสอบผลที่ส่งมา', 'มีผลการแข่งขันรอตรวจสอบ สามารถอนุมัติหรือส่งกลับแก้ไขได้'];
        } else {
            $nextStep = ['#assignments', 'ดูตารางและติดตามผลการแข่งขัน', 'ให้เจ้าหน้าที่เข้าสู่ระบบเพื่อบันทึกและส่งผล จากนั้นกลับมาตรวจสอบผลในตารางนี้'];
        }
    }
}

pageHeader($sport['sport_name'], false,
    ['sports.php?tournament=' . (int) $sport['tournament_id'], 'กลับรายการกีฬา'],
    tournamentId: (int) $sport['tournament_id']);
?>

        <p>
            ทัวร์นาเมนต์:
            <?= e($sport['tournament_name']) ?>
        </p>

        <div class="notice notice-info">
            สถานะกีฬา:
            <strong><?= e($sport['status']) ?></strong>
        </div>

        <?php if ($error): ?>
            <div class="notice notice-danger">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($successMessage !== '' && !$error): ?>
            <div class="notice notice-success" role="status">
                <p class="mb-2"><strong><?= e($successMessage) ?></strong></p>
                <p class="mb-2">ขั้นตอนถัดไป: <?= e($nextStep[2]) ?></p>
                <a class="button button-primary button-sm" href="<?= e($nextStep[0]) ?>"><?= e($nextStep[1]) ?></a>
                <?php if ($success === 'open'): ?>
                    <p class="mt-3 mb-0">การเปิดตารางกีฬายังไม่ใช่การเผยแพร่ทัวร์นาเมนต์ กรุณาแจ้งผู้จัดการทัวร์นาเมนต์ให้เผยแพร่ด้วย เพื่อให้ผู้ชมเห็นตารางบนเว็บไซต์สาธารณะ</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- =========================================== -->
        <!-- 1. เพิ่มทีม -->
        <!-- =========================================== -->

        <div class="panel mb-4" id="teams">

            <div class="panel-heading">
                1. ทีมที่เข้าร่วมการแข่งขัน
            </div>

            <div class="panel-body">

                <?php if ($sport['status'] === 'DRAFT'): ?>

                    <form method="POST" class="mb-3">

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>">

                        <input type="hidden"
                            name="action"
                            value="add_team">

                        <label class="form-label">
                            ชื่อทีม
                        </label>

                        <div class="input-group">

                            <input
                                type="text"
                                name="team_name"
                                class="form-field"
                                maxlength="150"
                                required>

                            <button class="button button-primary">
                                เพิ่มทีม
                            </button>

                        </div>

                    </form>

                <?php endif; ?>

                <table class="data-table single-line-table">

                    <thead>
                        <tr>
                            <th>#</th>
                            <th>ชื่อทีม</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($teams as $index => $team): ?>

                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= e($team['name']) ?></td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$teams): ?>
                            <tr>
                                <td colspan="2">
                                    ยังไม่มีทีมเข้าร่วม
                                </td>
                            </tr>
                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- =========================================== -->
        <!-- 2. รอบการแข่งขัน -->
        <!-- =========================================== -->

        <div class="panel mb-4" id="stages">

            <div class="panel-heading">
                2. รอบการแข่งขัน
            </div>

            <div class="panel-body">

                <?php if ($sport['status'] === 'DRAFT'): ?>

                    <form method="POST" class="mb-3">

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>">

                        <input type="hidden"
                            name="action"
                            value="add_stage">

                        <label class="form-label">
                            ชื่อรอบการแข่งขัน
                        </label>

                        <div class="input-group">

                            <input
                                type="text"
                                name="stage_name"
                                class="form-field"
                                maxlength="150"
                                placeholder="เช่น รอบแรก"
                                required>

                            <button class="button button-primary">
                                เพิ่มรอบ
                            </button>

                        </div>

                    </form>

                <?php endif; ?>

                <table class="data-table single-line-table">

                    <?php foreach ($stages as $stage): ?>

                        <tr>
                            <td><?= e($stage['stage_name']) ?></td>
                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$stages): ?>
                        <tr>
                            <td>ยังไม่มีรอบการแข่งขัน</td>
                        </tr>
                    <?php endif; ?>

                </table>

            </div>

        </div>

        <!-- =========================================== -->
        <!-- 3. สร้างคู่แข่งขัน -->
        <!-- =========================================== -->

        <div class="panel mb-4" id="create-match">

            <div class="panel-heading">
                3. สร้างคู่แข่งขัน
            </div>

            <div class="panel-body">

                <?php if ($sport['status'] === 'DRAFT'): ?>

                    <?php if (count($teams) < 2 || !$stages): ?>

                        <div class="notice notice-warning">
                            กรุณาเพิ่มทีมอย่างน้อย 2 ทีม
                            และสร้างรอบการแข่งขันก่อน
                        </div>

                    <?php else: ?>

                        <form method="POST">

                            <input type="hidden"
                                name="csrf_token"
                                value="<?= e(csrfToken()) ?>">

                            <input type="hidden"
                                name="action"
                                value="add_match">

                            <div class="mb-3">

                                <label class="form-label">
                                    รอบการแข่งขัน
                                </label>

                                <select name="stage_id"
                                    class="form-field"
                                    required>

                                    <?php foreach ($stages as $stage): ?>

                                        <option value="<?= (int)$stage['id'] ?>">
                                            <?= e($stage['stage_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-grid">

                                <div class="md:col-span-6 mb-3">

                                    <label class="form-label">
                                        ทีม A
                                    </label>

                                    <select name="team_a"
                                        class="form-field"
                                        required>

                                        <option value="">
                                            -- เลือกทีม --
                                        </option>

                                        <?php foreach ($teams as $team): ?>

                                            <option value="<?= (int)$team['entry_id'] ?>">
                                                <?= e($team['name']) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="md:col-span-6 mb-3">

                                    <label class="form-label">
                                        ทีม B
                                    </label>

                                    <select name="team_b"
                                        class="form-field"
                                        required>

                                        <option value="">
                                            -- เลือกทีม --
                                        </option>

                                        <?php foreach ($teams as $team): ?>

                                            <option value="<?= (int)$team['entry_id'] ?>">
                                                <?= e($team['name']) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                            </div>

                            <div class="form-grid">

                                <div class="md:col-span-4 mb-3">

                                    <label class="form-label">
                                        วันที่แข่งขัน
                                    </label>

                                    <input type="date"
                                        name="match_date"
                                        class="form-field"
                                        required>

                                </div>

                                <div class="md:col-span-4 mb-3">

                                    <label class="form-label">
                                        เวลาแข่งขัน
                                    </label>

                                    <input type="time"
                                        name="match_time"
                                        class="form-field"
                                        required>

                                </div>

                                <div class="md:col-span-4 mb-3">

                                    <label class="form-label">
                                        สนามแข่งขัน
                                    </label>

                                    <input type="text"
                                        name="venue"
                                        required
                                        class="form-field"
                                        maxlength="150">

                                </div>

                            </div>

                            <button class="button button-primary">
                                บันทึกคู่แข่งขัน
                            </button>

                        </form>

                    <?php endif; ?>

                <?php else: ?>

                    <p class="text-slate-600 mb-0">
                        เปิดตารางการแข่งขันแล้ว
                        ไม่สามารถเพิ่มคู่แข่งขันใน Demo นี้
                    </p>

                <?php endif; ?>

            </div>

        </div>

        <!-- =========================================== -->
        <!-- 4. เปิดการแข่งขัน -->
        <!-- =========================================== -->

        <div class="panel mb-4" id="open-schedule">

            <div class="panel-heading">
                4. เปิดตารางการแข่งขัน
            </div>

            <div class="panel-body">

                <p>
                    จำนวนทีม: <strong><?= count($teams) ?></strong>
                    <br>
                    จำนวนแมตช์: <strong><?= count($matches) ?></strong>
                </p>

                <?php if ($sport['status'] === 'DRAFT'): ?>

                    <?php if (count($matches) > 0): ?>

                        <form method="POST">

                            <input type="hidden"
                                name="csrf_token"
                                value="<?= e(csrfToken()) ?>">

                            <input type="hidden"
                                name="action"
                                value="open_sport">

                            <button
                                type="submit"
                                class="button button-success"
                                onclick="return confirm('ยืนยันเปิดตารางการแข่งขัน?')">

                                เปิดตารางการแข่งขัน

                            </button>

                        </form>

                    <?php else: ?>

                        <div class="notice notice-warning">
                            กรุณาสร้างคู่แข่งขันก่อนเปิดตาราง
                        </div>

                    <?php endif; ?>

                <?php else: ?>

                    <div class="notice notice-success mb-0">
                        เปิดตารางการแข่งขันแล้ว
                    </div>

                <?php endif; ?>

            </div>

        </div>

        <!-- =========================================== -->
        <!-- 5. ตารางแข่งขันและมอบหมายเจ้าหน้าที่ -->
        <!-- =========================================== -->


        <section class="panel mb-4" id="assignments">
            <h2 class="panel-heading">5. ตารางแข่งขันและมอบหมายเจ้าหน้าที่</h2>
            <div class="panel-body">
                <div class="data-scroll">
                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th scope="col">คู่แข่งขัน</th>
                                <th scope="col" class="hidden w-29 lg:table-cell">รอบ</th>
                                <th scope="col" class="hidden w-39 md:table-cell">วัน/เวลา</th>
                                <th scope="col" class="hidden w-28 lg:table-cell">สนาม</th>
                                <th scope="col" class="w-28 sm:w-44">เจ้าหน้าที่</th>
                                <th scope="col" class="w-13 text-center"><span class="sr-only">จัดการ</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matches as $match): ?>
                                <?php
                                $pair = $match['team_a_name'] . ' พบ ' . $match['team_b_name'];
                                $officialName = $match['official_name'] ?? 'ยังไม่มอบหมาย';
                                ?>
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-1.5">
                                            <span class="min-w-0 truncate font-medium" title="<?= e($pair) ?>"><?= e($pair) ?></span>
                                            <?php if ($match['result_status'] === 'PENDING'): ?>
                                                <span class="status-tag status-warning">รอตรวจ</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="hidden lg:table-cell"><span class="block truncate" title="<?= e($match['stage_name']) ?>"><?= e($match['stage_name']) ?></span></td>
                                    <td class="hidden whitespace-nowrap md:table-cell"><?= e($match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?></td>
                                    <td class="hidden lg:table-cell"><span class="block truncate" title="<?= e($match['venue']) ?>"><?= e($match['venue']) ?></span></td>
                                    <td><span class="block truncate" title="<?= e($officialName) ?>"><?= e($officialName) ?></span></td>
                                    <td class="text-center"><?php dialogButton('match-' . (int) $match['id'], 'รายละเอียดแมตช์ ' . $pair); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$matches): ?>
                                <tr><td colspan="6" class="text-center">ยังไม่มีการแข่งขัน</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php foreach ($matches as $match): ?>
            <?php
            $dialogId = 'match-' . (int) $match['id'];
            $pair = $match['team_a_name'] . ' พบ ' . $match['team_b_name'];
            ?>
            <dialog id="<?= $dialogId ?>" class="table-dialog" aria-labelledby="<?= $dialogId ?>-title">
                <?php dialogHeading($dialogId, $pair); ?>
                <p class="text-sm text-slate-600 wrap-anywhere"><?= e($match['stage_name']) ?> · <?= e($match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?> · <?= e($match['venue']) ?></p>
                <p class="wrap-anywhere">เจ้าหน้าที่ <strong><?= e($match['official_name'] ?? 'ยังไม่มอบหมาย') ?></strong></p>

                <?php if ($sport['status'] === 'OPEN' && $match['status'] === 'SCHEDULED' && $officials): ?>
                    <form method="post" class="flex items-end gap-2">
                        <?php csrfField(); ?>
                        <input type="hidden" name="match_id" value="<?= (int) $match['id'] ?>">
                        <label class="min-w-0 flex-1">เจ้าหน้าที่บันทึกผล
                            <select name="official_id" class="form-field" required>
                                <option value="">เลือกเจ้าหน้าที่</option>
                                <?php foreach ($officials as $official): ?>
                                    <option value="<?= (int) $official['id'] ?>" <?= (int) $match['official_id'] === (int) $official['id'] ? 'selected' : '' ?>>
                                        <?= e($official['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="button button-primary shrink-0" name="action" value="assign_official">มอบหมาย</button>
                    </form>
                <?php elseif (in_array($match['result_status'], ['PENDING', 'APPROVED'], true)): ?>
                    <a class="button button-outline-primary" href="review.php?id=<?= (int) $match['id'] ?>">
                        <?= $match['result_status'] === 'PENDING' ? 'ตรวจสอบผล' : 'ดูผลที่อนุมัติ' ?>
                    </a>
                <?php elseif ($sport['status'] === 'OPEN' && $match['status'] === 'SCHEDULED'): ?>
                    <p class="mb-0 text-sm text-slate-600">ยังไม่มีบัญชีเจ้าหน้าที่ที่เปิดใช้งาน</p>
                <?php elseif ($sport['status'] === 'DRAFT'): ?>
                    <p class="mb-0 text-sm text-slate-600">เปิดตารางก่อนมอบหมายเจ้าหน้าที่</p>
                <?php else: ?>
                    <p class="mb-0 text-sm text-slate-600"><?= $match['result_status'] === 'DRAFT' ? 'เจ้าหน้าที่กำลังจัดทำผล' : 'รอเจ้าหน้าที่บันทึกผล' ?></p>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>

        <div class="notice notice-info">

            <strong>ขั้นตอนถัดไป:</strong>

            เมื่อเปิดการแข่งขันและมอบหมายเจ้าหน้าที่แล้ว
            ให้เจ้าหน้าที่บันทึกผล และแจ้งผู้จัดการทัวร์นาเมนต์ให้เผยแพร่ทัวร์นาเมนต์
            <?php if (!$officials): ?>ยังไม่มีบัญชีเจ้าหน้าที่ที่เปิดใช้งาน กรุณาติดต่อผู้ดูแลระบบ<?php endif; ?>

        </div>
<script src="/sport_v4/assets/js/dialogs.js" defer></script>
<?php pageFooter(); ?>
