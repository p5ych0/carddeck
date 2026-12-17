<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Internal;

use DomainException;
use InvalidArgumentException;
use OverflowException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\State\Snapshot;

/** @internal */
final class CardRegistry
{
    /** @var array<int, CardInstance> */
    private array $cards = [];
    private array $physicalIds = [];
    private int $nextId = 0;

    public function get(int $id): CardInstance
    {
        return $this->cards[$id] ?? throw new InvalidArgumentException('Unknown card ID.');
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_keys($this->cards);
    }

    /** @param iterable<Card> $cards
     * @return list<CardInstance>
     */
    public function add(iterable $cards): array
    {
        return $this->register($cards, false);
    }

    /** @param list<CardInstance> $cards
     * @return list<CardInstance>
     */
    public function import(array $cards): array
    {
        return $this->register($cards, true);
    }

    /** @param list<CardInstance> $cards */
    public function requireOwned(array $cards): void
    {
        $seen = [];
        foreach ($cards as $card) {
            if (($this->cards[$card->id] ?? null) !== $card || isset($seen[$card->id])) {
                throw new DomainException('Card is stale, repeated, or belongs to another deck.');
            }
            $seen[$card->id] = true;
        }
    }

    /** @param list<CardInstance> $cards */
    public function remove(array $cards): void
    {
        foreach ($cards as $card) {
            unset($this->cards[$card->id], $this->physicalIds[$card->physicalId]);
        }
    }

    public function refreshHandles(): void
    {
        foreach ($this->cards as $id => $card) {
            $this->cards[$id] = new CardInstance($id, $card->card, $card->physicalId);
        }
    }

    public function snapshot(): array
    {
        return [
            'cards' => array_map(static fn (CardInstance $card): array => $card->card->toArray(), $this->cards),
            'physical_ids' => array_map(static fn (CardInstance $card): string => $card->physicalId, $this->cards),
            'next_id' => $this->nextId,
        ];
    }

    public static function restore(array $state, bool $legacy): self
    {
        $registry = new self();
        if ($legacy) {
            $cards = [];
            foreach (Snapshot::requireList($state['cards']) as $definition) {
                $cards[] = self::restoreCard($definition);
            }
            $registry->add($cards);

            return $registry;
        }

        if (
            !is_array($state['cards']) || !is_array($state['physical_ids'])
            || count($state['cards']) !== count($state['physical_ids'])
            || array_diff_key($state['cards'], $state['physical_ids']) !== []
            || !is_int($state['next_id']) || $state['next_id'] < 0
        ) {
            throw new InvalidArgumentException('Invalid card registry.');
        }
        foreach ($state['cards'] as $id => $definition) {
            $physicalId = $state['physical_ids'][$id];
            if (
                !is_int($id) || $id < 0 || $id >= $state['next_id']
                || !is_string($physicalId) || isset($registry->physicalIds[$physicalId])
            ) {
                throw new InvalidArgumentException('Invalid or repeated card identity.');
            }
            $registry->cards[$id] = new CardInstance($id, self::restoreCard($definition), $physicalId);
            $registry->physicalIds[$physicalId] = $id;
        }
        ksort($registry->cards);
        $registry->nextId = $state['next_id'];

        return $registry;
    }

    private static function restoreCard(mixed $definition): Card
    {
        if (!is_array($definition)) {
            throw new InvalidArgumentException('Malformed card definition.');
        }

        return Card::fromArray($definition);
    }

    /** @return list<CardInstance> */
    private function register(iterable $items, bool $transfer): array
    {
        $nextId = $this->nextId;
        $pending = $physicalIds = [];
        foreach ($items as $item) {
            $value = $transfer ? $item->card : $item;
            if (!$value instanceof Card) {
                throw new InvalidArgumentException('Expected a Card value.');
            }
            if ($nextId === PHP_INT_MAX) {
                throw new OverflowException('Card IDs are exhausted.');
            }
            $card = new CardInstance($nextId++, $value, $transfer ? $item->physicalId : null);
            if (isset($this->physicalIds[$card->physicalId]) || isset($physicalIds[$card->physicalId])) {
                throw new DomainException('This physical card is already in the target deck.');
            }
            $physicalIds[$card->physicalId] = $card->id;
            $pending[$card->id] = $card;
        }
        $this->cards += $pending;
        $this->physicalIds += $physicalIds;
        $this->nextId = $nextId;

        return array_values($pending);
    }
}
