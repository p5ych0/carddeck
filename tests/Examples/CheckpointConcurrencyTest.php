<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Examples;

use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CheckpointConcurrencyTest extends TestCase
{
    public function testTwoProcessesCannotLoseAnUpdate(): void
    {
        $directory = sys_get_temp_dir() . '/carddeck-lock-' . bin2hex(random_bytes(8));
        $store = new JsonCheckpointStore($directory);
        $store->create('saved', TrainingDeal::start(0));
        $script = $directory . '/worker.php';
        file_put_contents($script, <<<'PHP'
<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Worker;

use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;

require $argv[1];
$store = new JsonCheckpointStore($argv[2]);
$hold = $argv[3] === 'hold';
fwrite(STDOUT, "ready\n");
fflush(STDOUT);
$store->update('saved', static function (TrainingDeal $deal) use ($hold): void {
    if ($hold) {
        fwrite(STDOUT, "locked\n");
        fflush(STDOUT);
        fgets(STDIN);
    }
    $deal->dealNextRound();
});
fwrite(STDOUT, "done\n");
PHP);
        $workers = [];
        try {
            $workers[] = self::worker($script, $directory, 'hold');
            self::assertSame("ready\n", self::line($workers[0][1][1]));
            self::assertSame("locked\n", self::line($workers[0][1][1]));
            $workers[] = self::worker($script, $directory, 'update');
            self::assertSame("ready\n", self::line($workers[1][1][1]));
            $read = [$workers[1][1][1]];
            $write = $except = null;
            self::assertSame(0, stream_select($read, $write, $except, 0, 200000));
            fwrite($workers[0][1][0], "continue\n");
            fflush($workers[0][1][0]);
            foreach ($workers as [$process, $pipes]) {
                self::assertSame("done\n", self::line($pipes[1]));
                foreach ($pipes as $pipe) {
                    fclose($pipe);
                }
                self::assertSame(0, proc_close($process));
            }
            self::assertSame([4, 4, 4], $store->load('saved')->view()['hand_counts']);
        } finally {
            foreach ($workers as [$process, $pipes]) {
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                if (is_resource($process)) {
                    proc_terminate($process);
                    proc_close($process);
                }
            }
            foreach (scandir($directory) as $name) {
                if ($name !== '.' && $name !== '..') {
                    unlink($directory . '/' . $name);
                }
            }
            rmdir($directory);
        }
    }

    private static function worker(string $script, string $directory, string $mode): array
    {
        $process = proc_open(
            [PHP_BINARY, $script, dirname(__DIR__, 2) . '/vendor/autoload.php', $directory, $mode],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start checkpoint worker.');
        }

        return [$process, $pipes];
    }

    /** @param resource $stream */
    private static function line(mixed $stream): string
    {
        $read = [$stream];
        $write = $except = null;
        if (stream_select($read, $write, $except, 5) !== 1) {
            throw new RuntimeException('Checkpoint worker timed out.');
        }
        $line = fgets($stream);
        if ($line === false) {
            throw new RuntimeException('Checkpoint worker exited without a result.');
        }

        return $line;
    }
}
