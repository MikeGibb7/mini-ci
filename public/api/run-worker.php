<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$workerPath = realpath(dirname(__DIR__, 2) . '/worker/runner.php');
if ($workerPath === false) {
    http_response_code(500);
    echo json_encode(['error' => 'worker/runner.php not found']);
    exit;
}

$phpBin = PHP_BINARY ?: 'php';
$logDir = dirname(__DIR__, 2) . '/data/logs';
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}
$workerLog = $logDir . '/worker.log';

if (DIRECTORY_SEPARATOR === '\\') {
    $cmd = 'start /B "" ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($workerPath)
        . ' >> ' . escapeshellarg($workerLog) . ' 2>&1';
    pclose(popen('cmd /C ' . $cmd, 'r'));
} else {
    $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($workerPath)
        . ' >> ' . escapeshellarg($workerLog) . ' 2>&1 &';
    exec($cmd);
}

http_response_code(202);
echo json_encode(['status' => 'started']);