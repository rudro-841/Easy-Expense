<?php

function receiptStorageDirectory(): string
{
    $configuredDirectory = getenv('EASYEXPENSE_RECEIPTS_DIR');
    if (is_string($configuredDirectory) && $configuredDirectory !== '') {
        return rtrim($configuredDirectory, DIRECTORY_SEPARATOR);
    }

    return dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR . 'easyexpense-private'
        . DIRECTORY_SEPARATOR . 'receipts';
}

function removeReceiptStorageFiles(array $storageKeys): void
{
    $directory = receiptStorageDirectory();
    foreach ($storageKeys as $storageKey) {
        if (
            !is_string($storageKey) ||
            !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $storageKey)
        ) {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $storageKey;
        if (is_file($path) && !unlink($path)) {
            error_log('Unable to remove expense receipt file: ' . $path);
        }
    }
}
