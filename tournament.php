<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';
require_once __DIR__ . '/config/matches.php';
require_once __DIR__ . '/config/public_tables.php';

$id = requestId($_GET['id'] ?? null);
$tournament = query($pdo, 'SELECT t.* FROM tournaments t WHERE t.id = ? AND ' . PUBLIC_TOURNAMENT, [$id])->fetch();
if (!$tournament) {
    stopRequest(404, 'ไม่พบทัวร์นาเมนต์ที่เผยแพร่');
}
$sports = query($pdo, 'SELECT ts.id, s.name, team.name AS team_name
    FROM tournament_sports ts JOIN sports s ON s.id = ts.sport_id
    LEFT JOIN team_sport_entries entry ON entry.tournament_sport_id = ts.id
    LEFT JOIN teams team ON team.id = entry.team_id
    WHERE ts.tournament_id = ? AND ' . PUBLIC_SPORT . ' ORDER BY s.name, team.name', [$id])->fetchAll();
$teamsBySport = [];
foreach ($sports as $sport) {
    $teamsBySport[$sport['name']][] = $sport['team_name'];
}
$scope = MATCH_SELECT . ' WHERE t.id = ? AND ' . PUBLIC_TOURNAMENT . ' AND ' . PUBLIC_SPORT;
$matches = query($pdo, $scope . ' ORDER BY m.match_date, m.match_time, m.id', [$id])->fetchAll();
// แสดงคู่แข่งขันจากตารางทั้งหมด และใช้เฉพาะผลที่อนุมัติในส่วนสรุปคะแนน
$results = array_filter($matches, static function ($match) {
    return $match['result_status'] === 'APPROVED' && $match['score_a'] !== null;
});
pageHeader($tournament['name'], true);
?>
<p><a href="index.php">กลับหน้ารวมทัวร์นาเมนต์</a></p>
<?php if ($tournament['start_date']): ?><p><?= e($tournament['start_date'] . ' ถึง ' . $tournament['end_date']) ?></p><?php endif; ?>
<?php if ($tournament['description']): ?><p><?= nl2br(e($tournament['description'])) ?></p><?php endif; ?>
<section class="mb-4">
    <h2 class="section-title">กีฬาและทีมที่เข้าร่วม</h2>
    <?php if (!$teamsBySport): ?><p>ยังไม่มีกีฬาที่เปิดตาราง</p><?php endif; ?>
    <ul class="item-list">
        <?php foreach ($teamsBySport as $name => $teams): ?>
            <li class="item-row"><strong><?= e($name) ?></strong> · <?= e(implode(', ', array_filter($teams, static fn ($team) => $team !== null)) ?: 'ยังไม่มีทีม') ?></li>
        <?php endforeach; ?>
    </ul>
</section>
<section class="mb-4"><h2 class="section-title">ตารางการแข่งขัน</h2><?php publicMatches($matches); ?></section>
<section id="results"><h2 class="section-title">ผลการแข่งขันที่อนุมัติแล้ว</h2><?php publicMatches($results, true); ?></section>
<?php pageFooter(); ?>
