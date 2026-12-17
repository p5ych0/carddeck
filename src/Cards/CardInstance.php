<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

final readonly class CardInstance
{
    public function __construct(
        public int $id,
        public Card $card,
    ) {
    }
}
