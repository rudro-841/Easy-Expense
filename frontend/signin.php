<?php
session_start();
require_once __DIR__ . '/database.php';

// Only handle POST submissions here
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: signin.html?v=2');
    exit;
}

$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';

if ($email === '' || $password === '') {
    header('Location: signin.html?error=' . urlencode('Please fill in all fields'));
    exit;
}

try {
    $database = getDatabaseConnection();
    $statement = $database->prepare(
        'SELECT id, name, email, password_hash FROM users WHERE email = :email LIMIT 1'
    );
    $statement->execute(['email' => strtolower($email)]);
    $user = $statement->fetch();
} catch (PDOException $exception) {
    error_log('Signin database error: ' . $exception->getMessage());
    header('Location: signin.html?error=' . urlencode('Unable to sign in right now'));
    exit;
}

if (!$user || !password_verify($password, $user['password_hash'])) {
    header('Location: signin.html?error=' . urlencode('Invalid credentials'));
    exit;
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id' => (int) $user['id'],
    'name' => $user['name'],
    'email' => $user['email'],
];

header('Location: dashboard.php');
exit;
