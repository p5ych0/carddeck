<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples;

use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

// Definitions and game effects belong to the consuming application.
$catalog = [
    'ore' => ['name' => 'Ore', 'symbol' => '⛏', 'copies' => 4, 'effect' => 'collect', 'amount' => 2],
    'crystal' => ['name' => 'Crystal', 'symbol' => '♦', 'copies' => 2, 'effect' => 'collect', 'amount' => 3],
    'rest' => ['name' => 'Rest', 'symbol' => null, 'copies' => 2, 'effect' => 'rest', 'amount' => 0],
];

/**
 * @param array<string, array{name: string, symbol: ?string, copies: int, effect: string, amount: int}> $catalog
 * @return iterable<Card>
 */
function cardsFromCatalog(array $catalog): iterable
{
    foreach ($catalog as $code => $definition) {
        for ($copy = 0; $copy < $definition['copies']; ++$copy) {
            yield new Card($code, $definition['name'], $definition['symbol']);
        }
    }
}

// This trusted, static catalog creates eight cards, with a distinct ID for every copy.
$deal = Deal::start(cardsFromCatalog($catalog), 2, new UniformShuffle(new Randomizer(new Mt19937(42))));
$deal->dealRound(2);
$energy = [0, 0];

// Two scripted turns demonstrate applying game rules outside the library.
foreach ([0, 1] as $seat) {
    $played = $deal->hand($seat)[0];
    $definition = $catalog[$played->card->code];
    $energy[$seat] += match ($definition['effect']) {
        'collect' => $definition['amount'],
        'rest' => 0,
        default => throw new LogicException('Unknown card effect.'),
    };
    $deal->discard($seat, $played);
}

// A full application saves its own state and identifies the matching catalog version.
$session = ['catalog_version' => 1, 'deal' => $deal->snapshot(), 'energy' => $energy, 'next_seat' => 0];
$resumed = Deal::restore($session['deal']);
$resumed->dealRound(1);
$deal->dealRound(1);
if ($resumed->snapshot() !== $deal->snapshot()) {
    throw new LogicException('The custom deal did not resume identically.');
}

printf(
    "Custom deck | hands %s | stock %d | discard %d | energy %s\n",
    implode('/', array_map('count', $resumed->snapshot()['hands'])),
    $resumed->remaining(),
    count($resumed->snapshot()['deck']['discarded']),
    implode('/', $session['energy']),
);
