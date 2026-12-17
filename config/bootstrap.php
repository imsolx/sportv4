<?php

// เริ่มต้น Session
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'use_strict_mode' => 1,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

// ตั้งค่าฐานข้อมูล
$host = '127.0.0.1';
$dbname = 'sportv4';
$username = 'root';
$password = '';

try {
    // เชื่อมต่อฐานข้อมูล MariaDB ด้วย PDO
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('ERROR: ไม่สามารถเชื่อมต่อฐานข้อมูลได้');
}

// ฟังก์ชันป้องกัน XSS ตอนแสดงข้อความ
function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ตรวจสอบ Login
function requireLogin()
{
    global $pdo;
    // อ่านสถานะบัญชีจากฐานข้อมูลทุกครั้ง เพื่อให้การปิดบัญชีมีผลกับเซสชันที่เปิดอยู่
    if (!empty($_SESSION['user_id'])) {
        $user = query($pdo, "SELECT u.name, r.role_code FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.status = 'ACTIVE'", [$_SESSION['user_id']])->fetch();
        if ($user) {
            $_SESSION['role'] = $user['role_code'];
            $_SESSION['name'] = $user['name'];
            return;
        }
    }
    $_SESSION = [];
    redirect('/sport_v4/login.php');
}

// ตรวจสอบ Role
function requireRole($roles)
{
    requireLogin();

    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('403 - ไม่มีสิทธิ์เข้าถึง');
    }
}

// สร้าง CSRF Token
function csrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// ตรวจสอบ CSRF Token
function verifyCsrf()
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(403);
        exit('คำขอไม่ถูกต้อง');
    }
}

function query(PDO $pdo, string $sql, array $parameters = []): PDOStatement
{
    // ส่งค่าจากฟอร์มและ URL ผ่านพารามิเตอร์ของคำสั่ง SQL
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameters);
    return $stmt;
}

function redirect(string $url): void
{
    http_response_code(303);
    header('Location: ' . $url);
    exit;
}

function postText(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function requestId($value): int
{
    return is_scalar($value) ? (int) filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 4294967295],
    ]) : 0;
}

function validDate(string $value): bool
{
    if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function stopRequest(int $status, string $message): void
{
    http_response_code($status);
    exit($message);
}
