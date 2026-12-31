<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/db.php';
require_once dirname(__DIR__, 2) . '/src/pipeline.php';

header('Content-Type: application/json; charset-utf-8');

$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    if (isset($_GET['run_id'])) {
        $runId = (int)$_GET['run_id'];
        $stmt = $pdo->prepare('SELECT * FROM stages WHERE run_id = :id ORDER BY id ASC');
        $stmt->execute([':id' => $runId]);
        echo json_encode(['stages' => $stmt->fetchAll()]);
        exit;
    }

    $runs = $pdo->query('SELECT * FROM runs ORDER BY id DESC')->fetchAll();
    echo json_encode(['runs' => $runs]);
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    $repoPath = (string)($body['repo_path'] ?? '');
    $commitRef = (string)($body['commit_ref'] ?? 'HEAD');

    $pipeline = load_pipeline($repoPath);
    $stmt = $pdo->prepare('INSERT INTO runs (repo_path, commit_ref, status) VALUES (:repo, :ref, :status)');
    $stmt->execute([
        ':repo' => $pipeline['repo_path'],
        ':ref' => $commitRef,
        ':status' => 'queued',
    ]);
    $runId = $pdo->lastInsertId();
    
    $stageStmt = $pdo->prepare(
        'INSERT INTO stages (run_id, name, status, exit_code, log_path) VALUES (:run_id, :name, :status, :exit_code, :log_path)'
    );

    foreach ($pipeline['stages'] as $i => $stage) {
        $logPath = dirname(__DIR__, 2) . "/data/logs/run-{$runId}-stage-{$i}.log";
        $stageStmt->execute([
        ':run_id' => $runId,
        ':name' => $stage['name'],
        ':status' => 'pending',
        ':exit_code' => 0,
        ':log_path' => $logPath,
        ]);
    }
    http_response_code(201);
    echo json_encode(['run_id' => $runId, 'status' => 'queued']);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);

?>