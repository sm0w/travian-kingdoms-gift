<?php
include_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    $pdo = new PDO(
        "mysql:host=" . SQL_HOST . ";dbname=" . SQL_DB . ";charset=utf8mb4",
        SQL_USER,
        SQL_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $rand = mt_rand(10000, 99999);
    $uname = 'Misafir_' . $rand;
    $email = 'guest_' . time() . '_' . $rand . '@guest.localtest.me';
    $pwHash = password_hash('guest_' . $rand, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("INSERT INTO `global_user` (`username`, `email`, `password`, `avatar_id`) VALUES (?, ?, ?, 18)");
    $stmt->execute([$uname, $email, $pwHash]);
    $uid = (int)$pdo->lastInsertId();

    $_SESSION['lobby_uid'] = $uid;
    $_SESSION['lobby_username'] = $uname;
    $_SESSION['lobby_email'] = $email;
    $_SESSION['mellon_uid'] = $uid;
    $_SESSION['mellon_username'] = $uname;
    $_SESSION['mellon_email'] = $email;
} catch (Throwable $e) {}

header("Location: " . ($lobby_url ?? '/'));
exit();
