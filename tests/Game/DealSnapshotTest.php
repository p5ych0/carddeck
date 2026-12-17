<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class DealSnapshotTest extends TestCase
{
    public function testSnapshotImmediatelyAfterShufflePreservesEverySubsequentPacket(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3, new UniformShuffle(new Randomizer(new Mt19937(279))));
        $restored = Deal::restore($deal->snapshot());
        $deal->reserve(2);
        $restored->reserve(2);
        self::assertSame($deal->snapshot(), $restored->snapshot());

        for ($round = 0; $round < 5; ++$round) {
            $deal->dealRound(2);
            $restored->dealRound(2);
            self::assertSame($deal->snapshot(), $restored->snapshot());
        }
        self::assertSame(0, $restored->remaining());
    }

    #[DataProvider('invalidStates')]
    public function testMalformedSnapshotDoesNotChangeTheExistingDeal(array $replacement): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $deal->reserve(2);
        $before = $deal->snapshot();
        $this->expectException(InvalidArgumentException::class);
        try {
            Deal::restore($replacement + $before);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public static function invalidStates(): iterable
    {
        yield 'unsupported version' => [['version' => 2]];
        yield 'unexpected field' => [['extra' => []]];
        yield 'non-array deck' => [['deck' => null]];
        yield 'no players' => [['hands' => [], 'talon' => [24, 25, 26, 27, 28, 29, 30, 31]]];
        yield 'null hands' => [['hands' => null]];
        yield 'associative hands' => [['hands' => ['seat' => [31, 30], [29, 28], [27, 26]]]];
        yield 'non-list hand' => [['hands' => [[1 => 31, 2 => 30], [29, 28], [27, 26]]]];
        yield 'scalar hand' => [['hands' => [31, [29, 28], [27, 26]]]];
        yield 'null hand' => [['hands' => [null, [29, 28], [27, 26]]]];
        yield 'duplicate in hand' => [['hands' => [[31, 31], [29, 28], [27, 26]]]];
        yield 'duplicate between seats' => [['hands' => [[31, 30], [31, 28], [27, 26]]]];
        yield 'missing issued card' => [['hands' => [[31], [29, 28], [27, 26]]]];
        yield 'stock card in hand' => [['hands' => [[0, 30], [29, 28], [27, 26]]]];
        yield 'string ID in hand' => [['hands' => [['31', 30], [29, 28], [27, 26]]]];
        yield 'float ID in talon' => [['talon' => [25.0, 24]]];
        yield 'non-list talon' => [['talon' => [1 => 25, 2 => 24]]];
        yield 'scalar talon' => [['talon' => 25]];
        yield 'hand card in talon' => [['talon' => [31, 24]]];
    }

    public function testRestoredDealRejectsOriginalHandlesWithoutPartialDiscard(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $restored = Deal::restore($deal->snapshot());
        $before = $restored->snapshot();
        $this->expectException(DomainException::class);
        try {
            $restored->discard(0, $restored->hand(0)[0], $deal->hand(0)[1]);
        } finally {
            self::assertSame($before, $restored->snapshot());
            self::assertSame($before, $deal->snapshot());
        }
    }

    public function testSnapshotIsDetachedFromHandsAndTalon(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $deal->reserve(2);
        $before = $deal->snapshot();
        $snapshot = $deal->snapshot();
        $snapshot['hands'][0][] = 0;
        $snapshot['talon'] = [];
        self::assertNotSame($before, $snapshot);
        self::assertSame($before, $deal->snapshot());
    }
}
