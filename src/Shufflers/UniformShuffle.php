<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

use Random\Randomizer;

final readonly class UniformShuffle implements ShuffleStrategy
{
    public function __construct(private Randomizer $randomizer = new Randomizer())
    {
    }

    public function shuffle(array $cards): array
    {
        return $this->randomizer->shuffleArray($cards);
    }
}
