<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests;

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use PHPUnit\Framework\TestCase;

final class ExtensibilityTest extends TestCase
{
    public function testStandardSetCanBeExtendedAndFilteredWithRepeatedCustomCards(): void
    {
        $wild = new Card('WILD', 'Wild card', '✦');
        $cards = [...StandardDeck::cards32(), $wild, $wild];
        $deck = Deck::from($cards);
        self::assertCount(34, $deck);

        $drawn = $deck->drawMany(2);
        self::assertSame([33, 32], array_column($drawn, 'id'));
        self::assertSame([$wild, $wild], array_column($drawn, 'card'));
        self::assertNotSame($drawn[0], $drawn[1]);

        $filtered = Deck::from(array_filter($cards, static fn (Card $card): bool => $card->code === 'WILD'));
        self::assertCount(2, $filtered);
        self::assertSame([1, 0], array_column($filtered->drawMany(2), 'id'));
        self::assertCount(32, StandardDeck::cards32());
    }

    public function testCustomGeneratorAndStrategyResumeWithoutStandardSuitsOrRanks(): void
    {
        $cards = (static function (): iterable {
            yield 'same-key' => new Card('energy', 'Energy', '⚡');
            yield 'same-key' => new Card('move', 'Move');
            yield 'same-key' => new Card('wild', 'Wild card', '✦');
            yield 'same-key' => new Card('energy', 'Energy', '⚡');
            yield 'same-key' => new Card('shield', 'Shield');
        })();
        $shuffle = new class implements ShuffleStrategy {
            public int $calls = 0;

            public function shuffle(array $cards): array
            {
                ++$this->calls;

                return array_reverse($cards);
            }
        };
        $deal = Deal::start($cards, 2, $shuffle);
        $deal->reserve(1);
        $deal->dealRound(1);
        $restored = Deal::restore($deal->snapshot());
        $deal->dealRound(1);
        $restored->dealRound(1);

        self::assertSame($deal->snapshot(), $restored->snapshot());
        self::assertSame(['energy'], self::codes($restored->talon()));
        self::assertSame(['move', 'energy'], self::codes($restored->hand(0)));
        self::assertSame(['wild', 'shield'], self::codes($restored->hand(1)));
        self::assertSame([[1, 3], [2, 4]], $restored->snapshot()['hands']);
        self::assertSame(0, $restored->remaining());
        self::assertSame(1, $shuffle->calls);
    }

    public function testEachNewDealSelectsItsOwnStrategyWithoutChangingPreviousDeals(): void
    {
        $cards = [new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma'), new Card('D', 'Delta')];
        $reverse = new class implements ShuffleStrategy {
            public array $received = [];

            public function shuffle(array $cards): array
            {
                $this->received[] = $cards;

                return array_reverse($cards);
            }
        };
        $rotate = new class implements ShuffleStrategy {
            public array $received = [];

            public function shuffle(array $cards): array
            {
                $this->received[] = $cards;

                return [...array_slice($cards, 2), ...array_slice($cards, 0, 2)];
            }
        };
        $first = Deal::start($cards, 2, $reverse);
        $first->dealRound(1);
        $before = $first->snapshot();

        $second = Deal::start($cards, 2, $rotate);
        $second->dealRound(1);
        $unshuffled = Deal::start($cards, 2);
        $unshuffled->dealRound(1);

        self::assertSame([[0], [1]], $first->snapshot()['hands']);
        self::assertSame([[1], [0]], $second->snapshot()['hands']);
        self::assertSame([[3], [2]], $unshuffled->snapshot()['hands']);
        self::assertSame($before, $first->snapshot());
        self::assertSame([[0, 1, 2, 3]], $reverse->received);
        self::assertSame([[0, 1, 2, 3]], $rotate->received);
    }

    public function testDeckCanChangeStrategyOnEveryShuffleWithoutMovingIssuedOrDiscardedCards(): void
    {
        $deck = Deck::from([
            new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma'),
            new Card('D', 'Delta'), new Card('E', 'Epsilon'),
        ]);
        $issued = $deck->draw();
        $deck->burn();
        $reverse = new class implements ShuffleStrategy {
            public array $received = [];

            public function shuffle(array $cards): array
            {
                $this->received = $cards;

                return array_reverse($cards);
            }
        };
        $rotate = new class implements ShuffleStrategy {
            public array $received = [];

            public function shuffle(array $cards): array
            {
                $this->received = $cards;

                return [...array_slice($cards, 1), ...array_slice($cards, 0, 1)];
            }
        };
        $deck->shuffle($reverse);
        self::assertSame(0, $deck->draw()->id);
        $deck->shuffle($rotate);
        self::assertSame(2, $deck->draw()->id);

        self::assertSame([0, 1, 2], $reverse->received);
        self::assertSame([2, 1], $rotate->received);
        self::assertSame($issued, $deck->inPlay()[4]);
        self::assertSame([4, 0, 2], array_keys($deck->inPlay()));
        self::assertSame([3], array_column($deck->discarded(), 'id'));
        self::assertSame([1], $deck->snapshot()['stock']);
    }

    /**
     * @param list<CardInstance> $cards
     * @return list<string>
     */
    private static function codes(array $cards): array
    {
        return array_map(static fn (CardInstance $card): string => $card->card->code, $cards);
    }
}
