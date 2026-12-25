<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function familyRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if (!isset($_SESSION['user']['id'])) {
    familyRespond(401, ['error' => 'Please sign in to manage family spaces']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];

if (
    in_array($method, ['POST', 'DELETE'], true) &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    familyRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/receipt-storage.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $familyId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
            if ($familyId === false || $familyId < 1) {
                familyRespond(400, ['error' => 'Invalid family id']);
            }

            $familyQuery = $database->prepare(
                'SELECT f.id, f.name, f.invite_code, fm.role
                 FROM families f
                 INNER JOIN family_members fm ON fm.family_id = f.id
                 WHERE f.id = :family_id AND fm.user_id = :user_id'
            );
            $familyQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
            $family = $familyQuery->fetch();
            if (!$family) {
                familyRespond(404, ['error' => 'Family not found']);
            }

            $membersQuery = $database->prepare(
                'SELECT u.id, u.name, fm.role
                 FROM family_members fm
                 INNER JOIN users u ON u.id = fm.user_id
                 WHERE fm.family_id = :family_id
                 ORDER BY FIELD(fm.role, "owner", "member"), u.name'
            );
            $membersQuery->execute(['family_id' => $familyId]);
            $family['id'] = (int) $family['id'];
            $family['members'] = array_map(
                static fn (array $member): array => [
                    'id' => (int) $member['id'],
                    'name' => $member['name'],
                    'role' => $member['role'],
                ],
                $membersQuery->fetchAll()
            );

            familyRespond(200, ['family' => $family]);
        }

        $statement = $database->prepare(
            'SELECT f.id, f.name, f.invite_code, fm.role,
                    (SELECT COUNT(*) FROM family_members all_members
                     WHERE all_members.family_id = f.id) AS member_count
             FROM families f
             INNER JOIN family_members fm ON fm.family_id = f.id
             WHERE fm.user_id = :user_id
             ORDER BY f.name'
        );
        $statement->execute(['user_id' => $userId]);
        $families = array_map(
            static fn (array $family): array => [
                'id' => (int) $family['id'],
                'name' => $family['name'],
                'invite_code' => $family['invite_code'],
                'role' => $family['role'],
                'member_count' => (int) $family['member_count'],
            ],
            $statement->fetchAll()
        );

        familyRespond(200, ['families' => $families]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            familyRespond(400, ['error' => 'Invalid request data']);
        }

        if (!is_array($input) || !is_string($input['action'] ?? null)) {
            familyRespond(400, ['error' => 'Invalid request data']);
        }

        if ($input['action'] === 'create') {
            $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
            if ($name === '' || strlen($name) > 100) {
                familyRespond(422, ['error' => 'Family name must be between 1 and 100 characters']);
            }

            $database->beginTransaction();
            $inviteCode = strtoupper(bin2hex(random_bytes(6)));
            $createQuery = $database->prepare(
                'INSERT INTO families (name, invite_code, created_by)
                 VALUES (:name, :invite_code, :created_by)'
            );
            $createQuery->execute([
                'name' => $name,
                'invite_code' => $inviteCode,
                'created_by' => $userId,
            ]);
            $familyId = (int) $database->lastInsertId();

            $memberQuery = $database->prepare(
                'INSERT INTO family_members (family_id, user_id, role)
                 VALUES (:family_id, :user_id, "owner")'
            );
            $memberQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
            $database->commit();

            familyRespond(201, [
                'family' => [
                    'id' => $familyId,
                    'name' => $name,
                    'invite_code' => $inviteCode,
                    'role' => 'owner',
                    'member_count' => 1,
                ],
            ]);
        }

        if ($input['action'] === 'join') {
            $inviteCode = is_string($input['invite_code'] ?? null)
                ? strtoupper(trim($input['invite_code']))
                : '';
            if (!preg_match('/^[A-F0-9]{12}$/', $inviteCode)) {
                familyRespond(422, ['error' => 'Enter a valid 12-character family code']);
            }

            $familyQuery = $database->prepare(
                'SELECT id, name FROM families WHERE invite_code = :invite_code'
            );
            $familyQuery->execute(['invite_code' => $inviteCode]);
            $family = $familyQuery->fetch();
            if (!$family) {
                familyRespond(404, ['error' => 'No family found for that code']);
            }

            $existingMemberQuery = $database->prepare(
                'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
            );
            $existingMemberQuery->execute([
                'family_id' => $family['id'],
                'user_id' => $userId,
            ]);
            if ($existingMemberQuery->fetchColumn()) {
                familyRespond(409, ['error' => 'You are already a member of this family']);
            }

            $memberQuery = $database->prepare(
                'INSERT INTO family_members (family_id, user_id) VALUES (:family_id, :user_id)'
            );
            $memberQuery->execute(['family_id' => $family['id'], 'user_id' => $userId]);

            familyRespond(201, [
                'family' => [
                    'id' => (int) $family['id'],
                    'name' => $family['name'],
                ],
            ]);
        }

        if (in_array($input['action'], ['rotate-invite', 'remove-member'], true)) {
            $familyId = filter_var($input['family_id'] ?? null, FILTER_VALIDATE_INT);
            if ($familyId === false || $familyId < 1) {
                familyRespond(400, ['error' => 'Invalid family id']);
            }

            $ownerQuery = $database->prepare(
                'SELECT role FROM family_members
                 WHERE family_id = :family_id AND user_id = :user_id'
            );
            $ownerQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
            $role = $ownerQuery->fetchColumn();
            if ($role === false) {
                familyRespond(404, ['error' => 'Family not found']);
            }
            if ($role !== 'owner') {
                familyRespond(403, ['error' => 'Only the family owner can manage members and invites']);
            }

            if ($input['action'] === 'rotate-invite') {
                $inviteCode = strtoupper(bin2hex(random_bytes(6)));
                $update = $database->prepare(
                    'UPDATE families SET invite_code = :invite_code WHERE id = :family_id'
                );
                $update->execute(['invite_code' => $inviteCode, 'family_id' => $familyId]);
                familyRespond(200, ['invite_code' => $inviteCode]);
            }

            $memberId = filter_var($input['member_id'] ?? null, FILTER_VALIDATE_INT);
            if ($memberId === false || $memberId < 1 || $memberId === $userId) {
                familyRespond(400, ['error' => 'Choose a valid family member']);
            }

            $memberQuery = $database->prepare(
                'SELECT role FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
            );
            $memberQuery->execute(['family_id' => $familyId, 'user_id' => $memberId]);
            $memberRole = $memberQuery->fetchColumn();
            if ($memberRole === false) {
                familyRespond(404, ['error' => 'Family member not found']);
            }
            if ($memberRole === 'owner') {
                familyRespond(409, ['error' => 'The family owner cannot be removed']);
            }

            $openShares = $database->prepare(
                'SELECT 1 FROM expense_splits s
                 INNER JOIN expenses e ON e.id = s.expense_id
                 WHERE e.family_id = :family_id
                   AND (s.user_id = :share_user_id OR e.user_id = :payer_id)
                   AND s.settled_at IS NULL
                 LIMIT 1'
            );
            $openShares->execute([
                'family_id' => $familyId,
                'share_user_id' => $memberId,
                'payer_id' => $memberId,
            ]);
            if ($openShares->fetchColumn()) {
                familyRespond(409, ['error' => 'Settle this member’s outstanding bill splits before removing them']);
            }

            $database->beginTransaction();
            $removeGeneratedLinks = $database->prepare(
                'UPDATE expenses
                 SET recurring_id = NULL, recurrence_month = NULL
                 WHERE user_id = :user_id AND family_id = :family_id
                   AND recurring_id IN (
                     SELECT id FROM recurring_expenses
                     WHERE family_id = :template_family_id AND user_id = :template_user_id
                   )'
            );
            $removeGeneratedLinks->execute([
                'user_id' => $memberId,
                'family_id' => $familyId,
                'template_family_id' => $familyId,
                'template_user_id' => $memberId,
            ]);
            $removeTemplates = $database->prepare(
                'DELETE FROM recurring_expenses WHERE family_id = :family_id AND user_id = :user_id'
            );
            $removeTemplates->execute(['family_id' => $familyId, 'user_id' => $memberId]);
            $removeMember = $database->prepare(
                'DELETE FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
            );
            $removeMember->execute(['family_id' => $familyId, 'user_id' => $memberId]);
            $database->commit();
            familyRespond(200, ['success' => true]);
        }

        familyRespond(400, ['error' => 'Choose create, join, rotate-invite, or remove-member']);
    }

    if ($method === 'DELETE') {
        $familyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if ($familyId === false || $familyId === null || $familyId < 1) {
            familyRespond(400, ['error' => 'Invalid family id']);
        }

        $roleQuery = $database->prepare(
            'SELECT fm.role, f.created_by
             FROM family_members fm
             INNER JOIN families f ON f.id = fm.family_id
             WHERE fm.family_id = :family_id AND fm.user_id = :user_id'
        );
        $roleQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
        $membership = $roleQuery->fetch();
        if (!$membership) {
            familyRespond(404, ['error' => 'Family not found']);
        }
        if (($_GET['delete'] ?? '') === '1') {
            if ($membership['role'] !== 'owner') {
                familyRespond(403, ['error' => 'Only the family owner can delete this space']);
            }

            $receiptQuery = $database->prepare(
                'SELECT r.storage_key FROM receipts r
                 INNER JOIN expenses e ON e.id = r.expense_id
                 WHERE e.family_id = :family_id'
            );
            $receiptQuery->execute(['family_id' => $familyId]);
            $receiptKeys = array_column($receiptQuery->fetchAll(), 'storage_key');
            $deleteQuery = $database->prepare(
                'DELETE FROM families WHERE id = :family_id AND created_by = :user_id'
            );
            $deleteQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
            removeReceiptStorageFiles($receiptKeys);
            familyRespond(200, ['success' => true]);
        }
        if ($membership['role'] === 'owner') {
            familyRespond(409, ['error' => 'The family owner cannot leave this space']);
        }

        $openShares = $database->prepare(
            'SELECT 1 FROM expense_splits s
             INNER JOIN expenses e ON e.id = s.expense_id
             WHERE e.family_id = :family_id
               AND (s.user_id = :share_user_id OR e.user_id = :payer_id)
               AND s.settled_at IS NULL
             LIMIT 1'
        );
        $openShares->execute([
            'family_id' => $familyId,
            'share_user_id' => $userId,
            'payer_id' => $userId,
        ]);
        if ($openShares->fetchColumn()) {
            familyRespond(409, ['error' => 'Settle your outstanding bill splits before leaving this family']);
        }

        $database->beginTransaction();
        $removeGeneratedLinks = $database->prepare(
            'UPDATE expenses
             SET recurring_id = NULL, recurrence_month = NULL
             WHERE user_id = :user_id AND family_id = :family_id
               AND recurring_id IN (
                 SELECT id FROM recurring_expenses
                 WHERE family_id = :template_family_id AND user_id = :template_user_id
               )'
        );
        $removeGeneratedLinks->execute([
            'user_id' => $userId,
            'family_id' => $familyId,
            'template_family_id' => $familyId,
            'template_user_id' => $userId,
        ]);
        $removeTemplates = $database->prepare(
            'DELETE FROM recurring_expenses WHERE family_id = :family_id AND user_id = :user_id'
        );
        $removeTemplates->execute(['family_id' => $familyId, 'user_id' => $userId]);
        $leaveQuery = $database->prepare(
            'DELETE FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
        );
        $leaveQuery->execute(['family_id' => $familyId, 'user_id' => $userId]);
        $database->commit();
        familyRespond(200, ['success' => true]);
    }

    header('Allow: GET, POST, DELETE');
    familyRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    error_log('Family database error: ' . $exception->getMessage());
    familyRespond(500, ['error' => 'Unable to access family spaces right now']);
}
