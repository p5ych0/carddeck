<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use DomainException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DeckBoundaryTest extends TestCase
{
    public function testSingleCardCanBePulledReturnedBurnedAndRecycled(): void
    {
        $deck = Deck::from([new Card('A', 'Ace')]);
        $deck->cutAt(1);
        $card = $deck->pullAt(0);
        self::assertTrue($deck->isEmpty());
        self::assertSame([0 => $card], $deck->inPlay());
        $deck->push($card);
        self::assertSame($card, $deck->draw());
        $deck->push($card);
        $deck->burn(0);
        self::assertCount(1, $deck);
        $deck->burn();
        self::assertSame([$card], $deck->discarded());
        $deck->recycleDiscards();
        self::assertSame($card, $deck->draw());
        self::assertSame([], $deck->discarded());
    }

    public static function invalidShuffles(): iterable
    {
        yield 'missing ID' => [[0]];
        yield 'extra ID' => [[0, 1, 2]];
        yield 'repeated ID' => [[0, 0]];
        yield 'numeric string' => [[0, '1']];
        yield 'float ID' => [[0.0, 1]];
        yield 'foreign ID' => [[0, 2]];
        yield 'non-list' => [[1 => 0, 2 => 1]];
    }

    #[DataProvider('invalidShuffles')]
    public function testMalformedShufflePreservesStateAndReleasesGuard(array $result): void
    {
        $deck = Deck::from([new Card('A', 'Ace'), new Card('B', 'Bee')]);
        $before = $deck->snapshot();
        $strategy = new class ($result) implements ShuffleStrategy {
            public function __construct(private readonly array $result)
            {
            }

            public function shuffle(array $cards): array
            {
                return $this->result;
            }
        };
        try {
            $deck->shuffle($strategy);
            self::fail('Malformed shuffle accepted.');
        } catch (DomainException) {
            self::assertSame($before, $deck->snapshot());
        }
        self::assertSame(1, $deck->draw()->id);
    }

    public function testThrowingShufflePreservesStateAndReleasesGuard(): void
    {
        $deck = Deck::from([new Card('A', 'Ace')]);
        $before = $deck->snapshot();
        $error = new RuntimeException('Generator failed.');
        $strategy = new class ($error) implements ShuffleStrategy {
            public function __construct(private readonly RuntimeException $error)
            {
            }

            public function shuffle(array $cards): array
            {
                throw $this->error;
            }
        };
        try {
            $deck->shuffle($strategy);
            self::fail('Shuffle exception was swallowed.');
        } catch (RuntimeException $actual) {
            self::assertSame($error, $actual);
            self::assertSame($before, $deck->snapshot());
        }
        self::assertSame(0, $deck->draw()->id);
    }

    public function testShuffleCannotDrawFromTheDeckItIsShuffling(): void
    {
        $deck = Deck::from([new Card('A', 'Ace')]);
        $before = $deck->snapshot();
        $strategy = new class ($deck) implements ShuffleStrategy {
            public function __construct(private readonly Deck $deck)
            {
            }

            public function shuffle(array $cards): array
            {
                $this->deck->draw();

                return $cards;
            }
        };
        try {
            $deck->shuffle($strategy);
            self::fail('Reentrant mutation accepted.');
        } catch (LogicException) {
            self::assertSame($before, $deck->snapshot());
        }
        self::assertSame(0, $deck->draw()->id);
    }

    public function testInvalidDiscardBatchLeavesEveryPileUnchanged(): void
    {
        $deck = Deck::from([new Card('A', 'Ace'), new Card('B', 'Bee')]);
        [$first, $second] = $deck->drawMany(2);
        $before = $deck->snapshot();
        try {
            $deck->discard($first, $second, $first);
            self::fail('Repeated card accepted.');
        } catch (DomainException) {
            self::assertSame($before, $deck->snapshot());
        }
        $deck->discard($first, $second);
        self::assertSame([$first, $second], $deck->discarded());
        self::assertSame([], $deck->inPlay());
    }
}
