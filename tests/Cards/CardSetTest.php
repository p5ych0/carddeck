<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Cards;

use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardSet;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardSetTest extends TestCase
{
    public function testSixPacksBecomeOneShoeWithDistinctPhysicalCards(): void
    {
        $cards = CardSet::repeat(StandardDeck::cards52(), 6);
        $deck = Deck::from($cards);
        self::assertCount(312, $deck);
        $drawn = $deck->drawMany(312);
        self::assertSame(range(311, 0), array_column($drawn, 'id'));
        self::assertCount(312, array_unique(array_column($drawn, 'physicalId')));
        self::assertSame($drawn[0]->card, $drawn[52]->card);
        self::assertNotSame($drawn[0]->physicalId, $drawn[52]->physicalId);
    }

    public function testDifferentPacksAndCustomValuesCanFormOneDeal(): void
    {
        $extra = new Card('custom', 'Custom card');
        $cards = CardSet::combine(StandardDeck::cards32(), StandardDeck::cards36(), [$extra]);
        $deal = Deal::start($cards, 1);
        $deal->dealRound(1);
        self::assertCount(69, $cards);
        self::assertSame($extra, $deal->hand(0)[0]->card);
        self::assertSame(68, $deal->remaining());
        self::assertSame([], CardSet::combine());
        self::assertSame([], CardSet::repeat([], PHP_INT_MAX));
    }

    public function testRepeatConsumesAGeneratorOnlyOnceAndIgnoresItsKeys(): void
    {
        $visits = 0;
        $pack = (static function () use (&$visits): iterable {
            ++$visits;
            yield 'same' => new Card('A', 'Alpha');
            yield 'same' => new Card('B', 'Beta');
        })();
        $cards = CardSet::repeat($pack, 3);
        self::assertSame(1, $visits);
        self::assertSame(['A', 'B', 'A', 'B', 'A', 'B'], array_column($cards, 'code'));
    }

    public static function invalidCopies(): iterable
    {
        yield [0];
        yield [-1];
    }

    #[DataProvider('invalidCopies')]
    public function testRepeatRejectsNonPositiveCopyCount(int $copies): void
    {
        $this->expectException(InvalidArgumentException::class);
        CardSet::repeat([], $copies);
    }

    public function testCombineRejectsInvalidValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CardSet::combine([new Card('A', 'Alpha')], ['invalid']);
    }
}
