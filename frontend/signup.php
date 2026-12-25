<?php
session_start();
require_once __DIR__ . '/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: signup.html?v=2');
    exit;
}

$name = isset($_POST['name']) ? trim($_POST['name']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';
$confirm = isset($_POST['confirmPassword']) ? $_POST['confirmPassword'] : '';
$email = strtolower($email);

if ($name === '' || $email === '' || $password === '' || $confirm === '') {
    header('Location: signup.html?error=' . urlencode('Please fill in all fields'));
    exit;
}

if (
    strlen($name) > 100 ||
    !preg_match('/^[a-zA-Z\s]+$/', $name) ||
    strlen($email) > 255 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    header('Location: signup.html?error=' . urlencode('Please enter a valid name and email'));
    exit;
}

if ($password !== $confirm) {
    header('Location: signup.html?error=' . urlencode('Passwords do not match'));
    exit;
}

if (strlen($password) < 8) {
    header('Location: signup.html?error=' . urlencode('Password must be at least 8 characters'));
    exit;
}

if (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
    header('Location: signup.html?error=' . urlencode('Password must contain a letter and a number'));
    exit;
}

try {
    $database = getDatabaseConnection();
    $statement = $database->prepare(
        'INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :password_hash)'
    );
    $statement->execute([
        'name' => $name,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        header('Location: signup.html?error=' . urlencode('Email already registered'));
        exit;
    }

    error_log('Signup database error: ' . $exception->getMessage());
    header('Location: signup.html?error=' . urlencode('Unable to create account right now'));
    exit;
}

header('Location: signin.html?success=' . urlencode('Registration successful. Please sign in.'));
exit;
