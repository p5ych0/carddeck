<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Shufflers;

use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\Knuth;
use P5ych0\CardDeck\Shufflers\Overhand;
use P5ych0\CardDeck\Shufflers\Riffle;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class ShufflerTest extends TestCase
{
    /** @return iterable<string, array{class-string<ShuffleStrategy>}> */
    public static function strategies(): iterable
    {
        yield 'native' => [UniformShuffle::class];
        yield 'Fisher-Yates' => [Knuth::class];
        yield 'riffle' => [Riffle::class];
        yield 'overhand' => [Overhand::class];
        yield 'Hindu' => [Hindu::class];
    }

    /** @param class-string<ShuffleStrategy> $strategy */
    #[DataProvider('strategies')]
    public function testShufflingPreservesEveryIdAndProducesAList(string $strategy): void
    {
        $shuffle = new $strategy(new Randomizer(new Mt19937(91)));
        $decks = [
            [], [42], [12, 3], [9, 7, 18], range(1, 5),
            range(1, 32), range(1, 36), range(1, 52), range(1, 312),
        ];
        foreach ($decks as $cards) {
            $actual = $shuffle->shuffle($cards);
            self::assertTrue(array_is_list($actual));
            sort($actual);
            sort($cards);
            self::assertSame($cards, $actual);
        }
    }

    /** @param class-string<ShuffleStrategy> $strategy */
    #[DataProvider('strategies')]
    public function testEqualSeedsReplayMultipleCallsIndependently(string $strategy): void
    {
        $first = new $strategy(new Randomizer(new Mt19937(45)));
        $second = new $strategy(new Randomizer(new Mt19937(45)));
        $cards = range(1, 32);
        $orders = [];
        for ($call = 0; $call < 8; ++$call) {
            $order = $first->shuffle($cards);
            self::assertSame($order, $second->shuffle($cards));
            $orders[implode(',', $order)] = true;
        }

        self::assertGreaterThan(1, count($orders));
    }

    public function testUniformShuffleDelegatesToTheInjectedGenerator(): void
    {
        $shuffle = new UniformShuffle(new Randomizer(new Mt19937(17)));
        $reference = new Randomizer(new Mt19937(17));
        $cards = range(100, 125);

        self::assertSame($reference->shuffleArray($cards), $shuffle->shuffle($cards));
    }

    public function testKnuthReachesEveryFiveCardOrderIncludingTheOriginal(): void
    {
        $shuffle = new Knuth(new Randomizer(new Mt19937(99)));
        $orders = [];
        for ($call = 0; $call < 4096; ++$call) {
            $orders[implode(',', $shuffle->shuffle([5, 9, 23, 34, 88]))] = true;
        }

        self::assertCount(120, $orders);
        self::assertArrayHasKey('5,9,23,34,88', $orders);
    }
}
