<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

use Random\Randomizer;

final readonly class Knuth implements ShuffleStrategy
{
    public function __construct(private Randomizer $randomizer = new Randomizer())
    {
    }

    public function shuffle(array $cards): array
    {
        for ($end = count($cards) - 1; $end > 0; --$end) {
            // The current slot must also be eligible for an unbiased draw.
            $index = $this->randomizer->getInt(0, $end);
            [$cards[$end], $cards[$index]] = [$cards[$index], $cards[$end]];
        }

        return $cards;
    }
}
