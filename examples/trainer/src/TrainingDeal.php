<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples\Trainer;

use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;

final class TrainingDeal
{
    private const int VERSION = 1;
    private const int PLAYERS = 3;
    private const int ROUNDS = 5;
    private const int CARDS_PER_ROUND = 2;
    private const int TALON_SIZE = 2;

    private function __construct(private readonly Deal $deal, private readonly int $seat)
    {
        self::requireSeat($seat);
        $this->requireTrainingDeal();
    }

    private function __clone(): void
    {
    }

    public static function start(int $seat, ShuffleStrategy $shuffle = new UniformShuffle()): self
    {
        self::requireSeat($seat);
        $deal = Deal::start(StandardDeck::cards32(), self::PLAYERS, $shuffle);
        $deal->reserve(self::TALON_SIZE);

        return new self($deal, $seat);
    }

    public function dealNextRound(): void
    {
        if ($this->isComplete()) {
            throw new LogicException('The training deal is complete.');
        }
        $this->deal->dealRound(self::CARDS_PER_ROUND);
    }

    public function finish(): void
    {
        while (!$this->isComplete()) {
            $this->dealNextRound();
        }
    }

    public function isComplete(): bool
    {
        return $this->roundsDealt() === self::ROUNDS;
    }

    /** @return array{seat: int, hand: list<array>, hand_counts: list<int>, stock_count: int, talon_count: int, complete: bool} */
    public function view(): array
    {
        $counts = [];
        for ($seat = 0; $seat < self::PLAYERS; ++$seat) {
            $counts[] = count($this->deal->hand($seat));
        }

        return [
            'seat' => $this->seat,
            'hand' => array_map(
                static fn (CardInstance $card): array => $card->card->toArray(),
                $this->deal->hand($this->seat),
            ),
            'hand_counts' => $counts,
            'stock_count' => $this->deal->remaining(),
            'talon_count' => count($this->deal->talon()),
            'complete' => $this->isComplete(),
        ];
    }

    /** Private application state, never a player response. */
    public function checkpoint(): array
    {
        return [
            'version' => self::VERSION,
            'selected_seat' => $this->seat,
            'deal' => $this->deal->snapshot(),
        ];
    }

    public static function restore(array $checkpoint): self
    {
        if (
            count($checkpoint) !== 3
            || ($checkpoint['version'] ?? null) !== self::VERSION
            || !is_int($checkpoint['selected_seat'] ?? null)
            || !is_array($checkpoint['deal'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid training checkpoint.');
        }

        return new self(Deal::restore($checkpoint['deal']), $checkpoint['selected_seat']);
    }

    private function roundsDealt(): int
    {
        return intdiv(count($this->deal->hand(0)), self::CARDS_PER_ROUND);
    }

    private static function requireSeat(int $seat): void
    {
        if ($seat < 0 || $seat >= self::PLAYERS) {
            throw new InvalidArgumentException('Unknown training seat.');
        }
    }

    private function requireTrainingDeal(): void
    {
        $state = $this->deal->snapshot();
        $cards = array_map(static fn (Card $card): array => $card->toArray(), StandardDeck::cards32());
        $counts = array_map('count', $state['hands']);
        $handSize = $counts[0];
        if (
            $state['deck']['cards'] !== $cards
            || count($counts) !== self::PLAYERS
            || count($state['talon']) !== self::TALON_SIZE
            || $state['deck']['discarded'] !== []
            || $counts !== array_fill(0, self::PLAYERS, $handSize)
            || $handSize > self::ROUNDS * self::CARDS_PER_ROUND
            || $handSize % self::CARDS_PER_ROUND !== 0
        ) {
            throw new InvalidArgumentException('Checkpoint does not describe this training deal.');
        }
    }
}
