<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples;

use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardSet;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;

require dirname(__DIR__) . '/vendor/autoload.php';

// Two packs form one shuffled deal, with unique identities for every physical copy.
$game = Deal::start(CardSet::repeat(StandardDeck::cards32(), 2), 2, new UniformShuffle());
$game->dealRound(2);
$game->add([new Card('event', 'Unexpected event')]);

// A market holds existing physical cards. Moving one does not create another copy.
$market = Deck::from([new Card('potion', 'Potion'), new Card('shield', 'Shield')]);
$potion = $market->stock()[0];
$acquired = $game->receiveFrom($market, $potion)[0];
$game->dealRound(1);
if ($game->hand(0)[2] !== $acquired || $acquired->physicalId !== $potion->physicalId) {
    throw new LogicException('The acquired card changed its identity.');
}

// Return the played card from a hand to a separate pile. Always use the current handle.
$bank = Deck::from([]);
$deposited = $game->transferTo($bank, 0, $acquired)[0];
if ($deposited->physicalId !== $potion->physicalId) {
    throw new LogicException('The deposited card changed its identity.');
}

// Persist related snapshots together, alongside the application's own game state.
$session = ['game' => $game->snapshot(), 'market' => $market->snapshot(), 'bank' => $bank->snapshot()];
$restored = Deal::restore($session['game']);
$restoredBank = Deck::restore($session['bank']);
if ($restored->snapshot() !== $session['game'] || $restoredBank->stock()[0]->physicalId !== $potion->physicalId) {
    throw new LogicException('The multi-deck session did not resume identically.');
}

printf(
    "Dynamic deal | hands %s | stock %d | market %d | bank %d | physical identity preserved\n",
    implode('/', array_map('count', $restored->snapshot()['hands'])),
    $restored->remaining(),
    $market->remaining(),
    $restoredBank->remaining(),
);
