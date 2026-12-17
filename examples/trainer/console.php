<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples\Trainer\Console;

use InvalidArgumentException;
use P5ych0\CardDeck\Examples\Trainer\ConsoleApplication;
use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use RuntimeException;

require __DIR__ . '/vendor/autoload.php';

$directory = getenv('CARDDECK_STATE_DIR');
if ($directory === false) {
    $directory = __DIR__ . '/.state';
}
if ($directory === '') {
    fwrite(STDERR, "CARDDECK_STATE_DIR не може бути порожнім.\n");
    exit(2);
}

try {
    $application = new ConsoleApplication(new JsonCheckpointStore($directory));
} catch (InvalidArgumentException | RuntimeException) {
    fwrite(STDERR, "Не вдалося відкрити приватний каталог збережень. Перевір CARDDECK_STATE_DIR.\n");
    exit(1);
}

exit($application->run(
    array_slice($argv, 1),
    static function (string $text): void {
        fwrite(STDOUT, $text);
    },
    static function (string $text): void {
        fwrite(STDERR, $text);
    },
));
