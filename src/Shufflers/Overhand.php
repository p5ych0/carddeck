<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

final readonly class Overhand extends PacketShuffle
{
    protected function pass(array $cards): array
    {
        $front = [];
        $back = [];
        foreach ($this->packets($cards) as $index => $packet) {
            if ($index > 0 && $index % 2 === 0) {
                $front[] = $packet;
            } else {
                $back[] = $packet;
            }
        }

        // Collect first so repeated prepends never have to copy the growing pile.
        return array_merge(...array_reverse($front), ...$back);
    }
}
