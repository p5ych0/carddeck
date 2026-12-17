<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

enum Suit: string
{
    case Spades = 'S';
    case Hearts = 'H';
    case Diamonds = 'D';
    case Clubs = 'C';

    public function symbol(Rank $rank): string
    {
        $base = match ($this) {
            self::Spades => 0x1F0A0,
            self::Hearts => 0x1F0B0,
            self::Diamonds => 0x1F0C0,
            self::Clubs => 0x1F0D0,
        };

        // Unicode reserves a knight between the jack and the queen.
        $offset = $rank->value > Rank::Jack->value ? $rank->value + 1 : $rank->value;

        return mb_chr($base + $offset, 'UTF-8');
    }
}
