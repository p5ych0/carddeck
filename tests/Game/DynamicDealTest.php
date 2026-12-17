<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Game;

use DomainException;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DynamicDealTest extends TestCase
{
    public function testNewCardsCanBeAddedAfterTheOriginalStockWasDealt(): void
    {
        $deal = Deal::start([new Card('A', 'Alpha')], 1);
        $deal->dealRound();
        $original = $deal->hand(0)[0];
        $added = $deal->add([new Card('B', 'Beta'), new Card('C', 'Gamma')]);
        $deal->dealRound(2);
        self::assertSame([$original, $added[1], $added[0]], $deal->hand(0));
        self::assertSame($deal->snapshot(), Deal::restore($deal->snapshot())->snapshot());
    }

    public function testCardsFromASupplyDeckCanBeReceivedAndDealt(): void
    {
        $supply = Deck::from([new Card('A', 'Alpha'), new Card('B', 'Beta')]);
        $supply->burn();
        $moving = [...$supply->stock(), ...$supply->discarded()];
        $deal = Deal::start([new Card('C', 'Gamma')], 1);
        $deal->dealRound();
        $received = $deal->receiveFrom($supply, ...$moving);
        $deal->dealRound(2);

        self::assertSame([], $supply->snapshot()['cards']);
        self::assertSame([1, 2], array_column($received, 'id'));
        self::assertSame(array_column($moving, 'physicalId'), array_column($received, 'physicalId'));
        self::assertSame([$received[1], $received[0]], array_slice($deal->hand(0), 1));
        self::assertSame($deal->snapshot(), Deal::restore($deal->snapshot())->snapshot());
    }

    public function testHandCardCanMoveToAnotherDealAndThenToADeck(): void
    {
        $source = Deal::start([new Card('A', 'Alpha'), new Card('B', 'Beta')], 2);
        $source->dealRound();
        $moved = $source->hand(0)[0];
        $target = Deal::start([new Card('C', 'Gamma')], 1);
        $received = $source->transferTo($target, 0, $moved)[0];
        self::assertSame([], $source->hand(0));
        self::assertCount(1, $source->hand(1));
        self::assertSame($moved->physicalId, $received->physicalId);
        self::assertSame([], $target->hand(0));
        $target->dealRound();
        self::assertSame($received, $target->hand(0)[0]);

        $pile = Deck::from([]);
        $again = $target->transferTo($pile, 0, $received)[0];
        self::assertSame($moved->physicalId, $again->physicalId);
        self::assertSame([], $target->hand(0));
        self::assertSame([$again], $pile->stock());
        foreach ([$source, $target] as $deal) {
            self::assertSame($deal->snapshot(), Deal::restore($deal->snapshot())->snapshot());
        }
    }

    public static function invalidHands(): iterable
    {
        yield ['duplicate'];
        yield ['other-seat'];
    }

    #[DataProvider('invalidHands')]
    public function testInvalidHandBatchDoesNotPartiallyTransfer(string $case): void
    {
        $source = Deal::start([new Card('A', 'Alpha'), new Card('B', 'Beta')], 2);
        $source->dealRound();
        $target = Deal::start([], 1);
        $card = $source->hand(0)[0];
        $invalid = $case === 'duplicate' ? $card : $source->hand(1)[0];
        $before = [$source->snapshot(), $target->snapshot()];
        $this->expectException(DomainException::class);
        try {
            $source->transferTo($target, 0, $card, $invalid);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }

    public function testARejectedDestinationLeavesTheSourceHandUnchanged(): void
    {
        $source = Deal::start([new Card('A', 'Alpha')], 1);
        $source->dealRound();
        $target = Deal::restore($source->snapshot());
        $before = [$source->snapshot(), $target->snapshot()];
        $this->expectException(DomainException::class);
        try {
            $source->transferTo($target, 0, $source->hand(0)[0]);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }

    public function testInvalidAdditionLeavesTheDealUnchanged(): void
    {
        $deal = Deal::start([], 1);
        $before = $deal->snapshot();
        $this->expectException(InvalidArgumentException::class);
        try {
            $deal->add([new Card('A', 'Alpha'), false]);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public static function reentrantActions(): iterable
    {
        yield 'round' => ['dealRound', [1]];
        yield 'reserve' => ['reserve', [1]];
        yield 'talon' => ['takeTalon', [0]];
        yield 'discard' => ['discard', [0]];
        yield 'add' => ['add', [[]]];
    }

    #[DataProvider('reentrantActions')]
    public function testAdditionRejectsReentrantHandAndStockChanges(string $method, array $arguments): void
    {
        $deal = Deal::start([new Card('A', 'Alpha'), new Card('B', 'Beta')], 1);
        $deal->reserve(1);
        $before = $deal->snapshot();
        $cards = (static function () use ($deal, $method, $arguments): iterable {
            yield new Card('C', 'Gamma');
            $deal->$method(...$arguments);
        })();
        $this->expectException(LogicException::class);
        try {
            $deal->add($cards);
        } finally {
            self::assertSame($before, $deal->snapshot());
            $deal->takeTalon(0);
            self::assertCount(1, $deal->hand(0));
        }
    }

    public function testTransferCannotEnterADealWhileItReadsNewCards(): void
    {
        $source = Deal::start([new Card('A', 'Alpha')], 1);
        $source->dealRound();
        $target = Deal::start([], 1);
        $before = [$source->snapshot(), $target->snapshot()];
        $cards = (static function () use ($source, $target): iterable {
            yield new Card('B', 'Beta');
            $source->transferTo($target, 0, $source->hand(0)[0]);
        })();
        $this->expectException(LogicException::class);
        try {
            $target->add($cards);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }
}
