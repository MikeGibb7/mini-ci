<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/pipeline.php';

$pdo = get_db();

$run = $pdo->query("SELECT * FROM runs WHERE status = 'queued' ORDER BY id ASC LIMIT 1")->fetch();
if (!$run) {
    echo "No queued runs found.\n";
    exit(0);
}

$runId = (int)$run['id'];
$repoPath = (string)$run['repo_path'];

$pdo->prepare("UPDATE runs SET status = 'running' WHERE id = :id")
    ->execute([':id' => $runId]);

try {
    $pipeline = load_pipeline($repoPath);
    $pipelineStages = $pipeline['stages'] ?? [];
    $cwd = is_dir((string)($pipeline['repo_path'] ?? '')) ? (string)$pipeline['repo_path'] : $repoPath;

    $stageStmt = $pdo->prepare('SELECT * FROM stages WHERE run_id = :run_id ORDER BY id ASC');
    $stageStmt->execute([':run_id' => $runId]);
    $stages = $stageStmt->fetchAll();

    if (count($stages) === 0) {
        throw new RuntimeException("Run #{$runId} has no stage rows.");
    }

    $runFailed = false;

    foreach ($stages as $index => $stageRow) {
        $stageId = (int)$stageRow['id'];
        $spec = $pipelineStages[$index] ?? null;
        if (!is_array($spec) || empty($spec['cmd'])) {
            $pdo->prepare("UPDATE stages SET status = 'failed', exit_code = 1 WHERE id = :id")
                ->execute([':id' => $stageId]);
            $runFailed = true;
            break;
        }

        $logPath = (string)$stageRow['log_path'];
        $logDir = dirname($logPath);
        if (!is_dir($logDir) && !mkdir($logDir, 0777, true) && !is_dir($logDir)) {
            throw new RuntimeException("Failed to create log directory: {$logDir}");
        }

        $pdo->prepare("UPDATE stages SET status = 'running' WHERE id = :id")
            ->execute([':id' => $stageId]);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $logPath, 'w'],
            2 => ['file', $logPath, 'w'],
        ];

        $process = proc_open((string)$spec['cmd'], $descriptors, $pipes, $cwd);
        if (!is_resource($process)) {
            $pdo->prepare("UPDATE stages SET status = 'failed', exit_code = 1 WHERE id = :id")
                ->execute([':id' => $stageId]);
            $runFailed = true;
            break;
        }

        fclose($pipes[0]);

        $timeoutSec = (int)($spec['timeout_sec'] ?? 120);
        $startedAt = time();
        $timedOut = false;

        while (true) {
            $statusInfo = proc_get_status($process);
            if (!$statusInfo['running']) {
                $exitCode = (int)$statusInfo['exitcode'];
                break;
            }
            if ((time() - $startedAt) >= $timeoutSec) {
                $timedOut = true;
                proc_terminate($process);
                usleep(200000);
                $statusInfo = proc_get_status($process);
                if ($statusInfo['running']) {
                    $pid = (int)$statusInfo['pid'];
                    if (DIRECTORY_SEPARATOR === '\\' && $pid > 0) {
                        exec("taskkill /PID {$pid} /T /F");
                    }
                }
                $exitCode = 124;
                break;
            }
            usleep(100000);
        }

        if ($timedOut) {
            file_put_contents($logPath, "\n[mini-ci] Stage timed out after {$timeoutSec}s\n", FILE_APPEND);
        }

        $exitCode = (int)proc_close($process);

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
} catch (Throwable $e) {
    $logDir = dirname(__DIR__) . '/data/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }
    $entry = '[' . date('c') . "] Run #{$runId}: " . $e->getMessage() . "\n";
    file_put_contents($logDir . '/worker.log', $entry, FILE_APPEND);

    $pdo->prepare("UPDATE runs SET status = 'failed', finished_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([':id' => $runId]);

    echo "Run #{$runId} finished with status: failed\n";
    exit(1);
}