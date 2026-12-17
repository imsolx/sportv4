<?php

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/matches.php';
require_once __DIR__ . '/../config/tournament_access.php';
requireRole(['PUBLIC_RELATIONS']);

$tournament = selectedTournament($pdo);
$id = (int) $tournament['id'];
$posts = query($pdo, 'SELECT id, title, status, published_at FROM pr_posts WHERE tournament_id = ? ORDER BY id DESC', [$id])->fetchAll();
$matches = query($pdo, MATCH_SELECT . ' WHERE t.id = ? AND ' . PUBLIC_SPORT . ' ORDER BY m.match_date, m.match_time, m.id',
    [$id])->fetchAll();
pageHeader('จัดการข่าวประชาสัมพันธ์', tournamentId: $id);
?>
    <p><?= e($tournament['name']) ?> · <?= e(tournamentStatusLabel($tournament['status'])) ?></p>
    <p><a class="button button-primary" href="edit.php?tournament=<?= $id ?>">สร้างข่าวประชาสัมพันธ์</a></p>
    <h2 class="section-title">ข่าวของทัวร์นาเมนต์</h2>
    <?php if (!$posts): ?><p>ยังไม่มีข่าว กดสร้างข่าวเพื่อเริ่มเขียน</p><?php endif; ?>
    <ul class="item-list mb-4">
        <?php foreach ($posts as $post): ?>
            <li class="item-row flex flex-wrap gap-2 items-center">
                <a href="edit.php?id=<?= (int) $post['id'] ?>"><?= e($post['title']) ?></a>
                <span class="status-tag status-neutral"><?= e($post['status']) ?></span>
                <?php if ($post['status'] === 'PUBLISHED' && $tournament['status'] !== 'DRAFT'): ?>
                    <a href="../news.php?id=<?= (int) $post['id'] ?>">เปิดข่าวสาธารณะ</a>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <h2 class="section-title">ตารางแข่งขันและผลที่อนุมัติ</h2>
    <?php if (!$matches): ?><p>ยังไม่มีกีฬาที่เปิดตารางแข่งขัน</p><?php endif; ?>
    <ul class="item-list">
        <?php foreach ($matches as $match): ?>
            <li class="item-row">
                <?= e($match['sport_name'] . ' · ' . $match['stage_name'] . ' · ' . $match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?>
                <br><?= e($match['result_status'] === 'APPROVED' && $match['score_a'] !== null ? scoreLabel($match) : matchLabel($match)) ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php pageFooter(); ?>
