<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function requireFamilyMembership(PDO $database, int $familyId, int $userId): void
{
    $statement = $database->prepare(
        'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    if (!$statement->fetchColumn()) {
        respond(403, ['error' => 'You are not a member of this family']);
    }
}

if (!isset($_SESSION['user']['id'])) {
    respond(401, ['error' => 'Please sign in to manage expenses']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];

if (
    in_array($method, ['POST', 'DELETE'], true) &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    respond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/category-utils.php';
    require_once __DIR__ . '/receipt-storage.php';
    $database = getDatabaseConnection();
    $familyId = null;

    if ($method === 'GET') {
        if (isset($_GET['family_id'])) {
            $familyId = filter_var($_GET['family_id'], FILTER_VALIDATE_INT);
            if ($familyId === false || $familyId < 1) {
                respond(400, ['error' => 'Invalid family id']);
            }
            requireFamilyMembership($database, $familyId, $userId);

            $statement = $database->prepare(
                'SELECT e.id, e.user_id, e.description, e.amount, e.category,
                        e.payment_method, e.notes, e.spent_on, u.name AS added_by,
                        EXISTS(SELECT 1 FROM receipts r WHERE r.expense_id = e.id) AS has_receipt,
                        EXISTS(SELECT 1 FROM expense_splits s WHERE s.expense_id = e.id) AS has_split
                 FROM expenses e
                 INNER JOIN users u ON u.id = e.user_id
                 WHERE e.family_id = :family_id
                 ORDER BY e.spent_on DESC, e.id DESC'
            );
            $statement->execute(['family_id' => $familyId]);
        } else {
            $statement = $database->prepare(
                'SELECT e.id, e.user_id, e.description, e.amount, e.category,
                        e.payment_method, e.notes, e.spent_on, u.name AS added_by,
                        EXISTS(SELECT 1 FROM receipts r WHERE r.expense_id = e.id) AS has_receipt,
                        0 AS has_split
                 FROM expenses e
                 INNER JOIN users u ON u.id = e.user_id
                 WHERE e.user_id = :user_id AND e.family_id IS NULL
                 ORDER BY e.spent_on DESC, e.id DESC'
            );
            $statement->execute(['user_id' => $userId]);
        }

        $expenses = array_map(
            static fn (array $expense): array => [
                'id' => (int) $expense['id'],
                'text' => $expense['description'],
                'amount' => -(float) $expense['amount'],
                'category' => $expense['category'],
                'payment_method' => $expense['payment_method'],
                'notes' => $expense['notes'] ?? '',
                'date' => $expense['spent_on'],
                'added_by' => $expense['added_by'],
                'can_delete' => (int) $expense['user_id'] === $userId,
                'has_receipt' => (bool) $expense['has_receipt'],
                'has_split' => (bool) $expense['has_split'],
            ],
            $statement->fetchAll()
        );

        respond(200, ['expenses' => $expenses]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            respond(400, ['error' => 'Invalid request data']);
        }

        if (!is_array($input)) {
            respond(400, ['error' => 'Invalid request data']);
        }

        $description = is_string($input['text'] ?? null)
            ? trim($input['text'])
            : '';
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $category = is_string($input['category'] ?? null)
            ? $input['category']
            : '';
        $paymentMethod = is_string($input['payment_method'] ?? null)
            ? $input['payment_method']
            : 'Other';
        $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
        $date = is_string($input['date'] ?? null) ? $input['date'] : '';
        if (array_key_exists('family_id', $input) && $input['family_id'] !== null) {
            $familyId = filter_var($input['family_id'], FILTER_VALIDATE_INT);
            if ($familyId === false || $familyId < 1) {
                respond(400, ['error' => 'Invalid family id']);
            }
        }
        $paymentMethods = ['Cash', 'Card', 'Bank transfer', 'Mobile payment', 'Other'];

        if (
            $description === '' ||
            strlen($description) > 255 ||
            $amount === false ||
            $amount <= 0 ||
            $amount > 99999999.99 ||
            !isExpenseCategoryValid($database, $userId, $familyId, $category) ||
            strlen($notes) > 4000 ||
            !in_array($paymentMethod, $paymentMethods, true) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        ) {
            respond(422, ['error' => 'Please provide a valid description, amount, category, and date']);
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            respond(422, ['error' => 'Please provide a valid date']);
        }

        if ($familyId !== null) {
            requireFamilyMembership($database, $familyId, $userId);
        }

        $statement = $database->prepare(
            'INSERT INTO expenses
                (user_id, family_id, description, amount, category, payment_method, notes, spent_on)
             VALUES
                (:user_id, :family_id, :description, :amount, :category, :payment_method, :notes, :spent_on)'
        );
        $statement->execute([
            'user_id' => $userId,
            'family_id' => $familyId,
            'description' => $description,
            'amount' => number_format($amount, 2, '.', ''),
            'category' => $category,
            'payment_method' => $paymentMethod,
            'notes' => $notes !== '' ? $notes : null,
            'spent_on' => $date,
        ]);

        respond(201, [
            'expense' => [
                'id' => (int) $database->lastInsertId(),
                'text' => $description,
                'amount' => -(float) number_format($amount, 2, '.', ''),
                'category' => $category,
                'payment_method' => $paymentMethod,
                'notes' => $notes,
                'date' => $date,
                'added_by' => $_SESSION['user']['name'] ?? '',
                'can_delete' => true,
                'has_receipt' => false,
                'has_split' => false,
            ],
        ]);
    }

    if ($method === 'DELETE') {
        if (isset($_GET['family_id'])) {
            $familyId = filter_var($_GET['family_id'], FILTER_VALIDATE_INT);
            if ($familyId === false || $familyId < 1) {
                respond(400, ['error' => 'Invalid family id']);
            }
            requireFamilyMembership($database, $familyId, $userId);
        }

        if (isset($_GET['id'])) {
            $expenseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            if ($expenseId === false || $expenseId === null) {
                respond(400, ['error' => 'Invalid expense id']);
            }

            if ($familyId === null) {
                $receiptQuery = $database->prepare(
                    'SELECT r.storage_key FROM receipts r
                     INNER JOIN expenses e ON e.id = r.expense_id
                     WHERE e.id = :id AND e.user_id = :user_id AND e.family_id IS NULL'
                );
                $receiptQuery->execute(['id' => $expenseId, 'user_id' => $userId]);
                $statement = $database->prepare(
                    'DELETE FROM expenses
                     WHERE id = :id AND user_id = :user_id AND family_id IS NULL'
                );
                $statement->execute(['id' => $expenseId, 'user_id' => $userId]);
            } else {
                $receiptQuery = $database->prepare(
                    'SELECT r.storage_key FROM receipts r
                     INNER JOIN expenses e ON e.id = r.expense_id
                     WHERE e.id = :id AND e.user_id = :user_id AND e.family_id = :family_id'
                );
                $receiptQuery->execute([
                    'id' => $expenseId,
                    'user_id' => $userId,
                    'family_id' => $familyId,
                ]);
                $statement = $database->prepare(
                    'DELETE FROM expenses
                     WHERE id = :id AND user_id = :user_id AND family_id = :family_id'
                );
                $statement->execute([
                    'id' => $expenseId,
                    'user_id' => $userId,
                    'family_id' => $familyId,
                ]);
            }
            $receiptKeys = array_column($receiptQuery->fetchAll(), 'storage_key');
        } else {
            if ($familyId === null) {
                $receiptQuery = $database->prepare(
                    'SELECT storage_key FROM receipts r
                     INNER JOIN expenses e ON e.id = r.expense_id
                     WHERE e.user_id = :user_id AND e.family_id IS NULL'
                );
                $receiptQuery->execute(['user_id' => $userId]);
                $statement = $database->prepare(
                    'DELETE FROM expenses WHERE user_id = :user_id AND family_id IS NULL'
                );
                $statement->execute(['user_id' => $userId]);
            } else {
                $receiptQuery = $database->prepare(
                    'SELECT storage_key FROM receipts r
                     INNER JOIN expenses e ON e.id = r.expense_id
                     WHERE e.user_id = :user_id AND e.family_id = :family_id'
                );
                $receiptQuery->execute(['user_id' => $userId, 'family_id' => $familyId]);
                $statement = $database->prepare(
                    'DELETE FROM expenses
                     WHERE user_id = :user_id AND family_id = :family_id'
                );
                $statement->execute(['user_id' => $userId, 'family_id' => $familyId]);
            }
            $receiptKeys = array_column($receiptQuery->fetchAll(), 'storage_key');
        }

        removeReceiptStorageFiles($receiptKeys);
        respond(200, ['success' => true]);
    }

    header('Allow: GET, POST, DELETE');
    respond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    error_log('Expense database error: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to access expenses right now']);
}
