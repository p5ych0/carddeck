<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Cards;

use P5ych0\CardDeck\Cards\StandardDeck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StandardDeckTest extends TestCase
{
    #[DataProvider('standardDecks')]
    public function testLegacyDeckOrderAndCodes(string $factory, string $ranks): void
    {
        $cards = StandardDeck::$factory();
        $expected = [];
        foreach (str_split('SHDC') as $suit) {
            foreach (str_split($ranks) as $rank) {
                $expected[] = $suit . $rank;
            }
        }

        self::assertTrue(array_is_list($cards));
        self::assertSame($expected, array_column($cards, 'code'));
    }

    public static function standardDecks(): iterable
    {
        yield 'full deck' => ['cards52', 'A23456789+JQK'];
        yield '36 cards' => ['cards36', 'A6789+JQK'];
        yield '32 cards' => ['cards32', 'A789+JQK'];
    }

    public function testSymbolsSkipTheUnicodeKnights(): void
    {
        $cards = StandardDeck::cards52();
        $expected = '🂡🂢🂣🂤🂥🂦🂧🂨🂩🂪🂫🂭🂮'
            . '🂱🂲🂳🂴🂵🂶🂷🂸🂹🂺🂻🂽🂾'
            . '🃁🃂🃃🃄🃅🃆🃇🃈🃉🃊🃋🃍🃎'
            . '🃑🃒🃓🃔🃕🃖🃗🃘🃙🃚🃛🃝🃞';

        self::assertSame($expected, implode('', array_column($cards, 'symbol')));
        $names = array_column($cards, 'name', 'code');
        self::assertSame('Ace of Spades', $names['SA']);
        self::assertSame('Ten of Hearts', $names['H+']);
        self::assertSame('Queen of Diamonds', $names['DQ']);
        self::assertSame('King of Clubs', $names['CK']);
    }

    public function testJokersAppendToStandardDeck(): void
    {
        $cards = StandardDeck::cards54();
        self::assertCount(54, $cards);
        self::assertCount(54, array_unique(array_column($cards, 'code')));
        self::assertEquals(StandardDeck::cards52(), array_slice($cards, 0, 52));
        self::assertSame(['🂿', '🃏'], array_column(array_slice($cards, -2), 'symbol'));
    }
}
