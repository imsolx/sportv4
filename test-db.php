<?php

require_once __DIR__ . '/config/bootstrap.php';
requireRole(['SYSTEM_ADMIN']);

// ตรวจสอบชื่อฐานข้อมูลที่เชื่อมต่อจริง
$stmt = $pdo->query("SELECT DATABASE() AS db_name");
$database = $stmt->fetch();

// ตรวจสอบจำนวนตาราง
$stmt = $pdo->query("
    SELECT COUNT(*) AS total
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_TYPE = 'BASE TABLE'
");

$result = $stmt->fetch();

echo "<h2>Sport V4</h2>";
echo "<p>Database: " . e($database['db_name']) . "</p>";
echo "<p>Database connected successfully.</p>";
echo "<p>Total tables: " . (int)$result['total'] . "</p>";
