<?php
require 'db.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../html/login.html');
    exit;
}

$login = trim($_POST['login'] ?? '');
$password = trim($_POST['password'] ?? '');

if ($login === '' || $password === '') {
    header('Location: ../html/login.html?error=missing');
    exit;
}

try {
    // Allow login by email or username
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE email = :email OR username = :username LIMIT 1');
    $stmt->execute([':email' => $login, ':username' => $login]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        header('Location: ../html/login.html?error=invalid');
        exit;
    }

    // Successful login
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    session_regenerate_id(true);

    header('Location: ../php/dashboard.php'); // Redirect to dashboard page
    exit;
} catch (Exception $e) {
    // Log error for debugging
    error_log('Login error: ' . $e->getMessage());
    error_log('Stack: ' . $e->getTraceAsString());
    header('Location: ../html/login.html?error=server');
    exit;
}
