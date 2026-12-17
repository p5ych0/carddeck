<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\State;

use InvalidArgumentException;
use OverflowException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DynamicSnapshotTest extends TestCase
{
    public function testSparseIdsAndTransferredIdentitiesSurviveJsonAndFutureAdditions(): void
    {
        $source = Deck::from([new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma')]);
        $target = Deck::from([new Card('D', 'Delta')]);
        $moved = $source->stock()[1];
        $source->transferTo($target, $moved);
        $sourceState = json_decode(json_encode($source->snapshot(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $targetState = json_decode(json_encode($target->snapshot(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $source = Deck::restore($sourceState);
        $target = Deck::restore($targetState);

        self::assertSame($sourceState, $source->snapshot());
        self::assertSame($targetState, $target->snapshot());
        self::assertSame([0, 2], array_keys($sourceState['cards']));
        self::assertSame($moved->physicalId, $target->stock()[1]->physicalId);
        self::assertSame(3, $source->add([new Card('E', 'Epsilon')])[0]->id);
        $returned = $target->transferTo($source, $target->stock()[1])[0];
        self::assertSame(4, $returned->id);
        self::assertSame($moved->physicalId, $returned->physicalId);
    }

    public function testAnEmptyRegistryDoesNotReusePreviouslyAllocatedLocalIds(): void
    {
        $source = Deck::from([new Card('A', 'Alpha')]);
        $source->transferTo(Deck::from([]), $source->stock()[0]);
        $restored = Deck::restore($source->snapshot());
        self::assertSame([], $restored->stock());
        self::assertSame(1, $restored->add([new Card('B', 'Beta')])[0]->id);
    }

    public function testJsonObjectKeyOrderDoesNotChangeRegistrationOrResetOrder(): void
    {
        $deck = Deck::from([new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma')]);
        $deck->transferTo(Deck::from([]), $deck->stock()[1]);
        $original = $deck->snapshot();
        $reordered = $original;
        $reordered['cards'] = array_reverse($reordered['cards'], true);
        $restored = Deck::restore($reordered);
        self::assertSame($original, $restored->snapshot());
        $restored->draw();
        $restored->restoreInitial();
        self::assertSame([0, 2], array_column($restored->stock(), 'id'));
    }

    public function testVersionOneDeckAndDealSnapshotsRemainReadable(): void
    {
        $legacy = [
            'version' => 1,
            'cards' => [(new Card('A', 'Alpha'))->toArray(), (new Card('B', 'Beta'))->toArray()],
            'stock' => [0], 'discarded' => [], 'in_play' => [1],
        ];
        $deck = Deck::restore($legacy);
        self::assertSame(2, $deck->snapshot()['version']);
        self::assertSame('B', $deck->inPlay()[1]->card->code);
        self::assertSame('A', $deck->stock()[0]->card->code);
        self::assertSame($deck->snapshot(), Deck::restore($deck->snapshot())->snapshot());

        $deal = Deal::restore(['version' => 1, 'deck' => $legacy, 'hands' => [[1]], 'talon' => []]);
        self::assertSame('B', $deal->hand(0)[0]->card->code);
        self::assertSame($deal->snapshot(), Deal::restore($deal->snapshot())->snapshot());
    }

    public static function invalidRegistries(): iterable
    {
        yield 'non-array definitions' => ['cards', null];
        yield 'non-array identity map' => ['physical_ids', null];
        yield 'missing identity' => ['physical_ids', []];
        yield 'different identity keys' => ['physical_ids', [4 => str_repeat('a', 32)]];
        yield 'duplicate identity' => ['physical_ids', [str_repeat('a', 32), str_repeat('a', 32)]];
        yield 'numeric identity' => ['physical_ids', [1, str_repeat('a', 32)]];
        yield 'short identity' => ['physical_ids', ['a', str_repeat('b', 32)]];
        yield 'invalid characters' => ['physical_ids', [str_repeat('z', 32), str_repeat('b', 32)]];
        yield 'negative counter' => ['next_id', -1];
        yield 'reused counter' => ['next_id', 1];
        yield 'string counter' => ['next_id', '2'];
        yield 'float counter' => ['next_id', 2.0];
        yield 'non-array card' => ['cards', [null, (new Card('B', 'Beta'))->toArray()]];
        yield 'incomplete card' => ['cards', [[], (new Card('B', 'Beta'))->toArray()]];
        yield 'unknown stock id' => ['stock', [0, 9]];
    }

    #[DataProvider('invalidRegistries')]
    public function testMalformedVersionTwoRegistryIsRejected(string $field, mixed $value): void
    {
        $deck = Deck::from([new Card('A', 'Alpha'), new Card('B', 'Beta')]);
        $before = $deck->snapshot();
        $state = $before;
        $state[$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        try {
            Deck::restore($state);
        } finally {
            self::assertSame($before, $deck->snapshot());
        }
    }

    public static function invalidLocalIds(): iterable
    {
        yield [-1];
        yield ['zero'];
    }

    #[DataProvider('invalidLocalIds')]
    public function testRegistryRejectsNegativeAndNonIntegerLocalIds(int|string $id): void
    {
        $state = Deck::from([new Card('A', 'Alpha')])->snapshot();
        $state['cards'] = [$id => $state['cards'][0]];
        $state['physical_ids'] = [$id => $state['physical_ids'][0]];
        $this->expectException(InvalidArgumentException::class);
        Deck::restore($state);
    }

    public function testIdExhaustionDuringBatchAdditionPreservesState(): void
    {
        $state = Deck::from([])->snapshot();
        $state['next_id'] = PHP_INT_MAX - 1;
        $deck = Deck::restore($state);
        $this->expectException(OverflowException::class);
        try {
            $deck->add([new Card('A', 'Alpha'), new Card('B', 'Beta')]);
        } finally {
            self::assertSame($state, $deck->snapshot());
        }
    }
}
