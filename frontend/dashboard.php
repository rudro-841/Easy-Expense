<?php
session_start();

if (!isset($_SESSION['user'])) {
    header('Location: signin.html?v=2');
    exit;
}

$htmlFile = __DIR__ . '/dashboard.html';
if (!file_exists($htmlFile)) {
    echo 'Dashboard not found.';
    exit;
}

$html = file_get_contents($htmlFile);

$userName = htmlspecialchars($_SESSION['user']['name'] ?? '');
$html = str_replace('Welcome back, Rudro.', 'Welcome back, ' . $userName . '.', $html);
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$html = str_replace(
    '<meta name="csrf-token" content="" />',
    '<meta name="csrf-token" content="' . htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') . '" />',
    $html
);

echo $html;
