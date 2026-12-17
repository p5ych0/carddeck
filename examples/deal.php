<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples;

use LogicException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

$shuffle = new UniformShuffle(new Randomizer(new Mt19937(42)));
$deal = Deal::start(StandardDeck::cards32(), 3, $shuffle);
$deal->dealRound(2);
$deal->dealRound(2);
$deal->reserve(2);

$restored = Deal::restore($deal->snapshot());
for ($round = 2; $round < 5; ++$round) {
    $deal->dealRound(2);
    $restored->dealRound(2);
}
if ($restored->snapshot() !== $deal->snapshot()) {
    throw new LogicException('The resumed deal diverged from the original.');
}

$restored->takeTalon(1);
$restored->discard(1, ...array_slice($restored->hand(1), 0, 2));
$state = $restored->snapshot();
printf(
    "Hands %s | stock %d | talon %d | discard %d\n",
    implode('/', array_map('count', $state['hands'])),
    $restored->remaining(),
    count($state['talon']),
    count($state['deck']['discarded']),
);
