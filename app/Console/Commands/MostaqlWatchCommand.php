<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Runs the Python Mostaql watcher (tools/mostaql-watcher, Playwright + Chromium in its own .venv). The scheduler calls
 * it with --once every five minutes as a fallback; the watcher holds a file lock, so it exits at once while the
 * systemd daemon is running. Without --once it runs the daemon in the foreground (Ctrl+C to stop).
 */
#[Signature('mostaql:watch {--once : Run a single check and exit} {--notify-existing : On the very first run, also deliver the projects already listed}')]
#[Description('Run the Mostaql watcher (new development projects → ingest, AI, email)')]
class MostaqlWatchCommand extends Command
{
    public function handle(): int
    {
        $python = (string) config('codefanz.project_watch.python');
        $script = (string) config('codefanz.project_watch.script');

        if (! is_file($script)) {
            $this->components->error("Watcher script not found: {$script}");

            return self::FAILURE;
        }

        if (! is_executable($python)) {
            $this->components->error("Python not found at {$python}. Run tools/mostaql-watcher/install-user-service.sh (it creates the .venv) or set MOSTAQL_WATCHER_PYTHON.");

            return self::FAILURE;
        }

        $command = array_values(array_filter([
            $python, $script,
            $this->option('once') ? '--once' : null,
            $this->option('notify-existing') ? '--notify-existing' : null,
        ]));

        $pending = Process::path(dirname($script));
        $pending = $this->option('once') ? $pending->timeout((int) config('codefanz.project_watch.timeout_seconds', 240)) : $pending->forever();

        $process = $pending->run($command, function (string $type, string $output): void {
            $this->output->write($output);
        });

        return $process->successful() ? self::SUCCESS : self::FAILURE;
    }
}
