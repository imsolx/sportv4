<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/tournament_access.php';
requireRole(['SPORT_MANAGER']);
$tournament = selectedTournament($pdo);
$tournamentId = (int) $tournament['id'];

$sports = query($pdo, 'SELECT ts.id, ts.status, s.name AS sport_name, t.name AS tournament_name,
    (SELECT COUNT(*) FROM competition_stages cs JOIN matches m ON m.stage_id = cs.id
        JOIN match_results mr ON mr.match_id = m.id
        WHERE cs.tournament_sport_id = ts.id AND mr.status = \'PENDING\') AS pending_count
    FROM sport_staff_assignments a JOIN tournament_sports ts ON ts.id = a.tournament_sport_id
    JOIN sports s ON s.id = ts.sport_id JOIN tournaments t ON t.id = ts.tournament_id
    WHERE a.user_id = ? AND t.id = ? AND t.deleted_at IS NULL ORDER BY s.name',
    [$_SESSION['user_id'], $tournamentId])->fetchAll();
pageHeader('กีฬาที่ได้รับมอบหมาย', tournamentId: $tournamentId);
?>
<?php if (!$sports): ?>
    <p class="notice notice-info">ยังไม่มีกีฬาที่ได้รับมอบหมาย กรุณาติดต่อผู้จัดการทัวร์นาเมนต์</p>
<?php endif; ?>
<div class="item-list">
    <?php foreach ($sports as $sport): ?>
        <a class="item-row item-link" href="manage.php?id=<?= (int) $sport['id'] ?>">
            <strong><?= e($sport['sport_name']) ?></strong> · <?= e($sport['tournament_name']) ?>
            <span class="status-tag status-neutral"><?= e($sport['status']) ?></span>
            <?php if ($sport['pending_count']): ?>
                <span class="status-tag status-warning">รอตรวจสอบ <?= (int) $sport['pending_count'] ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
<?php pageFooter(); ?>
