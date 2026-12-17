<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnderflowException;

final class DeckTest extends TestCase
{
    public function testReadyToDrawAndBatchOrderMatchesSingleDraws(): void
    {
        $batch = Deck::from(StandardDeck::cards52());
        $single = Deck::from(StandardDeck::cards52());
        self::assertCount(52, $batch);
        self::assertSame('CK', $single->draw()->card->code);
        self::assertSame('CQ', $single->draw()->card->code);
        self::assertSame([51, 50], array_column($batch->drawMany(2), 'id'));
        self::assertSame(
            array_diff_key($single->snapshot(), ['physical_ids' => true]),
            array_diff_key($batch->snapshot(), ['physical_ids' => true]),
        );
        self::assertSame([], $batch->drawMany(0));
    }

    public function testMultiplePacksHaveDistinctIdentitiesEvenForTheSameValue(): void
    {
        $deck = Deck::from((static function (): iterable {
            for ($pack = 0; $pack < 6; ++$pack) {
                yield from StandardDeck::cards52();
            }
        })());
        $cards = $deck->drawMany(312);
        self::assertSame(range(311, 0), array_column($cards, 'id'));
        self::assertTrue($deck->isEmpty());
        self::assertSame($cards[0]->card->code, $cards[52]->card->code);
        $deck->discard($cards[0], $cards[52]);
        self::assertCount(2, $deck->discarded());
    }

    public function testCutPullPushBurnAndRecyclePreserveExactOrder(): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $deck->cutAt(2);
        self::assertSame([30, 31, ...range(0, 29)], $deck->snapshot()['stock']);
        $card = $deck->pullAt(1);
        self::assertSame(28, $card->id);
        $deck->push($card);
        self::assertSame($card, $deck->draw());
        $deck->discard($card);
        $deck->burn(2);
        self::assertSame([28, 29, 27], array_column($deck->discarded(), 'id'));
        $deck->recycleDiscards();
        self::assertSame([28, 29, 27, 30, 31, ...range(0, 26)], $deck->snapshot()['stock']);
        self::assertSame([], $deck->discarded());
    }

    public function testWrongDeckForgedAndRepeatedCardsAreRejectedAtomically(): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $other = Deck::from(StandardDeck::cards32());
        [$a, $b] = $deck->drawMany(2);
        $deck->discard($b);
        $before = $deck->snapshot();
        foreach ([$other->draw(), new CardInstance($a->id, $a->card), $a, $b] as $invalid) {
            try {
                $deck->push($a, $invalid);
                self::fail('Invalid return accepted');
            } catch (DomainException) {
                self::assertSame($before, $deck->snapshot());
            }
        }
        $deck->discard($a);
        $this->expectException(DomainException::class);
        $deck->discard($a);
    }

    public function testNewDealInvalidatesOldHandles(): void
    {
        $deck = Deck::from(StandardDeck::cards52());
        $old = $deck->draw();
        $deck->restoreInitial();
        $current = $deck->draw();
        self::assertSame($old->id, $current->id);
        self::assertNotSame($old, $current);
        $this->expectException(DomainException::class);
        $deck->discard($old);
    }

    public function testEmptyStockIsHandledWithoutCreatingCards(): void
    {
        $deck = Deck::from([]);
        $deck->shuffle();
        $deck->cutAt(0);
        self::assertSame([], $deck->drawMany(0));
        $this->expectException(UnderflowException::class);
        $deck->draw();
    }

    public static function invalidActions(): iterable
    {
        yield ['drawMany', -1, InvalidArgumentException::class];
        yield ['drawMany', 33, UnderflowException::class];
        yield ['burn', 33, UnderflowException::class];
        yield ['cutAt', -1, InvalidArgumentException::class];
        yield ['cutAt', 33, InvalidArgumentException::class];
        yield ['pullAt', 32, InvalidArgumentException::class];
        yield ['pullAt', -1, InvalidArgumentException::class];
    }

    #[DataProvider('invalidActions')]
    public function testInvalidOperationsPreserveState(string $action, int $amount, string $error): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $before = $deck->snapshot();
        $this->expectException($error);
        try {
            $deck->$action($amount);
        } finally {
            self::assertSame($before, $deck->snapshot());
        }
    }

    public function testBadShuffleCannotSubstituteADealtCard(): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $invalid = $deck->draw()->id;
        $before = $deck->snapshot();
        $this->expectException(DomainException::class);
        try {
            $deck->shuffle(new class ($invalid) implements ShuffleStrategy {
                public function __construct(private readonly int $invalid)
                {
                }

                public function shuffle(array $cards): array
                {
                    $cards[0] = $this->invalid;

                    return $cards;
                }
            });
        } finally {
            self::assertSame($before, $deck->snapshot());
        }
    }

    public function testCustomDeckValidatesEveryItem(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Deck::from([new Card('0', 'Zero'), 'invalid']);
    }
}
