<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

enum Rank: int
{
    case Ace = 1;
    case Two = 2;
    case Three = 3;
    case Four = 4;
    case Five = 5;
    case Six = 6;
    case Seven = 7;
    case Eight = 8;
    case Nine = 9;
    case Ten = 10;
    case Jack = 11;
    case Queen = 12;
    case King = 13;

    public function code(): string
    {
        return match ($this) {
            self::Ace => 'A',
            self::Ten => '+',
            self::Jack => 'J',
            self::Queen => 'Q',
            self::King => 'K',
            default => (string) $this->value,
        };
    }
}
