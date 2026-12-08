<?php
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['admin']);

$franchiseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$franchiseId || $franchiseId < 1) {
    http_response_code(400);
    exit('Invalid document request.');
}

try {
    $columns = $pdo->query('SHOW COLUMNS FROM `franchises`')->fetchAll(PDO::FETCH_COLUMN);
    $documentColumns = [
        'business_permit_path',
        'business_document',
        'proof_document',
        'document',
        'permit_file',
        'document_path',
    ];
    $availableDocumentColumns = [];
    foreach ($documentColumns as $candidate) {
        if (in_array($candidate, $columns, true)) {
            $availableDocumentColumns[] = "`{$candidate}`";
        }
    }

    if ($availableDocumentColumns === []) {
        http_response_code(404);
        exit('No business document is stored for this application.');
    }

    $stmt = $pdo->prepare('SELECT ' . implode(', ', $availableDocumentColumns) . ' FROM `franchises` WHERE `id` = ? LIMIT 1');
    $stmt->execute([$franchiseId]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $document = '';
    foreach ($documentColumns as $candidate) {
        if (!empty($record[$candidate])) {
            $document = trim((string) $record[$candidate]);
            break;
        }
    }
} catch (Throwable $e) {
    error_log('Business proof lookup failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load the business document.');
}

if ($document === '') {
    http_response_code(404);
    exit('Business document not found.');
}

$allowedMimes = [
    'application/pdf',
    'image/jpeg',
    'image/png',
    'image/webp',
];
$bytes = false;
$mime = '';

if (preg_match('/^data:(application\/pdf|image\/(?:jpeg|png|webp));base64,(.*)$/is', $document, $matches)) {
    $mime = strtolower($matches[1]);
    $bytes = base64_decode($matches[2], true);
} else {
    $relativePath = str_replace('\\', '/', $document);
    $relativePath = preg_replace('#^(?:\.\./)+#', '', $relativePath);
    $relativePath = ltrim($relativePath, '/');
    if (strpos($relativePath, 'uploads/franchise_docs/') !== 0) {
        $relativePath = 'uploads/franchise_docs/' . basename($relativePath);
    }

    $uploadRoot = realpath(__DIR__ . '/../uploads/franchise_docs');
    $filePath = realpath(__DIR__ . '/../' . $relativePath);
    if ($uploadRoot === false || $filePath === false || !is_file($filePath)
        || strpos($filePath, $uploadRoot . DIRECTORY_SEPARATOR) !== 0) {
        http_response_code(404);
        exit('Business document file is unavailable.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($filePath) ?: '';
    if (in_array($mime, $allowedMimes, true) && filesize($filePath) <= 5 * 1024 * 1024) {
        $bytes = file_get_contents($filePath);
    }
}

if (!in_array($mime, $allowedMimes, true) || $bytes === false || strlen($bytes) === 0 || strlen($bytes) > 5 * 1024 * 1024) {
    http_response_code(415);
    exit('The stored document is invalid or uses an unsupported format.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
header('Content-Disposition: inline; filename="business-proof-' . $franchiseId . ($mime === 'application/pdf' ? '.pdf' : '.image') . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
echo $bytes;
