<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnderflowException;

final class DealBoundaryTest extends TestCase
{
    #[DataProvider('invalidPlayers')]
    public function testRequiresAtLeastOnePlayer(int $players): void
    {
        $this->expectException(InvalidArgumentException::class);
        Deal::start([], $players);
    }

    public static function invalidPlayers(): iterable
    {
        yield 'zero players' => [0];
        yield 'negative players' => [-1];
    }

    #[DataProvider('invalidOperations')]
    public function testInvalidOperationLeavesTheWholeDealUnchanged(string $method, int $value, string $error): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $deal->reserve(2);
        $before = $deal->snapshot();
        $this->expectException($error);
        try {
            $deal->$method($value);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public static function invalidOperations(): iterable
    {
        yield 'zero cards per round' => ['dealRound', 0, InvalidArgumentException::class];
        yield 'negative cards per round' => ['dealRound', -1, InvalidArgumentException::class];
        yield 'oversized round' => ['dealRound', PHP_INT_MAX, UnderflowException::class];
        yield 'negative reserve' => ['reserve', -1, InvalidArgumentException::class];
        yield 'oversized reserve' => ['reserve', 25, UnderflowException::class];
        yield 'negative hand' => ['hand', -1, InvalidArgumentException::class];
        yield 'unknown hand' => ['hand', 3, InvalidArgumentException::class];
        yield 'negative talon recipient' => ['takeTalon', -1, InvalidArgumentException::class];
        yield 'unknown discard seat' => ['discard', 3, InvalidArgumentException::class];
    }

    public function testRepeatedAndForgedDiscardsLeaveBothHandAndDeckUnchanged(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        [$first, $second] = $deal->hand(0);
        $before = $deal->snapshot();
        foreach ([$first, new CardInstance($second->id, $second->card)] as $invalid) {
            try {
                $deal->discard(0, $first, $invalid);
                self::fail('An invalid batch discard was accepted.');
            } catch (DomainException) {
                self::assertSame($before, $deal->snapshot());
            }
        }

        $deal->discard(0, $first);
        $before = $deal->snapshot();
        $this->expectException(DomainException::class);
        try {
            $deal->discard(0, $second, $first);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public function testEmptyDealAllowsEmptyTalonOperationsButCannotDealARound(): void
    {
        $deal = Deal::start([], 1);
        $deal->reserve(0);
        $deal->takeTalon(0);
        $deal->discard(0);
        $before = $deal->snapshot();
        self::assertSame($before, Deal::restore($before)->snapshot());
        self::assertSame([], $deal->hand(0));
        self::assertSame(0, $deal->remaining());
        $this->expectException(UnderflowException::class);
        try {
            $deal->dealRound();
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public function testSingleCardCanBeReservedTakenAndDiscarded(): void
    {
        $deal = Deal::start([new Card('A', 'Ace')], 1);
        $deal->reserve(1);
        $deal = Deal::restore($deal->snapshot());
        $deal->takeTalon(0);
        self::assertSame([0], array_column($deal->hand(0), 'id'));
        $deal->discard(0, ...$deal->hand(0));
        self::assertSame([], $deal->hand(0));
        self::assertSame([], $deal->talon());
        self::assertSame([0], $deal->snapshot()['deck']['discarded']);
        self::assertSame(0, $deal->remaining());
    }

    public function testRoundDealsConsecutivePacketsInSeatOrder(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        self::assertSame([31, 30], array_column($deal->hand(0), 'id'));
        self::assertSame([29, 28], array_column($deal->hand(1), 'id'));
        self::assertSame([27, 26], array_column($deal->hand(2), 'id'));
    }
}
