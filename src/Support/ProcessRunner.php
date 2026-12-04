<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Exceptions\BackkeepException;

/**
 * Runs a short-lived external command and returns its output.
 *
 * Used only for the optional native dump binaries. It never builds a shell
 * string: the command is passed as an argument list, so a password or a path
 * with a space in it cannot turn into a second command.
 */
final class ProcessRunner
{
    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env  extra environment variables for this run only
     */
    public function run(array $command, array $env = [], int $timeoutSeconds = 600): string
    {
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $restore = [];

        foreach ($env as $name => $value) {
            $restore[$name] = getenv($name);
            putenv($name.'='.$value);
        }

        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            $this->restoreEnv($restore);

            throw new BackkeepException(sprintf('Could not start [%s].', implode(' ', $command)));
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = '';
        $error = '';
        $started = time();
        $exitCode = 1;

        try {
            while (true) {
                $status = proc_get_status($process);

                $output .= (string) stream_get_contents($pipes[1]);
                $error .= (string) stream_get_contents($pipes[2]);

                if (! $status['running']) {
                    $exitCode = (int) $status['exitcode'];

                    break;
                }

                if (time() - $started > $timeoutSeconds) {
                    proc_terminate($process);

                    throw new BackkeepException(sprintf('[%s] took longer than %d seconds.', $command[0], $timeoutSeconds));
                }

                usleep(200000);
            }
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            $this->restoreEnv($restore);
        }

        if ($exitCode !== 0) {
            throw new BackkeepException(sprintf(
                '[%s] failed with exit code %d: %s',
                $command[0],
                $exitCode,
                trim($error) === '' ? trim($output) : trim($error),
            ));
        }

        return $output;
    }

    /**
     * @param  array<string, string|false>  $restore
     */
    private function restoreEnv(array $restore): void
    {
        foreach ($restore as $name => $value) {
            putenv($value === false ? $name : $name.'='.$value);
        }
    }
}
