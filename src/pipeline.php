<?php

function load_pipeline(string $repoPath): array
{
    $manifestPath = rtrim($repoPath, '/') . '/.mini-ci.json';
    $raw = file_get_contents($manifestPath);
    $data = json_decode($raw, true);

    $stages = [];
    foreach ($data['stages'] ?? [] as $stage) {
        $stages[] = [
            'name' => (string)$stage['name'],
            'cmd' => (string)$stage['cmd'],
            'timeout_sec' => (string)($stage['timeout_sec'] ?? 120),
        ];
    }

    return [
        'repo_path' => $repoPath,
        'stages' => $stages,
    ];
}

?>