<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function recurringRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function recurringFamilyId(mixed $value): int|false|null
{
    if ($value === null || $value === '') {
        return null;
    }

    $familyId = filter_var($value, FILTER_VALIDATE_INT);
    return $familyId !== false && $familyId > 0 ? $familyId : false;
}

function requireRecurringFamily(PDO $database, int $familyId, int $userId): void
{
    $statement = $database->prepare(
        'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    if (!$statement->fetchColumn()) {
        recurringRespond(403, ['error' => 'You are not a member of this family']);
    }
}

if (!isset($_SESSION['user']['id'])) {
    recurringRespond(401, ['error' => 'Please sign in to manage recurring expenses']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];

if (
    in_array($method, ['POST', 'DELETE'], true) &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    recurringRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/category-utils.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $familyId = recurringFamilyId($_GET['family_id'] ?? null);
        if ($familyId === false) {
            recurringRespond(400, ['error' => 'Invalid family id']);
        }
        if ($familyId === null) {
            $statement = $database->prepare(
                'SELECT id, description, amount, category, payment_method,
                        day_of_month, user_id
                 FROM recurring_expenses
                 WHERE user_id = :user_id AND family_id IS NULL
                 ORDER BY description'
            );
            $statement->execute(['user_id' => $userId]);
        } else {
            requireRecurringFamily($database, $familyId, $userId);
            $statement = $database->prepare(
                'SELECT id, description, amount, category, payment_method,
                        day_of_month, user_id
                 FROM recurring_expenses
                 WHERE family_id = :family_id
                 ORDER BY description'
            );
            $statement->execute(['family_id' => $familyId]);
        }

        recurringRespond(200, [
            'recurring' => array_map(
                static fn (array $item): array => [
                    'id' => (int) $item['id'],
                    'text' => $item['description'],
                    'amount' => (float) $item['amount'],
                    'category' => $item['category'],
                    'payment_method' => $item['payment_method'],
                    'day_of_month' => (int) $item['day_of_month'],
                    'can_delete' => (int) $item['user_id'] === $userId,
                ],
                $statement->fetchAll()
            ),
        ]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            recurringRespond(400, ['error' => 'Invalid request data']);
        }
        if (!is_array($input) || !is_string($input['action'] ?? null)) {
            recurringRespond(400, ['error' => 'Invalid request data']);
        }

        $familyId = recurringFamilyId($input['family_id'] ?? null);
        if ($familyId === false) {
            recurringRespond(400, ['error' => 'Invalid family id']);
        }
        if ($familyId !== null) {
            requireRecurringFamily($database, $familyId, $userId);
        }

        if ($input['action'] === 'create') {
            $description = is_string($input['text'] ?? null) ? trim($input['text']) : '';
            $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_FLOAT);
            $category = is_string($input['category'] ?? null) ? $input['category'] : '';
            $paymentMethod = is_string($input['payment_method'] ?? null)
                ? $input['payment_method']
                : 'Other';
            $day = filter_var($input['day_of_month'] ?? null, FILTER_VALIDATE_INT);
            $paymentMethods = ['Cash', 'Card', 'Bank transfer', 'Mobile payment', 'Other'];
            if (
                $description === '' ||
                strlen($description) > 255 ||
                $amount === false ||
                $amount <= 0 ||
                $amount > 99999999.99 ||
                !isExpenseCategoryValid($database, $userId, $familyId, $category) ||
                !in_array($paymentMethod, $paymentMethods, true) ||
                $day === false ||
                $day < 1 ||
                $day > 31
            ) {
                recurringRespond(422, ['error' => 'Enter a valid expense, category, and day of the month']);
            }

            $statement = $database->prepare(
                'INSERT INTO recurring_expenses
                    (user_id, family_id, description, amount, category,
                     payment_method, day_of_month)
                 VALUES
                    (:user_id, :family_id, :description, :amount, :category,
                     :payment_method, :day)'
            );
            $statement->execute([
                'user_id' => $userId,
                'family_id' => $familyId,
                'description' => $description,
                'amount' => number_format($amount, 2, '.', ''),
                'category' => $category,
                'payment_method' => $paymentMethod,
                'day' => $day,
            ]);
            recurringRespond(201, ['success' => true]);
        }

        if ($input['action'] === 'process-due') {
            $today = new DateTimeImmutable('today');
            $monthStart = $today->modify('first day of this month')->format('Y-m-d');
            $params = [];
            if ($familyId === null) {
                $statement = $database->prepare(
                    'SELECT id, user_id, family_id, description, amount, category,
                            payment_method, day_of_month, DATE(created_at) AS created_date
                     FROM recurring_expenses
                     WHERE user_id = :user_id AND family_id IS NULL'
                );
                $params['user_id'] = $userId;
            } else {
                $statement = $database->prepare(
                    'SELECT id, user_id, family_id, description, amount, category,
                            payment_method, day_of_month, DATE(created_at) AS created_date
                     FROM recurring_expenses WHERE family_id = :family_id'
                );
                $params['family_id'] = $familyId;
            }
            $statement->execute($params);

            $insert = $database->prepare(
                'INSERT IGNORE INTO expenses
                    (user_id, family_id, description, amount, category,
                     payment_method, spent_on, recurring_id, recurrence_month)
                 VALUES
                    (:user_id, :family_id, :description, :amount, :category,
                     :payment_method, :spent_on, :recurring_id, :recurrence_month)'
            );
            $generated = 0;
            foreach ($statement->fetchAll() as $template) {
                $lastDay = (int) $today->format('t');
                $dueDay = min((int) $template['day_of_month'], $lastDay);
                $dueDate = $today->setDate(
                    (int) $today->format('Y'),
                    (int) $today->format('n'),
                    $dueDay
                );
                if (
                    $dueDate > $today ||
                    $template['created_date'] > $dueDate->format('Y-m-d')
                ) {
                    continue;
                }

                $insert->execute([
                    'user_id' => $template['user_id'],
                    'family_id' => $template['family_id'],
                    'description' => $template['description'],
                    'amount' => $template['amount'],
                    'category' => $template['category'],
                    'payment_method' => $template['payment_method'],
                    'spent_on' => $dueDate->format('Y-m-d'),
                    'recurring_id' => $template['id'],
                    'recurrence_month' => $monthStart,
                ]);
                $generated += $insert->rowCount();
            }

            recurringRespond(200, ['generated_count' => $generated]);
        }

        recurringRespond(400, ['error' => 'Choose create or process-due']);
    }

    if ($method === 'DELETE') {
        $recurringId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $familyId = recurringFamilyId($_GET['family_id'] ?? null);
        if (
            $recurringId === false ||
            $recurringId === null ||
            $recurringId < 1 ||
            $familyId === false
        ) {
            recurringRespond(400, ['error' => 'Invalid recurring expense id or family id']);
        }
        if ($familyId !== null) {
            requireRecurringFamily($database, $familyId, $userId);
        }

        $database->beginTransaction();
        $clearLink = $database->prepare(
            'UPDATE expenses SET recurring_id = NULL, recurrence_month = NULL
             WHERE recurring_id = :id AND user_id = :user_id'
        );
        $clearLink->execute(['id' => $recurringId, 'user_id' => $userId]);

        if ($familyId === null) {
            $delete = $database->prepare(
                'DELETE FROM recurring_expenses
                 WHERE id = :id AND user_id = :user_id AND family_id IS NULL'
            );
            $delete->execute(['id' => $recurringId, 'user_id' => $userId]);
        } else {
            $delete = $database->prepare(
                'DELETE FROM recurring_expenses
                 WHERE id = :id AND user_id = :user_id AND family_id = :family_id'
            );
            $delete->execute([
                'id' => $recurringId,
                'user_id' => $userId,
                'family_id' => $familyId,
            ]);
        }

        if ($delete->rowCount() === 0) {
            $database->rollBack();
            recurringRespond(404, ['error' => 'Recurring expense not found']);
        }
        $database->commit();
        recurringRespond(200, ['success' => true]);
    }

    header('Allow: GET, POST, DELETE');
    recurringRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }
    error_log('Recurring expense database error: ' . $exception->getMessage());
    recurringRespond(500, ['error' => 'Unable to access recurring expenses right now']);
}
