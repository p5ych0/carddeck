<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Shufflers;

use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\Overhand;
use P5ych0\CardDeck\Shufflers\PhysicalShuffle;
use P5ych0\CardDeck\Shufflers\Riffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class PhysicalShuffleTest extends TestCase
{
    /** @return iterable<string, array{class-string<PhysicalShuffle>}> */
    public static function strategies(): iterable
    {
        yield 'riffle' => [Riffle::class];
        yield 'overhand' => [Overhand::class];
        yield 'Hindu' => [Hindu::class];
    }

    /** @param class-string<PhysicalShuffle> $strategy */
    #[DataProvider('strategies')]
    public function testZeroPassesAreRejected(string $strategy): void
    {
        $this->expectException(InvalidArgumentException::class);
        new $strategy(passes: 0);
    }

    /** @param class-string<PhysicalShuffle> $strategy */
    #[DataProvider('strategies')]
    public function testNegativePassesAreRejected(string $strategy): void
    {
        $this->expectException(InvalidArgumentException::class);
        new $strategy(passes: -1);
    }

    /** @param class-string<PhysicalShuffle> $strategy */
    #[DataProvider('strategies')]
    public function testPassCountMatchesConsecutiveSingleShuffles(string $strategy): void
    {
        $single = new $strategy(new Randomizer(new Mt19937(88)));
        $multiple = new $strategy(new Randomizer(new Mt19937(88)), passes: 5);
        foreach ([range(1, 5), range(1, 52)] as $cards) {
            $expected = $cards;
            for ($pass = 0; $pass < 5; ++$pass) {
                $expected = $single->shuffle($expected);
            }
            self::assertSame($expected, $multiple->shuffle($cards));
        }
    }

    public function testOneRiffleInterleavesTwoConsecutivePacketsInTheirOriginalOrder(): void
    {
        $shuffle = new Riffle(new Randomizer(new Mt19937(34)));
        $orders = [];
        for ($call = 0; $call < 64; ++$call) {
            $cards = $shuffle->shuffle(range(0, 5));
            $positions = array_flip($cards);
            $breaks = 0;
            for ($i = 1; $i < count($cards); ++$i) {
                if ($positions[$i - 1] > $positions[$i]) {
                    ++$breaks;
                }
            }
            self::assertLessThanOrEqual(1, $breaks);
            $orders[implode(',', $cards)] = true;
        }

        self::assertGreaterThan(2, count($orders));
    }
}
