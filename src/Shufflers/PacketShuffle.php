<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

use Generator;
use InvalidArgumentException;
use Random\Randomizer;

abstract readonly class PacketShuffle extends PhysicalShuffle
{
    public function __construct(
        Randomizer $randomizer = new Randomizer(),
        int $passes = 1,
        private int $minPacketSize = 1,
        private int $maxPacketSize = 7,
    ) {
        parent::__construct($randomizer, $passes);

        if ($minPacketSize < 1 || $maxPacketSize < $minPacketSize) {
            throw new InvalidArgumentException('Packet sizes must form a positive, ordered range.');
        }
    }

    /**
     * @param list<int> $cards
     * @return Generator<int, list<int>>
     */
    final protected function packets(array $cards): Generator
    {
        $remaining = count($cards);
        while ($remaining > 0) {
            $length = min($remaining, $this->randomizer->getInt($this->minPacketSize, $this->maxPacketSize));
            $remaining -= $length;
            yield array_slice($cards, $remaining, $length);
        }
    }
}
