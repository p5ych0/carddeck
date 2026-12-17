<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use UnderflowException;

final class DealTest extends TestCase
{
    public function testResumeHalfwayThroughThreeHandedDeal(): void
    {
        $game = Deal::start(StandardDeck::cards32(), 3, new UniformShuffle(new Randomizer(new Mt19937(42))));
        $game->dealRound(2);
        $game->dealRound(2);
        $game->reserve(2);
        $copy = Deal::restore($game->snapshot());

        for ($round = 2; $round < 5; ++$round) {
            $game->dealRound(2);
            $copy->dealRound(2);
        }
        self::assertSame($game->snapshot(), $copy->snapshot());
        self::assertSame(0, $copy->remaining());
        self::assertCount(2, $copy->talon());

        $ids = array_column($copy->talon(), 'id');
        foreach ([0, 1, 2] as $seat) {
            self::assertCount(10, $copy->hand($seat));
            array_push($ids, ...array_column($copy->hand($seat), 'id'));
        }
        sort($ids);
        self::assertSame(range(0, 31), $ids);

        $copy->takeTalon(1);
        self::assertCount(12, $copy->hand(1));
        $copy->discard(1, ...array_slice($copy->hand(1), 0, 2));
        $saved = $copy->snapshot();
        self::assertSame([], $saved['talon']);
        self::assertCount(2, $saved['deck']['discarded']);
        self::assertCount(10, $saved['hands'][1]);
        self::assertSame($saved, Deal::restore($saved)->snapshot());
    }

    public function testRoundWithInsufficientCardsIsAtomic(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $before = $deal->snapshot();
        $this->expectException(UnderflowException::class);
        try {
            $deal->dealRound(11);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public function testCannotDiscardFromAnotherSeat(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $before = $deal->snapshot();
        $this->expectException(DomainException::class);
        try {
            $deal->discard(0, $deal->hand(0)[0], $deal->hand(1)[0]);
        } finally {
            self::assertSame($before, $deal->snapshot());
        }
    }

    public function testTalonAndHandsMustPartitionTheIssuedCards(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->dealRound(2);
        $deal->reserve(2);
        $snapshot = $deal->snapshot();
        $snapshot['talon'][0] = $snapshot['hands'][0][0];
        $this->expectException(InvalidArgumentException::class);
        Deal::restore($snapshot);
    }

    public function testNonexistentSeatCannotClaimTalon(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->reserve(2);
        $this->expectException(InvalidArgumentException::class);
        try {
            $deal->takeTalon(3);
        } finally {
            self::assertCount(2, $deal->talon());
        }
    }
}
