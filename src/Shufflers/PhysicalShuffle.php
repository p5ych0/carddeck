<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

use InvalidArgumentException;
use Random\Randomizer;

abstract readonly class PhysicalShuffle implements ShuffleStrategy
{
    public function __construct(
        protected Randomizer $randomizer = new Randomizer(),
        private int $passes = 1,
    ) {
        if ($passes < 1) {
            throw new InvalidArgumentException('A physical shuffle requires at least one pass.');
        }
    }

    final public function shuffle(array $cards): array
    {
        if (count($cards) < 2) {
            return $cards;
        }

        for ($pass = 0; $pass < $this->passes; ++$pass) {
            $cards = $this->pass($cards);
        }

        return $cards;
    }

    /**
     * @param list<int> $cards
     * @return list<int>
     */
    abstract protected function pass(array $cards): array;
}
