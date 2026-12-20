<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Worker;

use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$store = new JsonCheckpointStore($argv[1]);
$hold = $argv[2] === 'hold';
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
