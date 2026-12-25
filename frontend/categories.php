<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function categoryRespond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function requireCategoryFamily(PDO $database, int $familyId, int $userId): string|false
{
    $statement = $database->prepare(
        'SELECT role FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    return $statement->fetchColumn();
}

if (!isset($_SESSION['user']['id'])) {
    categoryRespond(401, ['error' => 'Please sign in to manage categories']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];
if (
    in_array($method, ['POST', 'DELETE'], true) &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    categoryRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/category-utils.php';
    $database = getDatabaseConnection();
    $familyId = null;
    $rawFamilyId = $_GET['family_id'] ?? null;
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (is_array($input)) {
            $rawFamilyId = $input['family_id'] ?? null;
        }
    }
    if ($rawFamilyId !== null && $rawFamilyId !== '') {
        $familyId = filter_var($rawFamilyId, FILTER_VALIDATE_INT);
        if ($familyId === false || $familyId < 1) {
            categoryRespond(400, ['error' => 'Invalid family id']);
        }
    }
    $familyRole = false;
    if ($familyId !== null) {
        $familyRole = requireCategoryFamily($database, $familyId, $userId);
        if ($familyRole === false) {
            categoryRespond(403, ['error' => 'You are not a member of this family']);
        }
    }

    if ($method === 'GET') {
        if ($familyId === null) {
            $statement = $database->prepare(
                'SELECT id, name, user_id FROM custom_categories
                 WHERE user_id = :user_id AND family_id IS NULL ORDER BY name'
            );
            $statement->execute(['user_id' => $userId]);
        } else {
            $statement = $database->prepare(
                'SELECT id, name, user_id FROM custom_categories
                 WHERE family_id = :family_id ORDER BY name'
            );
            $statement->execute(['family_id' => $familyId]);
        }
        categoryRespond(200, [
            'categories' => array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'name' => $row['name'],
                    'can_delete' => $familyId === null
                        ? (int) $row['user_id'] === $userId
                        : ($familyRole === 'owner' || (int) $row['user_id'] === $userId),
                ],
                $statement->fetchAll()
            ),
        ]);
    }

    if ($method === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            categoryRespond(400, ['error' => 'Invalid request data']);
        }
        $name = is_array($input) && is_string($input['name'] ?? null)
            ? trim($input['name'])
            : '';
        if (!validCustomCategoryName($name)) {
            categoryRespond(422, ['error' => 'Use a category name of 1-40 letters, numbers, spaces, or basic punctuation']);
        }
        foreach (defaultExpenseCategories() as $defaultCategory) {
            if (strcasecmp($name, $defaultCategory) === 0) {
                categoryRespond(409, ['error' => 'That category already exists']);
            }
        }

        $query = $familyId === null
            ? 'INSERT INTO custom_categories (user_id, family_id, name)
               VALUES (:user_id, NULL, :name)'
            : 'INSERT INTO custom_categories (user_id, family_id, name)
               VALUES (:user_id, :family_id, :name)';
        $statement = $database->prepare($query);
        $statement->execute(
            $familyId === null
                ? ['user_id' => $userId, 'name' => $name]
                : ['user_id' => $userId, 'family_id' => $familyId, 'name' => $name]
        );
        categoryRespond(201, [
            'category' => [
                'id' => (int) $database->lastInsertId(),
                'name' => $name,
                'can_delete' => true,
            ],
        ]);
    }

    if ($method === 'DELETE') {
        $categoryId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if ($categoryId === false || $categoryId === null || $categoryId < 1) {
            categoryRespond(400, ['error' => 'Invalid category id']);
        }
        $find = $database->prepare(
            'SELECT id, user_id, name FROM custom_categories
             WHERE id = :id AND ' . ($familyId === null
                ? 'user_id = :user_id AND family_id IS NULL'
                : 'family_id = :family_id')
        );
        $find->execute(
            $familyId === null
                ? ['id' => $categoryId, 'user_id' => $userId]
                : ['id' => $categoryId, 'family_id' => $familyId]
        );
        $category = $find->fetch();
        if (!$category) {
            categoryRespond(404, ['error' => 'Category not found']);
        }
        if ($familyId !== null && $familyRole !== 'owner' && (int) $category['user_id'] !== $userId) {
            categoryRespond(403, ['error' => 'Only the creator or family owner can remove this category']);
        }

        $name = $category['name'];
        $usedChecks = [
            'SELECT 1 FROM expenses WHERE category = :name AND ' .
                ($familyId === null ? 'user_id = :user_id AND family_id IS NULL' : 'family_id = :family_id'),
            'SELECT 1 FROM budgets WHERE category = :name AND ' .
                ($familyId === null ? 'user_id = :user_id AND family_id IS NULL' : 'family_id = :family_id'),
            'SELECT 1 FROM recurring_expenses WHERE category = :name AND ' .
                ($familyId === null ? 'user_id = :user_id AND family_id IS NULL' : 'family_id = :family_id'),
        ];
        foreach ($usedChecks as $query) {
            $check = $database->prepare($query);
            $check->execute(
                $familyId === null
                    ? ['name' => $name, 'user_id' => $userId]
                    : ['name' => $name, 'family_id' => $familyId]
            );
            if ($check->fetchColumn()) {
                categoryRespond(409, ['error' => 'This category is in use. Reassign its expenses and budgets first']);
            }
        }

        $delete = $database->prepare('DELETE FROM custom_categories WHERE id = :id');
        $delete->execute(['id' => $categoryId]);
        categoryRespond(200, ['success' => true]);
    }

    header('Allow: GET, POST, DELETE');
    categoryRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        categoryRespond(409, ['error' => 'That category already exists in this space']);
    }
    error_log('Category database error: ' . $exception->getMessage());
    categoryRespond(500, ['error' => 'Unable to access categories right now']);
}
