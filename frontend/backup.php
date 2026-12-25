<?php
session_start();

function backupRespond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body);
    exit;
}

function backupUuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return sprintf(
        '%s-%s-%s-%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 12, 4),
        substr($hex, 16, 4),
        substr($hex, 20)
    );
}

function validBackupDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
}

if (!isset($_SESSION['user']['id'])) {
    backupRespond(401, ['error' => 'Please sign in to access your backup']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];
if (
    $method === 'POST' &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    backupRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/category-utils.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $userQuery = $database->prepare(
            'SELECT name, email, currency_code FROM users WHERE id = :user_id'
        );
        $userQuery->execute(['user_id' => $userId]);
        $user = $userQuery->fetch();
        if (!$user) {
            backupRespond(404, ['error' => 'Account not found']);
        }

        $database->beginTransaction();
        $query = $database->prepare(
            'SELECT id, description, amount, category, payment_method, notes,
                    spent_on, backup_key
             FROM expenses
             WHERE user_id = :user_id AND family_id IS NULL
             ORDER BY spent_on, id'
        );
        $query->execute(['user_id' => $userId]);
        $expenses = [];
        $updateKey = $database->prepare(
            'UPDATE expenses SET backup_key = :backup_key
             WHERE id = :id AND user_id = :user_id AND backup_key IS NULL'
        );
        foreach ($query->fetchAll() as $expense) {
            $key = $expense['backup_key'] ?: backupUuid();
            if ($expense['backup_key'] === null) {
                $updateKey->execute([
                    'backup_key' => $key,
                    'id' => $expense['id'],
                    'user_id' => $userId,
                ]);
            }
            $expenses[] = [
                'backup_key' => $key,
                'description' => $expense['description'],
                'amount' => (string) $expense['amount'],
                'category' => $expense['category'],
                'payment_method' => $expense['payment_method'],
                'notes' => $expense['notes'] ?? '',
                'date' => $expense['spent_on'],
            ];
        }
        $categoryQuery = $database->prepare(
            'SELECT name FROM custom_categories
             WHERE user_id = :user_id AND family_id IS NULL ORDER BY name'
        );
        $categoryQuery->execute(['user_id' => $userId]);
        $customCategories = array_column($categoryQuery->fetchAll(), 'name');
        $database->commit();

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="easyexpense-backup-' . date('Y-m-d') . '.json"');
        echo json_encode([
            'format' => 'easyexpense-backup',
            'version' => 1,
            'exported_at' => gmdate(DATE_ATOM),
            'account' => [
                'name' => $user['name'],
                'email' => $user['email'],
                'currency' => $user['currency_code'],
            ],
            'scope' => 'personal-expenses',
            'categories' => $customCategories,
            'expenses' => $expenses,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'POST') {
        try {
            $backup = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            backupRespond(400, ['error' => 'The backup file is not valid JSON']);
        }
        if (
            !is_array($backup) ||
            ($backup['format'] ?? null) !== 'easyexpense-backup' ||
            ($backup['version'] ?? null) !== 1 ||
            ($backup['scope'] ?? null) !== 'personal-expenses' ||
            !is_array($backup['expenses'] ?? null) ||
            count($backup['expenses']) > 10000
        ) {
            backupRespond(422, ['error' => 'This is not a supported EasyExpense personal backup']);
        }

        $backupCategories = $backup['categories'] ?? [];
        if (!is_array($backupCategories) || count($backupCategories) > 100) {
            backupRespond(422, ['error' => 'The backup contains invalid custom categories']);
        }
        $validatedCategories = [];
        foreach ($backupCategories as $category) {
            if (
                !is_string($category) ||
                !validCustomCategoryName($category) ||
                array_filter(
                    $validatedCategories,
                    static fn (string $existing): bool => strcasecmp($existing, $category) === 0
                ) !== [] ||
                array_filter(
                    defaultExpenseCategories(),
                    static fn (string $default): bool => strcasecmp($default, $category) === 0
                ) !== []
            ) {
                backupRespond(422, ['error' => 'The backup contains invalid custom categories']);
            }
            $validatedCategories[] = $category;
        }
        $paymentMethods = ['Cash', 'Card', 'Bank transfer', 'Mobile payment', 'Other'];
        $validatedExpenses = [];
        foreach ($backup['expenses'] as $expense) {
            if (!is_array($expense)) {
                backupRespond(422, ['error' => 'The backup contains an invalid expense']);
            }
            $key = is_string($expense['backup_key'] ?? null) ? $expense['backup_key'] : '';
            $description = is_string($expense['description'] ?? null)
                ? trim($expense['description'])
                : '';
            $amount = filter_var($expense['amount'] ?? null, FILTER_VALIDATE_FLOAT);
            $category = is_string($expense['category'] ?? null) ? $expense['category'] : '';
            $paymentMethod = is_string($expense['payment_method'] ?? null)
                ? $expense['payment_method']
                : 'Other';
            $notes = is_string($expense['notes'] ?? null) ? trim($expense['notes']) : '';
            $date = is_string($expense['date'] ?? null) ? $expense['date'] : '';
            if (
                !preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
                    $key
                ) ||
                $description === '' ||
                strlen($description) > 255 ||
                $amount === false ||
                $amount <= 0 ||
                $amount > 99999999.99 ||
                (
                    !isExpenseCategoryValid($database, $userId, null, $category) &&
                    !in_array($category, $validatedCategories, true)
                ) ||
                !in_array($paymentMethod, $paymentMethods, true) ||
                strlen($notes) > 4000 ||
                !validBackupDate($date)
            ) {
                backupRespond(422, ['error' => 'The backup contains an invalid expense']);
            }
            $validatedExpenses[] = [
                'backup_key' => $key,
                'description' => $description,
                'amount' => number_format($amount, 2, '.', ''),
                'category' => $category,
                'payment_method' => $paymentMethod,
                'notes' => $notes,
                'date' => $date,
            ];
        }

        $database->beginTransaction();
        $insertCategory = $database->prepare(
            'INSERT IGNORE INTO custom_categories (user_id, family_id, name)
             VALUES (:user_id, NULL, :name)'
        );
        foreach ($validatedCategories as $category) {
            $insertCategory->execute(['user_id' => $userId, 'name' => $category]);
        }
        $insert = $database->prepare(
            'INSERT IGNORE INTO expenses
                (user_id, family_id, description, amount, category, payment_method,
                 notes, spent_on, backup_key)
             VALUES
                (:user_id, NULL, :description, :amount, :category, :payment_method,
                 :notes, :spent_on, :backup_key)'
        );
        $imported = 0;
        foreach ($validatedExpenses as $expense) {
            $insert->execute([
                'user_id' => $userId,
                'description' => $expense['description'],
                'amount' => $expense['amount'],
                'category' => $expense['category'],
                'payment_method' => $expense['payment_method'],
                'notes' => $expense['notes'] !== '' ? $expense['notes'] : null,
                'spent_on' => $expense['date'],
                'backup_key' => $expense['backup_key'],
            ]);
            $imported += $insert->rowCount();
        }
        $database->commit();
        backupRespond(200, [
            'imported' => $imported,
            'skipped' => count($validatedExpenses) - $imported,
        ]);
    }

    header('Allow: GET, POST');
    backupRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }
    error_log('Backup database error: ' . $exception->getMessage());
    backupRespond(500, ['error' => 'Unable to access your backup right now']);
}
