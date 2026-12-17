<?php

function pageHeader(string $title, bool $public = false, ?array $back = null, array $sectionLinks = [], int $tournamentId = 0): void
{
    // ใช้ส่วนหัวร่วมกัน โดยหน้าสาธารณะมีเฉพาะเมนูสำหรับผู้ชม
    ?>
    <!doctype html>
    <html lang="th">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> | ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา</title>
        <link rel="icon" type="image/png" href="/sport_v4/assets/images/rmutt-logo.png">
        <link href="/sport_v4/assets/css/sport.min.css" rel="stylesheet">
    </head>
    <body>
    <header class="site-header">
        <nav class="site-shell site-header-inner" aria-label="เมนูหลัก">
            <a class="site-brand" href="/sport_v4/" aria-label="ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา - กลับหน้าหลัก">
                <img class="site-logo" src="/sport_v4/assets/images/rmutt-logo.png" alt="ตรามหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี" width="38" height="51">
                <span class="site-brand-text">ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา</span>
            </a>
            <div class="flex flex-wrap gap-2">
                <?php if ($public): ?>
                    <a class="button button-on-dark button-sm" href="/sport_v4/news.php">ข่าวประชาสัมพันธ์</a>
                <?php else: ?>
                    <?php if (($_SESSION['role'] ?? '') === 'SYSTEM_ADMIN'): ?>
                        <a class="button button-on-dark button-sm" href="/sport_v4/dashboard.php">หน้าหลักทีมงาน</a>
                    <?php else: ?>
                        <?php if ($tournamentId): ?>
                            <a class="button button-on-dark button-sm" href="/sport_v4/dashboard.php?tournament=<?= $tournamentId ?>">แดชบอร์ด</a>
                        <?php endif; ?>
                        <a class="button button-on-dark button-sm" href="/sport_v4/select-tournament.php">เลือกทัวร์นาเมนต์</a>
                    <?php endif; ?>
                    <form method="post" action="/sport_v4/logout.php">
                        <?php csrfField(); ?>
                        <button class="button button-on-dark button-sm">ออกจากระบบ</button>
                    </form>
                <?php endif; ?>
            </div>
        </nav>
    </header>
    <main class="site-shell py-6 sm:py-9">
        <?php if ($back): ?>
            <a class="mb-3 inline-block text-sm" href="<?= e($back[0]) ?>"><?= e($back[1]) ?></a>
        <?php endif; ?>
        <?php if ($sectionLinks): ?>
            <div class="public-hero">
                <h1 class="site-heading"><?= e($title) ?></h1>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($sectionLinks as $target => $label): ?>
                        <a class="button <?= $target === array_key_first($sectionLinks) ? 'button-primary' : 'button-outline-primary' ?>" href="<?= e($target) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <h1 class="site-heading"><?= e($title) ?></h1>
        <?php endif; ?>
    <?php
}

function pageFooter(): void
{
    echo '</main></body></html>';
}

function dialogButton(string $id, string $label): void
{
    ?>
    <button type="button" class="button button-outline dialog-trigger" data-open-dialog="<?= e($id) ?>"
        aria-haspopup="dialog" aria-controls="<?= e($id) ?>" aria-label="<?= e($label) ?>" title="<?= e($label) ?>">
        <span aria-hidden="true">⋯</span>
    </button>
    <?php
}

function dialogHeading(string $id, string $title): void
{
    ?>
    <div class="mb-4 flex items-start justify-between gap-3">
        <h2 class="section-title mb-0 wrap-anywhere" id="<?= e($id) ?>-title"><?= e($title) ?></h2>
        <form method="dialog">
            <button class="button button-outline dialog-trigger" aria-label="ปิดหน้าต่าง" autofocus>
                <span aria-hidden="true">×</span>
            </button>
        </form>
    </div>
    <?php
}

function csrfField(): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
    <?php
}

function alerts(string $error = '', string $success = ''): void
{
    if ($error !== '') {
        echo '<div role="alert" class="notice notice-danger">' . e($error) . '</div>';
    }
    if ($success !== '') {
        echo '<div role="status" class="notice notice-success">' . e($success) . '</div>';
    }
}
