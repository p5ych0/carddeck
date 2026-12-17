<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tools;

use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

require dirname(__DIR__) . '/vendor/autoload.php';

function runTrainer(string $entry, string $stateDirectory, array $arguments): array
{
    $process = proc_open(
        [PHP_BINARY, $entry, ...$arguments],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        [...getenv(), 'CARDDECK_STATE_DIR' => $stateDirectory],
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the trainer process.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $stdout === false || $stderr !== '') {
        throw new RuntimeException('Trainer process failed: ' . $status . ' ' . $stderr);
    }

    return json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
}

function requireSame(mixed $expected, mixed $actual, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . '/carddeck-trainer-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$entry = dirname(__DIR__) . '/examples/trainer/console.php';
try {
    $new = runTrainer($entry, $directory, ['new', 'resume-check', '--seat=2']);
    requireSame(1, $new['seat'], 'The selected seat was not persisted.');
    requireSame([0, 0, 0], $new['hand_counts'], 'A new exercise already has dealt cards.');
    runTrainer($entry, $directory, ['round', 'resume-check']);
    $round = runTrainer($entry, $directory, ['round', 'resume-check']);
    requireSame([4, 4, 4], $round['hand_counts'], 'Separate processes did not preserve the rounds.');
    requireSame($round, runTrainer($entry, $directory, ['show', 'resume-check']), 'Reload changed the view.');

    $checkpoint = json_decode(file_get_contents($directory . '/resume-check.json'), true, 32, JSON_THROW_ON_ERROR);
    $expected = TrainingDeal::restore($checkpoint);
    $expected->finish();
    $finished = runTrainer($entry, $directory, ['finish', 'resume-check']);
    requireSame($expected->view(), $finished, 'Cross-process continuation diverged.');
    requireSame($finished, runTrainer($entry, $directory, ['show', 'resume-check']), 'Finished state was not saved.');
    requireSame(
        ['seat', 'hand', 'hand_counts', 'stock_count', 'talon_count', 'complete'],
        array_keys($finished),
        'The CLI exposed fields outside the player view.',
    );
    echo "Trainer persistence: separate-process create, resume and finish passed.\n";
} finally {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($directory);
}
