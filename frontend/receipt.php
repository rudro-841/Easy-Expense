<?php
session_start();

function receiptRespond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body);
    exit;
}

function receiptRequireFamily(PDO $database, int $familyId, int $userId): void
{
    $statement = $database->prepare(
        'SELECT 1 FROM family_members WHERE family_id = :family_id AND user_id = :user_id'
    );
    $statement->execute(['family_id' => $familyId, 'user_id' => $userId]);
    if (!$statement->fetchColumn()) {
        receiptRespond(403, ['error' => 'You are not a member of this family']);
    }
}

function receiptUuid(): string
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

if (!isset($_SESSION['user']['id'])) {
    receiptRespond(401, ['error' => 'Please sign in to access this receipt']);
}

$userId = (int) $_SESSION['user']['id'];
$method = $_SERVER['REQUEST_METHOD'];
if (
    $method === 'POST' &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
) {
    receiptRespond(403, ['error' => 'Invalid request token. Refresh the page and try again']);
}

try {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/receipt-storage.php';
    $database = getDatabaseConnection();

    if ($method === 'GET') {
        $expenseId = filter_input(INPUT_GET, 'expense_id', FILTER_VALIDATE_INT);
        $familyId = null;
        if (isset($_GET['family_id'])) {
            $familyId = filter_input(INPUT_GET, 'family_id', FILTER_VALIDATE_INT);
        }
        if (
            $expenseId === false || $expenseId === null || $expenseId < 1 ||
            (isset($_GET['family_id']) && ($familyId === false || $familyId < 1))
        ) {
            receiptRespond(400, ['error' => 'Invalid expense or family id']);
        }

        if ($familyId === null) {
            $statement = $database->prepare(
                'SELECT r.storage_key, r.mime_type
                 FROM receipts r
                 INNER JOIN expenses e ON e.id = r.expense_id
                 WHERE e.id = :expense_id AND e.family_id IS NULL AND e.user_id = :user_id'
            );
            $statement->execute(['expense_id' => $expenseId, 'user_id' => $userId]);
        } else {
            receiptRequireFamily($database, $familyId, $userId);
            $statement = $database->prepare(
                'SELECT r.storage_key, r.mime_type
                 FROM receipts r
                 INNER JOIN expenses e ON e.id = r.expense_id
                 WHERE e.id = :expense_id AND e.family_id = :family_id'
            );
            $statement->execute(['expense_id' => $expenseId, 'family_id' => $familyId]);
        }
        $receipt = $statement->fetch();
        if (!$receipt) {
            receiptRespond(404, ['error' => 'Receipt not found']);
        }

        $path = receiptStorageDirectory() . DIRECTORY_SEPARATOR . $receipt['storage_key'];
        if (!is_file($path) || !is_readable($path)) {
            error_log('Expense receipt metadata has no readable file: ' . $receipt['storage_key']);
            receiptRespond(404, ['error' => 'Receipt file is unavailable']);
        }
        header('Content-Type: ' . $receipt['mime_type']);
        header('Content-Disposition: inline; filename="receipt"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    if ($method === 'POST') {
        $expenseId = filter_var($_POST['expense_id'] ?? null, FILTER_VALIDATE_INT);
        $rawFamilyId = $_POST['family_id'] ?? null;
        $familyId = null;
        if ($rawFamilyId !== null && $rawFamilyId !== '') {
            $familyId = filter_var($rawFamilyId, FILTER_VALIDATE_INT);
        }
        if (
            $expenseId === false || $expenseId < 1 ||
            ($rawFamilyId !== null && $rawFamilyId !== '' && ($familyId === false || $familyId < 1))
        ) {
            receiptRespond(400, ['error' => 'Invalid expense or family id']);
        }
        if ($familyId !== null) {
            receiptRequireFamily($database, $familyId, $userId);
        }

        $expenseQuery = $familyId === null
            ? 'SELECT id FROM expenses WHERE id = :id AND user_id = :user_id AND family_id IS NULL'
            : 'SELECT id FROM expenses WHERE id = :id AND user_id = :user_id AND family_id = :family_id';
        $expenseStatement = $database->prepare($expenseQuery);
        $expenseStatement->execute(
            $familyId === null
                ? ['id' => $expenseId, 'user_id' => $userId]
                : ['id' => $expenseId, 'user_id' => $userId, 'family_id' => $familyId]
        );
        if (!$expenseStatement->fetchColumn()) {
            receiptRespond(404, ['error' => 'Expense not found or you cannot manage its receipt']);
        }
        if (!isset($_FILES['receipt']) || !is_array($_FILES['receipt'])) {
            receiptRespond(400, ['error' => 'Choose an image receipt to upload']);
        }
        $upload = $_FILES['receipt'];
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            receiptRespond(
                $upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE
                    ? 413
                    : 422,
                ['error' => 'The receipt could not be uploaded. Choose an image under 5 MB']
            );
        }
        if ($upload['size'] < 1 || $upload['size'] > 5 * 1024 * 1024) {
            receiptRespond(413, ['error' => 'Receipt images must be smaller than 5 MB']);
        }
        if (!is_uploaded_file($upload['tmp_name'])) {
            receiptRespond(422, ['error' => 'Invalid receipt upload']);
        }

        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!is_string($mimeType) || !in_array($mimeType, $allowedTypes, true)) {
            receiptRespond(422, ['error' => 'Use a JPG, PNG, or WebP receipt image']);
        }

        $directory = receiptStorageDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            error_log('Unable to create private receipt storage directory: ' . $directory);
            receiptRespond(500, ['error' => 'Receipt storage is not available right now']);
        }
        $storageKey = receiptUuid();
        $newPath = $directory . DIRECTORY_SEPARATOR . $storageKey;
        if (!move_uploaded_file($upload['tmp_name'], $newPath)) {
            receiptRespond(500, ['error' => 'Unable to store this receipt right now']);
        }

        $oldStorageKey = false;
        try {
            $database->beginTransaction();
            $lockExpense = $database->prepare(
                'SELECT id FROM expenses WHERE id = :id AND user_id = :user_id FOR UPDATE'
            );
            $lockExpense->execute(['id' => $expenseId, 'user_id' => $userId]);
            if (!$lockExpense->fetchColumn()) {
                $database->rollBack();
                if (is_file($newPath) && !unlink($newPath)) {
                    error_log('Unable to remove receipt for an expense that was deleted: ' . $newPath);
                }
                receiptRespond(404, ['error' => 'Expense not found']);
            }
            $oldQuery = $database->prepare(
                'SELECT storage_key FROM receipts WHERE expense_id = :expense_id FOR UPDATE'
            );
            $oldQuery->execute(['expense_id' => $expenseId]);
            $oldStorageKey = $oldQuery->fetchColumn();
            $save = $database->prepare(
                'INSERT INTO receipts
                    (expense_id, uploaded_by, storage_key, mime_type, original_name, file_size)
                 VALUES
                    (:expense_id, :uploaded_by, :storage_key, :mime_type, :original_name, :file_size)
                 ON DUPLICATE KEY UPDATE
                    uploaded_by = VALUES(uploaded_by),
                    storage_key = VALUES(storage_key),
                    mime_type = VALUES(mime_type),
                    original_name = VALUES(original_name),
                    file_size = VALUES(file_size),
                    created_at = CURRENT_TIMESTAMP'
            );
            $originalName = basename((string) ($upload['name'] ?? 'receipt'));
            $originalName = substr(preg_replace('/[\x00-\x1F\x7F]/', '', $originalName), 0, 255);
            $save->execute([
                'expense_id' => $expenseId,
                'uploaded_by' => $userId,
                'storage_key' => $storageKey,
                'mime_type' => $mimeType,
                'original_name' => $originalName !== '' ? $originalName : 'receipt',
                'file_size' => (int) $upload['size'],
            ]);
            $database->commit();
        } catch (PDOException $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            if (is_file($newPath) && !unlink($newPath)) {
                error_log('Unable to remove failed receipt upload: ' . $newPath);
            }
            throw $exception;
        }

        if (is_string($oldStorageKey) && $oldStorageKey !== '') {
            removeReceiptStorageFiles([$oldStorageKey]);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    }

    header('Allow: GET, POST');
    receiptRespond(405, ['error' => 'Method not allowed']);
} catch (PDOException $exception) {
    error_log('Receipt database error: ' . $exception->getMessage());
    receiptRespond(500, ['error' => 'Unable to access receipts right now']);
}
