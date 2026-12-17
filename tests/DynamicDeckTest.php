<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use DomainException;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DynamicDeckTest extends TestCase
{
    public function testCardsCanBeAddedMidGameWithoutChangingIssuedOrDiscardedCards(): void
    {
        $deck = Deck::from([new Card('A', 'Alpha'), new Card('B', 'Beta')]);
        $issued = $deck->draw();
        $deck->burn();
        $sameValue = new Card('C', 'Gamma');
        $added = $deck->add([$sameValue, $sameValue]);

        self::assertSame([2, 3], array_column($added, 'id'));
        self::assertNotSame($added[0]->physicalId, $added[1]->physicalId);
        self::assertSame([$issued->id => $issued], $deck->inPlay());
        self::assertSame([0], array_column($deck->discarded(), 'id'));
        self::assertSame($added, $deck->stock());
        self::assertSame(array_reverse($added), $deck->drawMany(2));
        self::assertSame([], $deck->add([]));
    }

    public function testResetRetainsCurrentMembershipAndPhysicalIdentitiesButInvalidatesHandles(): void
    {
        $deck = Deck::from([new Card('A', 'Alpha')]);
        $first = $deck->draw();
        $added = $deck->add([new Card('B', 'Beta')])[0];
        $target = Deck::from([]);
        $deck->transferTo($target, $first);
        $deck->restoreInitial();

        self::assertSame([$added->physicalId], array_column($deck->stock(), 'physicalId'));
        self::assertSame(1, $deck->stock()[0]->id);
        self::assertNotSame($added, $deck->stock()[0]);
        self::assertSame($first->physicalId, $target->stock()[0]->physicalId);
        $this->expectException(DomainException::class);
        $deck->transferTo($target, $added);
    }

    public function testInvalidItemCannotPartiallyAddCardsOrConsumeLocalIds(): void
    {
        $deck = Deck::from([new Card('A', 'Alpha')]);
        $before = $deck->snapshot();
        try {
            $deck->add([new Card('B', 'Beta'), 'invalid']);
            self::fail('An invalid card was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $deck->snapshot());
        }
        self::assertSame(1, $deck->add([new Card('C', 'Gamma')])[0]->id);
    }

    public function testThrowingGeneratorLeavesAllStateUnchangedAndReleasesTheGuard(): void
    {
        $deck = Deck::from([]);
        $before = $deck->snapshot();
        $error = new RuntimeException('Catalog failed.');
        $cards = (static function () use ($error): iterable {
            yield new Card('A', 'Alpha');
            throw $error;
        })();
        try {
            $deck->add($cards);
            self::fail('A generator failure was swallowed.');
        } catch (RuntimeException $actual) {
            self::assertSame($error, $actual);
            self::assertSame($before, $deck->snapshot());
        }
        self::assertSame(0, $deck->add([new Card('B', 'Beta')])[0]->id);
    }

    public static function reentrantActions(): iterable
    {
        yield 'draw' => ['draw', []];
        yield 'burn' => ['burn', []];
        yield 'shuffle' => ['shuffle', []];
        yield 'add' => ['add', [[]]];
        yield 'reset' => ['restoreInitial', []];
    }

    #[DataProvider('reentrantActions')]
    public function testAddingFromAGeneratorRejectsReentrantMutations(string $method, array $arguments): void
    {
        $deck = Deck::from([new Card('A', 'Alpha')]);
        $before = $deck->snapshot();
        $cards = (static function () use ($deck, $method, $arguments): iterable {
            yield new Card('B', 'Beta');
            $deck->$method(...$arguments);
        })();
        $this->expectException(LogicException::class);
        try {
            $deck->add($cards);
        } finally {
            self::assertSame($before, $deck->snapshot());
            self::assertSame('A', $deck->draw()->card->code);
        }
    }
}
