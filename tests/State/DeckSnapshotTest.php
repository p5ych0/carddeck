<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\State;

use DomainException;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class DeckSnapshotTest extends TestCase
{
    public function testShuffledStockRestoresEveryFutureDrawWithoutSavingTheGenerator(): void
    {
        $deck = Deck::from(StandardDeck::cards52());
        $deck->shuffle(new UniformShuffle(new Randomizer(new Mt19937(849))));
        $deck->drawMany(6);
        $deck->burn(2);
        $deck->shuffle(new UniformShuffle(new Randomizer(new Mt19937(913))));
        $state = $deck->snapshot();
        $restored = Deck::restore($state);

        self::assertSame($state, $restored->snapshot());
        foreach (array_reverse($state['stock']) as $id) {
            self::assertSame($id, $deck->draw()->id);
            self::assertSame($id, $restored->draw()->id);
        }
        self::assertTrue($restored->isEmpty());
        self::assertSame($deck->snapshot(), $restored->snapshot());
    }

    public function testDiscardOrderAndIssuedCopiesRemainDistinctAcrossRestoration(): void
    {
        $cards = StandardDeck::cards32();
        $deck = Deck::from([$cards[0], $cards[1], $cards[0], $cards[1]]);
        [$first, $second, $third] = $deck->drawMany(3);
        $deck->discard($second);
        $deck->burn();

        $restored = Deck::restore($deck->snapshot());
        self::assertSame([2, 0], array_column($restored->discarded(), 'id'));
        self::assertSame([3, 1], array_keys($restored->inPlay()));
        $issued = $restored->inPlay();
        self::assertNotSame($first, $issued[3]);
        self::assertNotSame($third, $issued[1]);
        self::assertSame($issued[3]->card->code, $issued[1]->card->code);

        $restored->discard($issued[1]);
        $restored->recycleDiscards();
        self::assertSame([1, 0, 2], array_column($restored->drawMany(3), 'id'));
        $this->expectException(DomainException::class);
        $restored->push($first);
    }

    public function testReturnedSnapshotDoesNotExposeMutableDeckState(): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $deck->burn();
        $deck->draw();
        $before = $deck->snapshot();
        $snapshot = $deck->snapshot();
        $snapshot['cards'][0]['code'] = 'changed';
        $snapshot['stock'][0] = 100;
        $snapshot['discarded'][] = 42;
        $snapshot['in_play'] = [];

        self::assertNotSame($before, $snapshot);
        self::assertSame($before, $deck->snapshot());
    }

    #[DataProvider('invalidStates')]
    public function testRejectsInvalidSnapshot(array $state): void
    {
        $this->expectException(InvalidArgumentException::class);
        Deck::restore($state);
    }

    public static function invalidStates(): iterable
    {
        $state = [
            'version' => 1,
            'cards' => array_map(
                static fn (string $code): array => ['code' => $code, 'name' => $code, 'symbol' => null],
                ['A', 'B', 'C', 'D'],
            ),
            'stock' => [0, 1],
            'discarded' => [2],
            'in_play' => [3],
        ];

        yield 'unsupported version' => [['version' => 999] + $state];
        yield 'numeric string version' => [['version' => '1'] + $state];
        yield 'unknown key' => [['other' => []] + $state];
        yield 'missing field' => [array_diff_key($state, ['in_play' => true])];
        yield 'duplicate within stock' => [['stock' => [0, 0]] + $state];
        yield 'duplicate across piles' => [['in_play' => [2]] + $state];
        yield 'missing ID' => [['discarded' => []] + $state];
        yield 'foreign ID' => [['discarded' => [4]] + $state];
        yield 'negative ID' => [['stock' => [-1, 1]] + $state];
        yield 'numeric string ID' => [['stock' => ['0', 1]] + $state];
        yield 'float ID' => [['in_play' => [3.0]] + $state];
        yield 'non-list stock' => [['stock' => [1 => 0, 2 => 1]] + $state];
        yield 'null pile' => [['discarded' => null] + $state];
        yield 'non-array card' => [['cards' => [false] + $state['cards']] + $state];
        yield 'malformed definition' => [['cards' => [[]] + $state['cards']] + $state];
    }

    public function testReentrantShuffleIsRejectedAndReleasesItsGuard(): void
    {
        $deck = Deck::from(StandardDeck::cards32());
        $before = $deck->snapshot();
        $strategy = new class ($deck) implements ShuffleStrategy {
            public function __construct(private readonly Deck $deck)
            {
            }

            public function shuffle(array $cards): array
            {
                $this->deck->shuffle();

                return $cards;
            }
        };

        try {
            $deck->shuffle($strategy);
        } catch (LogicException $error) {
            self::assertSame(LogicException::class, $error::class);
            self::assertSame($before, $deck->snapshot());
            self::assertSame(31, $deck->draw()->id);

            return;
        }
        self::fail('The nested shuffle was allowed.');
    }
}
