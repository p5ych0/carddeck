<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Examples;

use InvalidArgumentException;
use Error;
use LogicException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class TrainingDealTest extends TestCase
{
    public function testViewContainsOnlyTheSelectedHandAndPublicCounts(): void
    {
        $exercise = self::start(1);
        $exercise->dealNextRound();
        $exercise->dealNextRound();
        $checkpoint = $exercise->checkpoint();
        $state = $checkpoint['deal'];
        $view = $exercise->view();

        self::assertSame(['seat', 'hand', 'hand_counts', 'stock_count', 'talon_count', 'complete'], array_keys($view));
        self::assertSame(1, $view['seat']);
        self::assertSame([4, 4, 4], $view['hand_counts']);
        self::assertSame(18, $view['stock_count']);
        self::assertSame(2, $view['talon_count']);
        self::assertFalse($view['complete']);
        self::assertSame(
            array_map(static fn (int $id): array => $state['deck']['cards'][$id], $state['hands'][1]),
            $view['hand'],
        );
        foreach ($view['hand'] as $card) {
            self::assertSame(['code', 'name', 'symbol'], array_keys($card));
        }
        $hiddenIds = [...$state['hands'][0], ...$state['hands'][2], ...$state['talon'], ...$state['deck']['stock']];
        $visibleCodes = array_column($view['hand'], 'code');
        foreach ($hiddenIds as $id) {
            self::assertNotContains($state['deck']['cards'][$id]['code'], $visibleCodes);
        }

        $view['hand'][0]['code'] = 'modified';
        $checkpoint['deal']['hands'][1] = [];
        self::assertNotSame($view, $exercise->view());
        self::assertSame($state, $exercise->checkpoint()['deal']);
    }

    public static function seats(): iterable
    {
        yield [0];
        yield [1];
        yield [2];
    }

    #[DataProvider('seats')]
    public function testEverySeatResumesEveryRemainingRoundIdentically(int $seat): void
    {
        $exercise = self::start($seat);
        $exercise->dealNextRound();
        $exercise->dealNextRound();
        $checkpoint = $exercise->checkpoint();
        $restored = TrainingDeal::restore($checkpoint);
        self::assertSame($exercise->view(), $restored->view());

        for ($round = 2; $round < 5; ++$round) {
            $exercise->dealNextRound();
            $restored->dealNextRound();
            self::assertSame($exercise->checkpoint(), $restored->checkpoint());
            self::assertSame($exercise->view(), $restored->view());
        }
        self::assertTrue($restored->isComplete());
        self::assertSame([10, 10, 10], $restored->view()['hand_counts']);
        self::assertSame(0, $restored->view()['stock_count']);
        self::assertCount(2, $restored->checkpoint()['deal']['talon']);
        self::assertSame([4, 4, 4], array_map('count', $checkpoint['deal']['hands']));
    }

    public function testANewExerciseHasNoStateFromThePreviousOne(): void
    {
        $first = self::start(2);
        $initial = $first->checkpoint();
        $first->finish();
        $fresh = self::start(2);

        self::assertSame([], array_intersect(
            $initial['deal']['deck']['physical_ids'],
            $fresh->checkpoint()['deal']['deck']['physical_ids'],
        ));
        self::assertSame(self::withoutPhysicalIds($initial), self::withoutPhysicalIds($fresh->checkpoint()));
        self::assertSame([], $fresh->view()['hand']);
        self::assertSame([0, 0, 0], $fresh->view()['hand_counts']);
        self::assertSame(30, $fresh->view()['stock_count']);
        self::assertFalse($fresh->isComplete());
        $fresh->finish();
        self::assertSame(self::withoutPhysicalIds($first->checkpoint()), self::withoutPhysicalIds($fresh->checkpoint()));
    }

    public function testCheckpointWithVersionOneDeckRemainsReadable(): void
    {
        $exercise = self::start(1);
        $exercise->dealNextRound();
        $checkpoint = $exercise->checkpoint();
        unset($checkpoint['deal']['deck']['physical_ids'], $checkpoint['deal']['deck']['next_id']);
        $checkpoint['deal']['deck']['version'] = 1;
        $restored = TrainingDeal::restore($checkpoint);
        self::assertSame($exercise->view(), $restored->view());
        self::assertSame(2, $restored->checkpoint()['deal']['deck']['version']);
        $exercise->finish();
        $restored->finish();
        self::assertSame($exercise->view(), $restored->view());
    }

    private static function withoutPhysicalIds(array $checkpoint): array
    {
        unset($checkpoint['deal']['deck']['physical_ids']);

        return $checkpoint;
    }

    public function testPublicCloneCannotShareMutableDealState(): void
    {
        $exercise = self::start();
        $before = $exercise->checkpoint();
        $this->expectException(Error::class);
        try {
            clone $exercise;
        } finally {
            self::assertSame($before, $exercise->checkpoint());
        }
    }

    public function testFinishingTwiceIsSafeAndAnExtraRoundCannotChangeState(): void
    {
        $exercise = self::start();
        $exercise->finish();
        $before = $exercise->checkpoint();
        $exercise->finish();
        self::assertSame($before, $exercise->checkpoint());
        $this->expectException(LogicException::class);
        try {
            $exercise->dealNextRound();
        } finally {
            self::assertSame($before, $exercise->checkpoint());
        }
    }

    public static function invalidSeats(): iterable
    {
        yield [-1];
        yield [3];
        yield [PHP_INT_MAX];
    }

    #[DataProvider('invalidSeats')]
    public function testInvalidSelectedSeatIsRejected(int $seat): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::start($seat);
    }

    public function testInvalidSeatDoesNotConsumeTheInjectedShuffle(): void
    {
        $shuffle = new class implements ShuffleStrategy {
            public function shuffle(array $cards): array
            {
                throw new LogicException('Invalid input must not consume randomness.');
            }
        };

        $this->expectException(InvalidArgumentException::class);
        TrainingDeal::start(3, $shuffle);
    }

    public static function malformedCheckpoints(): iterable
    {
        yield 'version' => [['version' => 2]];
        yield 'string version' => [['version' => '1']];
        yield 'string seat' => [['selected_seat' => '0']];
        yield 'negative seat' => [['selected_seat' => -1]];
        yield 'unknown seat' => [['selected_seat' => 3]];
        yield 'no deal' => [['deal' => null]];
        yield 'empty deal' => [['deal' => []]];
        yield 'extra field' => [['seed' => 42]];
    }

    #[DataProvider('malformedCheckpoints')]
    public function testMalformedCheckpointCannotChangeAnExistingExercise(array $replacement): void
    {
        $exercise = self::start();
        $exercise->dealNextRound();
        $before = $exercise->checkpoint();
        $this->expectException(InvalidArgumentException::class);
        try {
            TrainingDeal::restore($replacement + $before);
        } finally {
            self::assertSame($before, $exercise->checkpoint());
        }
    }

    public static function incompatibleDeals(): iterable
    {
        yield 'different deck' => ['cards52', 3, 2, 0];
        yield 'different seat count' => ['cards32', 2, 2, 0];
        yield 'missing talon' => ['cards32', 3, 0, 0];
        yield 'larger talon' => ['cards32', 3, 4, 0];
        yield 'partial packet' => ['cards32', 3, 2, 1];
    }

    #[DataProvider('incompatibleDeals')]
    public function testValidLibraryDealOutsideThePilotProtocolIsRejected(
        string $factory,
        int $players,
        int $talon,
        int $round,
    ): void {
        $deal = Deal::start(StandardDeck::$factory(), $players);
        $deal->reserve($talon);
        if ($round > 0) {
            $deal->dealRound($round);
        }
        $this->expectException(InvalidArgumentException::class);
        TrainingDeal::restore(['version' => 1, 'selected_seat' => 0, 'deal' => $deal->snapshot()]);
    }

    public function testUnequalHandsAndDiscardsCannotMasqueradeAsAnInterruptedRound(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->reserve(2);
        $deal->dealRound(2);
        $deal->discard(0, $deal->hand(0)[0]);
        $this->expectException(InvalidArgumentException::class);
        TrainingDeal::restore(['version' => 1, 'selected_seat' => 0, 'deal' => $deal->snapshot()]);
    }

    private static function start(int $seat = 0): TrainingDeal
    {
        return TrainingDeal::start($seat, new UniformShuffle(new Randomizer(new Mt19937(42))));
    }
}
