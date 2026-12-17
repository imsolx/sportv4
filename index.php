<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';
require_once __DIR__ . '/config/matches.php';
require_once __DIR__ . '/config/news.php';
require_once __DIR__ . '/config/public_tables.php';

$tournaments = query($pdo, 'SELECT t.id, t.name, t.start_date, t.end_date FROM tournaments t WHERE '
    . PUBLIC_TOURNAMENT . ' ORDER BY t.start_date DESC, t.id DESC')->fetchAll();
$publicMatches = MATCH_SELECT . ' WHERE ' . PUBLIC_TOURNAMENT . ' AND ' . PUBLIC_SPORT;
// แสดงตารางวันนี้และวันถัดไปก่อน หากมีแมตช์ย้อนหลังให้เรียงวันที่ล่าสุดขึ้นก่อน
$matches = query($pdo, $publicMatches . ' ORDER BY (m.match_date < CURRENT_DATE()),
    CASE WHEN m.match_date >= CURRENT_DATE() THEN m.match_date END,
    CASE WHEN m.match_date < CURRENT_DATE() THEN m.match_date END DESC, m.match_time, m.id LIMIT 10')->fetchAll();
$results = query($pdo, $publicMatches . ' AND ' . APPROVED_RESULT . ' ORDER BY mr.approved_at DESC, mr.id DESC LIMIT 10')->fetchAll();
$posts = query($pdo, "SELECT p.*, t.name AS tournament_name FROM pr_posts p JOIN tournaments t ON t.id = p.tournament_id
    WHERE p.status = 'PUBLISHED' AND " . PUBLIC_TOURNAMENT . ' ORDER BY p.published_at DESC, p.id DESC LIMIT 4')->fetchAll();

pageHeader('ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา', true, null, [
    '#schedule' => 'ดูตารางแข่งขัน',
    '#results' => 'ดูผลการแข่งขัน',
]);
?>
<section class="public-section">
    <h2 class="section-title">ทัวร์นาเมนต์ที่เผยแพร่</h2>
    <?php if (!$tournaments): ?>
        <p class="text-slate-600">ยังไม่มีทัวร์นาเมนต์ที่เผยแพร่</p>
    <?php else: ?>
    <div class="item-list">
        <?php foreach ($tournaments as $tournament): ?>
            <a class="item-row item-link" href="tournament.php?id=<?= (int) $tournament['id'] ?>">
                <strong><?= e($tournament['name']) ?></strong>
                <?php if ($tournament['start_date']): ?><span class="mt-1 block text-sm text-slate-600"><?= e($tournament['start_date'] . ' ถึง ' . $tournament['end_date']) ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<section class="public-section" id="schedule"><h2 class="section-title">ตารางแข่งขัน</h2><?php publicMatches($matches); ?></section>
<section class="public-section" id="results"><h2 class="section-title">ผลการแข่งขันที่อนุมัติแล้ว</h2><?php publicMatches($results, true); ?></section>
<section><h2 class="section-title">ข่าวประชาสัมพันธ์ล่าสุด</h2><?php newsCards($posts); ?></section>
<?php pageFooter(); ?>
