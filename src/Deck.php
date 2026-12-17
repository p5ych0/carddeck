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
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use P5ych0\CardDeck\State\Snapshot;
use UnderflowException;

final class Deck implements Countable
{
    /** @var list<CardInstance> */
    private array $cards = [];

    /** @var array<int, CardInstance> */
    private array $inPlay = [];

    private Seq $stock;
    private Seq $discarded;
    private bool $shuffling = false;

    private function __construct()
    {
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
        foreach ($cards as $card) {
            if (!$card instanceof Card) {
                throw new InvalidArgumentException('Expected a Card value.');
            }
            $id = count($deck->cards);
            $deck->cards[] = new CardInstance($id, $card);
            $deck->stock->push($id);
        }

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
        return array_map(fn (int $id): CardInstance => $this->cards[$id], $this->discarded->toArray());
    }

    /** @return array<int, CardInstance> Keyed by physical ID. */
    public function inPlay(): array
    {
        return $this->inPlay;
    }

    public function shuffle(ShuffleStrategy $strategy = new UniformShuffle()): void
    {
        $this->requireIdle();
        $this->shuffling = true;
        try {
            $stock = $this->stock->toArray();
            $result = $strategy->shuffle($stock);
            if (!Snapshot::isPermutation($stock, $result)) {
                throw new DomainException('Shuffle must preserve exactly the cards in stock.');
            }
            $this->stock = new Seq($result);
        } finally {
            $this->shuffling = false;
        }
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
        foreach ($this->cards as $id => $card) {
            $this->cards[$id] = new CardInstance($id, $card->card);
        }

        $this->stock = new Seq(array_keys($this->cards));
        $this->discarded = new Seq();
        $this->inPlay = [];
    }

    /** Private game data. Do not send to players. */
    public function snapshot(): array
    {
        return [
            'version' => Snapshot::VERSION,
            'cards' => array_map(static fn (CardInstance $item): array => $item->card->toArray(), $this->cards),
            'stock' => $this->stock->toArray(),
            'discarded' => $this->discarded->toArray(),
            'in_play' => array_keys($this->inPlay),
        ];
    }

    public static function restore(array $state): self
    {
        Snapshot::requireFields($state, 'cards', 'stock', 'discarded', 'in_play');
        $definitions = Snapshot::requireList($state['cards']);
        Snapshot::requirePartition(array_keys($definitions), $state['stock'], $state['discarded'], $state['in_play']);
        $cards = [];
        foreach ($definitions as $definition) {
            if (!is_array($definition)) {
                throw new InvalidArgumentException('Malformed card definition.');
            }
            $cards[] = Card::fromArray($definition);
        }

        $deck = self::from($cards);
        $deck->stock = new Seq($state['stock']);
        $deck->discarded = new Seq($state['discarded']);
        foreach ($state['in_play'] as $id) {
            $deck->issue($id);
        }

        return $deck;
    }

    private function requireIdle(): void
    {
        if ($this->shuffling) {
            throw new LogicException('Cannot modify the deck during a shuffle.');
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
        $card = $this->cards[$id];
        $this->inPlay[$id] = $card;

        return $card;
    }

    /** @param array<array-key, CardInstance> $cards */
    private function returnTo(Seq $target, array $cards): void
    {
        $this->requireIdle();
        $seen = [];
        foreach ($cards as $card) {
            if (($this->inPlay[$card->id] ?? null) !== $card || isset($seen[$card->id])) {
                throw new DomainException('Card already returned, repeated, or from another deck.');
            }
            $seen[$card->id] = true;
        }

        foreach ($cards as $card) {
            $target->push($card->id);
            unset($this->inPlay[$card->id]);
        }
    }
}
