<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function budgetRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function budgetMonth(string $month): ?string
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return null;
    }

    return $month . '-01';
}

function budgetFamilyId(mixed $value): int|false|null
{
    if ($value === null || $value === '') {
        return null;
    }

    $familyId = filter_var($value, FILTER_VALIDATE_INT);
    return $familyId !== false && $familyId > 0 ? $familyId : false;
}

function requireBudgetFamily(PDO $database, int $familyId, int $userId): void
{
    $statement = $database->prepare(
        'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    if (!$statement->fetchColumn()) {
        budgetRespond(403, ['error' => 'You are not a member of this family']);
    }
}

if (!isset($_SESSION['user']['id'])) {
    budgetRespond(401, ['error' => 'Please sign in to manage budgets']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];

if (
    in_array($method, ['POST', 'DELETE'], true) &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    budgetRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/category-utils.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $month = budgetMonth((string) ($_GET['month'] ?? date('Y-m')));
        $familyId = budgetFamilyId($_GET['family_id'] ?? null);
        if ($month === null || $familyId === false) {
            budgetRespond(400, ['error' => 'Invalid budget month or family id']);
        }
        if ($familyId !== null) {
            requireBudgetFamily($database, $familyId, $userId);
        }

        if ($familyId === null) {
            $statement = $database->prepare(
                'SELECT id, category, amount
                 FROM budgets
                 WHERE user_id = :user_id AND family_id IS NULL AND budget_month = :month
                 ORDER BY category'
            );
            $statement->execute(['user_id' => $userId, 'month' => $month]);
        } else {
            $statement = $database->prepare(
                'SELECT id, category, amount
                 FROM budgets
                 WHERE family_id = :family_id AND budget_month = :month
                 ORDER BY category'
            );
            $statement->execute(['family_id' => $familyId, 'month' => $month]);
        }

        budgetRespond(200, [
            'budgets' => array_map(
                static fn (array $budget): array => [
                    'id' => (int) $budget['id'],
                    'category' => $budget['category'],
                    'amount' => (float) $budget['amount'],
                ],
                $statement->fetchAll()
            ),
        ]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            budgetRespond(400, ['error' => 'Invalid request data']);
        }
        if (!is_array($input) || ($input['action'] ?? '') !== 'save') {
            budgetRespond(400, ['error' => 'Choose a valid budget action']);
        }

        $category = is_string($input['category'] ?? null) ? $input['category'] : '';
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $month = is_string($input['month'] ?? null) ? budgetMonth($input['month']) : null;
        $familyId = budgetFamilyId($input['family_id'] ?? null);
        if (
            ($category !== 'Overall' && !isExpenseCategoryValid($database, $userId, $familyId, $category)) ||
            $amount === false ||
            $amount <= 0 ||
            $amount > 99999999.99 ||
            $month === null ||
            $familyId === false
        ) {
            budgetRespond(422, ['error' => 'Enter a valid category, month, and budget amount']);
        }
        if ($familyId !== null) {
            requireBudgetFamily($database, $familyId, $userId);
        }

        if ($familyId === null) {
            $find = $database->prepare(
                'SELECT id FROM budgets
                 WHERE user_id = :user_id AND family_id IS NULL
                   AND category = :category AND budget_month = :month'
            );
            $find->execute(['user_id' => $userId, 'category' => $category, 'month' => $month]);
        } else {
            $find = $database->prepare(
                'SELECT id FROM budgets
                 WHERE family_id = :family_id AND category = :category AND budget_month = :month'
            );
            $find->execute(['family_id' => $familyId, 'category' => $category, 'month' => $month]);
        }

        $existingId = $find->fetchColumn();
        if ($existingId) {
            $update = $database->prepare('UPDATE budgets SET amount = :amount WHERE id = :id');
            $update->execute([
                'amount' => number_format($amount, 2, '.', ''),
                'id' => $existingId,
            ]);
            $budgetId = (int) $existingId;
        } else {
            $insert = $database->prepare(
                'INSERT INTO budgets (user_id, family_id, category, budget_month, amount)
                 VALUES (:user_id, :family_id, :category, :month, :amount)'
            );
            $insert->execute([
                'user_id' => $userId,
                'family_id' => $familyId,
                'category' => $category,
                'month' => $month,
                'amount' => number_format($amount, 2, '.', ''),
            ]);
            $budgetId = (int) $database->lastInsertId();
        }

        budgetRespond(200, [
            'budget' => [
                'id' => $budgetId,
                'category' => $category,
                'amount' => (float) number_format($amount, 2, '.', ''),
            ],
        ]);
    }

    if ($method === 'DELETE') {
        $budgetId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $familyId = budgetFamilyId($_GET['family_id'] ?? null);
        if ($budgetId === false || $budgetId === null || $budgetId < 1 || $familyId === false) {
            budgetRespond(400, ['error' => 'Invalid budget id or family id']);
        }

        if ($familyId === null) {
            $statement = $database->prepare(
                'DELETE FROM budgets WHERE id = :id AND user_id = :user_id AND family_id IS NULL'
            );
            $statement->execute(['id' => $budgetId, 'user_id' => $userId]);
        } else {
            requireBudgetFamily($database, $familyId, $userId);
            $statement = $database->prepare(
                'DELETE FROM budgets WHERE id = :id AND family_id = :family_id'
            );
            $statement->execute(['id' => $budgetId, 'family_id' => $familyId]);
        }

        if ($statement->rowCount() === 0) {
            budgetRespond(404, ['error' => 'Budget not found']);
        }
        budgetRespond(200, ['success' => true]);
    }

    header('Allow: GET, POST, DELETE');
    budgetRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    error_log('Budget database error: ' . $exception->getMessage());
    budgetRespond(500, ['error' => 'Unable to access budgets right now']);
}
