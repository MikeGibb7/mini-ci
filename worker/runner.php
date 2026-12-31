<?php

require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/pipeline.php';

$pdo = get_db();

$runs = $pdo->query("SELECT * FROM runs WHERE status = 'queued' ORDER BY id ASC LIMIT 1")->fetch();
$stageRows = $pdo->prepare('SELECT * FROM stages WHERE run_id = :runs ORDER BY id ASC');

$runId = (int)$runs['id'];
    
$stageRows->execute(['runs' => $runId]);
$stages = $stageRows->fetchAll();
$runFailed = false;

foreach ($stages as $index => $stageRow) {
    $stageId = (int)$stageRow['id'];
    $spec = $pipeline['stages'][$index] ?? null;
    if ($spec === null) {
        $runFailed = true;
        break;
    }

    $logPath = (string)$stageRow['log_path'];
    $logDir = dirname($logPath);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }

    $pdo->prepare("UPDATE stages SET status = 'running' WHERE id = :id")->execute([':id' => $stageId]);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $logPath, 'w'],
        2 => ['file', $logPath, 'w'],
    ];

    $process = proc_open($spec['cmd'], $descriptors, $pipes, $pipeline['repo_path']);
    if (!is_resource($process)) {
        $pdo->prepare("UPDATE stages SET status = 'failed', exit_code = 1 WHERE id = :id")
            ->execute([':id' => $stageId]);
        $runFailed = true;
        break;
    }

    fclose($pipes[0]);
    $exitCode = proc_close($process);

    $status = $exitCode === 0 ? 'passed' : 'failed';
    $pdo->prepare('UPDATE stages SET status = :status, exit_code = :code WHERE id = :id')
        ->execute([
            ':status' => $status,
            ':code' => $exitCode,
            ':id' => $stageId,
        ]);

    if ($exitCode !== 0) {
        $runFailed = true;
        break;
    }
}

$finalStatus = $runFailed ? 'failed' : 'passed';
$pdo->prepare("UPDATE runs SET status = :status, finished_at = CURRENT_TIMESTAMP WHERE id = :id")
    ->execute([
        ':status' => $finalStatus,
        ':id' => $runId,
    ]);

echo "Run #{$runId} finished with status: {$finalStatus}\n";

?>