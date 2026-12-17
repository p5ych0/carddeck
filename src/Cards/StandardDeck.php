<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

final class StandardDeck
{
    /** @return list<Card> */
    public static function cards32(): array
    {
        return self::build(Rank::Seven);
    }

    /** @return list<Card> */
    public static function cards36(): array
    {
        return self::build(Rank::Six);
    }

    /** @return list<Card> */
    public static function cards52(): array
    {
        return self::build(Rank::Two);
    }

    /** @return list<Card> */
    public static function cards54(): array
    {
        return [
            ...self::cards52(),
            new Card('JR', 'Red Joker', '🂿'),
            new Card('JB', 'Black Joker', '🃏'),
        ];
    }

    /** @return list<Card> */
    private static function build(Rank $lowest): array
    {
        $cards = [];
        foreach (Suit::cases() as $suit) {
            foreach (Rank::cases() as $rank) {
                if ($rank !== Rank::Ace && $rank->value < $lowest->value) {
                    continue;
                }

                $cards[] = new Card(
                    $suit->value . $rank->code(),
                    $rank->name . ' of ' . $suit->name,
                    $suit->symbol($rank),
                );
            }
        }

        return $cards;
    }
}
