<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples\Trainer\Console;

use LogicException;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use Random\Engine\Mt19937;
use Random\Randomizer;

require __DIR__ . '/vendor/autoload.php';

$exercise = TrainingDeal::start(0, new UniformShuffle(new Randomizer(new Mt19937(42))));
$exercise->dealNextRound();
$exercise->dealNextRound();
$checkpoint = $exercise->checkpoint();
$restored = TrainingDeal::restore($checkpoint);
$exercise->finish();
$restored->finish();
if ($exercise->checkpoint() !== $restored->checkpoint()) {
    throw new LogicException('The restored training deal diverged.');
}

$view = $restored->view();
printf(
    "Місце %d | рука %s | карти в руках %s | стос %d | прикуп %d\n",
    $view['seat'] + 1,
    implode(' ', array_column($view['hand'], 'code')),
    implode('/', $view['hand_counts']),
    $view['stock_count'],
    $view['talon_count'],
);
echo "Відновлення роздачі підтверджено.\n";
