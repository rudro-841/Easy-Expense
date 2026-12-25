<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function splitRespond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function splitFamilyMember(PDO $database, int $familyId, int $userId): bool
{
    $statement = $database->prepare(
        'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    return (bool) $statement->fetchColumn();
}

function splitCents(mixed $value): int|false
{
    $amount = filter_var($value, FILTER_VALIDATE_FLOAT);
    if ($amount === false || !is_finite($amount) || $amount <= 0 || $amount > 99999999.99) {
        return false;
    }
    return (int) round($amount * 100);
}

if (!isset($_SESSION['user']['id'])) {
    splitRespond(401, ['error' => 'Please sign in to manage bill splits']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];
if (
    $method === 'POST' &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    splitRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $familyId = filter_var($_GET['family_id'] ?? null, FILTER_VALIDATE_INT);
        if ($familyId === false || $familyId < 1 || !splitFamilyMember($database, $familyId, $userId)) {
            splitRespond(403, ['error' => 'You are not a member of this family']);
        }

        if (($_GET['action'] ?? '') === 'summary') {
            $summary = $database->prepare(
                'SELECT s.expense_id, s.user_id, s.share_amount,
                        e.description, e.user_id AS payer_id,
                        debtor.name AS debtor_name, payer.name AS payer_name
                 FROM expense_splits s
                 INNER JOIN expenses e ON e.id = s.expense_id
                 INNER JOIN users debtor ON debtor.id = s.user_id
                 INNER JOIN users payer ON payer.id = e.user_id
                 WHERE e.family_id = :family_id
                   AND s.settled_at IS NULL AND s.user_id <> e.user_id
                 ORDER BY e.spent_on DESC, e.id DESC, debtor.name'
            );
            $summary->execute(['family_id' => $familyId]);
            splitRespond(200, [
                'settlements' => array_map(
                    static fn (array $row): array => [
                        'expense_id' => (int) $row['expense_id'],
                        'user_id' => (int) $row['user_id'],
                        'amount' => (float) $row['share_amount'],
                        'description' => $row['description'],
                        'debtor_name' => $row['debtor_name'],
                        'payer_name' => $row['payer_name'],
                        'can_settle' => (int) $row['user_id'] === $userId
                            || (int) $row['payer_id'] === $userId,
                    ],
                    $summary->fetchAll()
                ),
            ]);
        }

        $expenseId = filter_var($_GET['expense_id'] ?? null, FILTER_VALIDATE_INT);
        if ($expenseId === false || $expenseId < 1) {
            splitRespond(400, ['error' => 'Invalid expense id']);
        }
        $expenseQuery = $database->prepare(
            'SELECT id, user_id, description, amount
             FROM expenses WHERE id = :id AND family_id = :family_id'
        );
        $expenseQuery->execute(['id' => $expenseId, 'family_id' => $familyId]);
        $expense = $expenseQuery->fetch();
        if (!$expense) {
            splitRespond(404, ['error' => 'Family expense not found']);
        }
        $membersQuery = $database->prepare(
            'SELECT u.id, u.name FROM family_members fm
             INNER JOIN users u ON u.id = fm.user_id
             WHERE fm.family_id = :family_id ORDER BY u.name, u.id'
        );
        $membersQuery->execute(['family_id' => $familyId]);
        $members = array_map(
            static fn (array $member): array => [
                'id' => (int) $member['id'],
                'name' => $member['name'],
            ],
            $membersQuery->fetchAll()
        );
        $sharesQuery = $database->prepare(
            'SELECT s.user_id, s.share_amount, s.settled_at, u.name
             FROM expense_splits s INNER JOIN users u ON u.id = s.user_id
             WHERE s.expense_id = :expense_id ORDER BY u.name, u.id'
        );
        $sharesQuery->execute(['expense_id' => $expenseId]);
        $shares = array_map(
            static fn (array $share): array => [
                'user_id' => (int) $share['user_id'],
                'name' => $share['name'],
                'amount' => (float) $share['share_amount'],
                'settled' => $share['settled_at'] !== null,
                'can_settle' => (int) $share['user_id'] !== (int) $expense['user_id']
                    && (
                        (int) $share['user_id'] === $userId
                        || (int) $expense['user_id'] === $userId
                    ),
            ],
            $sharesQuery->fetchAll()
        );
        splitRespond(200, [
            'expense' => [
                'id' => (int) $expense['id'],
                'description' => $expense['description'],
                'amount' => (float) $expense['amount'],
                'payer_id' => (int) $expense['user_id'],
                'may_manage' => (int) $expense['user_id'] === $userId,
            ],
            'members' => $members,
            'shares' => $shares,
        ]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            splitRespond(400, ['error' => 'Invalid request data']);
        }
        if (!is_array($input)) {
            splitRespond(400, ['error' => 'Invalid request data']);
        }
        $familyId = filter_var($input['family_id'] ?? null, FILTER_VALIDATE_INT);
        $expenseId = filter_var($input['expense_id'] ?? null, FILTER_VALIDATE_INT);
        if (
            $familyId === false || $familyId < 1 ||
            $expenseId === false || $expenseId < 1 ||
            !splitFamilyMember($database, $familyId, $userId)
        ) {
            splitRespond(403, ['error' => 'Invalid family or you are not a member']);
        }

        $database->beginTransaction();
        $expenseQuery = $database->prepare(
            'SELECT id, user_id, amount FROM expenses
             WHERE id = :id AND family_id = :family_id FOR UPDATE'
        );
        $expenseQuery->execute(['id' => $expenseId, 'family_id' => $familyId]);
        $expense = $expenseQuery->fetch();
        if (!$expense) {
            $database->rollBack();
            splitRespond(404, ['error' => 'Family expense not found']);
        }

        if (($input['action'] ?? '') === 'settle') {
            $shareUserId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
            if ($shareUserId === false || $shareUserId < 1 || (int) $shareUserId === (int) $expense['user_id']) {
                $database->rollBack();
                splitRespond(422, ['error' => 'Choose a valid family share']);
            }
            $shareQuery = $database->prepare(
                'SELECT settled_at FROM expense_splits
                 WHERE expense_id = :expense_id AND user_id = :user_id FOR UPDATE'
            );
            $shareQuery->execute(['expense_id' => $expenseId, 'user_id' => $shareUserId]);
            $settledAt = $shareQuery->fetchColumn();
            if ($settledAt === false) {
                $database->rollBack();
                splitRespond(404, ['error' => 'Share not found']);
            }
            if (
                (int) $shareUserId !== $userId &&
                (int) $expense['user_id'] !== $userId
            ) {
                $database->rollBack();
                splitRespond(403, ['error' => 'You can only settle your own share']);
            }
            if ($settledAt !== null) {
                $database->rollBack();
                splitRespond(409, ['error' => 'This share is already settled']);
            }
            $settle = $database->prepare(
                'UPDATE expense_splits SET settled_at = CURRENT_TIMESTAMP, settled_by = :settled_by
                 WHERE expense_id = :expense_id AND user_id = :user_id AND settled_at IS NULL'
            );
            $settle->execute([
                'settled_by' => $userId,
                'expense_id' => $expenseId,
                'user_id' => $shareUserId,
            ]);
            $database->commit();
            splitRespond(200, ['success' => true]);
        }

        if (($input['action'] ?? '') !== 'save') {
            $database->rollBack();
            splitRespond(400, ['error' => 'Choose save or settle']);
        }
        if ((int) $expense['user_id'] !== $userId) {
            $database->rollBack();
            splitRespond(403, ['error' => 'Only the person who added the expense can manage its split']);
        }
        $settledQuery = $database->prepare(
            'SELECT 1 FROM expense_splits
             WHERE expense_id = :expense_id AND user_id <> :payer_id AND settled_at IS NOT NULL
             LIMIT 1'
        );
        $settledQuery->execute(['expense_id' => $expenseId, 'payer_id' => $userId]);
        if ($settledQuery->fetchColumn()) {
            $database->rollBack();
            splitRespond(409, ['error' => 'A settled split cannot be changed']);
        }

        $participants = $input['participants'] ?? null;
        if (!is_array($participants)) {
            $database->rollBack();
            splitRespond(422, ['error' => 'Choose family members for this split']);
        }
        $memberQuery = $database->prepare(
            'SELECT user_id FROM family_members WHERE family_id = :family_id'
        );
        $memberQuery->execute(['family_id' => $familyId]);
        $memberIds = array_map('intval', $memberQuery->fetchAll(PDO::FETCH_COLUMN));
        $totalCents = (int) round((float) $expense['amount'] * 100);
        $shareRows = [];
        $seen = [];

        if (($input['mode'] ?? '') === 'equal') {
            foreach ($participants as $participant) {
                $participantId = filter_var(
                    is_array($participant) ? ($participant['user_id'] ?? null) : $participant,
                    FILTER_VALIDATE_INT
                );
                if ($participantId === false || !in_array($participantId, $memberIds, true) || isset($seen[$participantId])) {
                    $database->rollBack();
                    splitRespond(422, ['error' => 'Choose valid, unique family members']);
                }
                $seen[$participantId] = true;
                $shareRows[] = ['user_id' => (int) $participantId];
            }
            usort($shareRows, static fn (array $a, array $b): int => $a['user_id'] <=> $b['user_id']);
            if (
                count($shareRows) < 2 ||
                count($shareRows) > $totalCents ||
                !isset($seen[(int) $expense['user_id']])
            ) {
                $database->rollBack();
                splitRespond(422, ['error' => 'Include the payer and at least one other member']);
            }
            $baseCents = intdiv($totalCents, count($shareRows));
            $remainder = $totalCents % count($shareRows);
            foreach ($shareRows as $index => &$share) {
                $share['cents'] = $baseCents + ($index < $remainder ? 1 : 0);
            }
            unset($share);
        } elseif (($input['mode'] ?? '') === 'custom') {
            $sumCents = 0;
            foreach ($participants as $participant) {
                if (!is_array($participant)) {
                    $database->rollBack();
                    splitRespond(422, ['error' => 'Enter an amount for each family member']);
                }
                $participantId = filter_var($participant['user_id'] ?? null, FILTER_VALIDATE_INT);
                $cents = splitCents($participant['amount'] ?? null);
                if (
                    $participantId === false ||
                    !in_array($participantId, $memberIds, true) ||
                    isset($seen[$participantId]) ||
                    $cents === false
                ) {
                    $database->rollBack();
                    splitRespond(422, ['error' => 'Enter valid, unique members and positive share amounts']);
                }
                $seen[$participantId] = true;
                $sumCents += $cents;
                $shareRows[] = ['user_id' => (int) $participantId, 'cents' => $cents];
            }
            if (
                count($shareRows) < 2 ||
                $sumCents !== $totalCents ||
                !isset($seen[(int) $expense['user_id']])
            ) {
                $database->rollBack();
                splitRespond(422, ['error' => 'Include the payer and make shares add up exactly to the expense']);
            }
        } else {
            $database->rollBack();
            splitRespond(422, ['error' => 'Choose equal or custom split']);
        }

        $delete = $database->prepare('DELETE FROM expense_splits WHERE expense_id = :expense_id');
        $delete->execute(['expense_id' => $expenseId]);
        $insertSettled = $database->prepare(
            'INSERT INTO expense_splits
                (expense_id, user_id, share_amount, settled_at, settled_by)
             VALUES (:expense_id, :user_id, :share_amount, CURRENT_TIMESTAMP, :settled_by)'
        );
        $insertOpen = $database->prepare(
            'INSERT INTO expense_splits
                (expense_id, user_id, share_amount)
             VALUES (:expense_id, :user_id, :share_amount)'
        );
        foreach ($shareRows as $share) {
            $parameters = [
                'expense_id' => $expenseId,
                'user_id' => $share['user_id'],
                'share_amount' => number_format($share['cents'] / 100, 2, '.', ''),
            ];
            if ($share['user_id'] === (int) $expense['user_id']) {
                $parameters['settled_by'] = $userId;
                $insertSettled->execute($parameters);
            } else {
                $insertOpen->execute($parameters);
            }
        }
        $database->commit();
        splitRespond(200, ['success' => true]);
    }

    header('Allow: GET, POST');
    splitRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }
    error_log('Expense split database error: ' . $exception->getMessage());
    splitRespond(500, ['error' => 'Unable to access bill splits right now']);
}
