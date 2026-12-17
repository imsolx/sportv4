<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/matches.php';
require_once __DIR__ . '/../config/tournament_access.php';
requireRole(['MATCH_OFFICIAL']);
$tournament = selectedTournament($pdo);
$tournamentId = (int) $tournament['id'];

$matches = query($pdo, MATCH_SELECT . ' WHERE m.official_id = ? AND t.id = ? ORDER BY m.match_date, m.match_time, m.id',
    [$_SESSION['user_id'], $tournamentId])->fetchAll();
pageHeader('แมตช์ที่ได้รับมอบหมาย', tournamentId: $tournamentId);
?>
<?php if (!$matches): ?>
    <p class="notice notice-info">ยังไม่มีการแข่งขันที่ได้รับมอบหมาย กรุณาติดต่อผู้จัดการกีฬา</p>
<?php else: ?>
    <div class="data-scroll">
        <table class="data-table bg-white align-middle">
            <thead><tr><th>ทัวร์นาเมนต์ / กีฬา</th><th>รอบ / คู่แข่งขัน</th><th>วันและเวลา</th><th>การแข่งขัน</th><th>ผล</th><th>จัดการผล</th></tr></thead>
            <tbody>
            <?php foreach ($matches as $match): ?>
                <tr>
                    <td><?= e($match['tournament_name']) ?><br><?= e($match['sport_name']) ?></td>
                    <td><?= e($match['stage_name']) ?><br><?= e(matchLabel($match)) ?></td>
                    <td><?= e($match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?></td>
                    <td><?= e($match['status']) ?></td>
                    <td><?= e($match['result_status'] ?? 'ยังไม่บันทึก') ?></td>
                    <td><a href="result.php?id=<?= (int) $match['id'] ?>">เปิดผลการแข่งขัน</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php pageFooter(); ?>
