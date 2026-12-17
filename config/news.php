<?php

const COVER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function saveCover(array $file): ?string
{
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024 ||
        !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('อัปโหลดภาพไม่สำเร็จ ภาพต้องมีขนาดไม่เกิน 2 MB');
    }
    // ตรวจข้อมูลภาพและ MIME จากไฟล์จริงก่อนสุ่มชื่อจัดเก็บ
    $size = @getimagesize($file['tmp_name']);
    if (!$size || !isset(COVER_TYPES[$size['mime']]) || $size[0] > 6000 || $size[1] > 6000 ||
        (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== $size['mime']) {
        throw new RuntimeException('กรุณาใช้ภาพ JPG, PNG หรือ WebP ขนาดไม่เกิน 6,000 × 6,000 พิกเซล');
    }
    $name = bin2hex(random_bytes(16)) . '.' . COVER_TYPES[$size['mime']];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../database/covers/' . $name)) {
        throw new RuntimeException('ไม่สามารถจัดเก็บภาพปกได้');
    }
    return $name;
}

function newsCards(array $posts): void
{
    if (!$posts) {
        echo '<p class="text-slate-600">ยังไม่มีข่าวที่เผยแพร่</p>';
        return;
    }
    ?>
    <div class="grid items-start gap-4 sm:grid-cols-2">
        <?php foreach ($posts as $post): ?>
            <article class="panel flex items-center gap-3 p-4 sm:gap-4">
                <?php if ($post['cover_image']): ?>
                    <img class="aspect-square w-16 shrink-0 rounded-lg bg-slate-100 object-cover sm:w-20" src="/sport_v4/cover.php?id=<?= (int) $post['id'] ?>" alt="ภาพหน้าปกข่าว" loading="lazy">
                <?php endif; ?>
                <div class="min-w-0 wrap-anywhere">
                    <h3 class="section-title"><a href="/sport_v4/news.php?id=<?= (int) $post['id'] ?>"><?= e($post['title']) ?></a></h3>
                    <p class="text-sm text-slate-600 mb-0"><?= e($post['tournament_name']) ?> · <?= e($post['published_at']) ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
}
