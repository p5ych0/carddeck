<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

use InvalidArgumentException;

final class CardSet
{
    /** @param iterable<Card> ...$sets
     * @return list<Card>
     */
    public static function combine(iterable ...$sets): array
    {
        $result = [];
        foreach ($sets as $cards) {
            foreach ($cards as $card) {
                if (!$card instanceof Card) {
                    throw new InvalidArgumentException('Expected a Card value.');
                }
                $result[] = $card;
            }
        }

        return $result;
    }

    /** @param iterable<Card> $cards
     * @return list<Card>
     */
    public static function repeat(iterable $cards, int $copies): array
    {
        if ($copies < 1) {
            throw new InvalidArgumentException('At least one pack is required.');
        }
        $pack = self::combine($cards);
        if ($pack === []) {
            return [];
        }
        $result = [];
        for ($copy = 0; $copy < $copies; ++$copy) {
            array_push($result, ...$pack);
        }

        return $result;
    }
}
