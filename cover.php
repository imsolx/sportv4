<?php

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/matches.php';
require_once __DIR__ . '/config/news.php';

// ตรวจสถานะข่าวและทัวร์นาเมนต์ก่อนส่งไฟล์จากโฟลเดอร์ที่ปิดการเข้าถึงโดยตรง
$filename = query($pdo, "SELECT p.cover_image FROM pr_posts p JOIN tournaments t ON t.id = p.tournament_id
    WHERE p.id = ? AND p.status = 'PUBLISHED' AND " . PUBLIC_TOURNAMENT, [requestId($_GET['id'] ?? null)])->fetchColumn();
if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $filename, $parts)) {
    stopRequest(404, 'ไม่พบภาพปกที่เผยแพร่');
}
$path = __DIR__ . '/database/covers/' . $filename;
if (!is_file($path)) {
    stopRequest(404, 'ไม่พบภาพปกที่เผยแพร่');
}
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . array_search($parts[1], COVER_TYPES, true));
header('Content-Length: ' . filesize($path));
readfile($path);
