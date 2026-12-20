<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class DynamicOperationSequenceTest extends TestCase
{
    public function testSeveralDecksNeverLoseOrDuplicatePhysicalCardsDuringMixedOperations(): void
    {
        $random = new Randomizer(new Mt19937(592));
        $shuffle = new UniformShuffle(new Randomizer(new Mt19937(925)));
        $decks = [Deck::from([]), Deck::from([]), Deck::from([])];
        $definitions = [];

        for ($step = 0; $step < 150; ++$step) {
            $index = $random->getInt(0, 2);
            $deck = $decks[$index];
            $action = $step < 10 ? $step : $random->getInt(0, 9);
            if ($action === 0) {
                foreach ($deck->add([new Card('card-' . $step, 'Card ' . $step)]) as $card) {
                    $definitions[$card->physicalId] = $card->card->toArray();
                }
            } elseif ($action === 1) {
                $this->transferRandomCard($deck, $decks[($index + 1) % 3], $random);
            } elseif ($action === 8) {
                $state = $deck->snapshot();
                $decks[$index] = Deck::restore($state);
                self::assertSame($state, $decks[$index]->snapshot());
            } else {
                $this->moveDeckCards($deck, $shuffle, $action);
            }
            self::assertPhysicalCards($decks, $definitions);
        }
    }

    private function transferRandomCard(Deck $source, Deck $target, Randomizer $random): void
    {
        $available = [...$source->stock(), ...$source->discarded(), ...array_values($source->inPlay())];
        if ($available === []) {
            return;
        }

        $card = $available[$random->getInt(0, count($available) - 1)];
        $received = $source->transferTo($target, $card)[0];
        self::assertSame($card->physicalId, $received->physicalId);
    }

    private function moveDeckCards(Deck $deck, UniformShuffle $shuffle, int $action): void
    {
        $issued = array_values($deck->inPlay());
        switch ($action) {
            case 2:
                if ($deck->remaining() > 0) {
                    $deck->draw();
                }
                break;
            case 3:
                if ($issued !== []) {
                    $deck->discard($issued[0]);
                }
                break;
            case 4:
                if ($issued !== []) {
                    $deck->push($issued[0]);
                }
                break;
            case 5:
                $deck->burn(min(1, $deck->remaining()));
                break;
            case 6:
                $deck->recycleDiscards();
                break;
            case 7:
                $deck->shuffle($shuffle);
                break;
            case 9:
                $deck->restoreInitial();
                break;
        }
    }

    private static function assertPhysicalCards(array $decks, array $definitions): void
    {
        $seen = [];
        foreach ($decks as $current) {
            $state = $current->snapshot();
            $ids = [...$state['stock'], ...$state['discarded'], ...$state['in_play']];
            sort($ids);
            self::assertSame(array_keys($state['cards']), $ids);
            self::assertSame(array_keys($state['cards']), array_keys($state['physical_ids']));
            foreach ($state['physical_ids'] as $id => $physicalId) {
                self::assertArrayNotHasKey($physicalId, $seen);
                self::assertSame($definitions[$physicalId], $state['cards'][$id]);
                $seen[$physicalId] = true;
            }
        }
        $actual = array_keys($seen);
        $expected = array_keys($definitions);
        sort($actual);
        sort($expected);
        self::assertSame($expected, $actual);
    }
}
