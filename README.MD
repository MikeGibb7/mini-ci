# mini-ci

A lightweight, single-node CI/CD runner and dashboard built with PHP 8.4, SQLite, a CLI execution worker, and native Web Components with no frontend build step.

It reads a repository's `.mini-ci.json` manifest, queues runs and stage records in SQLite, executes stage commands sequentially with `proc_open()`, captures stdout/stderr to disk, and streams output incrementally into a browser UI.

## Architecture

- `src/db.php` — SQLite PDO connection and schema initialization (`runs` and `stages` tables).
- `src/pipeline.php` — Loads and validates `.mini-ci.json` from a target repository.
- `public/api/runs.php` — `GET` (run history and stage lookups via `?run_id=`) and `POST` (validates pipeline stages, creates a run, and inserts stage rows).
- `public/api/logs.php` — Byte-offset log reader (`?stage_id=&offset=`) returning `content`, `nextOffset`, and `done`.
- `public/api/run-worker.php` — Launches the CLI worker in the background and redirects worker output to `data/logs/worker.log`.
- `worker/runner.php` — Claims queued runs, executes stage commands with timeout handling, records exit codes, and updates run/stage statuses.
- `public/index.html` — Dashboard hosting `<run-list>` and `<log-viewer>` alongside queue and worker controls.
- `public/components/run-list.js` — Custom element that polls run statuses and emits `run-selected`.
- `public/components/log-viewer.js` — Shadow DOM viewer that renders stage selectors and tails log chunks.

## Pipeline Manifest (`.mini-ci.json`)

Place a `.mini-ci.json` file in the repository you want to check:

```json
{
  "stages": [
    {
      "name": "syntax-check",
      "cmd": "php -l worker/runner.php",
      "timeout_sec": 30
    },
    {
      "name": "tests",
      "cmd": "echo tests passed",
      "timeout_sec": 60
    }
  ]
}
```

## Running Locally

1. Start the PHP development server from the project root:

   ```powershell
   php -S localhost:8000 -t public
   ```

2. Open `http://localhost:8000/` in your browser.
3. Enter a repository path (defaults to `C:/Users/mikeg/githubProjects/mini-ci`), click **Queue Run**, then click **Run Worker**—or run the worker directly in a terminal to watch its output:

   ```powershell
   php .\worker\runner.php
   ```

4. Click a run in the list to inspect its stages and live logs.

## Git Pre-Commit Hook

To automatically run pipeline checks on every commit and inspect the results in the dashboard before pushing, save the following script to `.git/hooks/pre-commit` in your target repository (and make it executable with `chmod +x .git/hooks/pre-commit` on Unix/Git Bash), replacing `RUNNER_ROOT` with the path to your `mini-ci` directory:

```sh
#!/usr/bin/env sh
set -e

REPO_ROOT="$(git rev-parse --show-toplevel)"
RUNNER_ROOT="/path/to/mini-ci"

curl -fsS -X POST "http://localhost:8000/api/runs.php" \
  -H "Content-Type: application/json" \
  -d "{\"repo_path\":\"${REPO_ROOT}\",\"commit_ref\":\"HEAD\"}" >/dev/null

php "${RUNNER_ROOT}/worker/runner.php"
```

> Make sure the local server (`php -S localhost:8000 -t public`) is running before committing.
