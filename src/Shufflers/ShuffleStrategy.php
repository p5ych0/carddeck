<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

interface ShuffleStrategy
{
    /**
     * @param list<int> $cards Deck-local card IDs in deck order.
     * @return list<int> A permutation of the input IDs.
     */
    public function shuffle(array $cards): array;
}
