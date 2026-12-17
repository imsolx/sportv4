<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/layout.php';
require_once __DIR__ . '/config/tournament_access.php';
requireLogin();

$roles = [
    'SYSTEM_ADMIN' => 'ผู้ดูแลระบบ',
    'OPERATION_ADMIN' => 'ผู้จัดการทัวร์นาเมนต์',
    'SPORT_MANAGER' => 'ผู้จัดการกีฬา',
    'MATCH_OFFICIAL' => 'เจ้าหน้าที่บันทึกผล',
    'PUBLIC_RELATIONS' => 'เจ้าหน้าที่ประชาสัมพันธ์',
];

$role = $_SESSION['role'];
if (!isset($roles[$role])) {
    stopRequest(403, 'ไม่มีสิทธิ์เข้าถึง');
}
// งานดูแลบัญชีและชนิดกีฬาส่วนกลางเปิดได้โดยไม่ต้องเลือกทัวร์นาเมนต์
$tournament = $role === 'SYSTEM_ADMIN' ? null : selectedTournament($pdo);
$id = (int) ($tournament['id'] ?? 0);
$links = [
    'SYSTEM_ADMIN' => ['admin/users.php' => 'จัดการบัญชีผู้ใช้', 'admin/sports.php' => 'จัดการกีฬาและตั้งค่าคะแนน'],
    'OPERATION_ADMIN' => ['operation/manage.php?id=' . $id => 'จัดการทัวร์นาเมนต์'],
    'SPORT_MANAGER' => ['manager/sports.php?tournament=' . $id => 'จัดการกีฬาที่ได้รับมอบหมาย'],
    'MATCH_OFFICIAL' => ['official/matches.php?tournament=' . $id => 'แมตช์ที่ได้รับมอบหมาย'],
    'PUBLIC_RELATIONS' => ['pr/posts.php?tournament=' . $id => 'จัดการข่าวประชาสัมพันธ์'],
][$role];
pageHeader($tournament ? $tournament['name'] : $roles[$role], tournamentId: $id);
?>
<p><strong><?= e($_SESSION['name']) ?></strong> · <?= e($roles[$role]) ?></p>
<?php if ($tournament): ?>
    <section class="panel panel-body mb-4">
        <h2 class="section-title">รายละเอียดทัวร์นาเมนต์</h2>
        <p><?= e(tournamentDates($tournament)) ?> · <?= e(tournamentStatusLabel($tournament['status'])) ?></p>
        <?php if ($tournament['description']): ?><p class="mb-0 wrap-anywhere"><?= nl2br(e($tournament['description'])) ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<div class="flex flex-wrap gap-2">
    <?php foreach ($links as $url => $label): ?>
        <a class="button button-primary" href="<?= e($url) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<?php pageFooter(); ?>
