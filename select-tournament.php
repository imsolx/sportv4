<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';
require_once __DIR__ . '/config/tournament_access.php';
requireLogin();

$role = $_SESSION['role'];
if ($role === 'SYSTEM_ADMIN') {
    redirect('dashboard.php');
}
$canManage = $role === 'OPERATION_ADMIN';
$scope = tournamentScope($role);
$userId = (int) $_SESSION['user_id'];
// การ์ดและรายการกู้คืนใช้ฐานข้อมูลเดียวกัน โดยแยกด้วย deleted_at
$tournaments = query($pdo, "SELECT t.*, (SELECT COUNT(*) FROM tournament_sports ts
    WHERE ts.tournament_id = t.id) AS sport_count FROM tournaments t
    WHERE t.deleted_at IS NULL AND ($scope) ORDER BY t.start_date DESC, t.id DESC", [$userId])->fetchAll();
$deleted = $canManage ? query($pdo, 'SELECT id, name, deleted_at FROM tournaments
    WHERE created_by = ? AND deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC', [$userId])->fetchAll() : [];

$messages = ['deleted' => 'ลบทัวร์นาเมนต์แล้ว สามารถกู้คืนได้จากรายการที่ลบ',
    'restored' => 'กู้คืนทัวร์นาเมนต์แล้ว'];
$success = $messages[is_string($_GET['success'] ?? null) ? $_GET['success'] : ''] ?? '';
pageHeader('เลือกทัวร์นาเมนต์');
alerts('', $success);
?>
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <p class="mb-0 text-slate-600">เลือกทัวร์นาเมนต์เพื่อเปิดแดชบอร์ดตามหน้าที่ของคุณ</p>
    <?php if ($canManage): ?>
        <a class="button button-primary" href="operation/tournaments.php">สร้างทัวร์นาเมนต์</a>
    <?php endif; ?>
</div>
<?php if (!$tournaments): ?>
    <p class="notice notice-info"><?= $canManage ? 'ยังไม่มีทัวร์นาเมนต์ กดสร้างทัวร์นาเมนต์เพื่อเริ่มจัดการแข่งขัน' : 'ยังไม่มีทัวร์นาเมนต์ที่ได้รับมอบหมาย' ?></p>
<?php endif; ?>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($tournaments as $tournament): ?>
        <article class="panel panel-body flex flex-col items-start">
            <div class="mb-3 flex w-full items-start justify-between gap-3">
                <h2 class="section-title mb-0 wrap-anywhere"><?= e($tournament['name']) ?></h2>
                <span class="status-tag status-neutral"><?= e(tournamentStatusLabel($tournament['status'])) ?></span>
            </div>
            <p class="mb-2 text-sm text-slate-600"><?= e(tournamentDates($tournament)) ?> · <?= (int) $tournament['sport_count'] ?> กีฬา</p>
            <?php if ($tournament['description']): ?>
                <p class="mb-4 line-clamp-3 wrap-anywhere"><?= e($tournament['description']) ?></p>
            <?php endif; ?>
            <a class="button button-primary mt-auto" aria-label="เปิดแดชบอร์ด <?= e($tournament['name']) ?>"
                href="dashboard.php?tournament=<?= (int) $tournament['id'] ?>">เปิดแดชบอร์ด</a>
        </article>
    <?php endforeach; ?>
</div>
<?php if ($deleted): ?>
    <details class="panel panel-body mt-6">
        <summary>ทัวร์นาเมนต์ที่ลบ (<?= count($deleted) ?>)</summary>
        <ul class="item-list mt-3">
            <?php foreach ($deleted as $tournament): ?>
                <li class="item-row flex flex-wrap items-center justify-between gap-2">
                    <span><?= e($tournament['name']) ?></span>
                    <form method="post" action="operation/tournaments.php">
                        <?php csrfField(); ?>
                        <input type="hidden" name="id" value="<?= (int) $tournament['id'] ?>">
                        <button class="button button-outline-primary button-sm" name="action" value="restore">กู้คืน</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>
<?php pageFooter(); ?>
