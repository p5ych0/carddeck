<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use DomainException;
use LogicException;
use OverflowException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Deck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeckTransferTest extends TestCase
{
    public function testBatchTransferMovesCardsFromEveryPileAndPreservesPhysicalIdentity(): void
    {
        $source = Deck::from([
            new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma'), new Card('D', 'Delta'),
        ]);
        $issued = $source->draw();
        $source->burn();
        $moving = [$source->stock()[0], $issued, $source->discarded()[0]];
        $target = Deck::from([new Card('T', 'Target')]);
        $received = $source->transferTo($target, ...$moving);

        self::assertSame([1, 2, 3], array_column($received, 'id'));
        self::assertSame(array_column($moving, 'physicalId'), array_column($received, 'physicalId'));
        self::assertSame(array_column($moving, 'card'), array_column($received, 'card'));
        self::assertNotSame($moving[0], $received[0]);
        self::assertSame([1], array_keys($source->snapshot()['cards']));
        self::assertSame([1], array_column($source->stock(), 'id'));
        self::assertSame([], $source->inPlay());
        self::assertSame([], $source->discarded());
        self::assertSame(array_reverse($received), $target->drawMany(3));
        self::assertSame('T', $target->draw()->card->code);
        self::assertSame([], $source->transferTo($target));
    }

    public function testTransferredCardCanReturnButItsOldHandlesNeverBecomeValidAgain(): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $original = $source->draw();
        $target = Deck::from([new Card('B', 'Beta')]);
        $received = $source->transferTo($target, $original)[0];
        $returned = $target->transferTo($source, $received)[0];
        self::assertSame($original->physicalId, $returned->physicalId);
        self::assertSame(1, $returned->id);
        self::assertSame($returned, $source->draw());
        $source->discard($returned);
        $before = $source->snapshot();
        $this->expectException(DomainException::class);
        try {
            $source->push($original);
        } finally {
            self::assertSame($before, $source->snapshot());
        }
    }

    public static function invalidBatches(): iterable
    {
        yield ['duplicate'];
        yield ['foreign'];
        yield ['fabricated'];
    }

    #[DataProvider('invalidBatches')]
    public function testInvalidBatchPreservesBothDecks(string $case): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $target = Deck::from([new Card('B', 'Beta')]);
        $card = $source->stock()[0];
        $invalid = match ($case) {
            'duplicate' => $card,
            'foreign' => $target->stock()[0],
            'fabricated' => new CardInstance($card->id, $card->card, $card->physicalId),
        };
        $before = [$source->snapshot(), $target->snapshot()];
        $this->expectException(DomainException::class);
        try {
            $source->transferTo($target, $card, $invalid);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }

    public function testCollisionWithARestoredPhysicalCopyRejectsTheWholeBatch(): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $target = Deck::restore($source->snapshot());
        $fresh = $source->add([new Card('B', 'Beta')])[0];
        $before = [$source->snapshot(), $target->snapshot()];
        $this->expectException(DomainException::class);
        try {
            $source->transferTo($target, $fresh, $source->stock()[0]);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }

    public function testSelfTransferDoesNotModifyAnyPile(): void
    {
        $deck = Deck::from([new Card('A', 'Alpha')]);
        $before = $deck->snapshot();
        $this->expectException(DomainException::class);
        try {
            $deck->transferTo($deck, $deck->stock()[0]);
        } finally {
            self::assertSame($before, $deck->snapshot());
        }
    }

    public function testTargetIdExhaustionDoesNotRemoveCardsFromSource(): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $state = Deck::from([])->snapshot();
        $state['next_id'] = PHP_INT_MAX;
        $target = Deck::restore($state);
        $before = [$source->snapshot(), $target->snapshot()];
        $this->expectException(OverflowException::class);
        try {
            $source->transferTo($target, $source->stock()[0]);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }

    public function testTransferCannotMutateATargetWhileItReadsAnAdditionGenerator(): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $target = Deck::from([]);
        $before = [$source->snapshot(), $target->snapshot()];
        $cards = (static function () use ($source, $target): iterable {
            yield new Card('B', 'Beta');
            $source->transferTo($target, $source->stock()[0]);
        })();
        $this->expectException(LogicException::class);
        try {
            $target->add($cards);
        } finally {
            self::assertSame($before, [$source->snapshot(), $target->snapshot()]);
        }
    }
}
