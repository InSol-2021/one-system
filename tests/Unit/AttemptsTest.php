<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AttemptsTest extends TestCase
{
    /**
     * Small installations keep the counters in files, where reading and writing
     * are two steps. Several PHP processes answer requests at the same time.
     */
    public function test_attempts_made_at_the_same_moment_are_all_counted(): void
    {
        $folder = sys_get_temp_dir() . '/one-system-attempts-' . bin2hex(random_bytes(4));
        $start = microtime(true) + 1.5;
        $script = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $app = require $argv[1] . '/bootstrap/app.php';
            $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, fn () => config([
                'cache.default' => 'file', 'cache.stores.file.path' => $argv[2], 'cache.stores.file.lock_path' => $argv[2],
            ]));
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            usleep((int) max(0, ($argv[3] - microtime(true)) * 1e6));
            for ($i = $allowed = 0; $i < 50; $i++) {
                $allowed += (int) App\Support\Attempts::take('guess', 60, 600);
            }
            echo $allowed;
            PHP;

        $allowed = $processes = $pipes = [];

        try {
            foreach (range(1, 4) as $i) {
                $command = [PHP_BINARY, '-r', $script, '--', base_path(), $folder, (string) $start];
                $processes[$i] = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes[$i]);
            }

            foreach ($processes as $i => $process) {
                $allowed[] = (int) stream_get_contents($pipes[$i][1]);
                proc_close($process);
            }
        } finally {
            File::deleteDirectory($folder);
        }

        $this->assertSame(60, array_sum($allowed), 'Allowed for each process: ' . implode(', ', $allowed));
    }
}
