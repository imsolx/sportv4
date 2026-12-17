<?php

// อนุญาตให้รันผ่าน PowerShell เท่านั้น
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied');
}

require_once __DIR__ . '/../config/bootstrap.php';

// ข้อมูลบัญชีทดลอง
$users = [
    ['System Admin', 'admin@sport.local', 'SYSTEM_ADMIN'],
    ['Operation Admin', 'operation@sport.local', 'OPERATION_ADMIN'],
    ['Sport Manager', 'manager@sport.local', 'SPORT_MANAGER'],
    ['Match Official', 'official@sport.local', 'MATCH_OFFICIAL'],
    ['Public Relations', 'pr@sport.local', 'PUBLIC_RELATIONS']
];

$password = getenv('SPORT_DEMO_PASSWORD');
if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
    fwrite(STDERR, "Set SPORT_DEMO_PASSWORD to a password of 8–72 bytes before running the seed.\n");
    exit(1);
}

// ค้นหา Role
$findRole = $pdo->prepare("
    SELECT id
    FROM roles
    WHERE role_code = ?
    LIMIT 1
");

// ตรวจสอบบัญชีที่มีอยู่
$findUser = $pdo->prepare("
    SELECT id
    FROM users
    WHERE email = ?
    LIMIT 1
");

// สร้างบัญชีผู้ใช้
$insertUser = $pdo->prepare("
    INSERT INTO users (
        role_id,
        name,
        email,
        password_hash,
        status
    )
    VALUES (?, ?, ?, ?, 'ACTIVE')
");

foreach ($users as $user) {

    [$name, $email, $roleCode] = $user;

    $findRole->execute([$roleCode]);
    $role = $findRole->fetch();

    if (!$role) {
        echo "Role not found: $roleCode\n";
        continue;
    }

    $findUser->execute([$email]);

    if ($findUser->fetch()) {
        echo "Already exists: $email\n";
        continue;
    }

    $insertUser->execute([
        $role['id'],
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT)
    ]);

    echo "Created: $email\n";
}

echo "\nSeed completed.\n";
