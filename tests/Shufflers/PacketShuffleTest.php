<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Shufflers;

use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\Overhand;
use PHPUnit\Framework\TestCase;

final class PacketShuffleTest extends TestCase
{
    public function testHinduReversesPacketsAndPreservesTheOrderInsideEach(): void
    {
        $shuffle = new Hindu(minPacketSize: 2, maxPacketSize: 2);

        self::assertSame([6, 7, 4, 5, 2, 3, 1], $shuffle->shuffle(range(1, 7)));
    }

    public function testOverhandAlternatesTheSideReceivingEachPacket(): void
    {
        $shuffle = new Overhand(minPacketSize: 2, maxPacketSize: 2);

        self::assertSame([1, 4, 5, 8, 9, 6, 7, 2, 3], $shuffle->shuffle(range(1, 9)));
    }

    public function testMinimumLargerThanTheRemainingDeckTakesEveryCard(): void
    {
        $shuffle = new Hindu(minPacketSize: 5, maxPacketSize: 7);

        self::assertSame([12, 8], $shuffle->shuffle([12, 8]));
    }

    public function testEmptyPacketsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Overhand(minPacketSize: 0);
    }

    public function testReversedPacketBoundsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Hindu(minPacketSize: 4, maxPacketSize: 3);
    }
}
