<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

final readonly class Hindu extends PacketShuffle
{
    protected function pass(array $cards): array
    {
        $result = [];
        foreach ($this->packets($cards) as $packet) {
            array_push($result, ...$packet);
        }

        return $result;
    }
}
