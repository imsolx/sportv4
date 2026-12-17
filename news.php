<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';
require_once __DIR__ . '/config/matches.php';
require_once __DIR__ . '/config/news.php';

$publicPosts = "SELECT p.*, t.name AS tournament_name FROM pr_posts p JOIN tournaments t ON t.id = p.tournament_id
    WHERE p.status = 'PUBLISHED' AND " . PUBLIC_TOURNAMENT;
if (isset($_GET['id'])) {
    $id = requestId($_GET['id']);
    $post = query($pdo, $publicPosts . ' AND p.id = ?', [$id])->fetch();
    if (!$post) {
        stopRequest(404, 'ไม่พบข่าวที่เผยแพร่');
    }
    $result = null;
    if ($post['result_id']) {
        $result = query($pdo, MATCH_SELECT . ' WHERE mr.id = ? AND t.id = ? AND ' . PUBLIC_TOURNAMENT
            . ' AND ' . PUBLIC_SPORT . ' AND ' . APPROVED_RESULT, [$post['result_id'], $post['tournament_id']])->fetch();
    }
    pageHeader($post['title'], true);
    ?>
    <p><a href="news.php">กลับรายการข่าว</a></p>
    <p class="text-slate-600">
        <a href="tournament.php?id=<?= (int) $post['tournament_id'] ?>"><?= e($post['tournament_name']) ?></a>
        · <?= e($post['published_at']) ?>
    </p>
    <?php if ($post['cover_image']): ?>
        <img class="mb-4 h-auto max-h-[28rem] max-w-full rounded-xl" src="cover.php?id=<?= $id ?>" alt="ภาพหน้าปกข่าว">
    <?php endif; ?>
    <article class="panel panel-body wrap-anywhere"><?= nl2br(e($post['content'])) ?></article>
    <?php if ($result): ?>
        <p class="notice notice-info mt-3"><?= e($result['sport_name'] . ' · ' . scoreLabel($result)) ?></p>
    <?php endif; ?>
    <?php
} else {
    $posts = query($pdo, $publicPosts . ' ORDER BY p.published_at DESC, p.id DESC')->fetchAll();
    pageHeader('ข่าวประชาสัมพันธ์', true);
    newsCards($posts);
}
pageFooter();
