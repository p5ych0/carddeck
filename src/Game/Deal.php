<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Game;

use DomainException;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\State\Snapshot;
use UnderflowException;

final class Deal
{
    /** @var list<list<CardInstance>> */
    private array $hands;

    /** @var list<CardInstance> */
    private array $talon = [];
    private bool $mutating = false;

    private function __construct(private readonly Deck $deck, int $players)
    {
        if ($players < 1) {
            throw new InvalidArgumentException('At least one seat is required.');
        }

        $this->hands = array_fill(0, $players, []);
    }

    private function __clone(): void
    {
    }

    /** @param iterable<Card> $cards */
    public static function start(iterable $cards, int $players, ?ShuffleStrategy $shuffle = null): self
    {
        $deal = new self(Deck::from($cards), $players);
        if ($shuffle !== null) {
            $deal->deck->shuffle($shuffle);
        }

        return $deal;
    }

    public function remaining(): int
    {
        return $this->deck->remaining();
    }

    /** @return list<CardInstance> */
    public function hand(int $seat): array
    {
        return $this->hands[$seat] ?? throw new InvalidArgumentException('Unknown seat.');
    }

    /** @return list<CardInstance> */
    public function talon(): array
    {
        return $this->talon;
    }

    public function dealRound(int $cardsPerSeat = 1): void
    {
        $this->requireIdle();
        if ($cardsPerSeat < 1) {
            throw new InvalidArgumentException('Each player must receive at least one card.');
        }
        $players = count($this->hands);
        if ($cardsPerSeat > intdiv($this->remaining(), $players)) {
            throw new UnderflowException('Insufficient cards for a full round.');
        }

        for ($seat = 0; $seat < $players; ++$seat) {
            array_push($this->hands[$seat], ...$this->deck->drawMany($cardsPerSeat));
        }
    }

    public function reserve(int $count): void
    {
        $this->requireIdle();
        array_push($this->talon, ...$this->deck->drawMany($count));
    }

    public function takeTalon(int $seat): void
    {
        $this->requireIdle();
        $this->hands[$seat] = [...$this->hand($seat), ...$this->talon];
        $this->talon = [];
    }

    public function discard(int $seat, CardInstance ...$cards): void
    {
        $this->requireIdle();
        $hand = $this->remainingHand($seat, $cards);
        $this->deck->discard(...$cards);
        $this->hands[$seat] = $hand;
    }

    /** @param iterable<Card> $cards
     * @return list<CardInstance> New cards in the stock.
     */
    public function add(iterable $cards): array
    {
        $this->requireIdle();
        $this->mutating = true;
        try {
            return $this->deck->add($cards);
        } finally {
            $this->mutating = false;
        }
    }

    /** @return list<CardInstance> Target stock handles, in argument order. */
    public function transferTo(Deck|self $target, int $seat, CardInstance ...$cards): array
    {
        $this->requireIdle();
        if ($target instanceof self) {
            $target->requireIdle();
        }
        $hand = $this->remainingHand($seat, $cards);
        $received = $this->deck->transferTo($target instanceof self ? $target->deck : $target, ...$cards);
        $this->hands[$seat] = $hand;

        return $received;
    }

    /** @return list<CardInstance> Target stock handles, in argument order. */
    public function receiveFrom(Deck $source, CardInstance ...$cards): array
    {
        $this->requireIdle();

        return $source->transferTo($this->deck, ...$cards);
    }

    /** Private state. Seats are zero-based and each hand preserves deal order. */
    public function snapshot(): array
    {
        return [
            'version' => Snapshot::VERSION,
            'deck' => $this->deck->snapshot(),
            'hands' => array_map(static fn (array $hand): array => array_column($hand, 'id'), $this->hands),
            'talon' => array_column($this->talon, 'id'),
        ];
    }

    public static function restore(array $state): self
    {
        Snapshot::requireFields($state, 'deck', 'hands', 'talon');
        if (!is_array($state['deck'])) {
            throw new InvalidArgumentException('A deck snapshot is required.');
        }
        $deck = Deck::restore($state['deck']);
        $hands = Snapshot::requireList($state['hands']);
        $inPlay = $deck->inPlay();
        Snapshot::requirePartition(array_keys($inPlay), $state['talon'], ...$hands);

        $deal = new self($deck, count($hands));
        $resolve = static fn (int $id): CardInstance => $inPlay[$id];
        foreach ($hands as $seat => $ids) {
            $deal->hands[$seat] = array_map($resolve, $ids);
        }
        $deal->talon = array_map($resolve, $state['talon']);

        return $deal;
    }

    private function requireIdle(): void
    {
        if ($this->mutating) {
            throw new LogicException('Cannot modify the deal during another mutation.');
        }
    }

    /** @param list<CardInstance> $cards
     * @return list<CardInstance>
     */
    private function remainingHand(int $seat, array $cards): array
    {
        $hand = $this->hand($seat);
        foreach ($cards as $card) {
            $key = array_search($card, $hand, true);
            if ($key === false) {
                throw new DomainException('Card does not belong to this hand.');
            }
            unset($hand[$key]);
        }

        return array_values($hand);
    }
}
