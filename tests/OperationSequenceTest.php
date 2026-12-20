<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class OperationSequenceTest extends TestCase
{
    public function testSeededDeckOperationsPreserveEveryPhysicalCardAtEveryStep(): void
    {
        $random = new Randomizer(new Mt19937(713));
        $shuffle = new UniformShuffle(new Randomizer(new Mt19937(914)));
        $deck = Deck::from([...StandardDeck::cards32(), ...StandardDeck::cards32()]);
        $definitions = $deck->snapshot()['cards'];
        self::assertDeckPartition($deck->snapshot());

        for ($step = 0; $step < 180; ++$step) {
            $action = $step < 10 ? $step : $random->getInt(0, 9);
            if ($action === 8) {
                $before = $deck->snapshot();
                $deck = Deck::restore($before);
                self::assertSame($before, $deck->snapshot());
            } elseif ($action === 9) {
                $deck->restoreInitial();
            } else {
                $this->moveDeckCards($deck, $random, $shuffle, $action);
            }

            $state = $deck->snapshot();
            self::assertDeckPartition($state);
            self::assertSame($definitions, $state['cards']);
            self::assertSame(count($state['stock']), $deck->remaining());
            self::assertSame($state['in_play'], array_keys($deck->inPlay()));
            self::assertSame($state['discarded'], array_column($deck->discarded(), 'id'));
        }
    }

    public function testSeededDealOperationsPartitionHandsAndTalonAndResumeIdentically(): void
    {
        $random = new Randomizer(new Mt19937(185));
        $deal = Deal::start(
            [...StandardDeck::cards32(), ...StandardDeck::cards32()],
            3,
            new UniformShuffle(new Randomizer(new Mt19937(417))),
        );
        $restored = Deal::restore($deal->snapshot());
        self::assertDealPartition($deal);

        for ($step = 0; $step < 90; ++$step) {
            $restored = $this->playDealStep($deal, $restored, $random, $step);
            self::assertDealPartition($deal);
            self::assertDealPartition($restored);
            self::assertSame($deal->snapshot(), $restored->snapshot());
        }

        while ($deal->remaining() >= 3) {
            $deal->dealRound();
            $restored->dealRound();
            self::assertDealPartition($deal);
            self::assertSame($deal->snapshot(), $restored->snapshot());
        }
        $remaining = $deal->remaining();
        $deal->reserve($remaining);
        $restored->reserve($remaining);
        self::assertDealPartition($deal);
        self::assertSame($deal->snapshot(), $restored->snapshot());
        self::assertSame(0, $deal->remaining());
    }

    private function moveDeckCards(Deck $deck, Randomizer $random, UniformShuffle $shuffle, int $action): void
    {
        $available = $deck->remaining();
        $issued = array_values($deck->inPlay());
        switch ($action) {
            case 0:
                $deck->drawMany($random->getInt(0, min(4, $available)));
                break;
            case 1:
                if ($available > 0) {
                    $deck->pullAt($random->getInt(0, $available - 1));
                }
                break;
            case 2:
                if ($issued !== []) {
                    $deck->push($issued[$random->getInt(0, count($issued) - 1)]);
                }
                break;
            case 3:
                if ($issued !== []) {
                    $deck->discard($issued[$random->getInt(0, count($issued) - 1)]);
                }
                break;
            case 4:
                $deck->burn($random->getInt(0, min(3, $available)));
                break;
            case 5:
                $deck->recycleDiscards();
                break;
            case 6:
                $deck->cutAt($random->getInt(0, $available));
                break;
            case 7:
                $deck->shuffle($shuffle);
                break;
        }
    }

    private function playDealStep(Deal $deal, Deal $restored, Randomizer $random, int $step): Deal
    {
        $action = $step < 5 ? $step : $random->getInt(0, 4);
        $seat = $random->getInt(0, 2);
        switch ($action) {
            case 0:
                $maximum = min(3, intdiv($deal->remaining(), 3));
                if ($maximum > 0) {
                    $count = $random->getInt(1, $maximum);
                    $deal->dealRound($count);
                    $restored->dealRound($count);
                }
                break;
            case 1:
                $count = $random->getInt(0, min(3, $deal->remaining()));
                $deal->reserve($count);
                $restored->reserve($count);
                break;
            case 2:
                $deal->takeTalon($seat);
                $restored->takeTalon($seat);
                break;
            case 3:
                $count = $random->getInt(0, min(2, count($deal->hand($seat))));
                $deal->discard($seat, ...array_slice($deal->hand($seat), 0, $count));
                $restored->discard($seat, ...array_slice($restored->hand($seat), 0, $count));
                break;
            case 4:
                $restored = Deal::restore($restored->snapshot());
                break;
        }

        return $restored;
    }

    private static function assertDeckPartition(array $state): void
    {
        $ids = [...$state['stock'], ...$state['in_play'], ...$state['discarded']];
        sort($ids);
        self::assertSame(array_keys($state['cards']), $ids);
    }

    private static function assertDealPartition(Deal $deal): void
    {
        $state = $deal->snapshot();
        self::assertDeckPartition($state['deck']);
        $held = $state['talon'];
        foreach ($state['hands'] as $seat => $hand) {
            self::assertSame($hand, array_column($deal->hand($seat), 'id'));
            array_push($held, ...$hand);
        }
        self::assertSame($state['talon'], array_column($deal->talon(), 'id'));
        sort($held);
        $inPlay = $state['deck']['in_play'];
        sort($inPlay);
        self::assertSame($inPlay, $held);
    }
}
