<?php
require 'db.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../html/signUp.html');
    exit;
}

$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');
$password_confirm = trim($_POST['password_confirm'] ?? '');

// Basic validation
$errors = [];
if ($username === '' || strlen($username) < 3) {
    $errors[] = 'Username must be at least 3 characters.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Invalid email address.';
}
if (strlen($password) < 6) {
    $errors[] = 'Password must be at least 6 characters.';
}
if ($password !== $password_confirm) {
    $errors[] = 'Passwords do not match.';
}

if ($errors) {
    // In production, show errors nicely; here we just print and stop.
    foreach ($errors as $err) echo '<p>' . htmlspecialchars($err) . '</p>';
    echo '<p><a href="../html/signUp.html">Go back</a></p>';
    exit;
}

try {
    // Check uniqueness of username/email
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email');
    $stmt->execute([':username' => $username, ':email' => $email]);
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Registration failed. Please try again.';
        header('Location: ../html/signUp.html');
        exit;
    }

    // Hash the password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Use transaction to insert user and profile
    $pdo->beginTransaction();

    $ins = $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (:username, :email, :password_hash)');
    $ins->execute([
        ':username' => $username,
        ':email' => $email,
        ':password_hash' => $password_hash
    ]);

    $userId = $pdo->lastInsertId();

    // Create an empty profile row (optional)
    $p = $pdo->prepare('INSERT INTO user_profiles (user_id) VALUES (:user_id)');
    $p->execute([':user_id' => $userId]);

    $pdo->commit();

    header('Location: ../html/login.html'); // Redirect to login page
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // Log error in real app; show simple message here
    $_SESSION['error'] = 'Registration failed. Please try again.';
    header('Location: ../html/signUp.html');
    exit;
}
