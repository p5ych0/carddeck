<?php

declare(strict_types=1);

namespace P5ych0\CardDeck;

use Countable;
use DomainException;
use Ds\Seq;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Internal\CardRegistry;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use P5ych0\CardDeck\State\Snapshot;
use UnderflowException;

final class Deck implements Countable
{
    private CardRegistry $cards;

    /** @var array<int, CardInstance> */
    private array $inPlay = [];

    private Seq $stock;
    private Seq $discarded;
    private bool $mutating = false;

    private function __construct()
    {
        $this->cards = new CardRegistry();
        $this->stock = new Seq();
        $this->discarded = new Seq();
    }

    private function __clone(): void
    {
    }

    /** @param iterable<Card> $cards In bottom-to-top order. */
    public static function from(iterable $cards): self
    {
        $deck = new self();
        $deck->add($cards);

        return $deck;
    }

    public function count(): int
    {
        return count($this->stock);
    }

    public function remaining(): int
    {
        return $this->count();
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    /** @return list<CardInstance> */
    public function discarded(): array
    {
        return array_map($this->cards->get(...), $this->discarded->toArray());
    }

    /** @return list<CardInstance> In bottom-to-top order. */
    public function stock(): array
    {
        return array_map($this->cards->get(...), $this->stock->toArray());
    }

    /** @return array<int, CardInstance> Keyed by deck-local ID. */
    public function inPlay(): array
    {
        return $this->inPlay;
    }

    public function shuffle(ShuffleStrategy $strategy = new UniformShuffle()): void
    {
        $this->requireIdle();
        $this->mutating = true;
        try {
            $stock = $this->stock->toArray();
            $result = $strategy->shuffle($stock);
            if (!Snapshot::isPermutation($stock, $result)) {
                throw new DomainException('Shuffle must preserve exactly the cards in stock.');
            }
            $this->stock = new Seq($result);
        } finally {
            $this->mutating = false;
        }
    }

    /** @param iterable<Card> $cards
     * @return list<CardInstance> New cards appended to the stock; the last is on top.
     */
    public function add(iterable $cards): array
    {
        $this->requireIdle();
        $this->mutating = true;
        try {
            $added = $this->cards->add($cards);
            if ($added !== []) {
                $this->stock->push(...array_column($added, 'id'));
            }

            return $added;
        } finally {
            $this->mutating = false;
        }
    }

    /** @return list<CardInstance> Target handles in argument order, with preserved physicalId values. */
    public function transferTo(self $target, CardInstance ...$cards): array
    {
        $this->requireIdle();
        $target->requireIdle();
        if ($target === $this) {
            throw new DomainException('Cannot transfer cards into the same deck.');
        }
        $this->cards->requireOwned($cards);
        if ($cards === []) {
            return [];
        }
        $moving = array_fill_keys(array_column($cards, 'id'), true);
        $keep = static fn (int $id): bool => !isset($moving[$id]);
        $stock = new Seq(array_values(array_filter($this->stock->toArray(), $keep)));
        $discarded = new Seq(array_values(array_filter($this->discarded->toArray(), $keep)));
        $received = $target->cards->import($cards);
        $target->stock->push(...array_column($received, 'id'));
        $this->cards->remove($cards);
        $this->stock = $stock;
        $this->discarded = $discarded;
        foreach ($cards as $card) {
            unset($this->inPlay[$card->id]);
        }

        return $received;
    }

    public function cutAt(int $count): void
    {
        $this->requireIdle();
        if ($count < 0 || $count > $this->count()) {
            throw new InvalidArgumentException('Cut outside the deck.');
        }
        if ($count === 0 || $count === $this->count()) {
            return;
        }

        $stock = $this->stock->toArray();
        $this->stock = new Seq([...array_slice($stock, -$count), ...array_slice($stock, 0, -$count)]);
    }

    public function draw(): CardInstance
    {
        $this->requireAvailable(1);

        return $this->issue($this->stock->pop());
    }

    /** @return list<CardInstance> */
    public function drawMany(int $count): array
    {
        $this->requireAvailable($count);
        $drawn = [];
        for ($i = 0; $i < $count; ++$i) {
            $drawn[] = $this->issue($this->stock->pop());
        }

        return $drawn;
    }

    /** Depth zero is the top card. */
    public function pullAt(int $depth): CardInstance
    {
        $this->requireIdle();
        if ($depth < 0 || $depth >= $this->count()) {
            throw new InvalidArgumentException('Depth outside the deck.');
        }

        return $this->issue($this->stock->remove($this->count() - 1 - $depth));
    }

    public function burn(int $count = 1): void
    {
        $this->requireAvailable($count);
        for ($i = 0; $i < $count; ++$i) {
            $this->discarded->push($this->stock->pop());
        }
    }

    public function push(CardInstance ...$cards): void
    {
        $this->returnTo($this->stock, $cards);
    }

    public function discard(CardInstance ...$cards): void
    {
        $this->returnTo($this->discarded, $cards);
    }

    public function recycleDiscards(): void
    {
        $this->requireIdle();
        $this->stock = new Seq([...$this->discarded->toArray(), ...$this->stock->toArray()]);
        $this->discarded = new Seq();
    }

    public function restoreInitial(): void
    {
        $this->requireIdle();
        $this->cards->refreshHandles();
        $this->stock = new Seq($this->cards->ids());
        $this->discarded = new Seq();
        $this->inPlay = [];
    }

    /** Private game data. Do not send to players. */
    public function snapshot(): array
    {
        return [
            'version' => Snapshot::DECK_VERSION,
            ...$this->cards->snapshot(),
            'stock' => $this->stock->toArray(),
            'discarded' => $this->discarded->toArray(),
            'in_play' => array_keys($this->inPlay),
        ];
    }

    public static function restore(array $state): self
    {
        $legacy = ($state['version'] ?? null) === Snapshot::VERSION;
        $fields = ['cards', 'stock', 'discarded', 'in_play'];
        if (!$legacy) {
            array_push($fields, 'physical_ids', 'next_id');
        }
        Snapshot::requireVersionedFields($state, $legacy ? Snapshot::VERSION : Snapshot::DECK_VERSION, ...$fields);
        $deck = new self();
        $deck->cards = CardRegistry::restore($state, $legacy);
        Snapshot::requirePartition($deck->cards->ids(), $state['stock'], $state['discarded'], $state['in_play']);
        $deck->stock = new Seq($state['stock']);
        $deck->discarded = new Seq($state['discarded']);
        foreach ($state['in_play'] as $id) {
            $deck->issue($id);
        }

        return $deck;
    }

    private function requireIdle(): void
    {
        if ($this->mutating) {
            throw new LogicException('Cannot modify the deck during another mutation.');
        }
    }

    private function requireAvailable(int $count): void
    {
        $this->requireIdle();
        if ($count < 0) {
            throw new InvalidArgumentException('Negative card count.');
        }
        if ($count > $this->count()) {
            throw new UnderflowException('Insufficient cards.');
        }
    }

    private function issue(int $id): CardInstance
    {
        $card = $this->cards->get($id);
        $this->inPlay[$id] = $card;

        return $card;
    }

    /** @param array<array-key, CardInstance> $cards */
    private function returnTo(Seq $target, array $cards): void
    {
        $this->requireIdle();
        $this->cards->requireOwned($cards);
        foreach ($cards as $card) {
            if (!isset($this->inPlay[$card->id])) {
                throw new DomainException('Only issued cards can be returned.');
            }
        }

        foreach ($cards as $card) {
            $target->push($card->id);
            unset($this->inPlay[$card->id]);
        }
    }
}
