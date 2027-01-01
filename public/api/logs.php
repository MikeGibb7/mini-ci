<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$stageId = isset($_GET['stage_id']) ? (int)$_GET['stage_id'] : 0;
$offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

if ($stageId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'stage_id is required']);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT id, status, exit_code, log_path FROM stages WHERE id = :id');
$stmt->execute([':id' => $stageId]);
$stage = $stmt->fetch();

if (!$stage) {
    http_response_code(404);
    echo json_encode(['error' => 'Stage not found']);
    exit;
}

$logPath = (string)($stage['log_path'] ?? '');
$content = '';
$nextOffset = $offset;

if ($logPath !== '' && is_file($logPath)) {
    $size = filesize($logPath);
    if ($size !== false && $offset < $size) {
        $fh = fopen($logPath, 'rb');
        if ($fh !== false) {
            fseek($fh, $offset);
            $chunk = fread($fh, 65536);
            fclose($fh);
            if ($chunk !== false) {
                $content = $chunk;
                $nextOffset = $offset + strlen($chunk);
            }
        }
    } elseif ($size !== false && $offset > $size) {
        $nextOffset = $size;
    }
}

$status = (string)$stage['status'];
$done = in_array($status, ['passed', 'failed', 'cancelled'], true) && $nextOffset >= (is_file($logPath) ? (int)filesize($logPath) : 0);

echo json_encode([
    'stage_id' => (int)$stage['id'],
    'status' => $status,
    'exit_code' => $stage['exit_code'] !== null ? (int)$stage['exit_code'] : null,
    'content' => $content,
    'nextOffset' => $nextOffset,
    'done' => $done,
]);