<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function accountRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if (!isset($_SESSION['user']['id'])) {
    accountRespond(401, ['error' => 'Please sign in to manage your account']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    accountRespond(405, ['error' => 'Method not allowed']);
}
if (
    $method === 'POST' &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    accountRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

if ($method === 'POST') {
    try {
        $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        accountRespond(400, ['error' => 'Invalid request data']);
    }
    if (!is_array($input) || !is_string($input['action'] ?? null)) {
        accountRespond(400, ['error' => 'Invalid request data']);
    }
}

try {
    require_once __DIR__ . '/database.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $statement = $database->prepare(
            'SELECT name, email, currency_code AS currency FROM users WHERE id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $profile = $statement->fetch();
        if (!$profile) {
            accountRespond(404, ['error' => 'Account not found']);
        }
        accountRespond(200, ['profile' => $profile]);
    }

    if ($input['action'] === 'profile') {
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $currency = is_string($input['currency'] ?? null) ? $input['currency'] : '';
        $supportedCurrencies = ['USD', 'BDT', 'EUR', 'GBP', 'CAD', 'AUD', 'INR'];

        if (
            strlen($name) < 3 ||
            strlen($name) > 100 ||
            !preg_match('/^[a-zA-Z\s]+$/', $name) ||
            strlen($email) > 255 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !in_array($currency, $supportedCurrencies, true)
        ) {
            accountRespond(422, ['error' => 'Enter a valid name, email, and supported currency']);
        }

        $duplicate = $database->prepare(
            'SELECT 1 FROM users WHERE email = :email AND id <> :user_id'
        );
        $duplicate->execute(['email' => $email, 'user_id' => $userId]);
        if ($duplicate->fetchColumn()) {
            accountRespond(409, ['error' => 'That email address is already in use']);
        }

        $update = $database->prepare(
            'UPDATE users SET name = :name, email = :email, currency_code = :currency
             WHERE id = :user_id'
        );
        $update->execute([
            'name' => $name,
            'email' => $email,
            'currency' => $currency,
            'user_id' => $userId,
        ]);
        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['email'] = $email;
        accountRespond(200, [
            'profile' => ['name' => $name, 'email' => $email, 'currency' => $currency],
        ]);
    }

    if ($input['action'] === 'password') {
        $currentPassword = is_string($input['current_password'] ?? null)
            ? $input['current_password']
            : '';
        $newPassword = is_string($input['new_password'] ?? null)
            ? $input['new_password']
            : '';
        if (
            strlen($newPassword) < 8 ||
            !preg_match('/[a-zA-Z]/', $newPassword) ||
            !preg_match('/[0-9]/', $newPassword)
        ) {
            accountRespond(422, ['error' => 'Use at least 8 characters with a letter and a number']);
        }

        $query = $database->prepare('SELECT password_hash FROM users WHERE id = :user_id');
        $query->execute(['user_id' => $userId]);
        $passwordHash = $query->fetchColumn();
        if (!$passwordHash || !password_verify($currentPassword, $passwordHash)) {
            accountRespond(403, ['error' => 'Your current password is incorrect']);
        }

        $update = $database->prepare(
            'UPDATE users SET password_hash = :password_hash WHERE id = :user_id'
        );
        $update->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'user_id' => $userId,
        ]);
        accountRespond(200, ['success' => true]);
    }

    accountRespond(400, ['error' => 'Choose profile or password']);
} catch (PDOException $exception) {
    error_log('Account settings database error: ' . $exception->getMessage());
    accountRespond(500, ['error' => 'Unable to update your account right now']);
}
