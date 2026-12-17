<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Shufflers;

final readonly class Riffle extends PhysicalShuffle
{
    protected function pass(array $cards): array
    {
        // Gilbert-Shannon-Reeds: the same fair bits specify both the cut and the interleaving.
        $sides = [];
        $right = 0;
        $size = count($cards);
        for ($position = 0; $position < $size; ++$position) {
            $fromLeft = $this->randomizer->getInt(0, 1) === 0;
            $sides[] = $fromLeft;
            if ($fromLeft) {
                ++$right;
            }
        }

        $left = 0;
        $result = [];
        foreach ($sides as $fromLeft) {
            $result[] = $fromLeft ? $cards[$left++] : $cards[$right++];
        }

        return $result;
    }
}
